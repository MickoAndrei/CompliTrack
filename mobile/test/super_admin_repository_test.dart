import 'package:complitrack/data/repositories/super_admin_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('loads technical dashboard metrics via API v2 contract', () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    final paths = <String>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      paths.add(options.path);
      handler.resolve(Response(requestOptions: options, statusCode: 200, data: {
        'data': {
          'stats': {'totalUsers': 12, 'activeUsers': 11, 'pendingActivation': null},
          'userGrowth': [{'month': 'Jun 2026', 'count': 2}],
          'growthUnavailable': null,
          'recentTechnicalActivity': [{'label': 'Signed in', 'at': '2026-12-05T08:00:00Z'}],
          'generatedAt': '2026-12-05T08:00:00Z',
        },
      }));
    }));
    final metrics = await SuperAdminRepository(dio: dio).getDashboardMetrics();
    expect(paths, ['/api/v2/system/dashboard']);
    expect(metrics.totalUsers, 12);
    expect(metrics.activeUsers, 11);
    expect(metrics.userGrowth.single.count, 2);
    expect(metrics.recentTechnicalActivity.single.label, 'Signed in');
  });

  test('rejects an invalid technical dashboard response', () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      handler.resolve(Response(requestOptions: options, statusCode: 200, data: {'data': {}}));
    }));
    await expectLater(SuperAdminRepository(dio: dio).getDashboardMetrics(), throwsFormatException);
  });
}
