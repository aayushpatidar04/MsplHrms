import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:uuid/uuid.dart';

import '../../core/api.dart';
import '../../core/format.dart' as f;
import '../../core/local_store.dart';
import '../../core/location.dart';
import '../../core/session.dart';
import '../../core/sync.dart';
import '../../shared/data.dart';
import '../../shared/lookup_field.dart';
import '../../shared/widgets.dart';

/// These are saved and sent for approval in one step.
const quickRequests = {'leave_requests': '/leave/requests', 'attendance_regularizations': '/attendance/regularizations', 'outdoor_duties': '/attendance/outdoor-duties', 'loans': '/loans', 'asset_requests': '/assets/requests', 'resignations': '/resignations'};

/// Builds the form from the fields the server allows this person to fill.
class RecordFormScreen extends ConsumerStatefulWidget {
  const RecordFormScreen({super.key, required this.resource, this.prefill = const {}});
  final String resource;
  final Map<String, String> prefill;

  @override
  ConsumerState<RecordFormScreen> createState() => _RecordFormScreenState();
}

class _RecordFormScreenState extends ConsumerState<RecordFormScreen> {
  List<Map<String, dynamic>>? _fields;
  final Map<String, dynamic> _values = {};
  final Map<String, String> _labels = {};
  Map<String, String> _errors = {};
  String? _problem;
  bool _busy = false;

  /// Stays the same while the answer is unknown, so sending again after a lost connection cannot create a second record.
  String _key = const Uuid().v4();

  int? get _edit => int.tryParse(widget.prefill['_edit'] ?? '');

  @override
  void initState() {
    super.initState();
    _load();
  }

  bool get _visit => widget.resource == 'field_visits';

  /// The visit form is also needed at sites without a signal, so its last copy is kept.
  Future<List<Map<String, dynamic>>> _form(Api api) async {
    final key = 'form|${widget.resource}';
    try {
      final fields = ((await api.get('/resources/${widget.resource}/form', {if (_edit != null) 'id': _edit}))['data'] as List).cast<Map<String, dynamic>>();
      if (_edit == null) await ref.read(localStoreProvider).cache(key, fields);
      return fields;
    } on ApiException catch (e) {
      final saved = e.offline && _edit == null ? (await ref.read(localStoreProvider).cached(key))?.value as List? : null;
      if (saved == null) rethrow;
      return saved.cast<Map<String, dynamic>>();
    }
  }

  /// Time and place come from the phone, not from typing.
  Future<void> _here(String prefix) async {
    final where = await currentPosition();
    if (!mounted) return;
    setState(() {
      _values['${prefix}_at'] = DateTime.now().toUtc().toIso8601String();
      _values['${prefix}_lat'] = where.position?.latitude.toStringAsFixed(7);
      _values['${prefix}_lng'] = where.position?.longitude.toStringAsFixed(7);
    });
    if (where.problem != null) say(context, where.problem!);
  }

  Future<void> _load() async {
    try {
      final api = ref.read(apiProvider);
      final fields = await _form(api);
      final record = _edit == null ? null : ((await api.get('/resources/${widget.resource}/$_edit'))['data'] as Map)['record'] as Map<String, dynamic>;
      for (final x in fields) {
        final n = '${x['name']}';
        final v = record?[n] ?? widget.prefill[n];
        if (x['type'] == 'file') continue;
        if (v is Map) {
          _values[n] = v['id'];
          _labels[n] = '${v['label']}';
        } else {
          _values[n] = x['type'] == 'boolean' ? (v == true || v == '1' || (v == null && x['default'] == '1')) : v?.toString() ?? (x['type'] == 'enum' ? x['default'] : null);
        }
      }
      if (mounted) setState(() => _fields = fields);
    } on ApiException catch (e) {
      if (mounted) setState(() => _problem = e.message);
    }
  }

  Future<void> _save() async {
    setState(() {
      _busy = true;
      _errors = {};
      _problem = null;
    });
    try {
      final files = <String, MultipartFile>{};
      final body = <String, dynamic>{};
      for (final x in _fields!) {
        final n = '${x['name']}';
        final v = _values[n];
        if (x['type'] == 'file') {
          if (v is String) files[n] = await MultipartFile.fromFile(v);
        } else {
          body[n] = v is bool ? (v ? 1 : 0) : v;
        }
      }
      final data = files.isEmpty ? body : FormData.fromMap({...body..removeWhere((_, v) => v == null), ...files});
      final api = ref.read(apiProvider);
      final quick = quickRequests[widget.resource];
      if (_edit != null) {
        await api.put('/resources/${widget.resource}/$_edit', body);
      } else {
        try {
          await api.post(quick ?? '/resources/${widget.resource}', data, _key);
        } on ApiException catch (e) {
          final user = ref.read(sessionProvider).valueOrNull;
          if (!e.offline || !_visit || files.isNotEmpty || user == null) rethrow;
          await ref.read(syncProvider.notifier).add(QueuedItem(id: _key, userId: user.id, kind: 'visit', path: '/resources/field_visits', body: body, createdAt: DateTime.now()));
        }
      }
      ref.invalidate(recordsProvider(widget.resource));
      ref.invalidate(dashboardProvider);
      if (mounted) {
        say(context, quick != null && _edit == null ? 'Sent for approval.' : 'Saved.');
        context.pop();
      }
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          if (!e.offline) _key = const Uuid().v4();
          _errors = e.fields;
          _problem = e.message;
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _pickDate(String n) async {
    final now = f.indiaNow();
    final d = await showDatePicker(context: context, initialDate: DateTime.tryParse('${_values[n]}') ?? now, firstDate: DateTime(1950), lastDate: DateTime(now.year + 10));
    if (d != null) setState(() => _values[n] = f.isoDate(d));
  }

  Future<void> _pickTime(String n) async {
    final t = await showTimePicker(context: context, initialTime: const TimeOfDay(hour: 9, minute: 30));
    if (t != null) setState(() => _values[n] = '${'${t.hour}'.padLeft(2, '0')}:${'${t.minute}'.padLeft(2, '0')}');
  }

  Future<void> _pickDateTime(String n) async {
    final now = f.indiaNow();
    final d = await showDatePicker(context: context, initialDate: now, firstDate: DateTime(now.year - 1), lastDate: DateTime(now.year + 2));
    if (d == null || !mounted) return;
    final t = await showTimePicker(context: context, initialTime: const TimeOfDay(hour: 10, minute: 0));
    if (t != null) setState(() => _values[n] = DateTime.utc(d.year, d.month, d.day, t.hour, t.minute).subtract(const Duration(hours: 5, minutes: 30)).toIso8601String());
  }

  Widget _input(Map<String, dynamic> x) {
    final n = '${x['name']}';
    final label = '${x['label']}${x['required'] == true && x['default'] == null ? ' *' : ''}';
    final decoration = InputDecoration(labelText: label, errorText: _errors[n]);
    switch (x['type']) {
      case 'boolean':
        return SwitchListTile(contentPadding: EdgeInsets.zero, title: Text('${x['label']}'), value: _values[n] == true, onChanged: (v) => setState(() => _values[n] = v));
      case 'enum':
        return DropdownButtonFormField<String>(initialValue: _values[n] as String?, decoration: decoration, items: [for (final o in x['options'] as List) DropdownMenuItem(value: '$o', child: Text(f.words(o)))], onChanged: (v) => setState(() => _values[n] = v));
      case 'relation':
        return LookupField(table: '${x['table']}', label: label, error: _errors[n], initialLabel: _labels[n], onChanged: (id) => _values[n] = id);
      case 'datetime':
        if (_visit) {
          return ListTile(contentPadding: EdgeInsets.zero, leading: const Icon(Icons.pin_drop_outlined), title: Text(n.startsWith('check_in') ? 'Arrived' : 'Left'), subtitle: Text(_values[n] == null ? 'Not recorded' : f.dateTime(_values[n])), trailing: OutlinedButton(onPressed: () => _here(n.replaceFirst(RegExp(r'_at$'), '')), child: const Text('Record now')));
        }
        return InkWell(onTap: () => _pickDateTime(n), child: InputDecorator(decoration: decoration.copyWith(suffixIcon: const Icon(Icons.event)), child: Text(f.dateTime(_values[n]))));
      case 'date':
        return InkWell(onTap: () => _pickDate(n), child: InputDecorator(decoration: decoration.copyWith(suffixIcon: const Icon(Icons.calendar_today)), child: Text(f.date(_values[n]))));
      case 'time':
        return InkWell(onTap: () => _pickTime(n), child: InputDecorator(decoration: decoration.copyWith(suffixIcon: const Icon(Icons.schedule)), child: Text(f.time(_values[n]))));
      case 'file':
        return OutlinedButton.icon(
          onPressed: _edit != null ? null : () async {
            final photo = await ImagePicker().pickImage(source: ImageSource.gallery, maxWidth: 1800, imageQuality: 85);
            if (photo != null) setState(() => _values[n] = photo.path);
          },
          icon: const Icon(Icons.attach_file),
          label: Text(_values[n] == null ? 'Attach ${'${x['label']}'.toLowerCase()}' : 'Attached. Tap to change'),
        );
      default:
        final long = x['type'] == 'text' || x['type'] == 'longtext';
        final numeric = const {'integer', 'money', 'decimal', 'decimal4', 'coordinate'}.contains(x['type']);
        return TextFormField(initialValue: _values[n]?.toString(), decoration: decoration.copyWith(helperText: n.endsWith('month') ? 'For example 2027-01' : null), minLines: long ? 3 : 1, maxLines: long ? 6 : 1, keyboardType: numeric ? const TextInputType.numberWithOptions(decimal: true) : null, onChanged: (v) => _values[n] = v.trim().isEmpty ? null : v.trim());
    }
  }

  @override
  Widget build(BuildContext context) {
    final fields = _fields;
    final quick = quickRequests.containsKey(widget.resource) && _edit == null;
    return Scaffold(
      appBar: AppBar(title: Text(_edit == null ? 'New' : 'Edit')),
      body: fields == null
          ? Center(child: _problem == null ? const CircularProgressIndicator() : Padding(padding: const EdgeInsets.all(24), child: Text(_problem!)))
          : ListView(padding: const EdgeInsets.all(16), children: [
              for (final x in fields)
                if (x['type'] != 'json' && x['type'] != 'coordinate') Padding(padding: const EdgeInsets.only(bottom: 14), child: _input(x)),
              if (_problem != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: Text(_problem!, style: TextStyle(color: Theme.of(context).colorScheme.error))),
              FilledButton(onPressed: _busy ? null : _save, child: Text(_busy ? 'Sending' : quick ? 'Send for approval' : 'Save')),
            ]),
    );
  }
}
