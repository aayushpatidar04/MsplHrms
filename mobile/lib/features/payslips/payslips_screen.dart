import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../core/api.dart';
import '../../core/format.dart' as f;
import '../../shared/data.dart';
import '../../shared/widgets.dart';

/// Pay details are never cached on the phone.
class PayslipsScreen extends ConsumerWidget {
  const PayslipsScreen({super.key});

  Future<void> _show(BuildContext context, WidgetRef ref, Map<String, dynamic> s) async {
    try {
      final d = (await ref.read(apiProvider).get('/payroll/payslips/${s['id']}'))['data'] as Map<String, dynamic>;
      if (!context.mounted) return;
      final lines = (d['lines'] as List).cast<Map<String, dynamic>>();
      Widget group(String title, String type) => Section(title: title, children: [for (final l in lines.where((l) => l['type'] == type)) Fact('${l['name']}', f.money(l['amount']))]);
      await showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        useSafeArea: true,
        builder: (context) => DraggableScrollableSheet(
          expand: false,
          initialChildSize: 0.85,
          builder: (_, scroll) => ListView(controller: scroll, padding: const EdgeInsets.all(16), children: [
            Text(f.monthName('${d['month']}'), style: Theme.of(context).textTheme.titleLarge),
            Text('Net pay ${f.money(d['net_pay'])}', style: Theme.of(context).textTheme.headlineSmall),
            Text('${f.number(d['payable_days'])} payable days of ${f.number(d['days_in_month'])}'),
            const SizedBox(height: 12),
            group('Earnings', 'earning'),
            group('Deductions', 'deduction'),
            group('Employer contributions', 'employer'),
            FilledButton(onPressed: () => _pdf(context, ref, s), child: const Text('Open PDF')),
          ]),
        ),
      );
    } on ApiException catch (e) {
      if (context.mounted) say(context, e.message);
    }
  }

  Future<void> _pdf(BuildContext context, WidgetRef ref, Map<String, dynamic> s) async {
    try {
      final path = '${(await getTemporaryDirectory()).path}/payslip-${s['month']}.pdf';
      await ref.read(apiProvider).download('/payroll/payslips/${s['id']}?format=pdf', path);
      await OpenFilex.open(path);
    } on ApiException catch (e) {
      if (context.mounted) say(context, e.message);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
        appBar: AppBar(title: const Text('Payslips')),
        body: AsyncBody(
          value: ref.watch(payslipsProvider),
          onRetry: () => ref.refresh(payslipsProvider.future),
          builder: (rows) => rows.isEmpty
              ? const Empty('Payslips appear here when Finance publishes them.')
              : ListView(children: [for (final s in rows.cast<Map<String, dynamic>>()) ListTile(title: Text(f.monthName('${s['month']}')), subtitle: Text('${f.number(s['payable_days'])} payable days'), trailing: Text(f.money(s['net_pay']), style: Theme.of(context).textTheme.titleMedium), onTap: () => _show(context, ref, s))]),
        ),
      );
}
