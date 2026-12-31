import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/format.dart' as f;
import '../../core/sync.dart';
import '../../shared/widgets.dart';

class SyncScreen extends ConsumerWidget {
  const SyncScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(syncProvider);
    final sync = ref.read(syncProvider.notifier);
    return Scaffold(
      appBar: AppBar(title: const Text('Waiting to be sent'), actions: [IconButton(tooltip: 'Send now', onPressed: state.running ? null : sync.run, icon: const Icon(Icons.sync))]),
      body: state.items.isEmpty
          ? const Empty('Everything has been sent.')
          : ListView(padding: const EdgeInsets.all(16), children: [
              for (final i in state.items)
                Section(title: i.kind == 'expense' ? 'Expense: ${i.body['title']}' : i.kind == 'visit' ? 'Visit: ${i.body['purpose']}' : 'Attendance: ${f.words(i.path.split('/').last.replaceAll('-', ' '))}', action: StatusText(i.status), children: [
                  Text('Made on ${f.dateTime(i.createdAt.toUtc().toIso8601String())}'),
                  if (i.error != null) Text(i.error!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
                  if (i.status == 'conflict') Wrap(spacing: 8, children: [OutlinedButton(onPressed: () => sync.retry(i.id), child: const Text('Try again')), TextButton(onPressed: () => sync.discard(i.id), child: const Text('Discard'))]),
                ]),
            ]),
    );
  }
}
