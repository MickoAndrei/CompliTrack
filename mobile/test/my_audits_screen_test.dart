import 'package:complitrack/data/repositories/compliance_repository.dart';
import 'package:complitrack/presentation/screens/auditor/checks_list_screen.dart';
import 'package:complitrack/presentation/widgets/admin_totals.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/models/user_model.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 2, user: null);
}

void main() {
  testWidgets(
      'My audits loads web content, filters, feedback and extra pages at 320px',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 730);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final dio = Dio();
    addTearDown(dio.close);
    final requests = <Map<String, dynamic>>[];
    const unit = '123456789012345678901234';
    dio.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
      expect(r.path, '/api/v1/auditor/audits');
      final q = r.queryParameters;
      requests.add(q);
      final page = q['page'];
      final empty = q['search'] == 'none';
      final submitted = page == 2;
      h.resolve(Response(requestOptions: r, data: {
        'summary': {
          'total': 2,
          'inProgress': 1,
          'awaitingReview': 1,
          'completed': 0
        },
        'departments': [
          {'id': unit, 'name': 'Dean’s Office'}
        ],
        'audits': {
          'total': empty ? 0 : 2,
          'last_page': empty ? 1 : 2,
          'current_page': page,
          'data': [
            if (!empty)
              {
                'id': 'a$page',
                'code': 'IQA-2026-0$page',
                'title': 'Management and Operations Review',
                'status': submitted ? 'submitted' : 'returned',
                'label': submitted
                    ? 'Submitted — Awaiting ATL Review'
                    : 'Returned for Revision',
                'awaitingAtl': true,
                'department': 'Information Technology',
                'scheduled': 'Dec 18, 2026',
                'cycle': '2026',
                'process': 'Operations',
                'scope': 'Records',
                'objectives': 'Evaluate processes',
                'referenceCount': 2,
                'preparationStatus': 'ready',
                'progress': {'percent': 50, 'total': 4, 'evaluated': 2},
                'feedback': {'notes': 'Check evidence', 'at': 'Dec 10, 2026'},
                'action':
                    submitted ? 'View Submission' : 'Review Feedback & Revise'
              }
          ]
        }
      }));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home:
                ChecksListScreen(repository: ComplianceRepository(dio: dio)))));
    await tester.pumpAndSettle();
    expect(find.byType(AdminTotal), findsNWidgets(4));
    expect(find.text('2 records'), findsOneWidget);
    expect(find.byTooltip('Historical Compliance Records'), findsOneWidget);
    final list = find.byType(Scrollable).first;
    Future<void> reveal(String label) async {
      await tester.scrollUntilVisible(find.text(label), 180, scrollable: list);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    }

    await reveal('Scope and objectives');
    await tester.tap(find.text('Scope and objectives'));
    await tester.pumpAndSettle();
    expect(find.text('Evaluate processes'), findsOneWidget);
    expect(find.text('2 of 4 · 50%'), findsOneWidget);
    await reveal('Check evidence');
    await reveal('Load more audits (1 of 2)');
    await tester.tap(find.text('Load more audits (1 of 2)'));
    await tester.pumpAndSettle();
    expect(requests.last['page'], 2);
    await reveal('Awaiting Audit Team Leader Review');
    await tester.tap(find.byTooltip('Back to top'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Filter audits'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('All departments & offices'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Dean’s Office'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Apply filters'));
    await tester.pumpAndSettle();
    expect(requests.last['departmentId'], unit);
    await tester.tap(find.text('Draft'));
    await tester.pumpAndSettle();
    expect(requests.last['status'], 'draft');
    expect(requests.last['page'], 1);
    await tester.enterText(find.byType(TextField), 'none');
    await tester.pump(const Duration(milliseconds: 350));
    await tester.pumpAndSettle();
    expect(find.text('No matching audits'), findsOneWidget);
    await tester.tap(find.text('Clear filters'));
    await tester.pumpAndSettle();
    expect(requests.last.keys, unorderedEquals(['page', 'perPage']));
    expect(tester.takeException(), isNull);
  });
}
