import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:local_auth/local_auth.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api.dart';
import '../../core/config.dart';
import '../../core/format.dart' as f;
import '../../core/session.dart';
import '../../core/sync.dart';
import '../../shared/widgets.dart';

class ProfileScreen extends ConsumerStatefulWidget {
  const ProfileScreen({super.key});

  @override
  ConsumerState<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends ConsumerState<ProfileScreen> {
  bool _lock = false;

  @override
  void initState() {
    super.initState();
    ref.read(secureStoreProvider).biometricLock().then((v) {
      if (mounted) setState(() => _lock = v);
    });
  }

  Future<void> _setLock(bool on) async {
    try {
      final auth = LocalAuthentication();
      if (on && !(await auth.isDeviceSupported() && await auth.authenticate(localizedReason: 'Turn on app lock'))) return;
      await ref.read(secureStoreProvider).setBiometricLock(on);
      if (mounted) setState(() => _lock = on);
    } catch (_) {
      if (mounted) say(context, 'Set up a fingerprint, face or screen lock on this phone first.');
    }
  }

  Future<void> _signOut() async {
    final waiting = ref.read(syncProvider).waiting;
    final sure = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Sign out?'),
        content: Text(waiting > 0 ? '$waiting item(s) have not been sent yet. They stay on this phone and are sent when you sign in here again.' : 'You will need your password to sign in again.'),
        actions: [TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Cancel')), FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Sign out'))],
      ),
    );
    if (sure == true) await ref.read(sessionProvider.notifier).signOut();
  }

  @override
  Widget build(BuildContext context) {
    final user = ref.watch(sessionProvider).valueOrNull;
    final e = user?.employee;
    return Scaffold(
      appBar: AppBar(title: const Text('Profile')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Section(title: user?.name ?? '', children: [
          Fact('E-mail', user?.email ?? ''),
          if (e != null) ...[Fact('Employee code', '${e['code']}'), Fact('Designation', '${e['designation'] ?? '-'}'), Fact('Department', '${e['department'] ?? '-'}'), Fact('Branch', '${e['branch'] ?? '-'}'), Fact('Reports to', '${e['manager'] ?? '-'}'), Fact('Joined', f.date(e['joining_date']))],
        ]),
        if (e != null) ListTile(title: const Text('My full record'), trailing: const Icon(Icons.chevron_right), onTap: () => context.push('/records/employees/${e['id']}')),
        ListTile(title: const Text('Waiting to be sent'), trailing: Text('${ref.watch(syncProvider).items.length}'), onTap: () => context.push('/sync')),
        SwitchListTile(title: const Text('Lock with fingerprint or face'), subtitle: const Text('Asked when you return after two minutes'), value: _lock, onChanged: _setLock),
        ListTile(title: const Text('Password, two-step sign-in and notification choices'), trailing: const Icon(Icons.open_in_new), onTap: () => launchUrl(Uri.parse('${Config.baseUrl}/profile'), mode: LaunchMode.externalApplication)),
        const SizedBox(height: 12),
        OutlinedButton(key: const Key('sign-out'), onPressed: _signOut, child: const Text('Sign out')),
      ]),
    );
  }
}
