import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/format.dart' as f;
import '../../shared/data.dart';
import '../../shared/widgets.dart';
import 'punch.dart';

class AttendanceScreen extends ConsumerStatefulWidget {
  const AttendanceScreen({super.key});

  @override
  ConsumerState<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends ConsumerState<AttendanceScreen> {
  String _month = f.isoMonth(f.indiaNow());

  @override
  Widget build(BuildContext context) {
    final me = ref.watch(dashboardProvider).valueOrNull?['me'] as Map<String, dynamic>?;
    return Scaffold(
      appBar: AppBar(title: const Text('Attendance'), actions: [TextButton(onPressed: () => context.push('/records/attendance_regularizations/new'), child: const Text('Correct a day', style: TextStyle(color: Colors.white)))]),
      body: AsyncBody(
        value: ref.watch(attendanceProvider(_month)),
        onRetry: () => ref.refresh(attendanceProvider(_month).future),
        builder: (data) {
          final days = (data['days'] as List).cast<Map<String, dynamic>>();
          return ListView(padding: const EdgeInsets.all(16), children: [
            if (me != null) PunchCard(me: me),
            MonthBar(month: _month, onChanged: (m) => setState(() => _month = m)),
            for (final d in days)
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: Row(children: [Expanded(child: Text(f.date(d['work_date']))), StatusText(d['status'] as String?)]),
                subtitle: d['first_in'] == null ? null : Text('${f.time(d['first_in'])} to ${d['last_out'] == null ? '...' : f.time(d['last_out'])}${(d['late_minutes'] ?? 0) > 0 ? ', ${d['late_minutes']} min late' : ''}'),
                onTap: d['is_locked'] == true || !['absent', 'missing_punch', 'half_day'].contains(d['status']) ? null : () => context.push('/records/attendance_regularizations/new?work_date=${d['work_date']}'),
              ),
            if (days.isEmpty) const Padding(padding: EdgeInsets.all(24), child: Text('No attendance for this month.', textAlign: TextAlign.center)),
          ]);
        },
      ),
    );
  }
}
