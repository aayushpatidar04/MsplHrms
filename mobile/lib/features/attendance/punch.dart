import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:dio/dio.dart';
import 'package:uuid/uuid.dart';

import '../../core/api.dart';
import '../../core/format.dart' as f;
import '../../core/local_store.dart';
import '../../core/location.dart';
import '../../core/session.dart';
import '../../core/sync.dart';
import '../../shared/data.dart';
import '../../shared/widgets.dart';

/// The body for a punch. Online punches use server time; the phone's clock is only sent for offline ones.
Map<String, dynamic> punchBody({required String uuid, required String source, required String deviceId, required DateTime now, double? latitude, double? longitude, double? accuracy, bool offline = false}) => {
      'uuid': uuid, 'source': source, 'device_uuid': deviceId, 'device_time': now.toUtc().toIso8601String(), 'offline': offline,
      if (latitude != null) 'latitude': latitude, if (longitude != null) 'longitude': longitude, if (accuracy != null) 'accuracy': accuracy,
    };

class PunchCard extends ConsumerStatefulWidget {
  const PunchCard({super.key, required this.me});
  final Map<String, dynamic> me;

  @override
  ConsumerState<PunchCard> createState() => _PunchCardState();
}

class _PunchCardState extends ConsumerState<PunchCard> {
  String? _doing;

  Future<void> _punch(String direction, String source) async {
    final user = ref.read(sessionProvider).valueOrNull;
    if (user == null) return;
    setState(() => _doing = 'Finding your location');
    final where = await currentPosition();
    if (!mounted) return;
    setState(() => _doing = 'Sending');
    final uuid = const Uuid().v4();
    final now = DateTime.now();
    final device = await ref.read(secureStoreProvider).deviceId();
    Map<String, dynamic> body({bool offline = false}) => punchBody(uuid: uuid, source: source, deviceId: device, now: now, latitude: where.position?.latitude, longitude: where.position?.longitude, accuracy: where.position?.accuracy, offline: offline);
    var message = '';
    try {
      message = await _send(direction, body(), '$uuid-live');
    } on ApiException catch (e) {
      if (e.fields.containsKey('selfie') || e.code == 'SELFIE_REQUIRED') {
        message = await _withSelfie(direction, body(), uuid);
      } else if (e.offline) {
        await ref.read(syncProvider.notifier).add(QueuedItem(id: uuid, userId: user.id, kind: 'attendance', path: '/attendance/$direction', body: body(offline: true), createdAt: now));
        message = 'No connection. Saved on this phone; it will be sent automatically and then needs your manager to verify it.';
      } else {
        message = e.message;
      }
    }
    ref.invalidate(dashboardProvider);
    ref.invalidate(attendanceProvider);
    if (mounted) {
      setState(() => _doing = null);
      say(context, where.problem == null ? message : '$message ${where.problem}');
    }
  }

  Future<String> _send(String direction, Object body, String key) async {
    final p = (await ref.read(apiProvider).post('/attendance/$direction', body, key))['data']['punch'] as Map<String, dynamic>;
    final site = p['matched_site'];
    return '${direction == 'check-in' ? 'Checked in' : direction == 'check-out' ? 'Checked out' : 'Recorded'} at ${f.time(p['punched_at'])}${site == null ? '' : ', $site'}.';
  }

  Future<String> _withSelfie(String direction, Map<String, dynamic> body, String key) async {
    final photo = await ImagePicker().pickImage(source: ImageSource.camera, preferredCameraDevice: CameraDevice.front, maxWidth: 900, imageQuality: 75);
    if (photo == null) return 'A selfie is needed to mark attendance.';
    try {
      return await _send(direction, FormData.fromMap({...body, 'offline': 0, 'selfie': await MultipartFile.fromFile(photo.path)}), '$key-s');
    } on ApiException catch (e) {
      return e.message;
    }
  }

  @override
  Widget build(BuildContext context) {
    final today = widget.me['today'] as Map<String, dynamic>?;
    final last = widget.me['last_punch'] as Map<String, dynamic>?;
    final waiting = ref.watch(syncProvider).items.where((i) => i.kind == 'attendance' && i.status == 'pending').toList();
    final inside = waiting.isNotEmpty ? !waiting.last.path.endsWith('check-out') : last != null && last['punch_type'] != 'out';
    final category = ref.watch(sessionProvider).valueOrNull?.employee?['category'];
    final field = category == 'field_service' || category == 'sales' || category == 'customer_site';
    return Section(title: 'Attendance today', children: [
      Text(today?['first_in'] == null ? 'Not checked in yet' : 'In at ${f.time(today!['first_in'])}${today['last_out'] == null ? '' : ', out at ${f.time(today['last_out'])}'}${(today['late_minutes'] ?? 0) > 0 ? ', ${today['late_minutes']} min late' : ''}', style: Theme.of(context).textTheme.titleMedium),
      const SizedBox(height: 12),
      if (_doing != null)
        Row(children: [const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2)), const SizedBox(width: 12), Text(_doing!)])
      else
        Wrap(spacing: 8, runSpacing: 8, children: [
          if (!inside) FilledButton.icon(key: const Key('check-in'), onPressed: () => _punch('check-in', 'mobile'), icon: const Icon(Icons.login), label: const Text('Check in')),
          if (!inside && field) OutlinedButton(onPressed: () => _punch('check-in', 'customer_site'), child: const Text('At customer site')),
          if (!inside && !field) OutlinedButton(onPressed: () => _punch('check-in', 'wfh'), child: const Text('Work from home')),
          if (inside) FilledButton.icon(key: const Key('check-out'), onPressed: () => _punch('check-out', 'mobile'), icon: const Icon(Icons.logout), label: const Text('Check out')),
          if (inside && last?['punch_type'] != 'break_out') OutlinedButton(onPressed: () => _punch('break-start', 'mobile'), child: const Text('Start break')),
          if (inside && last?['punch_type'] == 'break_out') OutlinedButton(onPressed: () => _punch('break-end', 'mobile'), child: const Text('End break')),
        ]),
    ]);
  }
}
