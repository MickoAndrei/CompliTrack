import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';

class SystemHealthStatus {
  static const serviceNames = [
    'Laravel',
    'Node.js Service',
    'MongoDB Cluster',
    'FCM Push Service',
    'Laravel web application',
    'MongoDB',
    'Node.js realtime service',
    'Document storage',
    'ONLYOFFICE',
    'Mobile API',
  ];
  final Map<String, String> components;
  final DateTime? checkedAt;
  final String? error;

  const SystemHealthStatus({
    required this.components,
    this.checkedAt,
    this.error,
  });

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
    return SystemHealthStatus(components: components, checkedAt: checkedAt);
  }
}

class SystemHealthRepository {
  final Dio _dio;
  SystemHealthRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

  Future<SystemHealthStatus> check() async {
    try {
      final response = await _dio.get(
        '/api/v1/system/dashboard/health',
        options: Options(
          receiveTimeout: const Duration(seconds: 10),
          sendTimeout: const Duration(seconds: 10),
        ),
      );
      return SystemHealthStatus.fromJson(ApiResponse.object(response.data));
    } catch (_) {
      return SystemHealthStatus(
        components: {
          for (final name in SystemHealthStatus.serviceNames) name: 'Unknown'
        },
        error: 'Unable to check system health. Try again.',
      );
    }
  }
}
