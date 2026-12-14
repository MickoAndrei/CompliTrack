import 'dart:convert';
import 'package:complitrack/presentation/widgets/car_history.dart';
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
  testWidgets(
      'Preview supporting copy and save a session with its selected DPM revision',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.physicalSize = const Size(390, 780);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final dio = Dio();
    addTearDown(dio.close);
    final saves = <Map<String, dynamic>>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      final Object data;
      switch (options.path) {
        case '/api/v1/audit-plans':
          data = {
            'canPrepare': true,
            'currentPreparer': {'id': 'atl', 'name': 'Team leader'},
            'campuses': [
              {'id': 'c', 'name': 'Main'}
            ],
            'units': [
              {'id': 'u', 'name': 'IT', 'campusId': 'c'}
            ],
            'auditors': [
              {'id': 'a', 'name': 'Reviewer'}
            ],
            'references': [
              {
                'revisionId': 'rev1',
                'referenceKind': 'dpm',
                'reference': 'DPM-IT',
                'title': 'Records',
                'revisionNumber': 2
              },
              {
                'revisionId': 'rev2',
                'referenceKind': 'standard',
                'title': 'ISO 9001',
                'revisionNumber': 1
              }
            ],
            'plans': [
              {
                'id': 'draft1',
                'canEdit': true,
                'inlinePreparation': true,
                'title': 'Draft plan',
                'plan': {
                  'status': 'draft',
                  'version': 1,
                  'header': {
                    'cycle': 'Test audit',
                    'iqaNumber': 'IQA-1',
                    'objectives': 'Verify records',
                    'scope': 'IT',
                    'criteria': 'Records policy',
                    'procedureReference': 'Procedure 1',
                    'campusIds': ['c'],
                    'unitIds': ['u'],
                    'scheduleStart': '2027-01-15',
                    'scheduleEnd': '2027-01-16',
                    'supportingAttachment': {'filename': 'copy.png'}
                  }
                }
              }
            ]
          };
        case '/api/v1/audit-plans/draft1/attachment/preview':
          data =
              base64Decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');
        case '/api/v1/audit-plans/team-options':
          data = {
            'auditors': [
              {
                'id': 'a',
                'name': 'Reviewer',
                'unitIds': ['u']
              }
            ]
          };
        case '/api/v1/audit-plans/draft1':
          saves.add(options.data);
          data = {'id': 'draft1', 'version': 2};
        default:
          throw StateError(options.path);
      }
      handler.resolve(
          Response(requestOptions: options, statusCode: 200, data: data));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home:
                AuditPlansScreen(repository: AuditPlanRepository(dio: dio)))));
    await tester.pumpAndSettle();
    Future<void> tap(String text) async {
      final target = find.text(text).last;
      await tester.ensureVisible(target);
      await tester.pumpAndSettle();
      await tester.tap(target);
      await tester.pumpAndSettle();
    }

    await tap('Edit draft');
    await tap('Preview file');
    expect(find.byType(InteractiveViewer), findsOneWidget);
    await tester.tap(find.byType(CloseButton));
    await tester.pumpAndSettle();
    expect(saves, isEmpty);
    await tap('Add audit session');
    expect(find.text('Process or area'), findsNothing);
    await tester.tap(find.byKey(const ValueKey('u')));
    await tester.pumpAndSettle();
    await tap('Reviewer');
    await tap('Select a DPM');
    expect(find.textContaining('ISO 9001'), findsNothing);
    await tap('Records');
    await tap('Start time');
    await tap('OK');
    await tap('End time');
    await tap('OK');
    await tap('Add session');
    expect(find.text('Records'), findsOneWidget);
    expect(find.text('DPM · DPM-IT · Rev. 2'), findsOneWidget);
    expect(find.text('08:00–09:00'), findsOneWidget);
    await tap('Add reference');
    expect(
        find.descendant(
            of: find.byType(BottomSheet), matching: find.text('Records')),
        findsNothing);
    await tap('ISO 9001');
    expect(find.text('ISO 9001'), findsOneWidget);
    await tester.ensureVisible(find.byTooltip('Remove ISO 9001'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Remove ISO 9001'));
    await tester.pumpAndSettle();
    expect(find.text('Records'), findsOneWidget);
    expect(find.text('ISO 9001'), findsNothing);
    await tap('Submit');
    expect(
        find.ancestor(
            of: find.text('Submit audit plan?'),
            matching: find.byType(BackdropFilter)),
        findsOneWidget);
    await tap('Cancel');
    expect(saves, isEmpty);
    expect(find.text('Submit audit plan?'), findsNothing);
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    await tap('Save draft and leave');
    expect(saves.single['referenceRevisionIds'], ['rev1']);
    final entry = saves.single['scheduleEntries'].single;
    expect(entry['controlledRevisionIds'], ['rev1']);
    expect(entry['processArea'], 'DPM-IT · Records · Revision 2');
    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('register retry replaces the timeout message while loading',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    final dio = Dio();
    addTearDown(dio.close);
    var attempts = 0;
    dio.interceptors
        .add(InterceptorsWrapper(onRequest: (options, handler) async {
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
                  'history': [
                    {
                      'decision': 'attached_supporting_copy',
                      'actorName': 'Plan author',
                      'at': '2026-12-14T02:45:00Z',
                      'remarks': 'Copy added.'
                    },
                    {'decision': 'save'},
                    {'decision': 'submit'},
                  ],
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
              {'id': 'unit1', 'name': 'Engineering', 'campusId': 'main'},
              {
                'id': 'unit2',
                'name': 'Agricultural and Biosystem Engineering',
                'campusId': 'main'
              }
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
                'statusLabel': 'In progress',
                'history': [
                  {
                    'action': 'published_assignment',
                    'at': '2026-12-13T04:19:00Z',
                    'actor': 'Team leader'
                  },
                  {
                    'action': 'add',
                    'actor': 'Assigned reviewer',
                    'notes': 'Check the revision log.'
                  },
                  {'action': 'evidence_reviewed'},
                  {'action': 'submit'},
                ],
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
    await tester.drag(
        find.byType(SingleChildScrollView).last, const Offset(0, -1600));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Submit'));
    await tester.pumpAndSettle();
    expect(find.text('Enter the audit title.').hitTestable(), findsOneWidget);
    expect(find.text('Enter the IQA number.'), findsOneWidget);
    expect(find.text('Select a start date.'), findsOneWidget);
    expect(find.text('Add at least one objective.'), findsOneWidget);
    expect(find.text('Scan or attach a supporting copy.'), findsOneWidget);
    await tester.enterText(find.byKey(const ValueKey('cycle')), 'Test cycle');
    await tester.pumpAndSettle();
    expect(find.text('Enter the audit title.'), findsNothing);
    expect(find.text('Enter the IQA number.'), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.text('Leave this audit plan?'), findsOneWidget);
    expect(find.byType(BackdropFilter), findsWidgets);
    await tester.tap(find.text('Keep editing'));
    await tester.pumpAndSettle();
    expect(find.text('Test cycle'), findsOneWidget);
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    await tester.tap(find.text('Save draft and leave'));
    await tester.pumpAndSettle();
    expect(find.text('Select a campus.'), findsOneWidget);
    expect(find.text('Test cycle'), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.tap(find.text('Leave without saving'));
    await tester.pumpAndSettle();
    expect(drafts, isEmpty);
    expect(find.text('Audit Plans'), findsOneWidget);
    await tester.tap(find.byTooltip('Prepare plan'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('cycle')), 'Test cycle');
    await tester.tap(find.byKey(const ValueKey('Campus-0')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Main Campus').last);
    await tester.pumpAndSettle();
    expect(find.text('Campus'), findsOneWidget);
    expect(find.text('Main Campus'), findsOneWidget);
    await tester.ensureVisible(find.text('Select unit'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('Covered unit-0')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Engineering').last);
    await tester.pumpAndSettle();

    expect(find.text('Covered unit'), findsOneWidget);
    expect(find.text('Engineering'), findsOneWidget);
    Future<void> revealAndTap(Finder target) async {
      await tester.ensureVisible(target);
      await tester.pumpAndSettle();
      await tester.tap(target);
      await tester.pumpAndSettle();
    }

    await revealAndTap(find.text('Add another unit'));
    await revealAndTap(find.text('Agricultural and Biosystem Engineering'));
    expect(find.text('2 selected'), findsOneWidget);
    expect(find.text('Add another unit'), findsNothing);
    await revealAndTap(
        find.byTooltip('Remove Agricultural and Biosystem Engineering'));
    expect(find.text('Engineering'), findsOneWidget);
    await tester.enterText(
        find.byKey(const ValueKey('objectives-0')), 'Verify records');
    await revealAndTap(find.text('Add objective'));
    await tester.enterText(
        find.byKey(const ValueKey('objectives-1')), 'Check approvals');
    await tester.enterText(find.byKey(const ValueKey('scope-0')), 'Old item');
    await revealAndTap(find.text('Add scope item'));
    await tester.enterText(find.byKey(const ValueKey('scope-1')), 'Purchasing');
    await revealAndTap(find.byTooltip('Remove scope item 1'));
    expect(find.text('Purchasing'), findsOneWidget);
    expect(find.text('Scan document'), findsOneWidget);
    await tester.tap(find.text('Save draft'));
    await tester.pumpAndSettle();
    expect(
        drafts.single['objectiveItems'], ['Verify records', 'Check approvals']);
    expect(drafts.single['scopeItems'], ['Purchasing']);
    expect(drafts.single['objectives'], 'Verify records\nCheck approvals');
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
    final history = find.text('Assignment history');
    await tester.ensureVisible(history);
    await tester.pumpAndSettle();
    await tester.tap(history);
    await tester.pumpAndSettle();
    expect(find.byType(CarTimelineMarker), findsNWidgets(4));
    for (final label in [
      'Assignment published',
      'Team leader',
      'Checklist item added',
      'Assigned reviewer',
      'Check the revision log.',
      'Evidence reviewed',
      'Audit submitted'
    ]) {
      expect(find.text(label), findsOneWidget);
    }
    await tester.tap(history);
    await tester.pumpAndSettle();
    expect(find.byType(CarTimelineMarker), findsNothing);
    await tester.tap(find.text('History'));
    await tester.pumpAndSettle();
    expect(find.byType(CarTimelineMarker), findsNWidgets(3));
    for (final label in [
      'Supporting copy attached',
      'Plan author',
      'Copy added.',
      'Plan saved',
      'Plan submitted'
    ]) {
      expect(find.text(label), findsOneWidget);
    }
    expect(find.textContaining('10:45:00 AM'), findsOneWidget);
    final browse = find.text('Browse assignment history');
    await tester.ensureVisible(browse);
    await tester.pumpAndSettle();
    await tester.tap(browse);
    await tester.pumpAndSettle();
    expect(find.text('Plan history'), findsNothing);
    expect(requests, contains('/api/v1/audit-plans/plan1/assignments'));
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox.shrink());
  });
}
