import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:uuid/uuid.dart';

import 'api.dart';
import 'local_store.dart';
import 'session.dart';

/// Decides what to do with a queued request after an attempt. Kept separate so it can be tested.
enum SyncOutcome { done, retry, conflict }

SyncOutcome outcomeFor(ApiException? error) {
  if (error == null) return SyncOutcome.done;
  if (error.offline || error.status == 401 || error.status == 409 || error.status == 429 || (error.status ?? 0) >= 500) return SyncOutcome.retry;
  return SyncOutcome.conflict;
}

class SyncState {
  const SyncState({this.items = const [], this.running = false});
  final List<QueuedItem> items;
  final bool running;
  int get waiting => items.where((i) => i.status == 'pending').length;
  int get conflicts => items.where((i) => i.status == 'conflict').length;
}

class SyncController extends Notifier<SyncState> {
  StreamSubscription<List<ConnectivityResult>>? _network;
  Timer? _timer;

  @override
  SyncState build() {
    final user = ref.watch(sessionProvider).valueOrNull;
    _network?.cancel();
    _timer?.cancel();
    if (user == null) return const SyncState();
    _network = Connectivity().onConnectivityChanged.listen((r) {
      if (!r.contains(ConnectivityResult.none)) run();
    });
    _timer = Timer.periodic(const Duration(minutes: 2), (_) => run());
    ref.onDispose(() {
      _network?.cancel();
      _timer?.cancel();
    });
    Future.microtask(run);
    return const SyncState();
  }

  int? get _userId => ref.read(sessionProvider).valueOrNull?.id;

  Future<void> refresh() async {
    final id = _userId;
    if (id != null) state = SyncState(items: await ref.read(localStoreProvider).items(id), running: state.running);
  }

  Future<void> add(QueuedItem item) async {
    await ref.read(localStoreProvider).put(item);
    await refresh();
    unawaited(run());
  }

  Future<void> discard(String id) async {
    await ref.read(localStoreProvider).remove(id);
    await refresh();
  }

  Future<void> retry(String id) async {
    final item = state.items.where((i) => i.id == id).firstOrNull;
    if (item == null) return;
    // The server keeps its answer to a key, so a new try needs a new key. Punches and claims carry
    // their own unique number inside the body and still cannot be stored twice.
    final store = ref.read(localStoreProvider);
    await store.remove(id);
    await store.put(QueuedItem(id: const Uuid().v4(), userId: item.userId, kind: item.kind, path: item.path, body: item.body, createdAt: item.createdAt));
    await refresh();
    await run();
  }

  /// Sends in the order things happened, stopping at the first network failure.
  Future<void> run() async {
    final id = _userId;
    if (id == null || state.running) return;
    final store = ref.read(localStoreProvider);
    state = SyncState(items: state.items, running: true);
    try {
      for (final item in await store.items(id, status: 'pending')) {
        ApiException? error;
        try {
          await ref.read(apiProvider).post(item.path, await _body(item), item.id);
        } on ApiException catch (e) {
          error = e;
        }
        switch (outcomeFor(error)) {
          case SyncOutcome.done:
            await store.remove(item.id);
          case SyncOutcome.conflict:
            await store.mark(item.id, 'conflict', error: error!.message);
          case SyncOutcome.retry:
            await store.mark(item.id, 'pending', error: error!.message);
            return;
        }
      }
    } finally {
      state = SyncState(items: await store.items(id));
    }
  }

  /// Expense claims carry receipt files; everything else is plain JSON.
  Future<Object> _body(QueuedItem item) async {
    if (item.kind != 'expense') return item.body;
    final form = FormData();
    item.body.forEach((k, v) {
      if (k != 'items') form.fields.add(MapEntry(k, '$v'));
    });
    final items = (item.body['items'] as List).cast<Map<String, dynamic>>();
    for (var i = 0; i < items.length; i++) {
      for (final e in items[i].entries) {
        if (e.value == null || e.value == '') continue;
        if (e.key == 'receipt_path') {
          form.files.add(MapEntry('items[$i][receipt_path]', await MultipartFile.fromFile(e.value as String)));
        } else {
          form.fields.add(MapEntry('items[$i][${e.key}]', '${e.value}'));
        }
      }
    }
    return form;
  }
}

final syncProvider = NotifierProvider<SyncController, SyncState>(SyncController.new);
