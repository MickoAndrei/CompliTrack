import 'package:complitrack/data/repositories/super_admin_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('loads only technical dashboard metrics', () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    final paths = <String>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      paths.add(options.path);
      handler.resolve(Response(requestOptions: options, statusCode: 200, data: {
        'data': {
          'stats': {'totalUsers': 10, 'cetDepartments': 3},
          'userGrowth': [
            {'month': 'Jan 2026', 'count': 2}
          ],
        },
      }));
    }));
    final metrics = await SuperAdminRepository(dio: dio).getDashboardMetrics();
    expect(paths, ['/api/v1/system/dashboard']);
    expect(metrics.totalUsers, 10);
    expect(metrics.activeUsers, isNull);
    expect(metrics.inactiveAccounts, isNull);
    expect(metrics.totalDepts, 3);
    expect(metrics.userGrowth.single.count, 2);
  });

  test('rejects an invalid technical dashboard response', () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      handler.resolve(Response(
          requestOptions: options, statusCode: 200, data: {'data': {}}));
    }));
    await expectLater(SuperAdminRepository(dio: dio).getDashboardMetrics(),
        throwsFormatException);
  });

  test('handles missing userGrowth and num metrics gracefully', () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      handler.resolve(Response(requestOptions: options, statusCode: 200, data: {
        'data': {
          'stats': {'totalUsers': 15.0, 'activeUsers': 12, 'totalDepts': 5},
          'growthUnavailable': 'Account creation dates are incomplete.',
        },
      }));
    }));
    final metrics = await SuperAdminRepository(dio: dio).getDashboardMetrics();
    expect(metrics.totalUsers, 15);
    expect(metrics.activeUsers, 12);
    expect(metrics.inactiveAccounts, 3);
    expect(metrics.totalDepts, 5);
    expect(metrics.userGrowth, isEmpty);
  });
}
