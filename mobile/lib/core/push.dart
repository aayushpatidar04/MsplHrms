import 'dart:async';
import 'dart:convert';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

@pragma('vm:entry-point')
Future<void> _background(RemoteMessage message) async {
  // The system tray already shows the notification; the app fetches data when it is opened.
}

/// Push is a hint that something changed. Nothing in a message is trusted or stored as data.
class Push {
  static bool available = false;
  static final _local = FlutterLocalNotificationsPlugin();
  static final _taps = StreamController<Map<String, dynamic>>.broadcast();
  static final _arrivals = StreamController<void>.broadcast();
  static Map<String, dynamic>? _launch;
  static StreamSubscription<String>? _refresh;

  static Stream<Map<String, dynamic>> get taps => _taps.stream;

  /// Fires while the app is open so badges and lists can reload.
  static Stream<void> get arrivals => _arrivals.stream;

  /// Must match the categories the server sends as channel_id.
  static const _channels = {
    'general': 'General', 'attendance': 'Attendance', 'approvals': 'Approvals', 'leave': 'Leave', 'payroll': 'Payroll', 'kpi': 'KPI', 'tasks': 'Tasks', 'critical': 'Critical escalations', 'announcements': 'Announcements',
    'expenses': 'Expenses', 'helpdesk': 'Helpdesk', 'recruitment': 'Recruitment', 'probation': 'Probation', 'appraisal': 'Appraisal', 'training': 'Training', 'assets': 'Assets', 'onboarding': 'Onboarding', 'policies': 'Policies', 'documents': 'Documents',
  };

  static Future<void> prepare() async {
    try {
      await Firebase.initializeApp();
      FirebaseMessaging.onBackgroundMessage(_background);
      await _local.initialize(
        const InitializationSettings(android: AndroidInitializationSettings('@mipmap/ic_launcher'), iOS: DarwinInitializationSettings(requestAlertPermission: false, requestBadgePermission: false, requestSoundPermission: false)),
        onDidReceiveNotificationResponse: (r) {
          if (r.payload != null) _taps.add(jsonDecode(r.payload!) as Map<String, dynamic>);
        },
      );
      final android = _local.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
      for (final c in _channels.entries) {
        await android?.createNotificationChannel(AndroidNotificationChannel(c.key, c.value, importance: c.key == 'critical' || c.key == 'approvals' ? Importance.high : Importance.defaultImportance));
      }
      await FirebaseMessaging.instance.setForegroundNotificationPresentationOptions(alert: true, badge: true, sound: true);
      FirebaseMessaging.onMessage.listen(_foreground);
      FirebaseMessaging.onMessageOpenedApp.listen((m) => _taps.add(m.data));
      _launch = (await FirebaseMessaging.instance.getInitialMessage())?.data;
      available = true;
    } catch (e) {
      // No Firebase configuration in this build: everything except push still works.
      debugPrint('Push notifications are off: $e');
    }
  }

  /// The notification that started the app, once.
  static Map<String, dynamic>? takeLaunch() {
    final l = _launch;
    _launch = null;
    return l;
  }

  static Future<String?> token() async {
    if (!available) return null;
    final s = await FirebaseMessaging.instance.requestPermission();
    if (s.authorizationStatus == AuthorizationStatus.denied) return null;
    try {
      return await FirebaseMessaging.instance.getToken();
    } catch (_) {
      return null;
    }
  }

  static void onTokenChanged(Future<void> Function(String?) send) {
    if (!available) return;
    _refresh?.cancel();
    _refresh = FirebaseMessaging.instance.onTokenRefresh.listen(send);
  }

  static Future<void> forget() async {
    await _refresh?.cancel();
    if (available) await FirebaseMessaging.instance.deleteToken();
  }

  static Future<void> _foreground(RemoteMessage m) async {
    _arrivals.add(null);
    final n = m.notification;
    // iOS presents it itself; Android needs a local notification while the app is open.
    if (n == null || defaultTargetPlatform != TargetPlatform.android) return;
    final channel = _channels.containsKey(m.data['category']) ? '${m.data['category']}' : 'general';
    await _local.show(n.hashCode, n.title, n.body, NotificationDetails(android: AndroidNotificationDetails(channel, _channels[channel]!)), payload: jsonEncode(m.data));
  }
}
