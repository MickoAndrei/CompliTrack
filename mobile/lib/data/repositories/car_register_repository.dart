import 'package:dio/dio.dart';
import 'dart:typed_data';
import 'archive_repository.dart';
import '../models/car_log.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';

class CarRegisterRepository {
  CarRegisterRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;
  final Dio _dio;
  static const _path = '/api/v1/admin/cars';
  Future<Map<String, dynamic>> index(
      Map<String, String> filters, int page, CancelToken token) async {
    final response = await _dio.get(_path,
        queryParameters: {...filters, 'page': page}, cancelToken: token);
    final data = ApiResponse.object(response.data);
    if (data['summary'] is! Map ||
        data['records'] is! List ||
        data['departments'] is! List)
      throw const FormatException('Invalid CAR register');
    return data;
  }

  Future<Map<String, dynamic>> detail(String id) async {
    final response = await _dio.get('$_path/${Uri.encodeComponent(id)}');
    return ApiResponse.object(response.data);
  }

  Future<Uint8List> evidenceFile(String id) =>
      ArchiveRepository(dio: _dio).downloadArchive(id);

  Future<CarLog> exportLog(Map<String, String> filters) async {
    final response = await _dio.get('$_path/export', queryParameters: filters);
    return CarLog.fromJson(ApiResponse.object(response.data));
  }

  Future<String> submit(
      String id, String action, Map<String, dynamic> payload) async {
    final response = await _dio
        .post('$_path/${Uri.encodeComponent(id)}/$action', data: payload);
    return response.data['message'] as String;
  }
}
