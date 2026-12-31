import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api.dart';
import '../../core/format.dart' as f;
import '../../shared/data.dart';
import '../../shared/widgets.dart';

class KpiReviewScreen extends ConsumerWidget {
  const KpiReviewScreen({super.key});

  Future<void> _decide(BuildContext context, WidgetRef ref, int id, bool approve) async {
    String? note;
    if (!approve) {
      note = await askText(context, title: 'Why is it declined?', action: 'Decline');
      if (note == null) return;
    }
    try {
      await ref.read(apiProvider).post('/kpi/review', {'ids': [id], 'approve': approve, if (note != null) 'note': note});
    } on ApiException catch (e) {
      if (context.mounted) say(context, e.message);
    }
    ref.invalidate(kpiReviewProvider);
    ref.invalidate(dashboardProvider);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
        appBar: AppBar(title: const Text('Review KPI entries')),
        body: AsyncBody(
          value: ref.watch(kpiReviewProvider),
          onRetry: () => ref.refresh(kpiReviewProvider.future),
          builder: (rows) {
            if (rows.isEmpty) return const Empty('Every entry has been reviewed.');
            return ListView(padding: const EdgeInsets.all(16), children: [
              for (final e in rows.cast<Map<String, dynamic>>())
                Section(title: '${e['employee']}, ${f.date(e['date'])}', children: [
                  Text('${e['parameter']}'),
                  Text('${e['value']}', style: Theme.of(context).textTheme.titleLarge),
                  Text('Target ${e['target'] ?? 'not set'}. Proof: ${(e['proof'] as List).isEmpty ? 'none' : '${(e['proof'] as List).length} file(s), open on the web'}'),
                  const SizedBox(height: 8),
                  Wrap(spacing: 8, children: [FilledButton(onPressed: () => _decide(context, ref, e['id'] as int, true), child: const Text('Approve')), OutlinedButton(onPressed: () => _decide(context, ref, e['id'] as int, false), child: const Text('Decline'))]),
                ]),
            ]);
          },
        ),
      );
}
