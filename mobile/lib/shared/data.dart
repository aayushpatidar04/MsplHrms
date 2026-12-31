import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/api.dart';
import '../core/local_store.dart';
import '../core/session.dart';

/// Reads from the server and falls back to the last copy when there is no connection.
Future<dynamic> cachedGet(Ref ref, String path, [Map<String, dynamic>? query]) async {
  final user = ref.watch(sessionProvider).valueOrNull;
  if (user == null) return null;
  final key = '${user.id}|$path|${query ?? ''}';
  final store = ref.read(localStoreProvider);
  try {
    final body = await ref.read(apiProvider).get(path, query);
    await store.cache(key, body);
    return body;
  } on ApiException catch (e) {
    final saved = e.offline ? await store.cached(key) : null;
    if (saved == null) rethrow;
    return saved.value;
  }
}

final dashboardProvider = FutureProvider<Map<String, dynamic>?>((ref) async => (await cachedGet(ref, '/dashboard'))?['data'] as Map<String, dynamic>?);
final notificationsProvider = FutureProvider<List<dynamic>>((ref) async => ((await cachedGet(ref, '/notifications'))?['data'] as List?) ?? const []);
final approvalsProvider = FutureProvider<List<dynamic>>((ref) async {
  // Decisions need live data: never shown from the cache.
  if (ref.watch(sessionProvider).valueOrNull == null) return const [];
  return (await ref.read(apiProvider).get('/approvals/pending', {'per_page': 50}))['data'] as List;
});
final attendanceProvider = FutureProvider.family<Map<String, dynamic>, String>((ref, month) async => (await cachedGet(ref, '/attendance/history', {'month': month}))['data'] as Map<String, dynamic>);
final kpiProvider = FutureProvider.family<Map<String, dynamic>, String>((ref, month) async => (await cachedGet(ref, '/kpi/my-performance', {'month': month}))['data'] as Map<String, dynamic>);
final kpiReviewProvider = FutureProvider<List<dynamic>>((ref) async => (await ref.read(apiProvider).get('/kpi/review'))['data'] as List);
final payslipsProvider = FutureProvider<List<dynamic>>((ref) async => (await ref.read(apiProvider).get('/payroll/payslips'))['data'] as List);
final recordsProvider = FutureProvider.family<List<dynamic>, String>((ref, resource) async => ((await cachedGet(ref, '/resources/$resource', {'per_page': 50}))?['data'] as List?) ?? const []);
final catalogueProvider = FutureProvider<List<dynamic>>((ref) async => ((await cachedGet(ref, '/resources'))?['data'] as List?) ?? const []);
