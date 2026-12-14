import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/super_admin_dashboard_model.dart';

class TechnicalDashboardMetrics {
  final int? totalUsers;
  final int? activeUsers;
  final int totalDepts;
  final List<UserGrowthData> userGrowth;

  int? get inactiveAccounts {
    final total = totalUsers;
    final active = activeUsers;
    if (total == null || active == null || active < 0 || active > total) {
      return null;
    }
    return total - active;
  }

  const TechnicalDashboardMetrics({
    required this.totalUsers,
    required this.activeUsers,
    required this.totalDepts,
    required this.userGrowth,
  });
}

class SuperAdminRepository {
  final Dio _dio;
  SuperAdminRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;

  Future<TechnicalDashboardMetrics> getDashboardMetrics() async {
    final response = await _dio.get('/api/v1/system/dashboard');
    final dashboard = ApiResponse.object(response.data);
    final stats = dashboard['stats'];
    final growth = dashboard['userGrowth'];
    if (stats is! Map) {
      throw const FormatException('Invalid technical dashboard response.');
    }
    final rawTotal = stats['totalUsers'];
    final totalUsers =
        rawTotal is num ? rawTotal.toInt() : int.tryParse('$rawTotal');
    final rawActive = stats['activeUsers'];
    final activeUsers =
        rawActive is num ? rawActive.toInt() : int.tryParse('$rawActive');
    final rawDepts = stats['cetDepartments'] ?? stats['totalDepts'];
    final totalDepts = rawDepts is num
        ? rawDepts.toInt()
        : int.tryParse('$rawDepts') ?? activeUsers ?? totalUsers ?? 0;

    final growthList = growth is List ? growth : const [];
    final userGrowth = growthList.map((row) {
      if (row is! Map) {
        throw const FormatException('Invalid user growth entry.');
      }
      return UserGrowthData.fromJson(Map<String, dynamic>.from(row));
    }).toList();

    return TechnicalDashboardMetrics(
      totalUsers: totalUsers,
      activeUsers: activeUsers,
      totalDepts: totalDepts,
      userGrowth: userGrowth,
    );
  }
}
