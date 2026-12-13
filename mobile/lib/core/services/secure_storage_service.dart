import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class SecureStorageService {
  final FlutterSecureStorage _storage;

  SecureStorageService({FlutterSecureStorage? storage})
      : _storage = storage ??
            FlutterSecureStorage(
              webOptions:
                  kIsWeb ? webOptionsFor(Uri.base) : WebOptions.defaultOptions,
            );

  // Local preview tabs can represent different roles on the same origin.
  static WebOptions webOptionsFor(Uri origin) =>
      const {'localhost', '127.0.0.1', '::1'}.contains(origin.host)
          ? const WebOptions(useSessionStorage: true)
          : WebOptions.defaultOptions;

  static const String _keyToken = 'auth_token';
  static const String _keyRoleId = 'user_role_id';
  static const String _keyUserId = 'user_id';
  static const String _keyUser = 'auth_user';

  Future<void> saveToken(String token) async {
    await _storage.write(key: _keyToken, value: token);
  }

  Future<String?> getToken() async {
    return await _storage.read(key: _keyToken);
  }

  Future<void> saveRoleId(int roleId) async {
    await _storage.write(key: _keyRoleId, value: roleId.toString());
  }

  Future<int?> getRoleId() async {
    final val = await _storage.read(key: _keyRoleId);
    if (val != null) {
      return int.tryParse(val);
    }
    return null;
  }

  Future<void> saveUserId(String userId) async {
    await _storage.write(key: _keyUserId, value: userId);
  }

  Future<String?> getUserId() async {
    return await _storage.read(key: _keyUserId);
  }

  Future<void> saveUser(String userJson) async {
    await _storage.write(key: _keyUser, value: userJson);
  }

  Future<String?> getUser() async {
    return await _storage.read(key: _keyUser);
  }

  Future<void> clearAll() async {
    await _storage.deleteAll();
  }
}
