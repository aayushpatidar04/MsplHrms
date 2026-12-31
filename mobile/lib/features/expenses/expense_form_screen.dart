import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:uuid/uuid.dart';

import '../../core/format.dart' as f;
import '../../core/local_store.dart';
import '../../core/session.dart';
import '../../core/sync.dart';
import '../../shared/lookup_field.dart';
import '../../shared/widgets.dart';

/// A claim is kept on the phone until the server accepts it, so it can be written without a connection.
class ExpenseFormScreen extends ConsumerStatefulWidget {
  const ExpenseFormScreen({super.key});

  @override
  ConsumerState<ExpenseFormScreen> createState() => _ExpenseFormScreenState();
}

class _ExpenseFormScreenState extends ConsumerState<ExpenseFormScreen> {
  String _id = const Uuid().v4();
  final _title = TextEditingController();
  final _project = TextEditingController();
  List<Map<String, dynamic>> _items = [{}];

  @override
  void initState() {
    super.initState();
    _restore();
  }

  @override
  void dispose() {
    _title.dispose();
    _project.dispose();
    super.dispose();
  }

  Future<void> _restore() async {
    final user = ref.read(sessionProvider).valueOrNull;
    if (user == null) return;
    final draft = (await ref.read(localStoreProvider).items(user.id, status: 'draft')).where((i) => i.kind == 'expense').lastOrNull;
    if (draft == null || !mounted) return;
    setState(() {
      _id = draft.id;
      _title.text = '${draft.body['title'] ?? ''}';
      _project.text = '${draft.body['project_code'] ?? ''}';
      _items = (draft.body['items'] as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
    });
  }

  Future<void> _store(String status) async {
    final user = ref.read(sessionProvider).valueOrNull!;
    final clean = _items.map((i) => {...i}..removeWhere((k, v) => k.startsWith('_') && status != 'draft')).toList();
    final item = QueuedItem(id: _id, userId: user.id, kind: 'expense', path: '/expenses', createdAt: DateTime.now(), status: status, body: {'client_uuid': _id, 'title': _title.text.trim(), if (_project.text.trim().isNotEmpty) 'project_code': _project.text.trim(), 'items': clean, 'submit': 1});
    if (status == 'draft') {
      await ref.read(localStoreProvider).put(item);
    } else {
      await ref.read(syncProvider.notifier).add(item);
    }
  }

  Future<void> _receipt(int i, ImageSource source) async {
    final x = await ImagePicker().pickImage(source: source, maxWidth: 1800, imageQuality: 80);
    if (x == null) return;
    // The picker's file is temporary; keep our own copy until the claim is sent.
    final dir = Directory(p.join((await getApplicationSupportDirectory()).path, 'receipts'));
    await dir.create(recursive: true);
    final kept = await File(x.path).copy(p.join(dir.path, '${const Uuid().v4()}${p.extension(x.path)}'));
    setState(() => _items[i]['receipt_path'] = kept.path);
  }

  String? get _missing {
    if (_title.text.trim().isEmpty) return 'Give the claim a title.';
    for (final i in _items) {
      if (i['expense_category_id'] == null || i['expense_date'] == null || '${i['description'] ?? ''}'.isEmpty) return 'Each expense needs a category, date and description.';
      if ('${i['amount'] ?? ''}'.isEmpty && '${i['kilometres'] ?? ''}'.isEmpty) return 'Enter an amount, or kilometres for travel by your own vehicle.';
    }
    return null;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Claim an expense')),
        body: ListView(padding: const EdgeInsets.all(16), children: [
          TextField(controller: _title, decoration: const InputDecoration(labelText: 'Title, for example Pune site visit')),
          const SizedBox(height: 12),
          TextField(controller: _project, decoration: const InputDecoration(labelText: 'Project code (optional)')),
          const SizedBox(height: 12),
          for (var i = 0; i < _items.length; i++)
            Section(
              key: ValueKey('$_id-$i-${_items.length}'),
              title: 'Expense ${i + 1}',
              action: _items.length > 1 ? IconButton(tooltip: 'Remove', onPressed: () => setState(() => _items.removeAt(i)), icon: const Icon(Icons.close)) : null,
              children: [
                LookupField(table: 'expense_categories', label: 'Category', initialLabel: _items[i]['expense_category_id'] == null ? null : 'Category chosen', onChanged: (v) => _items[i]['expense_category_id'] = v),
                const SizedBox(height: 10),
                InkWell(
                  onTap: () async {
                    final now = f.indiaNow();
                    final d = await showDatePicker(context: context, initialDate: now, firstDate: now.subtract(const Duration(days: 90)), lastDate: now);
                    if (d != null) setState(() => _items[i]['expense_date'] = f.isoDate(d));
                  },
                  child: InputDecorator(decoration: const InputDecoration(labelText: 'Date'), child: Text(f.date(_items[i]['expense_date']))),
                ),
                const SizedBox(height: 10),
                TextFormField(initialValue: _items[i]['description'] as String?, decoration: const InputDecoration(labelText: 'Description'), onChanged: (v) => _items[i]['description'] = v),
                const SizedBox(height: 10),
                Row(children: [
                  Expanded(child: TextFormField(initialValue: _items[i]['amount'] as String?, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Amount ₹'), onChanged: (v) => _items[i]['amount'] = v)),
                  const SizedBox(width: 10),
                  Expanded(child: TextFormField(initialValue: _items[i]['kilometres'] as String?, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'or kilometres'), onChanged: (v) => _items[i]['kilometres'] = v)),
                ]),
                const SizedBox(height: 6),
                Wrap(spacing: 8, crossAxisAlignment: WrapCrossAlignment.center, children: [TextButton.icon(onPressed: () => _receipt(i, ImageSource.camera), icon: const Icon(Icons.photo_camera_outlined), label: const Text('Photograph receipt')), TextButton(onPressed: () => _receipt(i, ImageSource.gallery), child: const Text('Choose photo')), if (_items[i]['receipt_path'] != null) const Text('Receipt attached')]),
              ],
            ),
          OutlinedButton.icon(onPressed: () => setState(() => _items.add({})), icon: const Icon(Icons.add), label: const Text('Add another expense')),
          const SizedBox(height: 16),
          FilledButton(
            onPressed: () async {
              final missing = _missing;
              if (missing != null) return say(context, missing);
              await _store('pending');
              if (context.mounted) {
                say(context, 'Claim saved. It is sent as soon as there is a connection.');
                context.pop();
              }
            },
            child: const Text('Send for approval'),
          ),
          TextButton(
            onPressed: () async {
              await _store('draft');
              if (context.mounted) {
                say(context, 'Draft kept on this phone.');
                context.pop();
              }
            },
            child: const Text('Keep as draft'),
          ),
        ]),
      );
}
