import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';

class SystemHealthComponent {
  final String name;
  final String status;
  final String detail;

  const SystemHealthComponent({
    required this.name,
    required this.status,
    required this.detail,
  });

  factory SystemHealthComponent.fromJson(Map<String, dynamic> json) {
    final rawStatus = json['status'] as String? ?? 'Unknown';
    const validStates = ['Operational', 'Degraded', 'Unavailable', 'Unknown', 'Not monitored', 'Not configured'];
    final status = validStates.contains(rawStatus) ? rawStatus : 'Unknown';
    return SystemHealthComponent(
      name: json['name'] as String? ?? 'Service',
      status: status,
      detail: json['detail'] as String? ?? '',
    );
  }
}

class SystemHealthStatus {
  final String overall;
  final List<SystemHealthComponent> components;
  final Map<String, dynamic> database;
  final List<dynamic> attention;
  final DateTime? checkedAt;
  final int validForSeconds;
  final String? error;

  const SystemHealthStatus({
    required this.overall,
    required this.components,
    required this.database,
    this.attention = const [],
    this.checkedAt,
    this.validForSeconds = 120,
    this.error,
  });

  factory SystemHealthStatus.fromJson(Map<String, dynamic> json) {
    final rows = json['components'];
    final checkedAt = DateTime.tryParse('${json['checkedAt']}');
    if (rows is! List) {
      throw const FormatException('Invalid system health response components.');
    }
    return SystemHealthStatus(
      overall: json['overall'] as String? ?? 'Unknown',
      components: rows.map((r) => SystemHealthComponent.fromJson(r is Map ? Map<String, dynamic>.from(r) : {})).toList(),
      database: json['database'] is Map ? Map<String, dynamic>.from(json['database']) : {},
      attention: json['attention'] is List ? json['attention'] as List : const [],
      checkedAt: checkedAt,
      validForSeconds: json['validForSeconds'] is int ? json['validForSeconds'] as int : 120,
    );
  }
}

class SystemHealthRepository {
  final Dio _dio;
  SystemHealthRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

  Future<SystemHealthStatus> check() async {
    try {
      final response = await _dio.get(
        '/api/v2/system/dashboard/health',
        options: Options(
          receiveTimeout: const Duration(seconds: 10),
          sendTimeout: const Duration(seconds: 10),
        ),
      );
      return SystemHealthStatus.fromJson(ApiResponse.object(response.data));
    } catch (_) {
      return SystemHealthStatus(
        overall: 'Unavailable',
        components: const [],
        database: const {},
        error: 'Telemetry unavailable',
      );
    }
  }
}
