import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/organization_registry_model.dart';

class OrganizationRepository {
  final Dio _dio;

  OrganizationRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

  Future<OrganizationRegistryModel> getRegistry() async {
    final response = await _dio.get('/api/v2/organizations');
    final map = ApiResponse.object(response.data);
    return OrganizationRegistryModel.fromJson(map);
  }

  Future<List<Map<String, dynamic>>> searchOrganizations({
    required String level,
    String? search,
    String? parentId,
    String? parentLevel,
    String? campusMode,
  }) async {
    final response = await _dio.get(
      '/api/v2/organizations/search',
      queryParameters: {
        'level': level,
        if (search != null && search.isNotEmpty) 'search': search,
        if (parentId != null && parentId.isNotEmpty) 'parentId': parentId,
        if (parentLevel != null && parentLevel.isNotEmpty) 'parentLevel': parentLevel,
        if (campusMode != null && campusMode.isNotEmpty) 'campusMode': campusMode,
      },
    );
    final map = ApiResponse.object(response.data);
    final data = map['data'];
    if (data is List) {
      return data.map((e) => Map<String, dynamic>.from(e)).toList();
    }
    return const [];
  }
}
