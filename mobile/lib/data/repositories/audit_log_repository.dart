import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/audit_log_model.dart';

class AuditLogRepository {
  final Dio _dio;

  AuditLogRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

  Future<List<AuditLogModel>> getAuditLogs({
    String? userId,
    String? action,
    DateTimeRange? dateRange,
    String? search,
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
      },
    );
    return ApiResponse.list(response.data).map(AuditLogModel.fromJson).toList();
  }
}
