import 'compliance_repository.dart';
import 'car_register_repository.dart';
import 'package:dio/dio.dart';

import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';

class AuditReviewRepository {
  AuditReviewRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;

  final Dio _dio;

  Future<Map<String, dynamic>> queue({
    required String status,
    required int page,
    Map<String, String> filters = const {},
    CancelToken? cancelToken,
  }) async {
    final response = await _dio.get('/api/v1/admin/audit-reviews',
        queryParameters: {
          ...filters,
          'status': status,
          'page': page,
          'perPage': 10
        },
        cancelToken: cancelToken);
    return ApiResponse.object(response.data);
  }

  ComplianceRepository get files => ComplianceRepository(dio: _dio);
  CarRegisterRepository get cars => CarRegisterRepository(dio: _dio);

  Future<void> save(
      String id, String operation, Map<String, dynamic> payload) async {
    await _dio.post(
        '/api/v1/admin/audit-reviews/${Uri.encodeComponent(id)}/$operation',
        data: payload);
  }

  Future<Map<String, dynamic>> detail(String id) async {
    final response = await _dio
        .get('/api/v1/admin/audit-reviews/${Uri.encodeComponent(id)}');
    return ApiResponse.object(response.data);
  }
}
