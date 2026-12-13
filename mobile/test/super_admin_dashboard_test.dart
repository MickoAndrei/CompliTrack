import 'package:complitrack/data/models/super_admin_dashboard_model.dart';
import 'package:complitrack/data/repositories/super_admin_repository.dart';
import 'package:complitrack/data/repositories/system_health_repository.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/super_admin/super_admin_dashboard_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 0, user: null);
}

class _Metrics implements SuperAdminRepository {
  @override
  Future<TechnicalDashboardMetrics> getDashboardMetrics() async =>
      TechnicalDashboardMetrics(
          totalUsers: 44,
          activeUsers: 43,
          totalDepts: 5,
          userGrowth: [
            for (final m in ['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'])
              UserGrowthData(month: '$m 2026', count: m == 'Dec' ? 44 : 0)
          ]);
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _Health implements SystemHealthRepository {
  bool failed = false;
  @override
  Future<SystemHealthStatus> check() async => failed
      ? const SystemHealthStatus(components: {}, error: 'Check failed')
      : SystemHealthStatus(components: {
          for (final n in SystemHealthStatus.dashboardServiceNames)
            n: 'Operational'
        }, overall: 'Operational', checkedAt: DateTime.now());
}

void main() {
  testWidgets(
      'Super Admin shows filter-free account and health panels at phone widths',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final health = _Health();
    tester.view.physicalSize = const Size(320, 710);
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home: SuperAdminDashboardScreen(
                repository: _Metrics(), healthRepository: health))));
    await tester.pumpAndSettle();
    expect(find.text('Total accounts'), findsOneWidget);
    expect(find.text('User Growth'), findsOneWidget);
    expect(find.text('Internal Quality Audit'), findsNothing);
    expect(find.text('System Health'), findsOneWidget);
    expect(tester.takeException(), isNull);
    tester.view.physicalSize = const Size(400, 724);
    await tester.pumpAndSettle();
    await tester.drag(find.byType(ListView), const Offset(0, -520));
    await tester.pumpAndSettle();
    expect(find.text('Database Overview'), findsOneWidget);
    expect(find.text('MongoDB connection'), findsOneWidget);
    await tester.drag(find.byType(ListView), const Offset(0, 680));
    await tester.pumpAndSettle();
    health.failed = true;
    await tester.tap(find.byTooltip('Check now'));
    await tester.pumpAndSettle();
    expect(find.text('Check failed'), findsOneWidget);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox());
  });
}
