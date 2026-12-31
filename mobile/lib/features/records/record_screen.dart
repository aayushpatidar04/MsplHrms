import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api.dart';
import '../../core/config.dart';
import '../../core/format.dart' as f;
import '../../shared/data.dart';
import '../../shared/widgets.dart';
import 'record_list_screen.dart';

final _recordProvider = FutureProvider.autoDispose.family<Map<String, dynamic>, ({String resource, int id})>((ref, k) async => (await ref.read(apiProvider).get('/resources/${k.resource}/${k.id}'))['data'] as Map<String, dynamic>);

class RecordScreen extends ConsumerWidget {
  const RecordScreen({super.key, required this.resource, required this.id});
  final String resource;
  final int id;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final key = (resource: resource, id: id);
    Future<void> act(Future<dynamic> Function(Api api) call, String done) async {
      try {
        final r = await call(ref.read(apiProvider));
        final text = r is Map && r['data'] is Map ? (r['data'] as Map)['message'] : null;
        if (context.mounted) say(context, '${text ?? done}');
      } on ApiException catch (e) {
        if (context.mounted) say(context, e.message);
      }
      ref.invalidate(_recordProvider(key));
      ref.invalidate(recordsProvider(resource));
      ref.invalidate(dashboardProvider);
    }

    return Scaffold(
      appBar: AppBar(title: Text(ref.watch(_recordProvider(key)).valueOrNull?['title']?.toString() ?? '')),
      body: AsyncBody(
        value: ref.watch(_recordProvider(key)),
        onRetry: () => ref.refresh(_recordProvider(key).future),
        builder: (d) {
          final record = d['record'] as Map<String, dynamic>;
          final can = d['can'] as Map<String, dynamic>;
          final columns = (d['columns'] as List).cast<Map<String, dynamic>>();
          final workflow = d['workflow'] as Map<String, dynamic>?;
          final actions = (d['actions'] as List).cast<Map<String, dynamic>>();
          return ListView(padding: const EdgeInsets.all(16), children: [
            Section(title: 'Details', action: StatusText(record['status'] as String?), children: [
              for (final c in columns)
                if (record[c['name']] != null && c['type'] != 'json')
                  if (c['type'] == 'file')
                    // Files open in the browser, where the web application checks access again.
                    ListTile(contentPadding: EdgeInsets.zero, leading: const Icon(Icons.attach_file), title: Text('${c['label']}'), onTap: () => launchUrl(Uri.parse('${Config.baseUrl}${(record[c['name']] as Map)['url']}'), mode: LaunchMode.externalApplication))
                  else if (c['type'] == 'text' || c['type'] == 'longtext')
                    Padding(padding: const EdgeInsets.symmetric(vertical: 6), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text('${c['label']}', style: Theme.of(context).textTheme.bodySmall), Text('${record[c['name']]}')]))
                  else
                    Fact('${c['label']}', display('${c['name']}', record[c['name']])),
            ]),
            if (workflow != null)
              Section(title: 'Approval', children: [
                for (final s in (workflow['steps'] as List).cast<Map<String, dynamic>>()) ListTile(contentPadding: EdgeInsets.zero, title: Text('${s['step']}'), subtitle: Text('${s['assignee']}${s['acted_at'] == null ? '' : ', ${f.dateTime(s['acted_at'])}'}${s['comments'] == null ? '' : '\n${s['comments']}'}'), trailing: StatusText(s['status'] as String?)),
              ]),
            Wrap(spacing: 8, runSpacing: 8, children: [
              if (can['submit'] == true) FilledButton(onPressed: () => act((a) => a.post('/resources/$resource/$id/submit'), 'Sent for approval.'), child: const Text('Send for approval')),
              if (can['edit'] == true) OutlinedButton(onPressed: () => context.push('/records/$resource/new?_edit=$id').then((_) => ref.invalidate(_recordProvider(key))), child: const Text('Edit')),
              if (can['withdraw'] == true) OutlinedButton(onPressed: () => act((a) => a.post('/resources/$resource/$id/withdraw'), 'Withdrawn.'), child: const Text('Withdraw')),
              // Actions that need more than one plain answer stay on the web application.
              for (final a in actions)
                if ((a['fields'] is List) || (a['fields'] as Map).length <= 1 && (a['fields'] as Map).values.every((t) => t == 'text' || t == 'string' || t == 'integer'))
                  OutlinedButton(
                    onPressed: () async {
                      final fields = a['fields'] is Map ? a['fields'] as Map : const {};
                      final body = <String, dynamic>{};
                      if (fields.isNotEmpty) {
                        final text = await askText(context, title: f.words(fields.keys.first), action: '${a['label']}', required: false);
                        if (text == null) return;
                        body['${fields.keys.first}'] = text;
                      }
                      await act((api) => api.post('/resources/$resource/$id/actions/${a['name']}', body), 'Done.');
                    },
                    child: Text('${a['label']}'),
                  ),
            ]),
          ]);
        },
      ),
    );
  }
}
