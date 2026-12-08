import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/super_admin_dashboard_model.dart';

class SuperAdminRepository {
  final Dio _dio;
  SuperAdminRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

  Future<SuperAdminDashboardModel> getDashboardMetrics() async {
    final response = await _dio.get('/api/v2/system/dashboard');
    final data = ApiResponse.object(response.data);
    return SuperAdminDashboardModel.fromJson(data);
  }
}
