import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/session.dart';
import '../../shared/data.dart';

/// Everything the person may use, as told by the server.
class RequestsScreen extends ConsumerWidget {
  const RequestsScreen({super.key});

  static const _groups = {
    'Leave and attendance': ['leave', 'attendance', 'shifts', 'field'], 'Pay and expenses': ['expenses', 'loans', 'incentives'], 'Performance': ['appraisal', 'tasks', 'training'],
    'My record': ['documents', 'assets', 'policies', 'exit', 'onboarding'], 'Support and company': ['helpdesk', 'engagement'], 'Hiring': ['recruitment', 'probation', 'movements'],
  };
  static const _hidden = {'attendance_punches', 'attendance_days', 'expense_items', 'leave_ledger_entries', 'task_members', 'task_milestones', 'task_dependencies', 'loan_instalments', 'survey_questions', 'surveys', 'checklist_items', 'appraisal_scores', 'attendance_periods', 'expense_limits', 'probation_reviews', 'exit_interviews', 'settlement_lines', 'incentive_slabs', 'checklist_template_items'};

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final items = (ref.watch(catalogueProvider).valueOrNull ?? const []).cast<Map<String, dynamic>>();
    final user = ref.watch(sessionProvider).valueOrNull;
    Widget row(String title, IconData icon, String route) => ListTile(leading: Icon(icon), title: Text(title), trailing: const Icon(Icons.chevron_right), onTap: () => context.push(route));
    return Scaffold(
      appBar: AppBar(title: const Text('Requests')),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(catalogueProvider.future),
        child: ListView(children: [
          row('Apply for leave', Icons.beach_access_outlined, '/records/leave_requests/new'),
          row('Claim an expense', Icons.receipt_long_outlined, '/expenses/new'),
          row('Outdoor duty or work from home', Icons.pin_drop_outlined, '/records/outdoor_duties/new'),
          row('Customer visit', Icons.handyman_outlined, '/records/field_visits/new'),
          row('My KPI', Icons.track_changes_outlined, '/kpi'),
          row('Payslips', Icons.payments_outlined, '/payslips'),
          row('My approvals', Icons.task_alt_outlined, '/approvals'),
          if (user?.can('kpi.approve') ?? false) row('Review KPI entries', Icons.rule_outlined, '/kpi/review'),
          if (user?.can('attendance.view') ?? false) row('Team', Icons.groups_outlined, '/team'),
          for (final g in _groups.entries)
            if (items.any((i) => g.value.contains(i['module']) && !_hidden.contains(i['key']))) ...[
              Padding(padding: const EdgeInsets.fromLTRB(16, 20, 16, 4), child: Text(g.key, style: Theme.of(context).textTheme.titleSmall)),
              for (final i in items.where((i) => g.value.contains(i['module']) && !_hidden.contains(i['key']))) ListTile(dense: true, title: Text('${i['label']}'), onTap: () => context.push('/records/${i['key']}')),
            ],
        ]),
      ),
    );
  }
}
