import 'package:complitrack/core/services/mobile_telemetry.dart';
import 'dart:typed_data';
import 'package:complitrack/data/models/car_log.dart';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/car_register_repository.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/car_register_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<Uint8List?> fetchAvatar() async => null;
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 1, user: null);
}

void main() {
  test('CAR log saves PDF and protects spreadsheet cells', () async {
    final log = CarLog.fromJson({
      'headings': ['Reference', 'Issue'],
      'rows': [
        ['CAR-1', '=1+2']
      ]
    });
    expect(String.fromCharCodes(log.csv()), contains("'=1+2"));
    expect(String.fromCharCodes((await log.pdf()).take(4)), '%PDF');
  });
  testWidgets('ATL can filter CARs and inspect history at 320px',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.physicalSize = const Size(320, 780);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final dio = Dio();
    addTearDown(dio.close);
    final row = {
      '_id': 'abc',
      'formal': true,
      'carNo': 'CAR-101',
      'departmentName': 'Engineering',
      'official': {
        'Issue': 'Missing log',
        'Assigned To': 'Unit head',
        'Target Closed-Out Date': 'Dec 10, 2026'
      },
      'overdue': true,
      'statusLabel': 'In Progress',
      'verification': 'Not recorded'
    };
    var readyForClosure = false;
    final posts = <Map<String, dynamic>>[];
    final downloads = <String>[];
    final queries = <Map<String, dynamic>>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (o, h) {
      queries.add(o.queryParameters);
      if (o.path.endsWith('/download')) {
        downloads.add(o.path);
        h.resolve(
            Response(requestOptions: o, statusCode: 200, data: Uint8List(2)));
        return;
      }
      if (o.method == 'POST') {
        expect(o.path, '/api/v1/admin/cars/abc/concurrence');
        posts.add(o.data);
        h.resolve(Response(
            requestOptions: o, statusCode: 200, data: {'message': 'Saved'}));
        return;
      }
      final data = o.path.endsWith('/abc')
          ? {
              ...row,
              'canConcur': !readyForClosure,
              'canRecordClosure': readyForClosure,
              'submittedPlan': {'rootCause': 'Incomplete training'},
              'verificationHistory': [
                {'result': 'Pass', 'remarks': 'Verified correction'}
              ],
              'evidence': [
                {'name': 'Report.pdf', 'canDownload': false, 'id': 'private'},
                {'fileName': 'Review.pdf', 'id': 'review', 'canDownload': true},
                {'fileName': 'Scan.png', 'id': 'scan', 'canDownload': true}
              ],
              'recordVersion': 4,
              'timeline': [
                {
                  'label': 'Issued',
                  'actor': 'Alex Rivera',
                  'role': 'Auditor',
                  'at': '2026-12-13T12:28:12Z',
                  'remarks': 'Check log',
                  'state': 'completed'
                },
                for (var i = 0; i < 18; i++)
                  {
                    'label': 'Update $i',
                    'remarks': 'Action recorded',
                    'state': 'completed'
                  }
              ]
            }
          : {
              'summary': {'Open': 1, 'Overdue': 1},
              'records': o.queryParameters.containsKey('search')
                  ? [row]
                  : [
                      for (int i = 1; i <= 10; i++)
                        {...row, '_id': 'item-$i', 'carNo': 'CAR-$i'}
                    ],
              'total': o.queryParameters.containsKey('search') ? 1 : 11,
              'page': o.queryParameters['page'],
              'pages': o.queryParameters.containsKey('search') ? 1 : 2,
              'departments': []
            };
      if (o.queryParameters['page'] == 2) data['records'] = [row];
      h.resolve(
          Response(requestOptions: o, statusCode: 200, data: {'data': data}));
    }));
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    final telemetry = MobileTelemetry()..start(realtime: false);
    try {
      await tester.pumpWidget(Provider<MobileTelemetry?>.value(
          value: telemetry,
          child: ChangeNotifierProvider(
              create: (_) => AuthProvider(authRepository: _Auth()),
              child: MaterialApp(
                  home: CarRegisterScreen(
                      repository: CarRegisterRepository(dio: dio))))));
      await tester.pumpAndSettle();
      for (final label in ['In progress', 'Closed', 'Overdue', 'To verify']) {
        expect(tester.getTopLeft(find.text(label).first).dy,
            tester.getTopLeft(find.text('Open')).dy);
      }
      expect(find.text('11 records'), findsOneWidget);
      final top = find.byTooltip('Back to top');
      expect(top, findsNothing);
      final register = find.byType(ListView).first;
      await tester.scrollUntilVisible(find.text('CAR-101'), 400,
          scrollable: find
              .descendant(of: register, matching: find.byType(Scrollable))
              .first,
          maxScrolls: 25);
      await tester.pumpAndSettle();
      expect(queries.where((q) => q['page'] == 2), hasLength(1));
      expect(find.byTooltip('Next page'), findsNothing);
      await tester.tap(top);
      await tester.pumpAndSettle();
      expect(top, findsNothing);
      expect(find.text('Corrective Monitoring'), findsOneWidget);
      await tester.tap(find.text('Export CAR Log'));
      await tester.pumpAndSettle();
      expect(find.text('PDF'), findsOneWidget);
      expect(find.text('CSV'), findsOneWidget);
      Navigator.pop(tester.element(find.text('PDF')));
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextField), 'log');
      await tester.pump(const Duration(milliseconds: 350));
      await tester.pumpAndSettle();
      expect(find.text('1 record'), findsOneWidget);
      expect(queries.last['search'], 'log');
      await tester.tap(find.byTooltip('Filter CARs'));
      await tester.pumpAndSettle();
      final statusField =
          tester.getRect(find.widgetWithText(InputDecorator, 'All statuses'));
      await tester.tap(find.text('All statuses'));
      await tester.pumpAndSettle();
      final menu = find.byKey(const ValueKey('picker-options'));
      void checkRows() {
        final bounds = tester.getRect(menu);
        expect(bounds.left, closeTo(statusField.left, 0.1));
        expect(bounds.top, closeTo(statusField.bottom + 6, 0.1));
        final visible = find
            .descendant(of: menu, matching: find.byType(MenuItemButton))
            .evaluate()
            .map((e) => tester.getRect(find.byWidget(e.widget)))
            .where((rect) => bounds.overlaps(rect));
        expect(visible.length, 5);
        expect(visible.first.top, closeTo(bounds.top, 0.1));
        expect(visible.last.bottom, closeTo(bounds.bottom, 0.1));
      }

      checkRows();
      expect(find.text('Awaiting Verification').hitTestable(), findsOneWidget);
      await tester.drag(menu, const Offset(0, -133));
      await tester.pumpAndSettle();
      checkRows();
      await tester.drag(menu, const Offset(0, -500));
      await tester.pumpAndSettle();
      checkRows();
      await tester.tap(find.text('Legacy Closed').last);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Legacy Closed').first);
      await tester.pumpAndSettle();
      checkRows();
      await tester.tap(find.text('Legacy Closed').last);
      await tester.pumpAndSettle();
      expect(find.text('Records per page'), findsNothing);
      await tester.tap(find.text('Overdue only'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Apply filters'));
      await tester.pumpAndSettle();

      expect(queries.last['status'], 'closed');
      expect(queries.last['overdue'], '1');
      await tester.ensureVisible(find.text('CAR-101'));
      await tester.tap(find.text('CAR-101'));
      await tester.pumpAndSettle();
      expect(
          tester
              .getSize(find
                  .ancestor(
                      of: find.text('Review concurrence'),
                      matching: find.bySubtype<FilledButton>())
                  .first)
              .height,
          greaterThanOrEqualTo(48));
      await tester.tap(find.text('Review concurrence'));
      await tester.pumpAndSettle();
      expect(find.byTooltip('Cancel'), findsOneWidget);
      expect(find.text('At least 10 characters'), findsOneWidget);
      final primary =
          find.widgetWithText(FilledButton, 'Record ATL concurrence');
      final secondary =
          find.widgetWithText(OutlinedButton, 'Return for clarification');
      expect(tester.getRect(secondary).top - tester.getRect(primary).bottom,
          greaterThanOrEqualTo(10));
      await tester.tap(primary);
      await tester.pumpAndSettle();
      expect(find.text('Enter at least 10 characters.'), findsOneWidget);
      expect(posts, isEmpty);
      await tester.tap(find.byType(TextFormField));
      tester.view.viewInsets = const FakeViewPadding(bottom: 340);
      addTearDown(tester.view.resetViewInsets);
      await tester.pumpAndSettle();
      await tester.enterText(
          find.byType(TextFormField), 'Please provide the revised report.');
      await tester.pumpAndSettle();
      expect(find.text('Enter at least 10 characters.'), findsNothing);
      await tester.ensureVisible(secondary);
      await tester.pumpAndSettle();
      expect(tester.getRect(secondary).bottom, lessThanOrEqualTo(440));
      tester.view.resetViewInsets();
      await tester.pumpAndSettle();
      await tester.ensureVisible(primary);
      await tester.pumpAndSettle();
      await tester.tap(primary);
      await tester.pumpAndSettle();
      expect(find.text('Record ATL concurrence?'), findsOneWidget);
      expect(
          find.descendant(
              of: find.byType(Dialog),
              matching: find.text('Please provide the revised report.')),
          findsOneWidget);
      expect(tester.getSize(find.widgetWithText(FilledButton, 'Record')).height,
          greaterThanOrEqualTo(48));
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();
      expect(posts, isEmpty);
      expect(
          tester
              .widget<TextFormField>(find.byType(TextFormField))
              .controller!
              .text,
          'Please provide the revised report.');
      await tester.ensureVisible(secondary);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Return for clarification'));
      await tester.pumpAndSettle();
      expect(posts, isEmpty);
      expect(find.text('Return for clarification?'), findsOneWidget);
      await tester.tap(find.text('Return'));
      await tester.pumpAndSettle();
      expect(posts.single['decision'], 'return');
      expect(posts.single['version'], 4);
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
      expect(find.byType(ExpansionTile), findsNothing);
      expect(find.text('Assigned To'), findsOneWidget);
      await tester.ensureVisible(find.text('Plan'));
      await tester.tap(find.text('Plan'));
      await tester.pumpAndSettle();
      expect(find.text('Incomplete training'), findsOneWidget);
      await tester.fling(find.byType(TabBarView), const Offset(-240, 0), 800);
      await tester.pumpAndSettle();
      expect(find.text('Verified correction'), findsOneWidget);
      await tester.ensureVisible(find.text('Evidence'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Evidence'));
      await tester.pumpAndSettle();
      expect(find.text('Report.pdf'), findsOneWidget);
      expect(find.text('Evidence and responses'), findsOneWidget);
      expect(find.text('3 files'), findsOneWidget);
      expect(find.text('Restricted'), findsOneWidget);
      expect(find.text('PNG image'), findsOneWidget);
      expect(find.text('PDF document'), findsOneWidget);
      await tester.ensureVisible(find.text('Report.pdf'));
      await tester.tap(find.text('Report.pdf'));
      await tester.pumpAndSettle();
      expect(downloads, isEmpty);
      await tester.ensureVisible(find.text('Review.pdf'));
      await tester.tap(find.text('Review.pdf'));
      await tester.pumpAndSettle();
      expect(downloads, ['/api/v1/documents/review/download']);
      expect(find.byTooltip('Save evidence'), findsOneWidget);
      await tester.tap(find.byType(CloseButton));
      await tester.pumpAndSettle();
      await tester.ensureVisible(find.text('History'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('History'));
      await tester.pumpAndSettle();
      expect(find.text('Check log'), findsOneWidget);
      expect(find.bySemanticsLabel('Completed step'), findsNWidgets(19));
      expect(find.text('Status history'), findsOneWidget);
      expect(find.text('Alex Rivera'), findsOneWidget);
      expect(find.textContaining('Dec 13, 2026'), findsOneWidget);
      final historyList = find.byKey(const PageStorageKey('History'));
      await tester.fling(historyList, const Offset(0, -500), 1600);
      await tester.pumpAndSettle();
      expect(find.text('CAR-101').hitTestable(), findsNothing);
      expect(find.byTooltip('Back to top'), findsOneWidget);
      await tester.tap(find.byTooltip('Back to top'));
      await tester.pumpAndSettle();
      expect(find.text('CAR-101').hitTestable(), findsOneWidget);
      expect(find.text('Status history').hitTestable(), findsOneWidget);
      expect(find.byTooltip('Back to top'), findsNothing);
      readyForClosure = true;
      final count = queries.length;
      await tester.pump(const Duration(seconds: 20));
      await tester.pumpAndSettle();
      expect(queries.length, greaterThan(count));
      await tester.tap(find.text('Record official closure'));
      await tester.pumpAndSettle();
      final fields = find.byType(TextFormField);
      tester.widget<TextFormField>(fields.first).controller!.text =
          '2026-12-14';
      await tester.enterText(fields.at(1), 'Approval 123');
      await tester.enterText(fields.last, 'Closure verified by reviewer.');
      await tester.pumpAndSettle();
      final record = find.descendant(
          of: find.byType(BottomSheet),
          matching:
              find.widgetWithText(FilledButton, 'Record official closure'));
      await tester.ensureVisible(record);
      await tester.pumpAndSettle();
      await tester.tap(record);
      await tester.pumpAndSettle();
      for (final value in [
        'Record official closure?',
        'Actual close-out date',
        'Dec 14, 2026',
        'Signed approval reference',
        'Approval 123',
        'Closure remarks',
        'Closure verified by reviewer.'
      ]) {
        expect(
            find.descendant(
                of: find.byType(Dialog), matching: find.text(value)),
            findsOneWidget);
      }
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();
      expect(posts, hasLength(1));
      expect(tester.widget<TextFormField>(fields.at(1)).controller!.text,
          'Approval 123');
      await tester.tap(find.byTooltip('Cancel'));
      await tester.pumpAndSettle();

      expect(find.text('Check log'), findsOneWidget);
      expect(tester.takeException(), isNull);
    } finally {
      telemetry.dispose();
    }
  });
}
