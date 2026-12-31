import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/deep_link.dart';
import '../../core/api.dart';
import '../../core/format.dart' as f;
import '../../shared/data.dart';
import '../../shared/widgets.dart';

class NotificationsScreen extends ConsumerWidget {
  const NotificationsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    void reload() {
      ref.invalidate(notificationsProvider);
      ref.invalidate(dashboardProvider);
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Notifications'), actions: [
        IconButton(
          tooltip: 'Mark all as read',
          icon: const Icon(Icons.done_all),
          onPressed: () async {
            try {
              await ref.read(apiProvider).post('/notifications/read-all');
            } on ApiException catch (e) {
              if (context.mounted) say(context, e.message);
            }
            reload();
          },
        ),
      ]),
      body: AsyncBody(
        value: ref.watch(notificationsProvider),
        onRetry: () => ref.refresh(notificationsProvider.future),
        builder: (rows) {
          if (rows.isEmpty) return const Empty('Nothing new.');
          return ListView(children: [
            for (final n in rows.cast<Map<String, dynamic>>())
              ListTile(
                leading: Icon(n['read_at'] == null ? Icons.circle : Icons.circle_outlined, size: 12, color: n['priority'] == 'critical' ? Theme.of(context).colorScheme.error : Theme.of(context).colorScheme.primary),
                title: Text('${n['title']}', style: TextStyle(fontWeight: n['read_at'] == null ? FontWeight.w600 : FontWeight.normal)),
                subtitle: Text('${n['body']}\n${f.dateTime(n['created_at'])}'),
                isThreeLine: true,
                onTap: () async {
                  final route = routeFor(n['deep_link'] as String?);
                  if (route == '/' || route == '/attendance') {
                    context.go(route);
                  } else if (route != '/notifications') {
                    context.push(route);
                  }
                  try {
                    await ref.read(apiProvider).patch('/notifications/${n['id']}/read');
                    reload();
                  } on ApiException {
                    // Stays unread until the next try.
                  }
                },
              ),
          ]);
        },
      ),
    );
  }
}
