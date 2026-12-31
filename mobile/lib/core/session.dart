import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:package_info_plus/package_info_plus.dart';

import 'api.dart';
import 'local_store.dart';
import 'push.dart';

class AppUser {
  AppUser(this.raw);

  final Map<String, dynamic> raw;
  int get id => raw['id'] as int;
  String get name => '${raw['name']}';
  String get email => '${raw['email']}';
  String get level => '${raw['level'] ?? 'employee'}';
  Map<String, dynamic>? get employee => raw['employee'] as Map<String, dynamic>?;
  Set<String> get permissions => ((raw['permissions'] as List?) ?? const []).map((e) => '$e').toSet();

  /// Only decides what to show. The server checks every request again.
  bool can(String permission) => permissions.contains(permission);
}

class SessionController extends AsyncNotifier<AppUser?> {
  @override
  Future<AppUser?> build() async {
    final api = ref.read(apiProvider);
    final store = ref.read(secureStoreProvider);
    api.onSignedOut = () => signOut(remote: false);
    if (await store.token() == null) return null;
    try {
      final me = (await api.get('/me'))['data'] as Map<String, dynamic>;
      await store.saveProfile(me);
      await _registerPush();
      return AppUser(me);
    } on ApiException catch (e) {
      // Offline start: use the last known profile so attendance can still be captured.
      final saved = e.offline ? await store.profile() : null;
      return saved == null ? null : AppUser(saved);
    }
  }

  Future<void> signIn(String email, String password, String? code) async {
    final store = ref.read(secureStoreProvider);
    final info = await PackageInfo.fromPlatform();
    final data = (await ref.read(apiProvider).post('/auth/login', {
      'email': email, 'password': password, if (code != null && code.isNotEmpty) 'code': code,
      'device_uuid': await store.deviceId(), 'platform': Platform.isIOS ? 'ios' : 'android', 'model': Platform.operatingSystemVersion, 'app_version': info.version,
    }))['data'] as Map<String, dynamic>;
    await store.saveToken('${data['token']}');
    final user = data['user'] as Map<String, dynamic>;
    await store.saveProfile(user);
    state = AsyncData(AppUser(user));
    await _registerPush();
  }

  Future<void> signOut({bool remote = true}) async {
    final store = ref.read(secureStoreProvider);
    if (remote) {
      try {
        await ref.read(apiProvider).post('/auth/logout');
      } on ApiException {
        // Offline: the token still expires, and an administrator can revoke the device.
      }
      await Push.forget();
    }
    await store.clearToken();
    await store.clearProfile();
    await ref.read(localStoreProvider).clearCache();
    state = const AsyncData(null);
  }

  Future<void> _registerPush() async {
    final store = ref.read(secureStoreProvider);
    Future<void> send(String? token) async {
      try {
        await ref.read(apiProvider).post('/devices/register', {'device_uuid': await store.deviceId(), 'platform': Platform.isIOS ? 'ios' : 'android', if (token != null) 'token': token});
      } on ApiException {
        // Registered again at the next start.
      }
    }

    await send(await Push.token());
    Push.onTokenChanged(send);
  }
}

final sessionProvider = AsyncNotifierProvider<SessionController, AppUser?>(SessionController.new);
