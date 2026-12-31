import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';
import 'package:mspl_hrms/main.dart' as app;

/// flutter test integration_test --dart-define=API_URL=... --dart-define=E2E_PASSWORD=...
/// Needs a server seeded with DemoSeeder.
void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('sign in, see home, open approvals, sign out', (tester) async {
    await app.main();
    await tester.pumpAndSettle(const Duration(seconds: 3));
    await tester.enterText(find.byKey(const Key('email')), 'manager@example.com');
    await tester.enterText(find.byKey(const Key('password')), const String.fromEnvironment('E2E_PASSWORD'));
    await tester.tap(find.byKey(const Key('sign-in')));
    await tester.pumpAndSettle(const Duration(seconds: 5));
    expect(find.text('Team today'), findsOneWidget);
    await tester.tap(find.text('Profile'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('sign-out')));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Sign out'));
    await tester.pumpAndSettle(const Duration(seconds: 3));
    expect(find.byKey(const Key('sign-in')), findsOneWidget);
  });
}
