import 'package:complitrack/data/models/auditor_dashboard_model.dart';
import 'package:complitrack/data/repositories/compliance_repository.dart';
import 'package:complitrack/presentation/screens/auditor/auditor_dashboard_screen.dart';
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

Map<String, dynamic> payload(bool empty) => {
      'auditFilter': {
        'selected': empty ? 'all' : 'first',
        'options': [
          {'value': 'first', 'label': 'First cycle'},
          {'value': 'all', 'label': 'All audits'}
        ]
      },
      'data': {
        'assignedAudits': empty ? 0 : 4,
        'pendingChecks': empty ? 0 : 7,
        'openCars': empty ? 0 : 1,
        'closedCars': empty ? 0 : 2,
        'overdueCars': 0,
        'awaitingVerificationCars': 0,
        'assignmentStatuses': {
          'accepted': empty ? 0 : 1,
          'returned': empty ? 0 : 3
        },
        'checklistResults': {
          'N': empty ? 0 : 1,
          'C': empty ? 0 : 4,
          'O': empty ? 0 : 2
        }
      },
      'changes': [
        if (!empty)
          {
            'id': 'a',
            'url': '/audits/a',
            'code': 'A1',
            'label': 'returned',
            'at': '2026-08-20T00:00:00Z'
          }
      ],
      'dashboardAssignments': [
        if (!empty)
          {
            'id': 'a',
            'title': 'Quality audit',
            'code': 'A1',
            'department': 'Engineering',
            'status': 'returned',
            'progress': {'percent': 65}
          }
      ],
    };
void main() {
  test('rates exclude observations and handle empty cycles', () {
    final d = AuditorDashboard.fromJson(payload(false));
    expect(d.compliance, '80.0%');
    expect(d.completion, '25.0% completed');
    expect(d.closure, '66.7%');
    final empty = AuditorDashboard.fromJson(payload(true));
    expect(empty.compliance, '—');
    expect(empty.closure, '—');
    expect(empty.completion, 'Not yet assigned');
  });
  testWidgets(
      'auditor uses scoped metrics, changes cycle and shows assignment details',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(390, 730);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final dio = Dio();
    addTearDown(dio.close);
    final requests = <String>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
      expect(r.path, '/api/v1/auditor/metrics');
      requests.add(r.queryParameters['cycle'] as String);
      h.resolve(
          Response(requestOptions: r, data: payload(requests.last == 'all')));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home: AuditorDashboardScreen(
                repository: ComplianceRepository(dio: dio)))));
    await tester.pumpAndSettle();
    expect(find.text('Auditor Dashboard'), findsOneWidget);
    for (final width in [390.0, 320.0]) {
      tester.view.physicalSize = Size(width, 730);
      await tester.pumpAndSettle();
      final metrics = find.byType(AdminTotal);
      expect(metrics, findsNWidgets(4));
      expect(
          tester.getRect(metrics.first).top, tester.getRect(metrics.last).top);
      expect(tester.getRect(metrics.last).right, lessThanOrEqualTo(width));
    }
    final list = find.byType(Scrollable).first;
    for (final text in [
      '25.0% completed',
      '80.0%',
      '66.7%',
      'Awaiting verification',
      'A1 returned',
      '65%',
      'Revise'
    ]) {
      await tester.scrollUntilVisible(find.text(text), 160, scrollable: list);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    }
    await tester.scrollUntilVisible(find.text('First cycle'), -250,
        scrollable: list);
    await tester.pumpAndSettle();
    await tester.tap(find.text('First cycle'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('All audits').last);
    await tester.pumpAndSettle();
    expect(requests, ['latest', 'all']);
    expect(find.text('Not yet assigned'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
