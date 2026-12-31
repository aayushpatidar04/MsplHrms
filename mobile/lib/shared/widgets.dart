import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../app/theme.dart';
import '../core/api.dart';
import '../core/format.dart' as f;

class StatusText extends StatelessWidget {
  const StatusText(this.status, {super.key});
  final String? status;

  @override
  Widget build(BuildContext context) => status == null || status!.isEmpty ? const SizedBox.shrink() : Text(status == 'not_in' ? 'Not in yet' : f.words(status), style: TextStyle(color: toneFor(context, status!), fontWeight: FontWeight.w600));
}

/// Loading, error with retry, and content, in one place.
class AsyncBody<T> extends StatelessWidget {
  const AsyncBody({super.key, required this.value, required this.onRetry, required this.builder});
  final AsyncValue<T> value;
  final Future<void> Function() onRetry;
  final Widget Function(T data) builder;

  @override
  Widget build(BuildContext context) => value.when(
        skipLoadingOnRefresh: true,
        data: (d) => RefreshIndicator(onRefresh: onRetry, child: builder(d)),
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => Center(child: Padding(padding: const EdgeInsets.all(24), child: Column(mainAxisSize: MainAxisSize.min, children: [Text(e is ApiException ? e.message : 'This could not be loaded.', textAlign: TextAlign.center), const SizedBox(height: 12), OutlinedButton(onPressed: onRetry, child: const Text('Try again'))]))),
      );
}

class Section extends StatelessWidget {
  const Section({super.key, required this.title, required this.children, this.action});
  final String title;
  final List<Widget> children;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Card(child: Padding(padding: const EdgeInsets.all(16), child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [Row(children: [Expanded(child: Text(title, style: Theme.of(context).textTheme.titleSmall)), if (action != null) action!]), const SizedBox(height: 8), ...children])));
}

class Fact extends StatelessWidget {
  const Fact(this.label, this.value, {super.key});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(padding: const EdgeInsets.symmetric(vertical: 5), child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [Expanded(child: Text(label, style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant))), const SizedBox(width: 12), Flexible(child: Text(value, textAlign: TextAlign.end, style: const TextStyle(fontWeight: FontWeight.w600)))]));
}

class Empty extends StatelessWidget {
  const Empty(this.text, {super.key});
  final String text;

  @override
  Widget build(BuildContext context) => ListView(children: [Padding(padding: const EdgeInsets.all(32), child: Text(text, textAlign: TextAlign.center))]);
}

void say(BuildContext context, String text) => ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));

/// Asks for a reason. Returns null when cancelled.
Future<String?> askText(BuildContext context, {required String title, required String action, bool required = true}) {
  final text = TextEditingController();
  return showDialog<String>(
    context: context,
    builder: (context) => StatefulBuilder(
      builder: (context, setState) => AlertDialog(
        title: Text(title),
        content: TextField(controller: text, autofocus: true, minLines: 2, maxLines: 5, onChanged: (_) => setState(() {})),
        actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')), FilledButton(onPressed: required && text.text.trim().isEmpty ? null : () => Navigator.pop(context, text.text.trim()), child: Text(action))],
      ),
    ),
  );
}

class MonthBar extends StatelessWidget {
  const MonthBar({super.key, required this.month, required this.onChanged});
  final String month;
  final ValueChanged<String> onChanged;

  void _go(int by) {
    final d = DateTime.parse('$month-01');
    onChanged(f.isoMonth(DateTime(d.year, d.month + by)));
  }

  @override
  Widget build(BuildContext context) => Row(mainAxisAlignment: MainAxisAlignment.center, children: [IconButton(tooltip: 'Previous month', onPressed: () => _go(-1), icon: const Icon(Icons.chevron_left)), Text(f.monthName(month), style: Theme.of(context).textTheme.titleMedium), IconButton(tooltip: 'Next month', onPressed: () => _go(1), icon: const Icon(Icons.chevron_right))]);
}
