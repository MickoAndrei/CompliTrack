import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/super_admin_dashboard_model.dart';

class TechnicalDashboardMetrics {
  final int totalUsers;
  final int totalDepts;
  final List<UserGrowthData> userGrowth;

  const TechnicalDashboardMetrics({required this.totalUsers, required this.totalDepts, required this.userGrowth});
}

class SuperAdminRepository {
  final Dio _dio;
  SuperAdminRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

  Future<TechnicalDashboardMetrics> getDashboardMetrics() async {
    final response = await _dio.get('/api/v1/system/dashboard');
    final dashboard = ApiResponse.object(response.data);
    final stats = dashboard['stats'];
    final growth = dashboard['userGrowth'];
    if (stats is! Map || stats['totalUsers'] is! int || stats['cetDepartments'] is! int || growth is! List) {
      throw const FormatException('Invalid technical dashboard response.');
    }
    return TechnicalDashboardMetrics(
      totalUsers: stats['totalUsers'] as int,
      totalDepts: stats['cetDepartments'] as int,
      userGrowth: growth.map((row) {
        if (row is! Map) throw const FormatException('Invalid user growth entry.');
        return UserGrowthData.fromJson(Map<String, dynamic>.from(row));
      }).toList(),
    );
  }
}
