import 'dart:typed_data';
import '../models/annual_report.dart';
import 'package:dio/dio.dart';
import 'package:intl/intl.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';

class ReportRepository {
  ReportRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

  final Dio _dio;
  Map<String, dynamic> _annual(int year, String planId) =>
      {'annual': 1, 'year': year, if (planId.isNotEmpty) 'planId': planId};

  Future<AnnualReport> annual(int year, String planId) async {
    final response = await _dio.get('/api/v1/reports',
        queryParameters: _annual(year, planId));
    return AnnualReport.fromJson(ApiResponse.object(response.data));
  }

  Future<Uint8List> annualCsv(int year, String planId) async {
    final response = await _dio.get<List<int>>('/api/v1/reports',
        queryParameters: {..._annual(year, planId), 'format': 'csv'},
        options: Options(responseType: ResponseType.bytes));
    return Uint8List.fromList(response.data!);
  }

  Future<Map<String, dynamic>> getReports({
    DateTime? startDate,
    DateTime? endDate,
  }) async {
    final response = await _dio.get(
      '/api/v1/reports',
      queryParameters: {
        if (startDate != null)
          'startDate': DateFormat('yyyy-MM-dd').format(startDate),
        if (endDate != null)
          'endDate': DateFormat('yyyy-MM-dd').format(endDate),
      },
    );
    return ApiResponse.object(response.data);
  }
}
