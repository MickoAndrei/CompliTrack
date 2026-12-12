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
    final posts = <Map<String, dynamic>>[];
    final queries = <Map<String, dynamic>>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (o, h) {
      queries.add(o.queryParameters);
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
              'canConcur': true,
              'recordVersion': 4,
              'timeline': [
                {'label': 'Issued', 'remarks': 'Check log'}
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
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home: CarRegisterScreen(
                repository: CarRegisterRepository(dio: dio)))));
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
    await tester.tap(find.text('Review concurrence'));
    await tester.pumpAndSettle();
    await tester.enterText(
        find.byType(TextFormField), 'Please provide the revised report.');
    await tester.tap(find.text('Return for clarification'));
    await tester.pumpAndSettle();
    expect(posts, isEmpty);
    await tester.tap(find.text('Confirm'));
    await tester.pumpAndSettle();
    expect(posts.single['decision'], 'return');
    expect(posts.single['version'], 4);
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('History'));
    await tester.tap(find.text('History'));
    await tester.pumpAndSettle();
    expect(find.text('Check log'), findsOneWidget);
  });
}
