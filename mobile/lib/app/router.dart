import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/session.dart';
import '../features/approvals/approvals_screen.dart';
import '../features/attendance/attendance_screen.dart';
import '../features/auth/login_screen.dart';
import '../features/expenses/expense_form_screen.dart';
import '../features/home/home_screen.dart';
import '../features/kpi/kpi_review_screen.dart';
import '../features/kpi/kpi_screen.dart';
import '../features/notifications/notifications_screen.dart';
import '../features/payslips/payslips_screen.dart';
import '../features/profile/profile_screen.dart';
import '../features/profile/sync_screen.dart';
import '../features/records/record_form_screen.dart';
import '../features/records/record_list_screen.dart';
import '../features/records/record_screen.dart';
import '../features/requests/requests_screen.dart';
import '../features/team/team_screen.dart';
import 'shell.dart';

final routerProvider = Provider<GoRouter>((ref) {
  final changed = ValueNotifier(0);
  ref.listen(sessionProvider, (_, __) => changed.value++);
  ref.onDispose(changed.dispose);
  return GoRouter(
    refreshListenable: changed,
    redirect: (context, state) {
      final session = ref.read(sessionProvider);
      if (session.isLoading && !session.hasValue) return state.matchedLocation == '/starting' ? null : '/starting?to=${Uri.encodeComponent(state.uri.toString())}';
      final signedIn = session.valueOrNull != null;
      final at = state.matchedLocation;
      final to = state.uri.queryParameters['to'];
      if (!signedIn) return at == '/login' ? null : '/login${at == '/starting' || at == '/' ? (to == null || to == '/' ? '' : '?to=${Uri.encodeComponent(to)}') : '?to=${Uri.encodeComponent(state.uri.toString())}'}';
      // After signing in, continue to where the notification pointed.
      if (at == '/login' || at == '/starting') return to != null && to.startsWith('/') ? to : '/';
      return null;
    },
    routes: [
      GoRoute(path: '/starting', builder: (_, __) => const Scaffold(body: Center(child: CircularProgressIndicator()))),
      GoRoute(path: '/login', builder: (_, __) => const LoginScreen()),
      StatefulShellRoute.indexedStack(
        builder: (_, __, shell) => AppShell(shell: shell),
        branches: [
          StatefulShellBranch(routes: [GoRoute(path: '/', builder: (_, __) => const HomeScreen())]),
          StatefulShellBranch(routes: [GoRoute(path: '/attendance', builder: (_, __) => const AttendanceScreen())]),
          StatefulShellBranch(routes: [GoRoute(path: '/requests', builder: (_, __) => const RequestsScreen())]),
          StatefulShellBranch(routes: [GoRoute(path: '/notifications', builder: (_, __) => const NotificationsScreen())]),
          StatefulShellBranch(routes: [GoRoute(path: '/profile', builder: (_, __) => const ProfileScreen())]),
        ],
      ),
      GoRoute(path: '/approvals', builder: (_, __) => const ApprovalsScreen()),
      GoRoute(path: '/kpi', builder: (_, s) => KpiScreen(month: s.uri.queryParameters['month']), routes: [GoRoute(path: 'review', builder: (_, __) => const KpiReviewScreen())]),
      GoRoute(path: '/payslips', builder: (_, __) => const PayslipsScreen()),
      GoRoute(path: '/team', builder: (_, __) => const TeamScreen()),
      GoRoute(path: '/sync', builder: (_, __) => const SyncScreen()),
      GoRoute(path: '/expenses/new', builder: (_, __) => const ExpenseFormScreen()),
      GoRoute(
        path: '/records/:resource',
        builder: (_, s) => RecordListScreen(resource: s.pathParameters['resource']!),
        routes: [
          GoRoute(path: 'new', builder: (_, s) => RecordFormScreen(resource: s.pathParameters['resource']!, prefill: s.uri.queryParameters)),
          GoRoute(path: ':id', builder: (_, s) => RecordScreen(resource: s.pathParameters['resource']!, id: int.tryParse(s.pathParameters['id']!) ?? 0)),
        ],
      ),
    ],
  );
});
