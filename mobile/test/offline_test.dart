import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mspl_hrms/core/local_store.dart';
import 'package:mspl_hrms/core/secure_store.dart';

void main() {
  test('unsent work survives sign-out, belongs to one person and keeps its order', () async {
    final db = OfflineDatabase(NativeDatabase.memory());
    addTearDown(db.close);
    final store = LocalStore(SecureStore(), testDatabase: db);
    QueuedItem punch(String id, int user, int hour) => QueuedItem(id: id, userId: user, kind: 'attendance', path: '/attendance/check-in', body: {'uuid': id}, createdAt: DateTime(2027, 1, 6, hour));
    await store.put(punch('later', 1, 18));
    await store.put(punch('earlier', 1, 9));
    await store.put(punch('other', 2, 10));
    await store.cache('1|/dashboard', {'a': 1});
    await store.clearCache();
    expect((await store.items(1)).map((i) => i.id), ['earlier', 'later']);
    expect(await store.cached('1|/dashboard'), isNull);
    await store.mark('earlier', 'conflict', error: 'Too old');
    expect((await store.items(1, status: 'pending')).single.id, 'later');
    expect((await store.items(1, status: 'conflict')).single.error, 'Too old');
  });
}
