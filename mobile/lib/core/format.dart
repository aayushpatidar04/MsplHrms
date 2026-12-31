import 'package:intl/intl.dart';

/// All times are shown in India time whatever the phone is set to.
DateTime toIndia(String iso) {
  final hasZone = iso.endsWith('Z') || RegExp(r'[+-]\d\d:?\d\d$').hasMatch(iso);
  final utc = DateTime.parse(hasZone ? iso : '${iso.replaceFirst(' ', 'T')}Z').toUtc();
  return utc.add(const Duration(hours: 5, minutes: 30));
}

String date(Object? value) {
  final s = value?.toString() ?? '';
  final m = RegExp(r'^(\d{4})-(\d{2})-(\d{2})$').firstMatch(s);
  if (m != null) return '${m[3]}/${m[2]}/${m[1]}';
  return s.length < 10 ? s : DateFormat('dd/MM/yyyy').format(toIndia(s));
}

String time(Object? value) {
  final s = value?.toString() ?? '';
  if (s.isEmpty) return '';
  if (RegExp(r'^\d{2}:\d{2}').hasMatch(s)) return s.substring(0, 5);
  return DateFormat('HH:mm').format(toIndia(s));
}

String dateTime(Object? value) => (value?.toString() ?? '').isEmpty ? '' : '${date(value)} ${time(value)}';

/// Indian digit grouping on the exact string from the server; never through a double.
String money(Object? value) {
  final s = value?.toString() ?? '';
  if (s.isEmpty) return '';
  final negative = s.startsWith('-');
  final parts = s.replaceFirst('-', '').split('.');
  final whole = parts[0];
  final last = whole.length > 3 ? whole.substring(whole.length - 3) : whole;
  var rest = whole.length > 3 ? whole.substring(0, whole.length - 3) : '';
  rest = rest.replaceAllMapped(RegExp(r'\B(?=(\d{2})+(?!\d))'), (_) => ',');
  final paise = (parts.length > 1 ? parts[1] : '').padRight(2, '0').substring(0, 2);
  return '${negative ? '-' : ''}₹${rest.isEmpty ? '' : '$rest,'}$last.$paise';
}

String number(Object? value) {
  final n = num.tryParse(value?.toString() ?? '');
  if (n == null) return value?.toString() ?? '';
  return n == n.roundToDouble() ? n.toInt().toString() : n.toString();
}

String words(Object? value) {
  final s = (value?.toString() ?? '').replaceAll('_', ' ');
  return s.isEmpty ? s : s[0].toUpperCase() + s.substring(1);
}

DateTime indiaNow() => DateTime.now().toUtc().add(const Duration(hours: 5, minutes: 30));
String isoDate(DateTime d) => DateFormat('yyyy-MM-dd').format(d);
String isoMonth(DateTime d) => DateFormat('yyyy-MM').format(d);
String monthName(String month) => DateFormat('MMM yyyy').format(DateTime.parse('$month-01'));
