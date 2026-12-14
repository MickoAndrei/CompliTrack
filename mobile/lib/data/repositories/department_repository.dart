import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/department_model.dart';

typedef DepartmentPage = ({
  List<DepartmentModel> departments,
  int currentPage,
  int lastPage,
  int total,
});

class DepartmentRepository {
  final Dio _dio;

  DepartmentRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;

  Future<Map<String, dynamic>> getOrganizationRegistry() async {
    final response = await _dio.get('/api/v1/organizations');
    return ApiResponse.object(response.data);
  }

  Future<void> registerOrganization({
    required String level,
    required String name,
    required String code,
    String? campusType,
    String? parentLevel,
    String? parentId,
    String? kind,
    String? clusterId,
    String? sourceReference,
  }) async {
    await _dio.post('/api/v1/organizations', data: {
      'level': level,
      'name': name,
      'code': code,
      if (campusType != null) 'campusType': campusType,
      if (parentLevel != null) 'parentLevel': parentLevel,
      if (parentId != null) 'parentId': parentId,
      if (kind != null) 'kind': kind,
      if (clusterId != null) 'clusterId': clusterId,
      if (sourceReference != null) 'sourceReference': sourceReference,
    });
  }

  Future<Map<String, Map<String, String>>> getOrganizationCatalog() async {
    final response = await _dio.get('/api/v1/organizations');
    final catalog = <String, Map<String, String>>{};
    final colleges = response.data['colleges'] as List? ?? [];
    for (final college in colleges.whereType<Map>()) {
      if (college['isActive'] != true) continue;
      final campus = '${college['campusName'] ?? ''}'
          .replaceFirst(RegExp(r'^USTP\s+', caseSensitive: false), '')
          .replaceFirst(RegExp(r'\s+Campus$', caseSensitive: false), '');
      final code = '${college['collegeCode'] ?? ''}';
      if (campus.isEmpty || code.isEmpty) continue;
      catalog.putIfAbsent(campus, () => {})[code] =
          '${college['collegeName'] ?? code}';
    }
    return catalog;
  }

  Future<List<DepartmentModel>> getDepartments({String? campus}) async {
    final departments = <DepartmentModel>[];
    var page = 1;
    while (true) {
      final result = await getDepartmentsPage(
        page: page,
        perPage: 100,
        campus: campus,
      );
      departments.addAll(result.departments);
      if (page >= result.lastPage) return departments;
      page++;
    }
  }

  Future<DepartmentPage> getDepartmentsPage({
    int page = 1,
    int perPage = 20,
    String? campus,
    String? search,
    String? status,
    String? sortBy,
    String? sortDirection,
  }) async {
    final response = await _dio.get(
      '/api/v1/departments',
      queryParameters: {
        'page': page,
        'perPage': perPage,
        if (campus != null && campus.isNotEmpty) 'campusName': campus,
        if (search != null && search.isNotEmpty) 'search': search,
        if (status != null && status.isNotEmpty) 'status': status,
        if (sortBy != null) 'sortBy': sortBy,
        if (sortDirection != null) 'sortDirection': sortDirection,
      },
    );
    final departments =
        ApiResponse.list(response.data).map(DepartmentModel.fromJson).toList();
    final meta = ApiResponse.object(response.data)['meta'];
    int readMeta(String key, int fallback, {int minimum = 1}) {
      final value = meta is Map ? int.tryParse('${meta[key]}') : null;
      return value != null && value >= minimum ? value : fallback;
    }

    return (
      departments: departments,
      currentPage: readMeta('currentPage', page),
      lastPage: readMeta('lastPage', 1),
      total: readMeta('total', departments.length, minimum: 0),
    );
  }

  Future<List<String>> getCampusNames() async {
    final catalog = await getOrganizationRegistry();
    final names = <String>{};
    for (final key in ['campuses', 'units']) {
      final records = catalog[key];
      if (records is! List) continue;
      for (final record in records.whereType<Map>()) {
        final name = record['campusName'];
        if (name is String && name.trim().isNotEmpty) names.add(name);
      }
    }
    return names.toList()..sort();
  }

  Future<bool> deleteDepartment(String id) async {
    final response = await _dio.delete('/api/v1/departments/$id');
    return response.statusCode == 200;
  }

  Future<DepartmentModel> createDepartment({
    required String departmentCode,
    required String departmentName,
    required String collegeName,
    required String campusName,
  }) async {
    final response = await _dio.post(
      '/api/v1/departments',
      data: {
        'departmentCode': departmentCode,
        'departmentName': departmentName,
        'collegeName': collegeName,
        'campusName': campusName,
      },
    );
    return DepartmentModel.fromJson(ApiResponse.object(response.data));
  }

  Future<DepartmentModel> updateDepartment(
    String id, {
    String? departmentName,
    String? collegeName,
    String? campusName,
    String? headUserId,
    bool clearHead = false,
  }) async {
    final response = await _dio.patch(
      '/api/v1/departments/$id',
      data: {
        if (departmentName != null) 'departmentName': departmentName,
        if (collegeName != null) 'collegeName': collegeName,
        if (campusName != null) 'campusName': campusName,
        if (headUserId != null) 'headUserId': headUserId,
        if (clearHead) 'headUserId': null,
      },
    );
    return DepartmentModel.fromJson(ApiResponse.object(response.data));
  }
}
