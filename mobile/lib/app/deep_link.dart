/// Turns the web address in a notification into a mobile route. Unknown links open the notification list.
/// The target screen then loads its data through the API, which decides whether the person may see it.
String routeFor(String? link) {
  if (link == null || !link.startsWith('/')) return '/notifications';
  final uri = Uri.parse(link);
  final s = uri.pathSegments;
  if (s.isEmpty) return '/';
  switch (s.first) {
    case 'approvals':
      return '/approvals';
    case 'attendance':
      return '/attendance';
    case 'payslips':
      return '/payslips';
    case 'kpi':
      if (s.length > 1 && s[1] == 'review') return '/kpi/review';
      final m = uri.queryParameters['month'];
      return m == null ? '/kpi' : '/kpi?month=$m';
    case 'policies':
      return s.length > 1 ? '/records/policies/${s[1]}' : '/records/policies';
    case 'r':
      final ok = s.length >= 2 && RegExp(r'^[a-z_]+$').hasMatch(s[1]);
      if (!ok) return '/notifications';
      return s.length > 2 && int.tryParse(s[2]) != null ? '/records/${s[1]}/${s[2]}' : '/records/${s[1]}';
  }
  return '/notifications';
}
