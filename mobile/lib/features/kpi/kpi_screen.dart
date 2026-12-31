import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../core/api.dart';
import '../../core/format.dart' as f;
import '../../shared/data.dart';
import '../../shared/widgets.dart';

class KpiScreen extends ConsumerStatefulWidget {
  const KpiScreen({super.key, this.month});
  final String? month;

  @override
  ConsumerState<KpiScreen> createState() => _KpiScreenState();
}

class _KpiScreenState extends ConsumerState<KpiScreen> {
  late String _month = widget.month ?? f.isoMonth(f.indiaNow());

  Future<void> _enter(Map<String, dynamic> sheet) async {
    final saved = await Navigator.of(context).push<bool>(MaterialPageRoute(builder: (_) => _EntryForm(sheet: sheet, month: _month)));
    if (saved == true) {
      ref.invalidate(kpiProvider(_month));
      ref.invalidate(dashboardProvider);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('My KPI')),
        body: Column(children: [
          MonthBar(month: _month, onChanged: (m) => setState(() => _month = m)),
          Expanded(
            child: AsyncBody(
              value: ref.watch(kpiProvider(_month)),
              onRetry: () => ref.refresh(kpiProvider(_month).future),
              builder: (d) {
                final sheets = (d['sheets'] as List).cast<Map<String, dynamic>>();
                if (sheets.isEmpty) return const Empty('No KPI is assigned to you for this month.');
                return ListView(padding: const EdgeInsets.all(16), children: [
                  for (final s in sheets)
                    Section(title: '${s['template']}', action: StatusText(s['status'] as String?), children: [
                      Text('${f.number(s['rating'])} of 5', style: Theme.of(context).textTheme.headlineSmall),
                      Text('Score ${f.number(s['total_score'])} of 100'),
                      const Divider(height: 24),
                      for (final l in (s['lines'] as List).cast<Map<String, dynamic>>()) _line(context, l),
                      if (s['status'] == 'active' || s['status'] == 'submitted') FilledButton(onPressed: () => _enter(s), child: const Text('Enter achievement')),
                    ]),
                  if ((d['history'] as List).isNotEmpty) Section(title: 'Rating by month', children: [for (final h in (d['history'] as List).cast<Map<String, dynamic>>()) Fact(f.monthName('${h['month']}'), f.number(h['rating']))]),
                ]);
              },
            ),
          ),
        ]),
      );

  Widget _line(BuildContext context, Map<String, dynamic> l) {
    // An empty map arrives from PHP as a list.
    final entries = l['entries'] is Map ? (l['entries'] as Map).entries.toList() : const <MapEntry<dynamic, dynamic>>[];
    final declined = entries.where((e) => (e.value as Map)['status'] == 'declined');
    final pending = entries.where((e) => (e.value as Map)['status'] == 'pending').length;
    final percent = (double.tryParse('${l['achievement_percent']}') ?? 0) / 100;
    return Padding(
      padding: const EdgeInsets.only(bottom: 16),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text('${l['parameter']}', style: const TextStyle(fontWeight: FontWeight.w600)),
        Text('${l['achieved_text'] ?? f.number(l['achieved_value'])} of ${l['target'] ?? 'no target'}. Score ${f.number(l['score'])} of ${f.number(l['weightage'])}${pending > 0 ? '. $pending waiting' : ''}'),
        const SizedBox(height: 6),
        LinearProgressIndicator(value: percent.clamp(0, 1).toDouble(), minHeight: 8, borderRadius: BorderRadius.circular(4)),
        for (final e in declined) Text('${e.key} ${f.monthName(_month)} declined: ${(e.value as Map)['note'] ?? 'no reason recorded'}', style: TextStyle(color: Theme.of(context).colorScheme.error)),
      ]),
    );
  }
}

class _EntryForm extends ConsumerStatefulWidget {
  const _EntryForm({required this.sheet, required this.month});
  final Map<String, dynamic> sheet;
  final String month;

  @override
  ConsumerState<_EntryForm> createState() => _EntryFormState();
}

class _EntryFormState extends ConsumerState<_EntryForm> {
  late DateTime _date;
  final Map<int, TextEditingController> _values = {};
  final Map<int, List<XFile>> _proof = {};
  bool _busy = false;
  String? _error;

  List<Map<String, dynamic>> get _lines => (widget.sheet['lines'] as List).cast<Map<String, dynamic>>();

  @override
  void initState() {
    super.initState();
    final now = f.indiaNow();
    _date = f.isoMonth(now) == widget.month ? now : DateTime.parse('${widget.month}-01');
    for (final l in _lines) {
      _values[l['id'] as int] = TextEditingController();
    }
    _fill();
  }

  @override
  void dispose() {
    for (final c in _values.values) {
      c.dispose();
    }
    super.dispose();
  }

  void _fill() {
    for (final l in _lines) {
      final e = l['entries'] is Map ? (l['entries'] as Map)['${_date.day}'] as Map? : null;
      _values[l['id'] as int]!.text = '${e?['value'] ?? ''}';
    }
  }

  Future<void> _pick() async {
    final first = DateTime.parse('${widget.month}-01');
    final end = DateTime(first.year, first.month + 1, 0);
    final today = f.indiaNow();
    final d = await showDatePicker(context: context, initialDate: _date, firstDate: first, lastDate: end.isAfter(today) ? today : end);
    if (d != null) {
      setState(() {
        _date = d;
        _fill();
      });
    }
  }

  Future<void> _save() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final form = FormData.fromMap({'date': f.isoDate(_date)});
      for (final l in _lines) {
        final id = l['id'] as int;
        if (_values[id]!.text.trim().isEmpty) continue;
        form.fields.add(MapEntry('entries[$id][value]', _values[id]!.text.trim()));
        for (final x in _proof[id] ?? const <XFile>[]) {
          form.files.add(MapEntry('entries[$id][files][]', await MultipartFile.fromFile(x.path)));
        }
      }
      if (form.fields.length == 1) throw ApiException('Enter at least one value.', status: 422);
      await ref.read(apiProvider).post('/kpi/entries', form);
      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Enter achievement')),
        body: ListView(padding: const EdgeInsets.all(16), children: [
          ListTile(contentPadding: EdgeInsets.zero, title: const Text('Date'), subtitle: Text(f.date(f.isoDate(_date))), trailing: const Icon(Icons.calendar_today), onTap: _pick),
          for (final l in _lines)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 10),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                TextField(controller: _values[l['id']], decoration: InputDecoration(labelText: '${l['parameter']}', helperText: 'Target ${l['target'] ?? 'not set'}')),
                Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton.icon(
                    onPressed: () async {
                      final files = await ImagePicker().pickMultiImage(maxWidth: 1800, imageQuality: 80, limit: 5);
                      setState(() => _proof[l['id'] as int] = files);
                    },
                    icon: const Icon(Icons.attach_file),
                    label: Text((_proof[l['id']]?.length ?? 0) == 0 ? 'Add proof' : '${_proof[l['id']]!.length} attached'),
                  ),
                ),
              ]),
            ),
          if (_error != null) Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          const SizedBox(height: 8),
          FilledButton(onPressed: _busy ? null : _save, child: Text(_busy ? 'Saving' : 'Save for approval')),
        ]),
      );
}
