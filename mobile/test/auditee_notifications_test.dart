import 'package:complitrack/data/repositories/notification_repository.dart';
import 'package:complitrack/presentation/screens/auditee/notifications_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets(
      'narrow auditee feed opens announcements and updates unread count',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 620);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final dio = Dio();
    addTearDown(dio.close);
    const id = '6b1b9a22f59add16fb067daa';
    final updates = <String>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, h) {
      if (req.method == 'PATCH') updates.add(req.path);
      h.resolve(Response(requestOptions: req, statusCode: 200, data: {
        'data': List.generate(
            2,
            (i) => {
                  '_id': 'n$i',
                  'title': 'Announcement $i',
                  'message': 'Review your updated schedule.',
                  'type': 'admin_broadcast',
                  'announcement': {
                    'details': {'what': 'Schedule updated'}
                  },
                  'relatedUserCode': id,
                  'isRead': false,
                  'createdAt': '2026-12-01T12:00:00Z'
                }),
        'meta': {'lastPage': 1, 'unreadCount': 2}
      }));
    }));
    await tester.pumpWidget(MaterialApp(
        home:
            NotificationsScreen(repository: NotificationRepository(dio: dio))));
    await tester.pumpAndSettle();
    expect(find.text('Notifications'), findsOneWidget);
    expect(find.text('2 unread'), findsOneWidget);
    expect(find.text('Schedule updated'), findsNWidgets(2));
    expect(find.textContaining(id), findsNothing);
    await tester.tap(find.text('Announcement 0'));
    await tester.pumpAndSettle();
    expect(find.byType(Dialog), findsOneWidget);
    Navigator.of(tester.element(find.byType(Dialog))).pop();
    await tester.pumpAndSettle();
    expect(find.text('1 unread'), findsOneWidget);
    await tester.tap(find.text('Mark all as read'));
    await tester.pumpAndSettle();
    expect(find.text('All caught up'), findsOneWidget);
    expect(updates,
        ['/api/v1/notifications/n0/read', '/api/v1/notifications/read-all']);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox());
  });
}
