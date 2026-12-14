import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/notification_model.dart';

class NotificationRepository {
  static final _changes = ValueNotifier<int>(0);
  static Listenable get changes => _changes;
  static void refresh() => _changes.value++;

  final Dio _dio;

  NotificationRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;

  Future<({List<NotificationModel> items, int last, int unread})>
      notificationPage(int page) async {
    final response = await _dio.get('/api/v1/notifications',
        queryParameters: {'page': page, 'includeSummary': 1});
    final items = ApiResponse.list(response.data)
        .map(NotificationModel.fromJson)
        .toList();
    final meta = response.data['meta'];
    return (
      items: items,
      last: meta?['lastPage'] as int? ?? 1,
      unread:
          meta?['unreadCount'] as int? ?? items.where((n) => !n.isRead).length
    );
  }

  Future<List<NotificationModel>> getNotifications() async {
    final response = await _dio.get('/api/v1/notifications');
    return ApiResponse.list(response.data)
        .map(NotificationModel.fromJson)
        .toList();
  }

  Future<NotificationModel> getNotification(String id) async {
    final response = await _dio.get('/api/v1/notifications/$id');
    return NotificationModel.fromJson(ApiResponse.object(response.data));
  }

  Future<int> getUnreadCount() async {
    final response = await _dio.get(
      '/api/v1/notifications',
      queryParameters: {'unread': 1, 'countOnly': 1},
    );
    final body = response.data;
    final meta = body is Map ? body['meta'] : null;
    final count = meta is Map ? meta['total'] : null;
    if (count is int && count >= 0) return count;
    throw const FormatException('Invalid unread notification count.');
  }

  Future<bool> markAsRead(String id) async {
    final response = await _dio.patch('/api/v1/notifications/$id/read');
    final updated = response.statusCode == 200;
    if (updated) _changes.value++;
    return updated;
  }

  Future<bool> markAllAsRead() async {
    final response = await _dio.patch('/api/v1/notifications/read-all');
    final updated = response.statusCode == 200;
    if (updated) _changes.value++;
    return updated;
  }

  Future<Map<String, dynamic>> getBroadcastOptions() async {
    final response = await _dio.get('/api/v1/notifications/broadcast-options');
    final data = ApiResponse.object(response.data);
    if (data['departments'] is! List || data['users'] is! List) {
      throw const FormatException('Invalid broadcast options response.');
    }
    return data;
  }

  Future<({int recipientCount, String departmentName, String? receipt})>
      broadcast(
    Map<String, dynamic> announcement,
  ) async {
    final response =
        await _dio.post('/api/v1/notifications/broadcast', data: announcement);
    final data = ApiResponse.object(response.data);
    final count = data['recipientCount'];
    final department = data['departmentName'];
    if (count is! int || department is! String) {
      throw const FormatException(
        'The server returned an invalid broadcast result.',
      );
    }
    return (
      recipientCount: count,
      departmentName: department,
      receipt: data.containsKey('queuedPushCount')
          ? data['message'] as String?
          : null
    );
  }
}
