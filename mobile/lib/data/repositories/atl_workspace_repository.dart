import 'package:dio/dio.dart';

import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/atl_dashboard_model.dart';

class AtlWorkspaceRepository {
  AtlWorkspaceRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

  final Dio _dio;

  Future<AtlDashboard> dashboard(String cycle) async {
    final response = await _dio.get(
      '/api/v1/admin/workspace',
      queryParameters: {'cycle': cycle},
    );
    return AtlDashboard.fromJson(ApiResponse.object(response.data));
  }
}
