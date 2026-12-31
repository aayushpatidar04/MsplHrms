import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mspl_hrms/core/api.dart';
import 'package:mspl_hrms/core/session.dart';
import 'package:mspl_hrms/features/auth/login_screen.dart';

class _Session extends SessionController {
  final calls = <String?>[];

  @override
  Future<AppUser?> build() async => null;

  @override
  Future<void> signIn(String email, String password, String? code) async {
    calls.add(code);
    if (code == null || code.isEmpty) {
      throw ApiException.from(DioException(requestOptions: RequestOptions(), response: Response(requestOptions: RequestOptions(), statusCode: 422, data: {'error': {'code': 'VALIDATION', 'message': 'x', 'fields': {'code': ['Enter the 6-digit code']}}})));
    }
  }
}

void main() {
  testWidgets('asks for the second step only when the server wants it', (tester) async {
    final session = _Session();
    await tester.pumpWidget(ProviderScope(overrides: [sessionProvider.overrideWith(() => session)], child: const MaterialApp(home: LoginScreen())));
    expect(find.byKey(const Key('code')), findsNothing);
    await tester.enterText(find.byKey(const Key('email')), 'a@b.c');
    await tester.enterText(find.byKey(const Key('password')), 'secret');
    await tester.tap(find.byKey(const Key('sign-in')));
    await tester.pumpAndSettle();
    expect(find.text('Enter the 6-digit code'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('code')), '123456');
    await tester.tap(find.byKey(const Key('sign-in')));
    await tester.pumpAndSettle();
    expect(session.calls, ['', '123456']);
  });
}
