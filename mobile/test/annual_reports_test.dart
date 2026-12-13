import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/models/annual_report.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/repositories/report_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/reports_view_screen.dart';
import 'package:complitrack/presentation/screens/admin/annual_report_pdf.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 1, user: null);
  @override
  Future<Uint8List?> fetchAvatar() async => null;
}

Map<String, dynamic> sample(String? plan) => {
      'year': DateTime.now().year,
      'planId': plan,
      'generatedAt': '2026-12-01T00:00:00Z',
      'scope': 'Working analytics',
      'plans': [
        {'id': '123', 'title': 'December audit'}
      ],
      'rows': [
        {
          'unit': 'Office of Quality Assurance and Continuous Improvement',
          'assigned': 4,
          'accepted': 3,
          'C': 2,
          'N': 1,
          'O': 5,
          'compliance': 66.7
        },
        {'unit': 'IT', 'compliance': null}
      ]
    };

void main() {
  setUp(() =>
      dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost'));
  test('accepted results weight compliance and PDF builds', () async {
    final report = AnnualReport.fromJson(sample(null));
    expect(report.rate, '66.7%');
    expect(report.completion, 0.75);
    expect(AnnualReport.fromJson(sample(null)..['rows'] = []).rate,
        'Not yet assessed');
    expect(
        String.fromCharCodes((await annualReportPdf(report)).take(4)), '%PDF');
  });
  testWidgets('annual reports at 320px use scoped plan filters and unit views',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 800);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final dio = Dio();
    addTearDown(dio.close);
    final plans = <String?>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (request, handler) {
      expect(request.queryParameters['annual'], 1);
      final plan = request.queryParameters['planId'] as String?;
      plans.add(plan);
      handler.resolve(Response(
          requestOptions: request,
          statusCode: 200,
          data: {'data': sample(plan)}));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home: ReportsViewScreen(repository: ReportRepository(dio: dio)))));
    await tester.pumpAndSettle();
    expect(find.text('75.0%'), findsOneWidget);
    expect(find.text('Not yet assessed'), findsOneWidget);
    Future<void> tap(Finder finder) async {
      await tester.tap(finder);
      await tester.pumpAndSettle();
    }

    await tap(find.byTooltip('Filter reports'));
    await tap(find.text('All authorized plans'));
    await tap(find.text('December audit'));
    await tap(find.text('Apply filters'));
    expect(plans, [null, '123']);
    await tester.ensureVisible(find.text('Audit Lifecycle'));
    await tester.pumpAndSettle();
    await tap(find.text('Audit Lifecycle'));
    expect(find.text('In progress'), findsWidgets);
    await tester.ensureVisible(find.byTooltip('Export report'));
    await tester.pumpAndSettle();
    await tap(find.byTooltip('Export report'));
    expect(find.text('Export CSV'), findsOneWidget);
    expect(find.text('Printable PDF'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
