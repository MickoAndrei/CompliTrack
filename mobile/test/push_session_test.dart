import 'dart:async';

import 'package:complitrack/core/services/push_notifications.dart';
import 'package:dio/dio.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

class _Allowed implements NotificationSettings {
  @override
  AuthorizationStatus get authorizationStatus => AuthorizationStatus.authorized;

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _Messaging implements FirebaseMessaging {
  @override
  Stream<String> get onRegistered => const Stream.empty();

  @override
  Future<RemoteMessage?> getInitialMessage() async => null;

  @override
  Future<void> register(
      {String? vapidKey, String? serviceWorkerScriptPath}) async {}

  @override
  Future<void> unregister() async {}

  @override
  dynamic noSuchMethod(Invocation invocation) {
    if (invocation.memberName == #requestPermission) {
      return Future<NotificationSettings>.value(_Allowed());
    }
    return super.noSuchMethod(invocation);
  }
}

void main() {
  testWidgets(
      'switching accounts rebinds an unchanged phone without a new FCM event',
      (tester) async {
    const channel = MethodChannel('complitrack/push');
    var clears = 0;
    const fid = 'c123456789012345678901';
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(channel,
        (call) async {
      if (call.method == 'installationId') return fid;
      if (call.method == 'clearAlerts') clears++;
      return null;
    });
    final dio = Dio(BaseOptions(baseUrl: 'https://example.test'));
    final requests = <String>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      requests.add('${options.method} ${options.headers['Authorization']}');
      if (options.method == 'PUT') expectSync(options.data, {'fid': fid});
      handler.resolve(Response<void>(requestOptions: options, statusCode: 204));
    }));
    final service = PushNotifications(_Messaging(), dio: dio);
    addTearDown(service.dispose);
    service.startSession('first');
    await tester.pumpAndSettle();
    expect(service.status.value, PushRegistrationStatus.registered);
    service.openedNotification.value = 'previous';
    service.startSession('second');
    await tester.pumpAndSettle();
    expect(service.openedNotification.value, isNull);
    expect(service.status.value, PushRegistrationStatus.registered);
    expect(clears, 1);
    expect(requests,
        ['PUT Bearer first', 'DELETE Bearer first', 'PUT Bearer second']);
    final stopped = service.stopSession();
    await tester.pumpAndSettle();
    await stopped;
    expect(clears, 2);
    expect(requests.last, 'DELETE Bearer second');
  });
}
