import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import '../models/user_model.dart';
import '../../core/network/api_client.dart';
import '../../core/services/secure_storage_service.dart';

class AuthRepository {
  final ApiClient _apiClient;
  final SecureStorageService _storageService;

  AuthRepository({
    ApiClient? apiClient,
    SecureStorageService? storageService,
  })  : _apiClient = apiClient ?? ApiClient.shared,
        _storageService = storageService ?? SecureStorageService();

  Future<List<String>> profileAssignment(String userId) async {
    final response = await _apiClient.dio.get('/api/v1/auth/me');
    final profile = UserModel.fromJson(_requireMap(response.data['user']));
    if (profile.id != userId) throw const FormatException('Profile changed');
    return [
      if (profile.departmentName != null) profile.departmentName!,
      profile.officeName
    ];
  }

  Future<({String token, UserModel user})?> login({
    required String email,
    required String password,
  }) async {
    final response = await _apiClient.dio.post(
      '/api/v1/auth/login',
      data: {
        'email': email,
        'password': password,
      },
    );
    final body = _requireMap(response.data);
    final token = body['token'];
    final userJson = body['user'];
    if (token is! String ||
        token.isEmpty ||
        userJson is! Map<String, dynamic>) {
      throw const FormatException(
          'The login response is missing its token or user.');
    }

    final user = UserModel.fromJson(userJson);
    await _storageService.saveToken(token);
    await _storageService.saveRoleId(user.roleId);
    await _storageService.saveUserId(user.id);
    await _storageService.saveUser(jsonEncode(user.toJson()));

    return (token: token, user: user);
  }

  Future<void> logout() async {
    try {
      await _apiClient.dio.post('/api/v1/auth/logout');
    } finally {
      await _storageService.clearAll();
    }
  }

  Future<Uint8List?> fetchAvatar() async {
    try {
      final response = await _apiClient.dio.get<List<int>>(
        '/api/v1/auth/avatar',
        options: Options(responseType: ResponseType.bytes),
      );
      return response.data == null ? null : ApiClient.bytes(response.data!);
    } on DioException catch (error) {
      if (error.response?.statusCode == 404) return null;
      rethrow;
    }
  }

  Future<void> uploadAvatar({
    required Uint8List bytes,
    required String filename,
  }) async {
    await _apiClient.dio.post(
      '/api/v1/auth/avatar',
      data: FormData.fromMap({
        'avatar': MultipartFile.fromBytes(bytes, filename: filename),
      }),
    );
  }

  Future<String> updateFullName(String fullName) async {
    final response = await _apiClient.dio.patch(
      '/api/v1/auth/profile',
      data: {'fullName': fullName},
    );
    final body = _requireMap(response.data);
    final profile = _requireMap(body['data']);
    final savedName = profile['fullName'];
    if (savedName is! String || savedName.isEmpty) {
      throw const FormatException('The profile response is missing its name.');
    }
    return savedName;
  }

  Future<void> cacheUser(UserModel user) =>
      _storageService.saveUser(jsonEncode(user.toJson()));

  Future<void> requestPasswordReset(String email) async {
    await _apiClient.dio.post(
      '/api/v1/auth/forgot-password',
      data: {'email': email},
    );
  }

  Future<void> resetPassword({
    required String email,
    required String token,
    required String password,
  }) async {
    await _apiClient.dio.post(
      '/api/v1/auth/reset-password',
      data: {
        'email': email,
        'token': token,
        'password': password,
        'password_confirmation': password,
      },
    );
  }

  Future<void> changePassword({
    required String currentPassword,
    required String newPassword,
  }) async {
    await _apiClient.dio.patch(
      '/api/v1/auth/password',
      data: {
        'currentPassword': currentPassword,
        'password': newPassword,
        'password_confirmation': newPassword,
      },
    );
  }

  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async {
    final token = await _storageService.getToken();
    if (token == null || token.isEmpty) {
      await _storageService.clearAll();
      return (token: null, roleId: null, user: null);
    }
    final (roleId, savedUser, userId) = await (
      _storageService.getRoleId(),
      _storageService.getUser(),
      _storageService.getUserId()
    ).wait;
    if (roleId == null || roleId < 0 || roleId > 3) {
      await _storageService.clearAll();
      return (token: null, roleId: null, user: null);
    }

    try {
      UserModel user;
      if (savedUser != null && savedUser.isNotEmpty) {
        final decoded = jsonDecode(savedUser);
        if (decoded is! Map<String, dynamic>) {
          throw const FormatException('The saved session user is invalid.');
        }
        user = UserModel.fromJson(decoded);
      } else {
        // Migrate sessions created before the user profile was cached locally.
        final response = await _apiClient.dio.get('/api/v1/auth/me');
        final body = _requireMap(response.data);
        final userJson = body['data'] ?? body['user'];
        if (userJson is! Map<String, dynamic>) {
          throw const FormatException(
              'The session response is missing its user.');
        }
        user = UserModel.fromJson(userJson);
        await _storageService.saveUser(jsonEncode(user.toJson()));
      }
      if (user.roleId != roleId || user.id != userId) {
        await _storageService.clearAll();
        return (token: null, roleId: null, user: null);
      }
      return (token: token, roleId: roleId, user: user);
    } on FormatException {
      await _storageService.clearAll();
      rethrow;
    } on DioException catch (error) {
      // A network failure during startup must not erase a valid local session.
      if (error.response?.statusCode == 401) {
        await _storageService.clearAll();
        return (token: null, roleId: null, user: null);
      }
      return (token: token, roleId: roleId, user: null);
    }
  }

  Map<String, dynamic> _requireMap(dynamic value) {
    if (value is Map<String, dynamic>) return value;
    throw const FormatException('The server returned an invalid response.');
  }
}
