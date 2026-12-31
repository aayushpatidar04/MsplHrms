import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/api.dart';
import '../core/local_store.dart';

/// Picks a linked record from a searchable sheet.
class LookupField extends ConsumerStatefulWidget {
  const LookupField({super.key, required this.table, required this.label, required this.onChanged, this.initialLabel, this.error});
  final String table;
  final String label;
  final String? initialLabel;
  final String? error;
  final ValueChanged<int?> onChanged;

  @override
  ConsumerState<LookupField> createState() => _LookupFieldState();
}

class _LookupFieldState extends ConsumerState<LookupField> {
  late String? _label = widget.initialLabel;

  Future<void> _open() async {
    final picked = await showModalBottomSheet<Map<String, dynamic>>(context: context, isScrollControlled: true, useSafeArea: true, builder: (_) => _Sheet(table: widget.table, title: widget.label));
    if (picked == null) return;
    setState(() => _label = '${picked['label']}');
    widget.onChanged(picked['id'] as int);
  }

  @override
  Widget build(BuildContext context) => InkWell(onTap: _open, child: InputDecorator(isEmpty: _label == null, decoration: InputDecoration(labelText: widget.label, errorText: widget.error, suffixIcon: const Icon(Icons.arrow_drop_down)), child: Text(_label ?? '')));
}

class _Sheet extends ConsumerStatefulWidget {
  const _Sheet({required this.table, required this.title});
  final String table;
  final String title;

  @override
  ConsumerState<_Sheet> createState() => _SheetState();
}

class _SheetState extends ConsumerState<_Sheet> {
  List<Map<String, dynamic>> _rows = const [];
  Timer? _wait;
  String? _error;

  @override
  void initState() {
    super.initState();
    _search('');
  }

  @override
  void dispose() {
    _wait?.cancel();
    super.dispose();
  }

  Future<void> _search(String q) async {
    try {
      final rows = ((await ref.read(apiProvider).get('/lookup/${widget.table}', {'q': q}))['data'] as List).cast<Map<String, dynamic>>();
      if (mounted) setState(() => _rows = rows);
      if (q.isEmpty) await ref.read(localStoreProvider).cache('lookup|${widget.table}', rows);
    } on ApiException catch (e) {
      final saved = e.offline ? (await ref.read(localStoreProvider).cached('lookup|${widget.table}'))?.value as List? : null;
      if (!mounted) return;
      if (saved == null) return setState(() => _error = e.message);
      setState(() => _rows = saved.cast<Map<String, dynamic>>().where((r) => '${r['label']}'.toLowerCase().contains(q.toLowerCase())).toList());
    }
  }

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.viewInsetsOf(context).bottom),
        child: SizedBox(
          height: MediaQuery.sizeOf(context).height * 0.7,
          child: Column(children: [
            TextField(autofocus: true, decoration: InputDecoration(labelText: widget.title, prefixIcon: const Icon(Icons.search)), onChanged: (v) {
              _wait?.cancel();
              _wait = Timer(const Duration(milliseconds: 250), () => _search(v));
            }),
            if (_error != null) Padding(padding: const EdgeInsets.all(12), child: Text(_error!)),
            Expanded(child: ListView(children: [for (final r in _rows) ListTile(title: Text('${r['label']}'), onTap: () => Navigator.pop(context, r))])),
          ]),
        ),
      );
}
