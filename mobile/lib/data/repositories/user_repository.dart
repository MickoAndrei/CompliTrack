import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/user_model.dart';

typedef UserPage = ({
  List<UserModel> users,
  int currentPage,
  int lastPage,
  int total,
});

class UserRepository {
  final Dio _dio;

  UserRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;

  Future<List<UserModel>> getUsers({
    int? roleId,
    String? departmentId,
    String? responsibility,
    String? status,
    String? sortBy,
    String? sortDirection,
    String? search,
    int perPage = 20,
  }) async {
    final result = await getUsersPage(
      roleId: roleId,
      departmentId: departmentId,
      responsibility: responsibility,
      status: status,
      sortBy: sortBy,
      sortDirection: sortDirection,
      search: search,
      perPage: perPage,
    );
    return result.users;
  }

  Future<UserPage> getUsersPage({
    int? roleId,
    String? departmentId,
    String? responsibility,
    String? status,
    String? sortBy,
    String? sortDirection,
    String? search,
    int page = 1,
    int perPage = 20,
  }) async {
    final response = await _dio.get(
      '/api/v1/users',
      queryParameters: {
        if (roleId != null) 'roleId': roleId,
        if (departmentId != null) 'departmentId': departmentId,
        if (responsibility != null) 'responsibility': responsibility,
        if (status != null) 'status': status,
        if (sortBy != null) 'sortBy': sortBy,
        if (sortDirection != null) 'sortDirection': sortDirection,
        if (search != null && search.isNotEmpty) 'search': search,
        'page': page,
        'perPage': perPage,
      },
    );
    final users =
        ApiResponse.list(response.data).map(UserModel.fromJson).toList();
    final body = response.data;
    final meta = body is Map ? body['meta'] : null;
    int readMeta(String key, int fallback, {int minimum = 1}) {
      final value = meta is Map ? meta[key] : null;
      return value is int && value >= minimum ? value : fallback;
    }

    return (
      users: users,
      currentPage: readMeta('currentPage', page),
      lastPage: readMeta('lastPage', 1),
      total: readMeta('total', users.length, minimum: 0),
    );
  }

  Future<Map<String, dynamic>> getOptions() async {
    final response = await _dio.get('/api/v1/users/options');
    return response.data['options'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> getUserDetails(String userId) async {
    final response =
        await _dio.get('/api/v1/users/${Uri.encodeComponent(userId)}');
    return ApiResponse.object(response.data);
  }

  Future<Map<String, dynamic>> checkEmail(String email) async {
    final response = await _dio.post(
      '/api/v1/users/check-email',
      data: {'email': email},
    );
    return response.data as Map<String, dynamic>;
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
    List<Map<String, String>>? administrativeScopes,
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
        if (administrativeScopes != null)
          'administrativeScopes': administrativeScopes,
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
    List<Map<String, String>>? administrativeScopes,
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
        if (administrativeScopes != null)
          'administrativeScopes': administrativeScopes,
      },
    );
    return UserModel.fromJson(ApiResponse.object(response.data));
  }

  Future<bool> deactivateUser(String userId) async {
    final response = await _dio.delete('/api/v1/users/$userId');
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
