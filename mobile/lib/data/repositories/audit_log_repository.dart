import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/audit_log_model.dart';

typedef AuditLogPage = ({
  List<AuditLogModel> logs,
  int page,
  int total,
  int lastPage,
});

class AuditLogRepository {
  final Dio _dio;

  AuditLogRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;

  Future<AuditLogPage> getAuditLogs({
    String? userId,
    String? action,
    DateTimeRange? dateRange,
    String? search,
    String? category,
    String sortBy = 'createdAt',
    String sortDirection = 'desc',
    int page = 1,
    int perPage = 20,
  }) async {
    final isMongoId = userId != null &&
        RegExp(r'^[a-f0-9]{24}$', caseSensitive: false).hasMatch(userId);

    final response = await _dio.get(
      '/api/v1/logs',
      queryParameters: {
        if (userId != null && userId.isNotEmpty)
          isMongoId ? 'userId' : 'actor': userId,
        if (action != null && action.isNotEmpty) 'action': action,
        if (search != null && search.isNotEmpty) 'search': search,
        if (dateRange != null) ...{
          'startDate': DateFormat('yyyy-MM-dd').format(dateRange.start),
          'endDate': DateFormat('yyyy-MM-dd').format(dateRange.end),
        },
        if (category != null && category.isNotEmpty) 'category': category,
        'page': page,
        'perPage': perPage,
        'sortBy': sortBy,
        'sortDirection': sortDirection,
      },
    );
    final logs =
        ApiResponse.list(response.data).map(AuditLogModel.fromJson).toList();
    final meta = response.data['meta'];
    if (meta is! Map ||
        meta['currentPage'] is! int ||
        meta['lastPage'] is! int ||
        meta['total'] is! int) {
      throw const FormatException('Invalid audit log pagination.');
    }
    return (
      logs: logs,
      page: meta['currentPage'] as int,
      total: meta['total'] as int,
      lastPage: meta['lastPage'] as int,
    );
  }
}
