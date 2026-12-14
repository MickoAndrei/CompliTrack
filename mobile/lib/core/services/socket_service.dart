import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:socket_io_client/socket_io_client.dart' as IO;
import '../constants/api_constants.dart';
import 'secure_storage_service.dart';

class SocketService {
  SocketService._();

  static final instance = SocketService._();
  final _storage = SecureStorageService();
  final _notifications = StreamController<Map<String, dynamic>>.broadcast();
  final _serverVersions = StreamController<String>.broadcast();
  IO.Socket? _socket;
  int _generation = 0;
  final Set<String> _receivedNotificationIds = {};

  Stream<Map<String, dynamic>> get notifications => _notifications.stream;
  Stream<String> get serverVersions => _serverVersions.stream;

  Future<void> connect() async {
    final generation = ++_generation;
    final token = await _storage.getToken();
    if (generation != _generation || token == null || token.isEmpty) return;
    if (_socket?.connected == true) return;

    _socket?.dispose();
    final socket = IO.io(
      ApiConstants.socketEndpoint,
      IO.OptionBuilder()
          .setTransports(['websocket'])
          .setAuth({'token': token})
          .enableForceNew()
          .disableAutoConnect()
          .enableReconnection()
          .build(),
    );
    socket.onConnectError((error) {
      debugPrint('Realtime unavailable. Using periodic refresh.');
    });
    socket.on('notification', (dynamic payload) {
      if (payload is Map) {
        final id = payload['_id']?.toString();
        if (id != null && !_receivedNotificationIds.add(id)) return;
        if (_receivedNotificationIds.length > 500) {
          _receivedNotificationIds.remove(_receivedNotificationIds.first);
        }
        _notifications.add(
          payload.map((key, value) => MapEntry(key.toString(), value)),
        );
      }
    });
    socket.on('server_version', (dynamic version) {
      if (version is String) _serverVersions.add(version);
    });
    _socket = socket;
    socket.connect();
  }

  void disconnect() {
    ++_generation;
    _socket?.disconnect();
    _socket?.dispose();
    _socket = null;
    _receivedNotificationIds.clear();
  }
}
