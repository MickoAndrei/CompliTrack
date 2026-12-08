import 'package:complitrack/data/repositories/system_health_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('reads all service states from the authenticated API v2 dashboard health endpoint',
      () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    var realtime = 'Operational';
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      expect(options.path, '/api/v2/system/dashboard/health');
      handler.resolve(Response(requestOptions: options, statusCode: 200, data: {
        'data': {
          'overall': 'Operational',
          'components': [
            {'name': 'Laravel web application', 'status': 'Operational', 'detail': 'OK'},
            {'name': 'Node.js realtime service', 'status': realtime, 'detail': 'OK'},
            {'name': 'MongoDB', 'status': 'Unavailable', 'detail': 'Down'},
          ],
          'database': {'allocatedBytes': 1024},
          'attention': [],
          'checkedAt': '2026-12-05T08:00:00Z',
          'validForSeconds': 120,
        },
      }));
    }));
    final repository = SystemHealthRepository(dio: dio);
    final status = await repository.check();
    expect(status.overall, 'Operational');
    expect(status.components.firstWhere((c) => c.name == 'Laravel web application').status, 'Operational');
    expect(status.components.firstWhere((c) => c.name == 'Node.js realtime service').status, 'Operational');
    expect(status.components.firstWhere((c) => c.name == 'MongoDB').status, 'Unavailable');
    expect(status.checkedAt, DateTime.utc(2026, 12, 5, 8));
    expect(status.error, isNull);
  });

  test('does not report services as down when the request fails', () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      handler.reject(DioException(
          requestOptions: options, type: DioExceptionType.connectionTimeout));
    }));
    final status = await SystemHealthRepository(dio: dio).check();
    expect(status.overall, 'Unavailable');
    expect(status.components, isEmpty);
    expect(status.error, isNotNull);
  });

  test('missing or unexpected component states remain unknown', () {
    final status = SystemHealthStatus.fromJson({
      'overall': 'Degraded',
      'components': [
        {'name': 'Laravel web application', 'status': 'unexpected_state'},
        {'name': 'MongoDB', 'status': 'Degraded'},
      ],
      'database': {},
      'checkedAt': '2026-12-05T08:00:00Z',
    });
    expect(status.components[0].status, 'Unknown');
    expect(status.components[1].status, 'Degraded');
  });
}
