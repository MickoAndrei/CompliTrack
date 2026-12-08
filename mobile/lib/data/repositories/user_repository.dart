import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/user_model.dart';

class UserDirectoryResult {
  final List<UserModel> users;
  final Map<String, dynamic> meta;
  final Map<String, dynamic>? summary;
  final Map<String, dynamic>? options;

  const UserDirectoryResult({
    required this.users,
    required this.meta,
    this.summary,
    this.options,
  });
}

class UserRepository {
  final Dio _dio;

  UserRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

  Future<UserDirectoryResult> getUsersPaged({
    int? roleId,
    String? departmentId,
    String? responsibility,
    String? status,
    String? search,
    int page = 1,
    int perPage = 20,
    bool management = false,
    bool includeSummary = false,
    bool includeOptions = false,
  }) async {
    final response = await _dio.get(
      '/api/v2/users',
      queryParameters: {
        if (roleId != null) 'roleId': roleId,
        if (departmentId != null && departmentId.isNotEmpty) 'departmentId': departmentId,
        if (responsibility != null && responsibility.isNotEmpty) 'responsibility': responsibility,
        if (status != null && status.isNotEmpty) 'status': status,
        if (search != null && search.isNotEmpty) 'search': search,
        'page': page,
        'perPage': perPage,
        'management': management ? 1 : 0,
        'includeSummary': includeSummary ? 1 : 0,
        'includeOptions': includeOptions ? 1 : 0,
      },
    );

    final data = response.data;
    final map = ApiResponse.object(data);
    final rawList = map['data'] ?? data;
    final users = rawList is List
        ? rawList.map((item) => UserModel.fromJson(item is Map ? Map<String, dynamic>.from(item) : throw const FormatException('Invalid user entry.'))).toList()
        : <UserModel>[];
    final meta = map['meta'] is Map ? Map<String, dynamic>.from(map['meta']) : <String, dynamic>{};
    final summary = map['summary'] is Map ? Map<String, dynamic>.from(map['summary']) : null;
    final options = map['options'] is Map ? Map<String, dynamic>.from(map['options']) : null;

    return UserDirectoryResult(
      users: users,
      meta: meta,
      summary: summary,
      options: options,
    );
  }

  Future<List<UserModel>> getUsers({
    int? roleId,
    String? search,
    int perPage = 20,
    bool management = false,
  }) async {
    final result = await getUsersPaged(
      roleId: roleId,
      search: search,
      perPage: perPage,
      management: management,
    );
    return result.users;
  }

  Future<UserModel> getUser(String id) async {
    final response = await _dio.get('/api/v2/users/$id');
    return UserModel.fromJson(ApiResponse.object(response.data));
  }

  Future<Map<String, dynamic>> getOptions() async {
    final response = await _dio.get('/api/v2/users/options');
    return response.data['options'] as Map<String, dynamic>;
  }

  Future<UserModel> createUser({
    required String fullName,
    required String email,
    required int roleId,
    String? departmentId,
    String? officeName,
    List<String>? assignedDepartmentIds,
    String? archiveResponsibility,
    List<String>? archiveUnitIds,
    List<String>? archiveCollegeIds,
    String? archiveCluster,
  }) async {
    final response = await _dio.post(
      '/api/v1/users',
      data: {
        'fullName': fullName,
        'email': email,
        'roleId': roleId,
        if (departmentId != null) 'departmentId': departmentId,
        if (officeName != null && officeName.isNotEmpty)
          'officeName': officeName,
        if (assignedDepartmentIds != null)
          'assignedDepartmentIds': assignedDepartmentIds,
        if (archiveResponsibility != null && archiveResponsibility.isNotEmpty)
          'archiveResponsibility': archiveResponsibility,
        if (archiveUnitIds != null) 'archiveUnitIds': archiveUnitIds,
        if (archiveCollegeIds != null) 'archiveCollegeIds': archiveCollegeIds,
        if (archiveCluster != null && archiveCluster.isNotEmpty)
          'archiveCluster': archiveCluster,
      },
    );
    return UserModel.fromJson(ApiResponse.object(response.data));
  }

  Future<UserModel> updateUser(
    String userId, {
    String? fullName,
    String? email,
    int? roleId,
    String? departmentId,
    String? officeName,
    List<String>? assignedDepartmentIds,
    String? archiveResponsibility,
    List<String>? archiveUnitIds,
    List<String>? archiveCollegeIds,
    String? archiveCluster,
  }) async {
    final response = await _dio.patch(
      '/api/v1/users/$userId',
      data: {
        if (fullName != null) 'fullName': fullName,
        if (email != null) 'email': email,
        if (roleId != null) 'roleId': roleId,
        if (departmentId != null) 'departmentId': departmentId,
        if (officeName != null) 'officeName': officeName,
        if (assignedDepartmentIds != null)
          'assignedDepartmentIds': assignedDepartmentIds,
        if (archiveResponsibility != null)
          'archiveResponsibility': archiveResponsibility,
        if (archiveUnitIds != null) 'archiveUnitIds': archiveUnitIds,
        if (archiveCollegeIds != null) 'archiveCollegeIds': archiveCollegeIds,
        if (archiveCluster != null) 'archiveCluster': archiveCluster,
      },
    );
    return UserModel.fromJson(ApiResponse.object(response.data));
  }

  Future<bool> deactivateUser(String userId) async {
    final response =
        await _dio.delete('/api/v1/users/$userId');
    return response.statusCode == 200;
  }

  Future<bool> reactivateUser(String userId) async {
    final response = await _dio.post('/api/v1/users/$userId/reactivate');
    return response.statusCode == 200;
  }

  Future<bool> resetPassword(String userId) async {
    final response = await _dio.post('/api/v1/users/$userId/reset-password');
    return response.statusCode == 200;
  }
}
