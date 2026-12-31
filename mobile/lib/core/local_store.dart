import 'dart:convert';
import 'dart:io';

import 'package:drift/drift.dart';
import 'package:drift/native.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';

import 'api.dart';
import 'secure_store.dart';

/// One request waiting for a connection. The id is also its Idempotency-Key, so a retry can never post twice.
class QueuedItem {
  QueuedItem({required this.id, required this.userId, required this.kind, required this.path, required this.body, required this.createdAt, this.status = 'pending', this.attempts = 0, this.error});

  final String id;
  final int userId;
  final String kind;
  final String path;
  final Map<String, dynamic> body;
  final DateTime createdAt;

  /// pending: will be sent. conflict: the server refused it and the person must decide. draft: not finished.
  final String status;
  final int attempts;
  final String? error;

  factory QueuedItem.fromRow(Map<String, Object?> r) => QueuedItem(
      id: r['id'] as String, userId: r['user_id'] as int, kind: r['kind'] as String, path: r['path'] as String, body: jsonDecode(r['body'] as String) as Map<String, dynamic>,
      createdAt: DateTime.parse(r['created_at'] as String), status: r['status'] as String, attempts: r['attempts'] as int, error: r['error'] as String?);
}

/// Written by hand rather than generated: two small tables do not need a code generator in the build.
class OfflineDatabase extends GeneratedDatabase {
  OfflineDatabase(super.executor);

  @override
  int get schemaVersion => 1;

  @override
  Iterable<TableInfo<Table, Object?>> get allTables => const [];

  @override
  MigrationStrategy get migration => MigrationStrategy(
        onCreate: (_) async {
          await customStatement('CREATE TABLE queue (id TEXT PRIMARY KEY, user_id INTEGER NOT NULL, kind TEXT NOT NULL, path TEXT NOT NULL, body TEXT NOT NULL, status TEXT NOT NULL, attempts INTEGER NOT NULL DEFAULT 0, error TEXT, created_at TEXT NOT NULL)');
          await customStatement('CREATE TABLE cache (key TEXT PRIMARY KEY, value TEXT NOT NULL, saved_at TEXT NOT NULL)');
        },
      );
}

/// Encrypted database: queued work, drafts and cached lists.
class LocalStore {
  LocalStore(this._secure, {OfflineDatabase? testDatabase}) : _testDatabase = testDatabase;

  final SecureStore _secure;
  final OfflineDatabase? _testDatabase;
  Future<OfflineDatabase>? _opening;

  Future<OfflineDatabase> get _db => _opening ??= _open();

  Future<OfflineDatabase> _open() async {
    final test = _testDatabase;
    if (test != null) return test;
    final file = File(p.join((await getApplicationSupportDirectory()).path, 'hrms.db'));
    final key = await _secure.databaseKey();
    return OfflineDatabase(NativeDatabase(file, setup: (raw) {
      // Without the encrypting build of SQLite the key would be ignored silently, so refuse to open.
      if (raw.select('PRAGMA cipher').isEmpty) throw StateError('The encrypted SQLite library is missing from this build.');
      raw.execute("PRAGMA key = '$key'");
    }));
  }

  Future<void> put(QueuedItem i) async => (await _db).customStatement(
      'INSERT OR REPLACE INTO queue (id, user_id, kind, path, body, status, attempts, error, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
      [i.id, i.userId, i.kind, i.path, jsonEncode(i.body), i.status, i.attempts, i.error, i.createdAt.toIso8601String()]);

  Future<List<QueuedItem>> items(int userId, {String? status}) async {
    final rows = await (await _db).customSelect('SELECT * FROM queue WHERE user_id = ?${status == null ? '' : ' AND status = ?'} ORDER BY created_at', variables: [Variable<int>(userId), if (status != null) Variable<String>(status)]).get();
    return rows.map((r) => QueuedItem.fromRow(r.data)).toList();
  }

  Future<void> mark(String id, String status, {String? error}) async =>
      (await _db).customStatement('UPDATE queue SET status = ?, error = ?, attempts = attempts + 1 WHERE id = ?', [status, error, id]);

  Future<void> remove(String id) async => (await _db).customStatement('DELETE FROM queue WHERE id = ?', [id]);

  Future<void> cache(String key, Object? value) async =>
      (await _db).customStatement('INSERT OR REPLACE INTO cache (key, value, saved_at) VALUES (?, ?, ?)', [key, jsonEncode(value), DateTime.now().toIso8601String()]);

  Future<({dynamic value, DateTime at})?> cached(String key) async {
    final rows = await (await _db).customSelect('SELECT value, saved_at FROM cache WHERE key = ?', variables: [Variable<String>(key)]).get();
    return rows.isEmpty ? null : (value: jsonDecode(rows.first.data['value'] as String), at: DateTime.parse(rows.first.data['saved_at'] as String));
  }

  /// On sign-out cached information goes; unsent punches stay for the person who made them.
  Future<void> clearCache() async => (await _db).customStatement('DELETE FROM cache');
}

final localStoreProvider = Provider((ref) => LocalStore(ref.watch(secureStoreProvider)));
