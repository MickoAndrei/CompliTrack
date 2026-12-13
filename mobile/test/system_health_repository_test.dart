import 'package:complitrack/core/services/secure_storage_service.dart';
import 'package:complitrack/data/repositories/system_health_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('local Flutter previews isolate credentials by browser tab', () {
    for (final origin in [
      'http://localhost:8080',
      'http://127.0.0.1:8080',
      'http://[::1]:8080'
    ]) {
      expect(
          SecureStorageService.webOptionsFor(Uri.parse(origin))
              .useSessionStorage,
          isTrue);
    }
    expect(
        SecureStorageService.webOptionsFor(
                Uri.parse('https://portal.example.org'))
            .useSessionStorage,
        isFalse);
  });

  test(
      'a role mismatch explains the required sign-in without reporting an outage',
      () async {
    final dio = Dio();
    addTearDown(dio.close);
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, h) {
      h.reject(DioException(
          requestOptions: req,
          response: Response(requestOptions: req, statusCode: 403, data: {
            'message': 'You do not have permission (roleId mismatch).'
          })));
    }));
    final status = await SystemHealthRepository(dio: dio).check();
    expect(status.error, contains('Sign in as Super Admin'));
    expect(status.components.values, everyElement('Unknown'));
    expect(status.database, isNull);
  });
  test('reads all service states from the authenticated dashboard endpoint',
      () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    var realtime = 'Operational';
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      expect(options.path, '/api/v1/system/dashboard/health');
      handler.resolve(Response(requestOptions: options, statusCode: 200, data: {
        'data': {
          'components': [
            {'name': 'Laravel', 'status': 'Operational'},
            {'name': 'Node.js Service', 'status': realtime},
            {'name': 'MongoDB Cluster', 'status': 'Unavailable'},
            {'name': 'FCM Push Service', 'status': 'Not Configured'},
          ],
          'overall': 'Degraded',
          'checkedAt': '2026-11-18T08:00:00Z',
          'database': {
            'allocatedBytes': 1048576,
            'capacityBytes': null,
            'availableBytes': null,
            'lastSuccessfulBackup': '2026-11-17T08:00:00Z',
            'lastSuccessfulRestorationTest': null,
          },
        },
      }));
    }));
    final repository = SystemHealthRepository(dio: dio);
    final status = await repository.check();
    expect(status.components['Laravel'], 'Operational');
    expect(status.components['Node.js Service'], 'Operational');
    expect(status.components['MongoDB Cluster'], 'Unavailable');
    expect(status.components['FCM Push Service'], 'Not Configured');
    expect(status.checkedAt, DateTime.utc(2026, 11, 18, 8));
    expect(status.database?.allocatedBytes, 1048576);
    expect(status.database?.capacityBytes, isNull);
    expect(status.database?.availableBytes, isNull);
    expect(
        status.database?.lastSuccessfulBackup, DateTime.utc(2026, 11, 17, 8));
    expect(status.database?.lastSuccessfulRestorationTest, isNull);
    expect(status.overallAt(DateTime.utc(2026, 11, 18, 8, 1)), 'Degraded');
    expect(status.overallAt(DateTime.utc(2026, 11, 18, 8, 3)), 'Unknown');
    expect(status.error, isNull);
    realtime = 'Unavailable';
    expect((await repository.check()).components['Node.js Service'],
        'Unavailable');
  });

  test('does not report services as down when the request fails', () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      handler.reject(DioException(
          requestOptions: options, type: DioExceptionType.connectionTimeout));
    }));
    final status = await SystemHealthRepository(dio: dio).check();
    expect(status.components.values, everyElement('Unknown'));
    expect(status.checkedAt, isNull);
    expect(status.error, isNotNull);
  });

  test('missing or unexpected component states remain unknown', () {
    final status = SystemHealthStatus.fromJson({
      'components': [
        {'name': 'Laravel', 'status': 'unexpected'},
        {'name': 'FCM Push Service', 'status': 'Configured'},
      ],
      'checkedAt': '2026-11-18T08:00:00Z',
    });
    expect(status.components['Laravel'], 'Unknown');
    expect(status.components['MongoDB Cluster'], 'Unknown');
    expect(status.components['FCM Push Service'], 'Configured');
  });

  test('handles null or missing checkedAt gracefully', () {
    final status = SystemHealthStatus.fromJson({
      'components': [
        {'name': 'Laravel', 'status': 'Operational'},
      ],
    });
    expect(status.components['Laravel'], 'Operational');
    expect(status.checkedAt, isNull);
  });
}
