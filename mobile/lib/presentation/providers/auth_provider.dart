import 'dart:typed_data';
import 'package:flutter/material.dart';
import '../../core/services/avatar_cache.dart';
import '../../core/services/push_notifications.dart';
import '../../data/models/user_model.dart';
import '../../data/repositories/auth_repository.dart';

class AuthProvider extends ChangeNotifier {
  final AuthRepository _authRepository;

  final PushNotifications? push;

  AuthProvider({AuthRepository? authRepository, this.push})
      : _authRepository = authRepository ?? AuthRepository() {
    _avatarCache = AvatarCache(load: _authRepository.fetchAvatar);
    _initSession();
  }

  bool _isLoggedIn = false;
  int _roleId = -1;
  UserModel? _currentUser;
  bool _isInitializing = true;
  int _avatarVersion = 0;
  late final AvatarCache _avatarCache;

  Future<Uint8List?> loadAvatar() => _avatarCache.load();

  bool get isLoggedIn => _isLoggedIn;
  int get roleId => _roleId;
  UserModel? get currentUser => _currentUser;
  bool get isInitializing => _isInitializing;
  Future<List<String>> profileAssignment(String userId) =>
      _authRepository.profileAssignment(userId);
  int get avatarVersion => _avatarVersion;

  void refreshAvatar() {
    _avatarCache.clear();
    _avatarVersion++;
    notifyListeners();
  }

  Future<void> _initSession() async {
    try {
      final session = await _authRepository.getSavedSession();
      _isLoggedIn = session.token != null && session.roleId != null;
      if (_isLoggedIn) {
        _roleId = session.roleId!;
        _currentUser = session.user;
        push?.startSession(session.token!);
      }
    } catch (error, stackTrace) {
      FlutterError.reportError(FlutterErrorDetails(
        exception: error,
        stack: stackTrace,
        library: 'CompliTrack authentication',
      ));
      _isLoggedIn = false;
      _roleId = -1;
      _currentUser = null;
    }
    _isInitializing = false;
    notifyListeners();
  }

  Future<bool> login(String email, String password) async {
    final result =
        await _authRepository.login(email: email, password: password);
    if (result != null) {
      _avatarCache.clear();
      _avatarVersion++;
      _isLoggedIn = true;
      _roleId = result.user.roleId;
      _currentUser = result.user;
      push?.startSession(result.token);
      notifyListeners();
      return true;
    }
    return false;
  }

  Future<void> updateFullName(String fullName) async {
    final user = _currentUser;
    if (user == null) throw StateError('Sign in to update your profile.');
    final savedName = await _authRepository.updateFullName(fullName);
    if (!_isLoggedIn || !identical(_currentUser, user)) return;
    final updated =
        UserModel.fromJson({...user.toJson(), 'fullName': savedName});
    await _authRepository.cacheUser(updated);
    if (_isLoggedIn && identical(_currentUser, user)) {
      _currentUser = updated;
      notifyListeners();
    }
  }

  Future<void> logout() async {
    try {
      await push?.stopSession();
      await _authRepository.logout();
    } finally {
      _avatarCache.clear();
      _avatarVersion++;
      _isLoggedIn = false;
      _roleId = -1;
      _currentUser = null;
      notifyListeners();
    }
  }
}
