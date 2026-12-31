import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/deep_link.dart';
import '../../core/api.dart';
import '../../core/format.dart' as f;
import '../../shared/data.dart';
import '../../shared/widgets.dart';

/// Decisions are only possible online: nothing here is ever queued.
class ApprovalsScreen extends ConsumerWidget {
  const ApprovalsScreen({super.key});

  Future<void> _decide(BuildContext context, WidgetRef ref, Map<String, dynamic> t, String action) async {
    String? comments;
    if (action != 'approve') {
      comments = await askText(context, title: action == 'return' ? 'What should be corrected?' : 'Why is it rejected?', action: action == 'return' ? 'Return' : 'Reject');
      if (comments == null) return;
    }
    try {
      await ref.read(apiProvider).post('/approvals/${t['id']}/$action', {if (comments != null) 'comments': comments});
      if (context.mounted) say(context, const {'approve': 'Approved.', 'return': 'Returned for correction.', 'reject': 'Rejected.'}[action]!);
    } on ApiException catch (e) {
      if (context.mounted) say(context, e.message);
    }
    ref.invalidate(approvalsProvider);
    ref.invalidate(dashboardProvider);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
        appBar: AppBar(title: const Text('My approvals')),
        body: AsyncBody(
          value: ref.watch(approvalsProvider),
          onRetry: () => ref.refresh(approvalsProvider.future),
          builder: (rows) {
            if (rows.isEmpty) return const Empty('Nothing is waiting for you.');
            return ListView(padding: const EdgeInsets.all(16), children: [
              for (final t in rows.cast<Map<String, dynamic>>())
                Section(title: '${t['type_label']}', children: [
                  InkWell(onTap: () => context.push(routeFor('${t['link']}')), child: Text('${t['title']}', style: Theme.of(context).textTheme.titleMedium)),
                  const SizedBox(height: 4),
                  Text('Raised by ${t['raised_by']}${t['amount'] == null ? '' : ', ${f.money(t['amount'])}'}'),
                  Text('${t['overdue'] == true ? 'Overdue since' : 'Due'} ${f.dateTime(t['due_at'])}', style: TextStyle(color: t['overdue'] == true ? Theme.of(context).colorScheme.error : null)),
                  const SizedBox(height: 10),
                  Wrap(spacing: 8, children: [FilledButton(onPressed: () => _decide(context, ref, t, 'approve'), child: Text(t['processing'] == true ? 'Complete' : 'Approve')), OutlinedButton(onPressed: () => _decide(context, ref, t, 'return'), child: const Text('Return')), OutlinedButton(onPressed: () => _decide(context, ref, t, 'reject'), child: const Text('Reject'))]),
                ]),
            ]);
          },
        ),
      );
}
