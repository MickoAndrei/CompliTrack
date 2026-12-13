import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/repositories/notification_repository.dart';
import 'package:complitrack/data/repositories/compliance_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/admin_notifications_screen.dart';
import 'package:complitrack/presentation/screens/auditor/auditor_notifications_screen.dart';
import 'package:complitrack/presentation/screens/auditor/corrective_board_screen.dart';
import 'package:complitrack/presentation/navigation/auditor_shell.dart';
import 'package:go_router/go_router.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 2, user: null);
  @override
  Future<Uint8List?> fetchAvatar() async => null;
}

void main() {
  testWidgets(
      'auditor sheet and inbox share read state and route to audits and the linked CAR',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 680);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final dio = Dio();
    addTearDown(dio.close);
    const car = '123456789012345678901234';
    final read = <String>{};
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, h) {
      if (req.method == 'PATCH')
        read.add(req.path.split('/').reversed.elementAt(1));
      final body = req.path.endsWith(car)
          ? {
              'data': {
                '_id': car,
                'checkCode': 'CAR-123',
                'displayStatus': 'open',
                'finding': 'Test finding'
              }
            }
          : req.path.endsWith('compliance-checks')
              ? {
                  'data': [],
                  'meta': {'total': 0, 'currentPage': 1, 'lastPage': 1},
                  'summary': {},
                  'departments': []
                }
              : {
                  'data': [
                    for (final type in [
                      'evidence_submitted',
                      'car_verification',
                      'admin_broadcast'
                    ])
                      {
                        '_id': type,
                        'title': type,
                        'type': type,
                        'message': 'Details for $type',
                        'createdAt': '2026-10-01T12:00:00Z',
                        'isRead': read.contains(type),
                        if (type == 'admin_broadcast')
                          'announcement': {
                            'sender': 'Audit team',
                            'priority': 'High',
                            'details': {
                              'what': 'Review schedule',
                              'who': 'Auditors',
                              'when': 'Friday',
                              'where': 'Conference room',
                              'how': 'Bring documentation'
                            }
                          },
                        if (type == 'car_verification') 'relatedCheckId': car
                      }
                  ],
                  'meta': {'lastPage': 1, 'unreadCount': 3 - read.length}
                };
      h.resolve(Response(requestOptions: req, statusCode: 200, data: body));
    }));
    final repo = NotificationRepository(dio: dio);
    final router = GoRouter(routes: [
      GoRoute(
          path: '/',
          builder: (ctx, _) => Scaffold(
              body: TextButton(
                  onPressed: () => AdminNotificationsScreen.showOverlay(ctx,
                      repository: repo),
                  child: const Text('Bell')))),
      GoRoute(
          path: AuditorSection.audits.path,
          builder: (_, __) => const Text('My Audits')),
      GoRoute(
          path: AuditorSection.notifications.path,
          builder: (_, __) => AuditorNotificationsScreen(repository: repo)),
      GoRoute(
          path: AuditorSection.corrective.path,
          builder: (_, s) => CorrectiveBoardScreen(
              repository: ComplianceRepository(dio: dio),
              initialCar: s.uri.queryParameters['car']))
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(ChangeNotifierProvider(
        lazy: false,
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp.router(routerConfig: router)));
    await tester.pumpAndSettle();
    Future<void> tap(String label) async {
      await tester.tap(find.text(label));
      await tester.pumpAndSettle();
    }

    await tap('Bell');
    expect(find.text('3 unread'), findsOneWidget);
    await tap('evidence_submitted');
    expect(find.text('My Audits'), findsOneWidget);
    router.go('/');
    await tester.pumpAndSettle();
    await tap('Bell');
    await tap('View all notifications');
    expect(find.byTooltip('Broadcast'), findsNothing);
    expect(find.text('2 unread'), findsOneWidget);
    await tap('admin_broadcast');
    for (final text in [
      'Review schedule',
      'Recipients',
      'Bring documentation',
      'From Audit team · High priority',
    ]) {
      expect(find.descendant(of: find.byType(Dialog), matching: find.text(text)),
          findsOneWidget);
    }
    await tap('Done');
    expect(find.text('1 unread'), findsOneWidget);
    await tap('car_verification');
    expect(router.routeInformationProvider.value.uri.path,
        AuditorSection.corrective.path);
    expect(find.text('CAR-123'), findsOneWidget);
    expect(read.length, 3);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox());
  });
}
