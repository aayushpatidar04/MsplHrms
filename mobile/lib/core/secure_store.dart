import 'dart:convert';
import 'dart:math';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

/// Android Keystore / iOS Keychain.
class SecureStore {
  SecureStore([FlutterSecureStorage? storage])
      : _s = storage ?? const FlutterSecureStorage(aOptions: AndroidOptions(encryptedSharedPreferences: true), iOptions: IOSOptions(accessibility: KeychainAccessibility.first_unlock_this_device));

  final FlutterSecureStorage _s;

  Future<String?> token() => _s.read(key: 'token');
  Future<void> saveToken(String value) => _s.write(key: 'token', value: value);
  Future<void> clearToken() => _s.delete(key: 'token');

  Future<Map<String, dynamic>?> profile() async {
    final raw = await _s.read(key: 'profile');
    return raw == null ? null : jsonDecode(raw) as Map<String, dynamic>;
  }

  Future<void> saveProfile(Map<String, dynamic> value) => _s.write(key: 'profile', value: jsonEncode(value));
  Future<void> clearProfile() => _s.delete(key: 'profile');

  Future<bool> biometricLock() async => await _s.read(key: 'lock') == '1';
  Future<void> setBiometricLock(bool on) => _s.write(key: 'lock', value: on ? '1' : '0');

  /// Identifies this installation, not the person.
  Future<String> deviceId() => _once('device', () => const Uuid().v4());

  /// Key for the encrypted offline database.
  Future<String> databaseKey() => _once('dbkey', () {
        final r = Random.secure();
        return base64UrlEncode(List.generate(32, (_) => r.nextInt(256)));
      });

  Future<String> _once(String key, String Function() make) async {
    final existing = await _s.read(key: key);
    if (existing != null) return existing;
    final value = make();
    await _s.write(key: key, value: value);
    return value;
  }
}
