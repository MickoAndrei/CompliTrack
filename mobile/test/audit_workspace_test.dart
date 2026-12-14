import 'package:archive/archive.dart';
import 'package:complitrack/presentation/screens/auditor/audit_item_editor.dart';
import 'package:complitrack/data/repositories/compliance_repository.dart';
import 'package:complitrack/presentation/screens/auditor/audit_workspace.dart';
import 'package:complitrack/presentation/screens/auditor/historical_checks.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  late Dio dio;
  late ComplianceRepository repo;
  late String state;
  String? carState;
  bool empty = false;
  var statuses = <String>[];
  late List<Map> posts;
  setUp(() {
    carState = null;
    statuses = [];
    empty = false;
    state = 'draft';
    posts = [];
    dio = Dio();
    repo = ComplianceRepository(dio: dio);
    dio.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
      if (r.path == '/api/v1/documents/doc/download') {
        h.resolve(Response<List<int>>(
            requestOptions: r,
            data: ZipEncoder().encode(Archive()
              ..addFile(ArchiveFile.bytes('word/document.xml',
                  '<p><t>Uploaded proof</t></p>'.codeUnits)))));
        return;
      }
      if (r.path.endsWith('compliance-checks')) {
        h.resolve(Response(requestOptions: r, data: {
          'meta': {'total': 1, 'lastPage': 1},
          'data': [
            {
              '_id': 'check',
              'checkCode': 'CHECK-22',
              'departmentId': 'd',
              'auditorId': 'a',
              'auditeeId': 'b',
              'referenceStandard': 'Reference',
              'result': 'compliant',
              'createdAt': '2026-12-10'
            }
          ]
        }));
        return;
      }
      expect(r.path, '/api/v1/auditor/audits/abc');
      if (r.method == 'POST') {
        posts.add(r.data);
        h.reject(DioException(
            requestOptions: r,
            response: Response(requestOptions: r, statusCode: 409)));
        return;
      }
      h.resolve(Response(requestOptions: r, data: {
        'data': {
          'assignment': {
            'id': 'abc',
            'code': 'AUD-1',
            'title': 'Records',
            'status': state,
            'label': state
          },
          'version': 7,
          'state': state,
          'references': <Map<String, dynamic>>[],
          'prepared': !empty,
          'canSubmit': !empty && statuses.isEmpty,
          'hasReviewer': true,
          'pendingRequests': statuses.length,
          'progress': <String, dynamic>{
            'total': 1,
            'evaluated': 1,
            'percent': 100,
            'C': 1
          },
          'items': [
            if (!empty)
              <String, dynamic>{
                'question': 'Records maintained?',
                'requests': [
                  for (final status in statuses) {'status': status}
                ],
                if (carState != null)
                  'car': {'code': 'CAR-1', 'status': carState},
                'reviewed': true,
                if (state == 'ready')
                  'evidence': [
                    {
                      'method': 'physical-original',
                      'reference': 'REF-01',
                      'signature': 'verified',
                      'notes': 'Signed copy'
                    },
                    if (carState != null)
                      {
                        'method': 'digital',
                        'archiveId': 'doc',
                        'requestId': 'req',
                        'reference': 'sample.docx'
                      },
                    {'method': 'restricted', 'notes': 'Reviewed in person'}
                  ],
                'canEdit': state == 'draft',
                'result': 'C',
                'remarks': 'Verified'
              }
          ]
        }
      }));
    }));
  });
  tearDown(() => dio.close());
  Future<void> show(WidgetTester tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 740);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(
        MaterialApp(home: AuditWorkspace(repository: repo, id: 'abc')));
    await tester.pumpAndSettle();
  }

  testWidgets('readiness distinguishes waiting from review at 320px',
      (tester) async {
    statuses = ['requested', 'needs_information', 'response_submitted'];
    await show(tester);
    await tester.scrollUntilVisible(find.text('Submit for review'), 180);
    expect(
        find.text('Item 1 · Waiting for 2 auditee responses'), findsOneWidget);
    expect(find.text('Item 1 · Review 1 response'), findsOneWidget);
    expect(find.textContaining('Missing'), findsNothing);
    expect(
        tester
            .widget<FilledButton>(
                find.widgetWithText(FilledButton, 'Submit for review'))
            .onPressed,
        isNull);
  });
  testWidgets('waiting alone requires no auditor action', (tester) async {
    statuses = ['requested'];
    await show(tester);
    await tester.scrollUntilVisible(find.text('Submit for review'), 180);
    expect(
        find.text('Item 1 · Waiting for 1 auditee response'), findsOneWidget);
    expect(find.textContaining('Item 1 · Review'), findsNothing);
  });
  testWidgets(
      'evaluation decisions stay on one row and update the finding and CAR actions',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 740);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(const MaterialApp(
        home: AuditItemEditor(
            action: 'evaluate',
            item: {'question': 'Is the register signed?'},
            references: [])));
    expect(find.text('Select an option'), findsNothing);
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.text('Select a decision.'), findsOneWidget);
    final y = tester.getCenter(find.text('N')).dy;
    for (final code in ['N', 'C', 'O']) {
      expect(tester.getCenter(find.text(code)).dy, y);
      await tester.tap(find.text(code));
      await tester.pumpAndSettle();
      expect(find.text('Select a decision.'), findsNothing);
      expect(find.text(decisions[code]!), findsOneWidget);
      expect(
          find.text('Draft CAR'), code == 'N' ? findsOneWidget : findsNothing);
      expect(find.text('Finding'), code == 'C' ? findsNothing : findsOneWidget);
      expect(tester.takeException(), isNull);
    }
  });
  testWidgets('locked snapshots hide changes', (tester) async {
    state = 'accepted';
    await show(tester);
    expect(find.text('Final Results'), findsOneWidget);
    expect(find.text('1. Records maintained?'), findsOneWidget);
    expect(find.text('Add checklist'), findsNothing);
    expect(find.text('Submit for review'), findsNothing);
    expect(posts, isEmpty);
  });
  testWidgets('edit uses current version and conflict requires reload',
      (tester) async {
    await show(tester);
    await tester.tap(find.text('Edit question'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).first, 'New question');
    await tester.ensureVisible(find.text('Save'));
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(posts.single['version'], 7);
    expect(posts.single['item'], 0);
    expect(posts.single['question'], 'New question');
    expect(find.text('Reload'), findsOneWidget);
    expect(find.text('Audit saved.'), findsNothing);
  });
  testWidgets('evidence notes and evaluations use the assigned item',
      (tester) async {
    state = 'returned';
    await show(tester);
    await tester.tap(find.text('Record evidence'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Select an option'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Restricted evidence'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).last, 'Review notes');
    await tester.ensureVisible(find.text('Save'));
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(posts.single['method'], 'restricted');
    await tester.tap(find.text('Reload'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Revise evaluation'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(posts.last['action'], 'evaluate');
    expect(posts.last['result'], 'C');
    expect(posts.last['item'], 0);
  });
  for (final status in [
    'proposed',
    'open',
    'pending_official_closure',
    'officially_closed'
  ]) {
    testWidgets('Checklist file preview and submission with $status CAR',
        (tester) async {
      state = 'ready';
      carState = status;
      await show(tester);
      expect(find.text('Preview auditee file'), findsOneWidget);
      if (status == 'open') {
        await tester.ensureVisible(find.text('Preview auditee file'));
        await tester.tap(find.text('Preview auditee file'));
        await tester.pumpAndSettle();
        expect(find.text('sample.docx'), findsOneWidget);
        expect(find.text('Uploaded proof'), findsOneWidget);
        expect(find.text('I reviewed this evidence'), findsNothing);
        await tester.tap(find.byType(CloseButton));
        await tester.pumpAndSettle();
      }
      await tester.scrollUntilVisible(find.text('Submit for review'), 200,
          scrollable: find.byType(Scrollable).first);
      final button = tester.widget<FilledButton>(
          find.widgetWithText(FilledButton, 'Submit for review'));
      expect(button.onPressed != null, status == 'officially_closed');
      expect(posts, isEmpty);
    });
  }
  testWidgets('evidence is grouped and Add checklist fits its label',
      (tester) async {
    state = 'ready';
    await show(tester);
    expect(find.text('Evidence (2)'), findsOneWidget);
    expect(find.text('Signed copy'), findsOneWidget);
    expect(find.text('Reviewed in person'), findsOneWidget);
    final button = find.widgetWithText(OutlinedButton, 'Add checklist');
    await tester.scrollUntilVisible(button, 150);
    await tester.pumpAndSettle();
    expect(tester.getSize(button).width, lessThan(260));
    await tester.tap(button);
    await tester.pumpAndSettle();
    expect(find.text('Question'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
  testWidgets('empty draft separates checklist actions at phone widths',
      (tester) async {
    empty = true;
    await show(tester);
    for (final width in [320.0, 390.0]) {
      tester.view.physicalSize = Size(width, 740);
      await tester.pumpAndSettle();
      final add =
          tester.getRect(find.widgetWithText(OutlinedButton, 'Add checklist'));
      expect(find.text('Mark ready'), findsNothing);
      expect(
          add.top -
              tester.getBottomLeft(find.text('No checklist items yet.')).dy,
          greaterThanOrEqualTo(12));

      expect(add.height, greaterThanOrEqualTo(48));

      expect(tester.takeException(), isNull);
    }
  });
  testWidgets('submission can be cancelled', (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 640));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await show(tester);
    await tester.scrollUntilVisible(find.text('Submit for review'), 180);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Submit for review'));
    await tester.pumpAndSettle();
    expect(find.byType(BackdropFilter), findsWidgets);
    expect(find.text('Submit for review?'), findsOneWidget);
    expect(find.textContaining('Editing will be locked'), findsOneWidget);
    final submit = find.descendant(
        of: find.byType(Dialog),
        matching: find.widgetWithText(FilledButton, 'Submit for review'));
    expect(tester.getSize(submit).height, greaterThanOrEqualTo(48));
    expect(tester.getBottomLeft(submit).dy,
        lessThan(tester.getTopLeft(find.text('Cancel')).dy));
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(posts, isEmpty);
  });
  testWidgets('historical records display in app', (tester) async {
    await tester
        .pumpWidget(MaterialApp(home: HistoricalChecks(repository: repo)));
    await tester.pumpAndSettle();
    expect(find.text('CHECK-22'), findsOneWidget);
    expect(find.text('Reference'), findsOneWidget);
  });
  for (final action in ['edit', 'evidence']) {
    testWidgets('$action searches pinned DPMs and saves exact selections',
        (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(390, 750);
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      Map<String, dynamic>? result;
      await tester.pumpWidget(MaterialApp(
          home: Builder(
              builder: (context) => Scaffold(
                  body: TextButton(
                      onPressed: () async {
                        result = await Navigator.of(context)
                            .push<Map<String, dynamic>>(MaterialPageRoute(
                                builder: (_) => AuditItemEditor(
                                        action: action,
                                        item: const {
                                          'question': 'Check records',
                                          'criteria': 'Policy',
                                          'referenceRevisionIds': ['id1']
                                        },
                                        references: [
                                          for (var i = 1; i <= 8; i++)
                                            {
                                              'id': 'id$i',
                                              'label': 'DPM-ENV-00$i · R1'
                                            }
                                        ])));
                      },
                      child: const Text('Open'))))));
      await tester.tap(find.text('Open'));
      await tester.pumpAndSettle();
      expect(find.byType(InputChip), findsOneWidget);
      if (action == 'evidence') {
        await tester.tap(find.text('Select an option'));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Restricted evidence'));
        await tester.pumpAndSettle();
        await tester.enterText(
            find.byType(TextFormField).last, 'Inspected records');
      }
      final field = find.byType(TextField).last;
      await tester.ensureVisible(field);
      await tester.tap(field);
      await tester.pumpAndSettle();
      expect(find.byType(ListTile).hitTestable().evaluate().length,
          inInclusiveRange(1, 5));
      await tester.enterText(field, 'env-008');
      await tester.pumpAndSettle();
      expect(find.byType(ListTile), findsOneWidget);
      await tester.tap(find.text('DPM-ENV-008 · R1'));
      await tester.pumpAndSettle();
      expect(find.byType(InputChip), findsNWidgets(2));
      await tester.ensureVisible(find.text('Save'));
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();
      expect(result?['referenceRevisionIds'], ['id1', 'id8']);
      expect(tester.takeException(), isNull);
    });
  }
  testWidgets('question and evidence close using regular route dismissal',
      (tester) async {
    await show(tester);
    for (final label in ['Edit question', 'Record evidence']) {
      await tester.tap(find.text(label));
      await tester.pumpAndSettle();
      final close = find.byType(CloseButton);
      expect(
          (ModalRoute.of(tester.element(close))! as PageRoute).fullscreenDialog,
          isFalse);
      await tester.tap(close);
      await tester.pump(const Duration(milliseconds: 50));
      expect(close, findsOneWidget);
      await tester.pumpAndSettle();
      expect(close, findsNothing);
      expect(posts, isEmpty);
    }
  });
}
