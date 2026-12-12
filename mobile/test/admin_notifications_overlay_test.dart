import 'package:complitrack/presentation/screens/admin/admin_notifications_screen.dart';
import 'package:complitrack/data/repositories/notification_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('full-screen inbox keeps its header readable at 320px and 390px',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 650);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final dio = Dio();
    addTearDown(dio.close);
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, h) {
      h.resolve(Response(requestOptions: req, statusCode: 200, data: {
        'data': [
          {
            '_id': 'n1',
            'isRead': false,
            'title': 'Evidence requested',
            'type': 'evidence_requested',
            'message': 'Upload attendance.',
            'createdAt': '2026-10-01T12:00:00Z'
          }
        ],
        'meta': {'lastPage': 1, 'unreadCount': 13}
      }));
    }));
    await tester.pumpWidget(MaterialApp(
        home: Scaffold(
            body: AdminNotificationsOverlay(
                fullScreen: true,
                repository: NotificationRepository(dio: dio),
                onOpen: (_) {}))));
    await tester.pumpAndSettle();
    expect(tester.getTopLeft(find.text('Notifications')), const Offset(16, 16));
    for (final width in [320.0, 390.0, 480.0]) {
      tester.view.physicalSize = Size(width, 650);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      final count = tester.getRect(find.text('13 unread'));
      final action = tester.getRect(find.text('Mark all as read'));
      expect(count.overlaps(action), isFalse);
      expect(action.right, lessThanOrEqualTo(width - 16));
      expect(action.bottom,
          lessThan(tester.getTopLeft(find.text('Evidence requested')).dy));
      if (width == 480) {
        expect(count.center.dy, closeTo(action.center.dy, 1));
      }
    }
    expect(find.byTooltip('Close notifications'), findsNothing);
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets(
      'notification sheet shows unread total and opens older items at 320px',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 650);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final dio = Dio();
    addTearDown(dio.close);
    String? opened;
    bool read = false;
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, h) {
      final page = req.queryParameters['page'];
      if (req.path.endsWith('read-all')) read = true;
      h.resolve(Response(requestOptions: req, statusCode: 200, data: {
        'data': [
          {
            '_id': 'n$page',
            'isRead': read,
            'title': 'Corrective action awaiting verification $page',
            'type': 'car_verification',
            'message':
                'Review the supporting documents and the submitted evidence.',
            'createdAt': '2026-10-01T12:00:00Z'
          }
        ],
        'meta': {'lastPage': 2, 'unreadCount': read ? 0 : 2}
      }));
    }));
    await tester.pumpWidget(MaterialApp(
        home: Scaffold(
            body: Builder(
                builder: (ctx) => TextButton(
                    onPressed: () => showModalBottomSheet<void>(
                        context: ctx,
                        isScrollControlled: true,
                        useSafeArea: true,
                        showDragHandle: true,
                        builder: (_) => AdminNotificationsOverlay(
                            repository: NotificationRepository(dio: dio),
                            onOpen: (n) => opened = n.id)),
                    child: const Text('Show'))))));
    Future<void> tap(Finder f) async {
      await tester.tap(f);
      await tester.pumpAndSettle();
    }

    await tap(find.text('Show'));
    expect(find.text('2 unread'), findsOneWidget);
    await tap(find.text('Load older notifications'));
    expect(find.text('Load older notifications'), findsNothing);
    await tap(find.text('Mark all as read'));
    expect(find.text('All caught up'), findsOneWidget);
    await tester.ensureVisible(find.textContaining('verification 2'));
    await tap(find.textContaining('verification 2'));
    expect(opened, 'n2');
    await tap(find.byTooltip('Close notifications'));
    expect(find.text('Notifications'), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
