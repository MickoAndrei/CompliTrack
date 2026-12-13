import 'package:complitrack/presentation/screens/auditee/car_action_panel.dart';
import 'package:complitrack/core/services/mobile_telemetry.dart';
import 'package:provider/provider.dart';
import 'package:complitrack/data/models/compliance_check_model.dart';
import 'package:dio/dio.dart';
import 'package:complitrack/data/repositories/compliance_repository.dart';
import 'package:complitrack/data/models/audit_results_page.dart';
import 'package:complitrack/presentation/screens/auditee/my_findings_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

Future<void> tab(WidgetTester tester, String name) async {
  final label =
      find.descendant(of: find.byType(TabBar), matching: find.text(name));
  if (label.evaluate().isEmpty) {
    await tester.drag(find.byType(NestedScrollView), const Offset(0, -250));
    await tester.pumpAndSettle();
  }
  await tester.ensureVisible(label);
  await tester.pumpAndSettle();
  await tester.tap(label);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('Live refresh preserves scroll position and open result sections',
      (tester) async {
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    final service = MobileTelemetry()..start(realtime: false);
    try {
      await tester.binding.setSurfaceSize(const Size(320, 540));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final repo = _DetailsRepository();
      await tester.pumpWidget(Provider<MobileTelemetry?>.value(
          value: service,
          child: MaterialApp(
              home: AuditResultScreen(
                  item: AuditResultItem.fromJson({
                    'auditId': 'audit',
                    'requestId': 'request',
                    'checkId': 'check',
                    'result': 'non_compliant',
                    'carStatus': 'in_progress'
                  }),
                  repo: repo))));
      await tester.pumpAndSettle();
      await tab(tester, 'Plan');
      final position = tester
          .state<NestedScrollViewState>(find.byType(NestedScrollView))
          .outerController
          .position;
      position.jumpTo(position.maxScrollExtent);
      await tester.pumpAndSettle();
      final before = position.pixels;
      final plan = tester.element(find.text('Plan details'));
      final offsets = <double>[];
      position.addListener(() => offsets.add(position.pixels));
      expect(before, greaterThan(0));
      for (var count = 2; count <= 3; count++) {
        await tester.pump(const Duration(seconds: 20));
        await tester.pumpAndSettle();
        expect(repo.loads, count);
        expect(position.pixels, closeTo(before, 0.1));
        expect(offsets, everyElement(closeTo(before, 0.1)));
        expect(tester.element(find.text('Plan details')), same(plan));

        expect(find.text('Missing checklist'), findsOneWidget);
      }
      expect(service.counters['refreshError'], isNull);
      tester
          .widget<CarActionPanel>(
              find.byType(CarActionPanel, skipOffstage: false))
          .reload();
      await tester.pumpAndSettle();
      expect(position.pixels, closeTo(before, 0.1));
      expect(tester.element(find.text('Plan details')), same(plan));
      await tester.pumpWidget(const SizedBox());
    } finally {
      service.dispose();
    }
  });
  testWidgets('Linked request expands and actions stay separated at 320px',
      (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 640));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(MaterialApp(
        home: AuditResultScreen(
            item: AuditResultItem.fromJson({
              'auditId': 'audit',
              'requestId': 'request',
              'checkId': 'check',
              'result': 'non_compliant',
              'carStatus': 'open',
            }),
            repo: _DetailsRepository())));
    await tester.pumpAndSettle();
    expect(find.text('Target close-out'), findsOneWidget);
    expect(find.text('Next action'), findsOneWidget);
    expect(find.text('Pass / Fail / Action'), findsOneWidget);
    expect(find.text('Upload evidence'), findsOneWidget);
    expect(
        tester
            .getSize(find.ancestor(
                of: find.text('Upload evidence'),
                matching: find.bySubtype<FilledButton>()))
            .height,
        greaterThanOrEqualTo(48));
    await tab(tester, 'Verification');
    expect(find.text('Verified document'), findsOneWidget);
    await tab(tester, 'Evidence');
    await tester.ensureVisible(find.text('Evidence request'));
    await tester.pumpAndSettle();
    expect(find.text('Response Reviewed'), findsOneWidget);
    expect(find.text('Review the procedure'), findsNothing);
    await tester.tap(find.text('Evidence request'));
    await tester.pumpAndSettle();
    expect(find.text('Review the procedure'), findsOneWidget);
    await tab(tester, 'History');
    expect(find.text('Status history'), findsOneWidget);
    expect(find.text('Pending ATL Approval'), findsOneWidget);
    expect(find.text('Alex Rivera'), findsOneWidget);
    expect(find.text('Submitted for review.'), findsOneWidget);
    await tester.fling(find.byKey(const PageStorageKey('History')),
        const Offset(0, -500), 1600);
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Back to top'));
    await tester.pumpAndSettle();
    expect(find.byTooltip('Back to top'), findsNothing);
    expect(find.text('IQA-1').hitTestable(), findsOneWidget);
    expect(
        tester
            .state<NestedScrollViewState>(find.byType(NestedScrollView))
            .outerController
            .offset,
        0);
    expect(tester.takeException(), isNull);
  });

  AuditResultItem item(String result, String? status) =>
      AuditResultItem.fromJson({
        'code': 'IQA-2026-12345 · Item 12',
        'result': result,
        'carStatus': status,
        'checkId': '123',
        'subtitle':
            'Does the unit implement and maintain its documented procedures?',
        'carCode': 'CAR-2026-0003',
      });
  test('Decision is independent of CAR status', () {
    for (final s in [
      'open',
      'closed',
      'officially_closed',
      'atl_endorsed',
      'awaiting_verification',
      null
    ]) {
      final row = item('non_compliant', s);
      expect(row.decision, 'N — Non-Conformance');
    }
    expect(item('compliant', null).decision, 'C — Compliant');
    expect(item('observation', null).decision, 'O — Observation');
    expect(item('observation', null).statusLabel, 'None');
  });
  testWidgets('Narrow result cards keep both labels and open details',
      (tester) async {
    var opened = false;
    await tester.binding.setSurfaceSize(const Size(320, 640));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(MaterialApp(
        home: Scaffold(
            body: ListView(padding: const EdgeInsets.all(16), children: [
      AuditResultCard(
          item: item('non_compliant', 'officially_closed'),
          onTap: () => opened = true),
    ]))));
    expect(find.text('N — Non-Conformance'), findsOneWidget);
    expect(find.text('Corrective action: Officially closed'), findsOneWidget);
    await tester.tap(find.text('CAR-2026-0003'));
    expect(opened, isTrue);
    expect(tester.takeException(), isNull);
  });
  for (final reduced in [false, true]) {
    testWidgets('Result route opens and closes, reduced motion: $reduced',
        (tester) async {
      final record = AuditResultItem.fromJson({
        'code': 'IQA-42',
        'result': 'observation',
        'details': {'Criterion': 'Audit criterion'}
      });
      await tester.binding.setSurfaceSize(const Size(320, 640));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      await tester.pumpWidget(MaterialApp(
          home: MediaQuery(
              data: MediaQueryData(disableAnimations: reduced),
              child: Scaffold(
                  body: Builder(
                      builder: (context) => ListView(children: [
                            const SizedBox(height: 750),
                            AuditResultCard(
                                item: record,
                                onTap: () => AuditResultScreen.open(context,
                                    record, ComplianceRepository(dio: Dio()))),
                          ]))))));
      await tester.drag(find.byType(ListView), const Offset(0, -540));
      await tester.pumpAndSettle();
      final card = find.byType(AuditResultCard);
      final before = tester.getTopLeft(card);
      await tester.tap(card);
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 130));
      final screen = find.byType(AuditResultScreen);
      expect(tester.getTopLeft(screen).dx,
          reduced ? equals(0.0) : inExclusiveRange(0, 320));
      await tester.pumpAndSettle();
      expect(find.text('Audit Result Details'), findsOneWidget);
      expect(find.byType(BottomSheet), findsNothing);
      expect(tester.getTopLeft(screen), Offset.zero);
      await tester.tap(find.byType(BackButton));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 125));
      if (!reduced)
        expect(tester.getTopLeft(screen).dx, inExclusiveRange(0, 320));
      await tester.pumpAndSettle();
      expect(screen, findsNothing);
      expect(tester.getTopLeft(card), before);
      expect(tester.takeException(), isNull);
    });
  }
  testWidgets('Sort menu keeps the final option reachable above the safe area',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 380);
    tester.view.padding = const FakeViewPadding(bottom: 24);
    addTearDown(tester.view.reset);
    String? selected;
    await tester.pumpWidget(MaterialApp(
        home: Scaffold(
            body: Builder(
                builder: (context) => TextButton(
                    child: const Text('Sort'),
                    onPressed: () async {
                      selected = await showModalBottomSheet<String>(
                          context: context,
                          showDragHandle: true,
                          isScrollControlled: true,
                          useSafeArea: true,
                          builder: (_) =>
                              const AuditResultSortSheet(selected: 'recent'));
                    })))));
    await tester.tap(find.text('Sort'));
    await tester.pumpAndSettle();
    expect(find.byIcon(Icons.check_rounded), findsOneWidget);
    final last = find.text('CAR status (Z–A)');
    await tester.ensureVisible(last);
    await tester.pumpAndSettle();
    expect(tester.getBottomLeft(last).dy, lessThan(356));
    expect(find.byTooltip('Close sort menu').hitTestable(), findsOneWidget);
    await tester.tap(last);
    await tester.pumpAndSettle();
    expect(selected, 'status_desc');
    expect(tester.takeException(), isNull);
  });
}

class _DetailsRepository extends ComplianceRepository {
  _DetailsRepository() : super(dio: Dio());

  @override
  Future<Map<String, dynamic>> linkedRequest(
          String auditId, String requestId) async =>
      {
        'data': [
          {
            'status': 'reviewed',
            'statusLabel': 'Response Reviewed',
            'title': 'Procedure',
            'description': 'Review the procedure',
          }
        ]
      };

  @override
  Future<ComplianceCheckModel> getCheck(String id) async {
    loads++;
    return ComplianceCheckModel(
        carSummary: const {
          'checkCode': 'IQA-1',
          'departmentName': 'Engineering',
          'statusLabel': 'Corrective Action In Progress',
          'verification': 'Pass / Fail / Action',
          'official': {
            'Issue': 'Missing record',
            'Assigned To': 'Test User',
            'Target Closed-Out Date': 'Dec 14, 2026'
          }
        },
        timeline: List.generate(
            20,
            (i) => {
                  'label': i == 0 ? 'Pending ATL Approval' : 'Issued / Open',
                  'at': '2026-12-12T12:00:00Z',
                  'actor': i == 0 ? 'Alex Rivera' : 'Reviewer',
                  'remarks': i == 0 ? 'Submitted for review.' : 'Reviewed',
                  'state': 'completed'
                }),
        statusHistory: List.generate(
            20, (i) => {'status': 'open', 'timestamp': '2026-12-12T12:00:00Z'}),
        verificationHistory: const [
          {'remarks': 'Verified document'}
        ],
        part2: const {
          'rootCause': 'Missing checklist',
          'correctiveAction': 'Update procedure',
          'targetDate': '2026-12-15'
        },
        id: id,
        checkCode: 'IQA-1',
        departmentId: 'unit',
        auditorId: 'auditor',
        auditeeId: 'auditee',
        referenceStandard: 'ISO 9001',
        result: 'non_compliant',
        correctiveStatus: 'in_progress',
        auditeeStage: 'approved',
        planReview: const {'decision': 'approved'},
        createdAt: DateTime(2026));
  }

  int loads = 0;
}
