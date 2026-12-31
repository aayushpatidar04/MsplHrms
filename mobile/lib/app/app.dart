import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:local_auth/local_auth.dart';

import '../core/api.dart';
import '../core/push.dart';
import '../core/session.dart';
import '../core/sync.dart';
import '../shared/data.dart';
import 'deep_link.dart';
import 'router.dart';
import 'theme.dart';

class HrmsApp extends ConsumerStatefulWidget {
  const HrmsApp({super.key});

  @override
  ConsumerState<HrmsApp> createState() => _HrmsAppState();
}

class _HrmsAppState extends ConsumerState<HrmsApp> with WidgetsBindingObserver {
  final List<StreamSubscription<dynamic>> _subs = [];
  bool _locked = false;
  DateTime? _left;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _subs.add(Push.taps.listen(_open));
    _subs.add(Push.arrivals.listen((_) => _reload()));
    _checkLock();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final launch = Push.takeLaunch();
      if (launch != null) _open(launch);
    });
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    for (final s in _subs) {
      s.cancel();
    }
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.paused) _left = DateTime.now();
    if (state == AppLifecycleState.resumed) {
      _reload();
      ref.read(syncProvider.notifier).run();
      if (_left != null && DateTime.now().difference(_left!) > const Duration(minutes: 2)) _checkLock();
    }
  }

  void _reload() {
    ref.invalidate(dashboardProvider);
    ref.invalidate(notificationsProvider);
    ref.invalidate(approvalsProvider);
  }

  /// Sign-in and record access are both checked on the way: by the router and by the API.
  Future<void> _open(Map<String, dynamic> data) async {
    ref.read(routerProvider).go(routeFor(data['link']?.toString()));
    final id = int.tryParse('${data['notification_id']}');
    if (id != null && ref.read(sessionProvider).valueOrNull != null) {
      try {
        await ref.read(apiProvider).patch('/notifications/$id/read');
      } on ApiException {
        // It stays unread; nothing else depends on this.
      }
    }
    _reload();
  }

  Future<void> _checkLock() async {
    final store = ref.read(secureStoreProvider);
    if (!await store.biometricLock() || await store.token() == null) return;
    if (mounted) setState(() => _locked = true);
    await _unlock();
  }

  Future<void> _unlock() async {
    try {
      if (await LocalAuthentication().authenticate(localizedReason: 'Unlock MSPL HRMS') && mounted) setState(() => _locked = false);
    } catch (_) {
      // Stays locked; the button tries again.
    }
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp.router(
      title: 'MSPL HRMS',
      debugShowCheckedModeBanner: false,
      theme: theme(Brightness.light),
      darkTheme: theme(Brightness.dark),
      locale: const Locale('en', 'IN'),
      supportedLocales: const [Locale('en', 'IN')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      routerConfig: ref.watch(routerProvider),
      builder: (context, child) => _locked
          ? Scaffold(body: Center(child: Column(mainAxisSize: MainAxisSize.min, children: [const Icon(Icons.lock_outline, size: 48), const SizedBox(height: 16), FilledButton(onPressed: _unlock, child: const Text('Unlock'))])))
          : child ?? const SizedBox.shrink(),
    );
  }
}
