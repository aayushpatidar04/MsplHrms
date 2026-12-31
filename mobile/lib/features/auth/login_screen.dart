import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../app/theme.dart';
import '../../core/api.dart';
import '../../core/session.dart';
import '../../shared/widgets.dart';

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _code = TextEditingController();
  bool _busy = false;
  bool _needsCode = false;
  bool _show = false;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    _code.dispose();
    super.dispose();
  }

  Future<void> _signIn() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref.read(sessionProvider.notifier).signIn(_email.text.trim(), _password.text, _code.text.trim());
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _needsCode = _needsCode || e.fields.containsKey('code');
          _error = e.message;
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _forgot() async {
    if (!_email.text.contains('@')) return setState(() => _error = 'Enter your work e-mail first.');
    try {
      await ref.read(apiProvider).post('/auth/forgot-password', {'email': _email.text.trim()});
      if (mounted) say(context, 'If that address has a login, a reset link is on its way.');
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: AutofillGroup(
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Row(crossAxisAlignment: CrossAxisAlignment.end, children: [for (var i = 1; i <= 5; i++) Container(width: 10, height: 10.0 * i, margin: const EdgeInsets.only(right: 4), color: i < 5 ? amber : Theme.of(context).colorScheme.outlineVariant)]),
                  const SizedBox(height: 16),
                  Text('MSPL HRMS', style: Theme.of(context).textTheme.headlineMedium),
                  const SizedBox(height: 24),
                  TextField(key: const Key('email'), controller: _email, keyboardType: TextInputType.emailAddress, autofillHints: const [AutofillHints.username], decoration: const InputDecoration(labelText: 'Work e-mail')),
                  const SizedBox(height: 14),
                  TextField(key: const Key('password'), controller: _password, obscureText: !_show, autofillHints: const [AutofillHints.password], onSubmitted: (_) => _signIn(), decoration: InputDecoration(labelText: 'Password', suffixIcon: IconButton(tooltip: _show ? 'Hide password' : 'Show password', onPressed: () => setState(() => _show = !_show), icon: Icon(_show ? Icons.visibility_off : Icons.visibility)))),
                  if (_needsCode) ...[const SizedBox(height: 14), TextField(key: const Key('code'), controller: _code, keyboardType: TextInputType.number, maxLength: 6, decoration: const InputDecoration(labelText: '6-digit code from your authenticator app'))],
                  if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error))),
                  const SizedBox(height: 20),
                  FilledButton(key: const Key('sign-in'), onPressed: _busy ? null : _signIn, child: Text(_busy ? 'Signing in' : 'Sign in')),
                  TextButton(onPressed: _forgot, child: const Text('Forgot password')),
                ]),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
