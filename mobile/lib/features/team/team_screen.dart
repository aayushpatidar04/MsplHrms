import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api.dart';
import '../../core/format.dart' as f;
import '../../core/session.dart';
import '../../shared/widgets.dart';

final _attendance = FutureProvider.autoDispose<List<dynamic>>((ref) async => (await ref.read(apiProvider).get('/team/attendance'))['data'] as List);
final _performance = FutureProvider.autoDispose.family<List<dynamic>, String>((ref, month) async => (await ref.read(apiProvider).get('/team/performance', {'month': month}))['data'] as List);

class TeamScreen extends ConsumerStatefulWidget {
  const TeamScreen({super.key});

  @override
  ConsumerState<TeamScreen> createState() => _TeamScreenState();
}

class _TeamScreenState extends ConsumerState<TeamScreen> {
  String _month = f.isoMonth(f.indiaNow());

  @override
  Widget build(BuildContext context) {
    final kpi = ref.watch(sessionProvider).valueOrNull?.can('kpi.view') ?? false;
    return DefaultTabController(
      length: kpi ? 2 : 1,
      child: Scaffold(
        appBar: AppBar(title: const Text('Team'), bottom: TabBar(labelColor: Colors.white, unselectedLabelColor: Colors.white70, tabs: [const Tab(text: 'Attendance'), if (kpi) const Tab(text: 'KPI')])),
        body: TabBarView(children: [
          AsyncBody(
            value: ref.watch(_attendance),
            onRetry: () => ref.refresh(_attendance.future),
            builder: (rows) => ListView(children: [for (final r in rows.cast<Map<String, dynamic>>()) ListTile(title: Text('${r['name']}'), subtitle: Text([r['department'], if (r['first_in'] != null) 'in ${f.time(r['first_in'])}', if ((r['late_minutes'] ?? 0) > 0) '${r['late_minutes']} min late'].join(', ')), trailing: StatusText(r['status'] as String?))]),
          ),
          if (kpi)
            Column(children: [
              MonthBar(month: _month, onChanged: (m) => setState(() => _month = m)),
              Expanded(
                child: AsyncBody(
                  value: ref.watch(_performance(_month)),
                  onRetry: () => ref.refresh(_performance(_month).future),
                  builder: (rows) => rows.isEmpty ? const Empty('No KPI sheets for this month.') : ListView(children: [for (final r in rows.cast<Map<String, dynamic>>()) ListTile(title: Text('${r['name']}'), subtitle: Text('${r['department']}, score ${f.number(r['score'])}'), trailing: Text(f.number(r['rating']), style: Theme.of(context).textTheme.titleLarge))]),
                ),
              ),
            ]),
        ]),
      ),
    );
  }
}
