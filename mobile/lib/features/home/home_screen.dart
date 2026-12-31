import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/deep_link.dart';
import '../../core/format.dart' as f;
import '../../core/session.dart';
import '../../shared/data.dart';
import '../../shared/widgets.dart';
import '../attendance/punch.dart';

class HomeScreen extends ConsumerWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(sessionProvider).valueOrNull;
    return Scaffold(
      appBar: AppBar(title: Text('Hello, ${user?.name.split(' ').first ?? ''}')),
      body: AsyncBody(
        value: ref.watch(dashboardProvider),
        onRetry: () => ref.refresh(dashboardProvider.future),
        builder: (d) {
          if (d == null) return const Empty('Please sign in again.');
          final me = d['me'] as Map<String, dynamic>;
          final cards = ((d['cards'] as List?) ?? const []).cast<Map<String, dynamic>>();
          final kpi = me['kpi'] as Map<String, dynamic>?;
          List<Map<String, dynamic>> rows(Object? v) => ((v as List?) ?? const []).cast<Map<String, dynamic>>();
          return ListView(padding: const EdgeInsets.all(16), children: [
            if (cards.isNotEmpty)
              Section(
                title: const {'management': 'Company today', 'hr': 'Company today', 'finance': 'Company today', 'department': 'Department today'}[d['level']] ?? 'Team today',
                action: TextButton(onPressed: () => context.push('/team'), child: const Text('See people')),
                children: [
                  GridView.count(crossAxisCount: 3, shrinkWrap: true, physics: const NeverScrollableScrollPhysics(), childAspectRatio: 1.5, children: [for (final c in cards) Column(mainAxisAlignment: MainAxisAlignment.center, children: [Text('${c['value']}', style: Theme.of(context).textTheme.headlineSmall), Text('${c['label']}', textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodySmall)])]),
                ],
              ),
            if ((me['approvals'] as int? ?? 0) > 0 || rows(d['todo']).isNotEmpty)
              Section(title: 'Waiting for you', children: [
                if ((me['approvals'] as int? ?? 0) > 0) ListTile(contentPadding: EdgeInsets.zero, title: const Text('Approvals'), trailing: Text('${me['approvals']}'), onTap: () => context.push('/approvals')),
                for (final t in rows(d['todo'])) ListTile(contentPadding: EdgeInsets.zero, title: Text('${t['label']}'), trailing: Text('${t['count']}'), onTap: () => context.push(routeFor('${t['link']}'))),
              ]),
            if (me['employee'] != null) PunchCard(me: me),
            if (me['employee'] != null)
              Section(title: 'My KPI', action: TextButton(onPressed: () => context.push('/kpi'), child: const Text('Open')), children: [
                if (kpi == null)
                  const Text('No KPI has been assigned to you yet.')
                else ...[
                  Text('${f.number(kpi['rating'])} of 5', style: Theme.of(context).textTheme.headlineSmall),
                  Text('${f.monthName('${kpi['month']}')}, score ${f.number(kpi['total_score'])} of 100'),
                  if ((kpi['declined'] as int? ?? 0) > 0) Text('${kpi['declined']} declined entries to correct', style: TextStyle(color: Theme.of(context).colorScheme.error)),
                ],
              ]),
            if (me['employee'] != null)
              Section(title: 'Leave balance', action: TextButton(onPressed: () => context.push('/records/leave_requests/new'), child: const Text('Apply')), children: [for (final l in rows(me['leave'])) Fact('${l['name']}', f.number(l['balance']))]),
            if (rows(me['tasks']).isNotEmpty) Section(title: 'My tasks', children: [for (final t in rows(me['tasks'])) ListTile(contentPadding: EdgeInsets.zero, title: Text('${t['title']}'), subtitle: Text('Due ${f.date(t['due_date'])}'), onTap: () => context.push('/records/tasks/${t['id']}'))]),
            if (rows(me['announcements']).isNotEmpty) Section(title: 'Announcements', children: [for (final a in rows(me['announcements'])) ListTile(contentPadding: EdgeInsets.zero, title: Text('${a['title']}'), onTap: () => context.push('/records/announcements/${a['id']}'))]),
          ]);
        },
      ),
    );
  }
}
