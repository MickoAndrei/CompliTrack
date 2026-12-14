import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';

class SystemHealthStatus {
  static const serviceNames = [
    'Laravel',
    'Node.js Service',
    'MongoDB Cluster',
    'FCM Push Service',
    ...dashboardServiceNames,
  ];
  static const dashboardServiceNames = [
    'Laravel web application',
    'MongoDB',
    'Node.js realtime service',
    'Document storage',
    'ONLYOFFICE',
    'Mobile API',
  ];
  final Map<String, String> components;
  final String overall;
  final DateTime? checkedAt;
  final DatabaseHealthDetails? database;
  final String? error;

  const SystemHealthStatus({
    required this.components,
    this.overall = 'Unknown',
    this.checkedAt,
    this.database,
    this.error,
  });

  bool isFreshAt(DateTime now) {
    final checked = checkedAt;
    return checked != null &&
        !now.isBefore(checked.subtract(const Duration(seconds: 30))) &&
        !now.isAfter(checked.add(const Duration(minutes: 2)));
  }

  String overallAt(DateTime now) => isFreshAt(now) ? overall : 'Unknown';

  factory SystemHealthStatus.fromJson(Map<String, dynamic> json) {
    final rows = json['components'];
    final checkedAtRaw = json['checkedAt'];
    final checkedAt =
        checkedAtRaw != null ? DateTime.tryParse('$checkedAtRaw') : null;
    if (rows is! List) {
      throw const FormatException('Invalid system health response.');
    }
    final Map<String, String> components = {};
    for (final row in rows) {
      if (row is Map && row['name'] != null) {
        final name = row['name'].toString();
        final status = row['status'].toString();
        if (const [
          'Operational',
          'Unavailable',
          'Degraded',
          'Configured',
          'Not Configured',
          'Not monitored',
          'Unknown'
        ].contains(status)) {
          components[name] = status;
        } else {
          components[name] = 'Unknown';
        }
      }
    }
    for (final name in serviceNames) {
      components.putIfAbsent(name, () => 'Unknown');
    }
    final overall = json['overall'];
    final database = json['database'];
    return SystemHealthStatus(
      components: components,
      checkedAt: checkedAt,
      database:
          database is Map ? DatabaseHealthDetails.fromJson(database) : null,
      overall: const ['Operational', 'Degraded', 'Unavailable', 'Not monitored']
              .contains(overall)
          ? overall as String
          : 'Unknown',
    );
  }
}

class DatabaseHealthDetails {
  const DatabaseHealthDetails({
    this.allocatedBytes,
    this.capacityBytes,
    this.availableBytes,
    this.lastSuccessfulBackup,
    this.lastSuccessfulRestorationTest,
  });

  final int? allocatedBytes;
  final int? capacityBytes;
  final int? availableBytes;
  final DateTime? lastSuccessfulBackup;
  final DateTime? lastSuccessfulRestorationTest;

  factory DatabaseHealthDetails.fromJson(Map<dynamic, dynamic> json) {
    int? bytes(Object? value) => value is int && value >= 0 ? value : null;
    DateTime? date(Object? value) =>
        value is String ? DateTime.tryParse(value) : null;

    return DatabaseHealthDetails(
      allocatedBytes: bytes(json['allocatedBytes']),
      capacityBytes: bytes(json['capacityBytes']),
      availableBytes: bytes(json['availableBytes']),
      lastSuccessfulBackup: date(json['lastSuccessfulBackup']),
      lastSuccessfulRestorationTest:
          date(json['lastSuccessfulRestorationTest']),
    );
  }
}

class SystemHealthRepository {
  final Dio _dio;
  SystemHealthRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;

  Future<SystemHealthStatus> check() async {
    try {
      final response = await _dio.get(
        '/api/v1/system/dashboard/health',
        options: Options(
          receiveTimeout: const Duration(seconds: 10),
        ),
      );
      return SystemHealthStatus.fromJson(ApiResponse.object(response.data));
    } catch (error) {
      return SystemHealthStatus(
        components: {
          for (final name in SystemHealthStatus.serviceNames) name: 'Unknown'
        },
        error: switch (error) {
          DioException(
            response: Response(
              statusCode: 403,
              data: {'message': String message}
            )
          )
              when message.contains('roleId mismatch') =>
            'Another role is signed in. Sign in as Super Admin in this tab.',
          DioException(response: Response(statusCode: 403)) =>
            'System health requires an active Super Admin session.',
          DioException(response: Response(statusCode: 401)) =>
            'Your session expired. Sign in again.',
          DioException(response: Response(statusCode: 429)) =>
            'Too many health checks. Try again in a minute.',
          DioException(response: Response(:final statusCode)) =>
            'Health check failed (HTTP $statusCode). Try again.',
          DioException(
            type: DioExceptionType.receiveTimeout ||
                DioExceptionType.connectionTimeout
          ) =>
            'The health check timed out. Try again.',
          DioException() => 'Could not reach the health service.',
          FormatException() =>
            'The health service returned an invalid response.',
          _ => 'Unable to check system health. Try again.',
        },
      );
    }
  }
}
