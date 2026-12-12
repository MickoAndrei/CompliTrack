import 'package:complitrack/data/repositories/notification_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('broadcast receipt separates inbox counts from queued alerts', () async {
    final dio = Dio();
    addTearDown(dio.close);
    const message = 'Sent to 2 inboxes in Engineering. No phone alerts queued.';
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      handler.resolve(Response(requestOptions: options, statusCode: 201, data: {
        'recipientCount': 2,
        'departmentName': 'Engineering',
        'queuedPushCount': 0,
        'message': message,
      }));
    }));
    final result = await NotificationRepository(dio: dio).broadcast({});
    expect(result.receipt, message);
  });

  test('loads the inbox API response without private recipient fields',
      () async {
    final dio = Dio();
    addTearDown(dio.close);
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      expect(options.path, '/api/v1/notifications');
      handler.resolve(Response(
        requestOptions: options,
        statusCode: 200,
        data: {
          'data': [
            {
              '_id': 'n1',
              'title': 'Audit update',
              'message': null,
              'type': 'general',
              'isRead': false,
              'createdAt': '2026-12-11T00:00:00Z',
              'destination': '/api/v1/notifications/n1/open',
            },
          ],
          'meta': {'total': 1},
        },
      ));
    }));

    final inbox = await NotificationRepository(dio: dio).getNotifications();
    expect(inbox.single.id, 'n1');
    expect(inbox.single.recipientUserId, isNull);
    expect(inbox.single.message, isEmpty);
    expect(inbox.single.isRead, isFalse);
  });

  test('counts all unread records through the web count endpoint', () async {
    final dio = Dio();
    addTearDown(dio.close);
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      expect(options.path, '/api/v1/notifications');
      expect(options.queryParameters, {'unread': 1, 'countOnly': 1});
      handler.resolve(Response(
        requestOptions: options,
        statusCode: 200,
        data: {
          'data': [],
          'meta': {'total': 121}
        },
      ));
    }));

    expect(await NotificationRepository(dio: dio).getUnreadCount(), 121);
  });

  test('both read actions notify other instances to refresh', () async {
    final dio = Dio();
    addTearDown(dio.close);
    var changes = 0;
    void listener() => changes++;
    NotificationRepository.changes.addListener(listener);
    addTearDown(() => NotificationRepository.changes.removeListener(listener));
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      handler.resolve(Response(requestOptions: options, statusCode: 200));
    }));

    final repository = NotificationRepository(dio: dio);
    expect(await repository.markAsRead('a'), isTrue);
    expect(await repository.markAllAsRead(), isTrue);
    expect(changes, 2);
  });
}
