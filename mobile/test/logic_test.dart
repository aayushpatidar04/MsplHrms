import 'package:flutter_test/flutter_test.dart';
import 'package:mspl_hrms/app/deep_link.dart';
import 'package:mspl_hrms/core/api.dart';
import 'package:mspl_hrms/core/format.dart' as f;
import 'package:mspl_hrms/core/sync.dart';
import 'package:mspl_hrms/features/attendance/punch.dart';

void main() {
  test('notification links open the right screen and nothing unexpected', () {
    expect(routeFor('/approvals'), '/approvals');
    expect(routeFor('/r/tasks/12'), '/records/tasks/12');
    expect(routeFor('/kpi?month=2026-12'), '/kpi?month=2026-12');
    expect(routeFor('/kpi/review'), '/kpi/review');
    expect(routeFor('/policies/3'), '/records/policies/3');
    for (final bad in [null, '', 'https://evil.example', '/admin/users', '/r/../x']) {
      expect(routeFor(bad), '/notifications');
    }
  });

  test('queued work is retried on network trouble and shown to the person on refusal', () {
    expect(outcomeFor(null), SyncOutcome.done);
    expect(outcomeFor(ApiException('offline')), SyncOutcome.retry);
    expect(outcomeFor(ApiException('busy', status: 503)), SyncOutcome.retry);
    expect(outcomeFor(ApiException('slow down', status: 429)), SyncOutcome.retry);
    expect(outcomeFor(ApiException('too old', status: 422)), SyncOutcome.conflict);
  });

  test('offline punches carry the phone time in UTC', () {
    final b = punchBody(uuid: 'u', source: 'mobile', deviceId: 'd', now: DateTime.utc(2027, 1, 6, 4), offline: true);
    expect(b['device_time'], '2027-01-06T04:00:00.000Z');
    expect(b['offline'], true);
    expect(b.containsKey('latitude'), false);
  });

  test('money, dates and times', () {
    expect(f.money('12345678.90'), '₹1,23,45,678.90');
    expect(f.money('-1500.5'), '-₹1,500.50');
    expect(f.date('2027-01-31'), '31/01/2027');
    expect(f.dateTime('2027-01-31T20:00:00Z'), '01/02/2027 01:30');
    expect(f.words('missing_punch'), 'Missing punch');
  });
}
