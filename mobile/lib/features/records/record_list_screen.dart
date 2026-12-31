import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/format.dart' as f;
import '../../shared/data.dart';
import '../../shared/widgets.dart';

String display(String key, Object? value) {
  if (value == null) return '';
  if (value is Map) return '${value['label'] ?? value['name'] ?? ''}';
  if (value is bool) return value ? 'Yes' : 'No';
  if (value is List) return value.join(', ');
  final s = '$value';
  if (RegExp(r'^\d{4}-\d{2}-\d{2}T').hasMatch(s)) return f.dateTime(s);
  if (RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(s)) return f.date(s);
  if (RegExp(r'(amount|ctc|cost|payable|outstanding|revenue|total_earnings|total_deductions)$').hasMatch(key) && RegExp(r'^-?\d+(\.\d+)?$').hasMatch(s)) return f.money(s);
  if (RegExp(r'^-?\d+\.\d+$').hasMatch(s)) return f.number(s);
  return RegExp(r'^[a-z]+(_[a-z]+)*$').hasMatch(s) ? f.words(s) : s;
}

class RecordListScreen extends ConsumerWidget {
  const RecordListScreen({super.key, required this.resource});
  final String resource;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final meta = (ref.watch(catalogueProvider).valueOrNull ?? const []).cast<Map<String, dynamic>>().where((i) => i['key'] == resource).firstOrNull;
    return Scaffold(
      appBar: AppBar(title: Text('${meta?['label'] ?? f.words(resource)}')),
      floatingActionButton: meta?['can_create'] == true ? FloatingActionButton.extended(onPressed: () => context.push(resource == 'expense_claims' ? '/expenses/new' : '/records/$resource/new'), icon: const Icon(Icons.add), label: const Text('New')) : null,
      body: AsyncBody(
        value: ref.watch(recordsProvider(resource)),
        onRetry: () => ref.refresh(recordsProvider(resource).future),
        builder: (rows) {
          if (rows.isEmpty) return const Empty('Nothing here yet.');
          return ListView.separated(
            padding: const EdgeInsets.only(bottom: 88),
            itemCount: rows.length,
            separatorBuilder: (_, __) => const Divider(height: 1),
            itemBuilder: (context, i) {
              final r = rows[i] as Map<String, dynamic>;
              final values = r.entries.where((e) => !const {'id', '_hidden', 'status', 'stage'}.contains(e.key) && e.value != null).map((e) => display(e.key, e.value)).where((v) => v.isNotEmpty).toList();
              return ListTile(title: Text(values.take(2).join(', ')), subtitle: values.length > 2 ? Text(values.skip(2).take(4).join(', ')) : null, trailing: StatusText((r['status'] ?? r['stage']) as String?), onTap: () => context.push('/records/$resource/${r['id']}'));
            },
          );
        },
      ),
    );
  }
}
