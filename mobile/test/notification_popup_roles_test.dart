import 'package:complitrack/data/repositories/notification_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/admin_notifications_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

class _Role extends ChangeNotifier implements AuthProvider {
  _Role(this.roleId);
  @override
  final int roleId;
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

void main() {
  const paths = [
    '/super-admin/notifications',
    '/admin/notifications',
    '/auditor/profile/notifications',
    '/auditee/notifications'
  ];
  for (final (role, path) in paths.indexed) {
    testWidgets('role $role has a fixed popup footer that opens its inbox',
        (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(320, 640);
      addTearDown(tester.view.reset);
      final dio = Dio();
      addTearDown(dio.close);
      dio.interceptors.add(InterceptorsWrapper(
          onRequest: (req, h) =>
              h.resolve(Response(requestOptions: req, statusCode: 200, data: {
                'data': List.generate(
                    25,
                    (i) => {
                          '_id': 'n$i',
                          'isRead': role < 2,
                          'title': 'Test $i',
                          'type': 'audit_plan',
                          'createdAt': '2026-12-01T12:00:00Z'
                        }),
                'meta': {'lastPage': 1, 'unreadCount': role < 2 ? 0 : 25}
              }))));
      final router = GoRouter(routes: [
        GoRoute(
            path: '/',
            builder: (context, state) => Scaffold(
                body: Center(
                    child: TextButton(
                        onPressed: () => AdminNotificationsScreen.showOverlay(
                            context,
                            repository: NotificationRepository(dio: dio)),
                        child: const Text('Bell'))))),
        GoRoute(
            path: path,
            builder: (_, state) => const Scaffold(body: Text('Inbox page'))),
      ]);
      addTearDown(router.dispose);
      await tester.pumpWidget(ChangeNotifierProvider<AuthProvider>(
          create: (_) => _Role(role),
          child: MaterialApp.router(routerConfig: router)));
      await tester.tap(find.text('Bell'));
      await tester.pumpAndSettle();
      final action = find.text('View all notifications');
      final position = tester.getCenter(action);
      await tester.drag(find.byType(ListView), const Offset(0, -900));
      await tester.pumpAndSettle();
      expect(tester.getCenter(action), position);
      final top = find.byTooltip('Back to top');
      expect(
          tester.getRect(top).overlaps(tester.getRect(find.byType(ListView))),
          isFalse);
      expect(tester.getRect(top).overlaps(tester.getRect(action)), isFalse);
      await tester.tap(action);
      await tester.pumpAndSettle();
      expect(find.text('Inbox page'), findsOneWidget);
      expect(find.byType(BottomSheet), findsNothing);
      expect(tester.takeException(), isNull);
    });
  }
}
