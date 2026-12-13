import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/audit_plan_repository.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/audit_plans_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 1, user: null);
}

void main() {
  testWidgets('register retry replaces the timeout message while loading',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    final dio = Dio();
    addTearDown(dio.close);
    var attempts = 0;
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) async {
      if (++attempts == 1) {
        handler.reject(DioException(
          requestOptions: options,
          type: DioExceptionType.connectionTimeout,
        ));
        return;
      }
      await Future<void>.delayed(const Duration(seconds: 1));
      handler.resolve(Response<Map<String, dynamic>>(
        requestOptions: options,
        statusCode: 200,
        data: {'plans': <Map<String, dynamic>>[]},
      ));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
      create: (_) => AuthProvider(authRepository: _Auth()),
      child: MaterialApp(
          home: AuditPlansScreen(repository: AuditPlanRepository(dio: dio))),
    ));
    await tester.pumpAndSettle();
    final timeout = find.text('Loading audit plans timed out. Please retry.');
    expect(timeout, findsOneWidget);
    await tester.tap(find.text('Retry'));
    await tester.pump();
    expect(timeout, findsNothing);
    expect(find.byType(LinearProgressIndicator), findsOneWidget);
    await tester.pump(const Duration(seconds: 2));
    await tester.pumpAndSettle();
    expect(find.text('Total Plans'), findsOneWidget);
    expect(attempts, 2);
  });

  testWidgets(
      'ATL searches the audit plan register and opens its saved schedule and assignments',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.physicalSize = const Size(390, 780);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final dio = Dio();
    addTearDown(dio.close);
    final drafts = <Map<String, dynamic>>[];
    final requests = <String>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      requests.add(options.path);
      final Object payload;
      switch (options.path) {
        case '/api/v1/audit-plans':
          if (options.method == 'POST') {
            drafts.add(options.data);
            payload = {
              'id': 'saved',
              'version': 1,
              'plan': {'status': 'draft'}
            };
            break;
          }
          payload = {
            'currentPreparer': {'id': 'leader', 'name': 'Test ATL'},
            'campuses': [
              {'id': 'main', 'name': 'Main Campus'}
            ],
            'canPrepare': true,
            'plans': [
              {
                'id': 'plan1',
                'title': 'Archive title',
                'reference': 'REF-123',
                'stateLabel': 'Published',
                'plan': {
                  'status': 'published',
                  'updatedAt': '2026-12-01',
                  'header': {
                    'cycle': 'Quality audit for engineering',
                    'iqaNumber': 'IQA-123',
                    'unitIds': ['unit1'],
                    'scheduleStart': '2026-12-16',
                    'scheduleEnd': '2026-12-17',
                    'scheduleEntries': [
                      {
                        'date': '2026-12-16',
                        'startTime': '09:00',
                        'endTime': '10:00',
                        'type': 'audit_session',
                        'processArea': 'Document review'
                      },
                    ],
                  },
                },
              },
              {
                'id': 'plan2',
                'title': 'Library audit',
                'reference': 'REF-456',
                'stateLabel': 'Draft',
                'plan': {
                  'status': 'draft',
                  'header': {'iqaNumber': 'IQA-456'}
                },
              },
              for (var i = 3; i <= 12; i++)
                {
                  'id': 'plan$i',
                  'title': 'Plan $i',
                  'stateLabel': 'Draft',
                  'plan': {
                    'status': 'draft',
                    'updatedAt': '2025-01-' + (30 - i).toString()
                  }
                },
            ],
            'units': [
              {'id': 'unit1', 'name': 'Engineering', 'campusId': 'main'}
            ],
          };
        case '/api/v1/audit-plans/historical-assignments':
        case '/api/v1/audit-plans/plan1/assignments':
          payload = {
            'data': [
              {
                'id': 'assignment1',
                'code': 'AUD-123',
                'title': 'Document review',
                'auditor': 'Sample Auditor',
                'department': 'Engineering',
                'statusLabel': 'In progress'
              },
            ],
            'summary': {
              'total': 1,
              'auditors': 1,
              'departments': 1,
              'ready': 1
            },
            'meta': {'page': 1, 'lastPage': 1, 'total': 1},
            'planContext': {'hasPublishedAssignments': true},
          };
        default:
          throw StateError('Unexpected API request');
      }
      handler.resolve(
          Response(requestOptions: options, statusCode: 200, data: payload));
    }));

    await tester.pumpWidget(ChangeNotifierProvider(
      create: (_) => AuthProvider(authRepository: _Auth()),
      child: MaterialApp(
          home: AuditPlansScreen(repository: AuditPlanRepository(dio: dio))),
    ));
    await tester.pumpAndSettle();
    expect(find.text('12 plans'), findsOneWidget);
    expect(find.text('Total Plans'), findsOneWidget);
    expect(find.text('Open in web portal'), findsNothing);
    for (final label in ['Submitted', 'Published', 'Returned']) {
      expect(tester.getTopLeft(find.text(label).first).dy,
          tester.getTopLeft(find.text('Total Plans')).dy);
    }
    final top = find.byTooltip('Back to top');
    expect(top, findsNothing);
    final list = find.byKey(const PageStorageKey('audit-plans-register'));
    final controller = tester.widget<ListView>(list).controller!;
    await tester.scrollUntilVisible(find.text('Plan 12'), 300,
        scrollable:
            find.descendant(of: list, matching: find.byType(Scrollable)).first,
        maxScrolls: 20);
    await tester.pumpAndSettle();
    expect(find.textContaining('Page 1 of'), findsNothing);
    expect(top, findsOneWidget);
    await tester.tap(top);
    await tester.pumpAndSettle();
    expect(controller.offset, 0);
    expect(top, findsNothing);
    expect(find.byTooltip('Historical assignments'), findsOneWidget);
    await tester.tap(find.byTooltip('Historical assignments'));
    await tester.pumpAndSettle();
    expect(find.text('Historical assignments'), findsOneWidget);
    expect(requests, contains('/api/v1/audit-plans/historical-assignments'));
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Prepare plan'));
    await tester.pumpAndSettle();
    final editorRoute =
        ModalRoute.of(tester.element(find.text('Prepare plan')));
    expect(editorRoute, isA<MaterialPageRoute<String>>());
    expect(
        (editorRoute as MaterialPageRoute<String>).fullscreenDialog, isFalse);
    await tester.pageBack();
    await tester.pump();
    expect(editorRoute.animation!.status, AnimationStatus.reverse);
    await tester.pumpAndSettle();
    expect(find.text('Audit Plans'), findsOneWidget);
    expect(drafts, isEmpty);
    await tester.tap(find.byTooltip('Prepare plan'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('cycle')), 'Test cycle');
    await tester.tap(find.byKey(const ValueKey('Campus-0')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Main Campus').last);
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Covered unit'));
    await tester.tap(find.byKey(const ValueKey('Covered unit-0')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Engineering').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Save draft'));
    await tester.pumpAndSettle();
    expect(drafts.single['cycle'], 'Test cycle');
    expect(drafts.single['unitIds'], ['unit1']);
    expect(drafts.single['reviewerIds'], ['leader']);
    expect(drafts.single['requestId'], hasLength(36));
    expect(requests.where((s) => s == '/api/v1/audit-plans').length, 3);
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'IQA-123');
    await tester.pumpAndSettle();
    expect(find.text('1 plan'), findsOneWidget);
    expect(find.text('Library audit'), findsNothing);
    await tester.ensureVisible(find.text('Quality audit for engineering'));
    await tester.tap(find.text('Quality audit for engineering'));
    await tester.pumpAndSettle();
    expect(find.text('Plan overview'), findsOneWidget);
    await tester.tap(find.text('Audit Schedule'));
    await tester.pumpAndSettle();
    expect(find.text('Document review'), findsOneWidget);
    await tester.tap(find.text('Assignments'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('AUD-123'), 250,
        scrollable: find
            .descendant(
                of: find.byType(RefreshIndicator),
                matching: find.byType(Scrollable))
            .first);
    expect(find.text('Sample Auditor'), findsOneWidget);
    expect(requests, contains('/api/v1/audit-plans/plan1/assignments'));
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox.shrink());
  });
}
