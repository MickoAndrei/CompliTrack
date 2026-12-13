import 'package:dio/dio.dart';

import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';

class AuditReviewRepository {
  AuditReviewRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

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

  Future<Map<String, dynamic>> detail(String id) async {
    final response = await _dio
        .get('/api/v1/admin/audit-reviews/${Uri.encodeComponent(id)}');
    return ApiResponse.object(response.data);
  }
}
