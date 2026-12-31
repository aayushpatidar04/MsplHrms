import 'package:flutter/material.dart';

const navy = Color(0xFF0D2A3D);
const amber = Color(0xFFF5B335);

ThemeData theme(Brightness b) {
  final scheme = ColorScheme.fromSeed(seedColor: const Color(0xFF0B5A8A), brightness: b);
  return ThemeData(
    colorScheme: scheme,
    useMaterial3: true,
    appBarTheme: const AppBarTheme(backgroundColor: navy, foregroundColor: Colors.white),
    cardTheme: CardThemeData(elevation: 0, margin: const EdgeInsets.only(bottom: 12), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8), side: BorderSide(color: scheme.outlineVariant))),
    inputDecorationTheme: const InputDecorationTheme(border: OutlineInputBorder()),
  );
}

Color toneFor(BuildContext context, String status) {
  final dark = Theme.of(context).brightness == Brightness.dark;
  if (const {'present', 'approved', 'active', 'confirmed', 'completed', 'verified', 'paid', 'published', 'inside', 'resolved', 'closed', 'outdoor_duty', 'wfh'}.contains(status)) return dark ? const Color(0xFF53C556) : const Color(0xFF006C10);
  if (const {'absent', 'rejected', 'declined', 'overdue', 'missing_punch', 'outside', 'critical', 'escalated', 'conflict'}.contains(status)) return Theme.of(context).colorScheme.error;
  if (const {'pending', 'pending_approval', 'processing', 'half_day', 'returned', 'in_progress', 'high', 'late'}.contains(status)) return dark ? amber : const Color(0xFF8A5A00);
  return Theme.of(context).colorScheme.onSurfaceVariant;
}
