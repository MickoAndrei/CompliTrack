import '../../core/network/mobile_sync.dart';
import 'dart:typed_data';
import '../models/audit_results_page.dart';
import '../models/auditee_dashboard_model.dart';
import '../models/auditor_dashboard_model.dart';
import 'package:dio/dio.dart';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/assigned_audit_model.dart';
import '../models/compliance_check_model.dart';

class ComplianceRepository {
  ComplianceRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;

  final Dio _dio;
  Future<Uint8List> auditFile(String id) async {
    final r = await _dio.get<List<int>>(
        '/api/v1/documents/${Uri.encodeComponent(id)}/download',
        options: ApiClient.downloadOptions());
    return ApiClient.bytes(r.data!);
  }

  Future<Map<String, dynamic>> evidenceFiles(String id, String item,
          {int? knownVersion}) async =>
      ApiResponse.object((await _dio.get(
              '/api/v1/auditor/audits/$id/items/$item/auditee-evidence',
              queryParameters: {
            if (knownVersion != null) 'knownVersion': knownVersion
          }))
          .data);
  Future<Map<String, dynamic>> carDetails(String id) async =>
      ApiResponse.object((await _dio.get('/api/v1/compliance-checks/$id',
              queryParameters: {'correctiveActions': 1}))
          .data);
  Future<String> auditPost(
      String path, int version, Map<String, dynamic> data) async {
    final r = await _dio.post('/api/v1/$path',
        data: {...data, 'version': version},
        options: Options(headers: {'Accept': 'application/json'}));
    return r.data['message'] as String;
  }

  Future<Map<String, dynamic>> workspace(String id) async {
    final response =
        await _dio.get('/api/v1/auditor/audits/${Uri.encodeComponent(id)}');
    final result = ApiResponse.object(response.data);
    if (result['version'] is! int ||
        result['items'] is! List ||
        result['assignment']?['id'] != id)
      throw const FormatException('Invalid assignment');
    return result;
  }

  Future<void> updateWorkspace(
      String id, int version, Map<String, dynamic> changes) async {
    final response = await _dio.post(
        '/api/v1/auditor/audits/${Uri.encodeComponent(id)}',
        data: {...changes, 'version': version},
        options: Options(headers: {'Accept': 'application/json'}));
    if (response.data is! Map || response.data['status'] is! String)
      throw const FormatException('Audit save was not confirmed.');
  }

  Future<({List<ComplianceCheckModel> records, int pages, int total})>
      historicalChecks(String search, int page) async {
    final response = await _dio.get('/api/v1/compliance-checks',
        queryParameters: {
          'page': page,
          'perPage': 20,
          if (search.isNotEmpty) 'search': search
        });
    final meta = response.data['meta'];
    return (
      records: ApiResponse.list(response.data)
          .map(ComplianceCheckModel.fromJson)
          .toList(),
      pages: meta['lastPage'] as int,
      total: meta['total'] as int
    );
  }

  Future<AuditResultsPage> auditeeResults({
    required String search,
    required String result,
    required String sort,
    required int page,
  }) async {
    final response =
        await _dio.get('/api/v1/auditee/my-findings', queryParameters: {
      if (search.isNotEmpty) 'search': search,
      if (result.isNotEmpty) 'result': result,
      'sort': sort,
      'page': page,
    });
    return AuditResultsPage.fromJson(response.data as Map<String, dynamic>);
  }

  Future<Map<String, dynamic>> linkedRequest(
      String auditId, String requestId) async {
    final response = await _dio.get('/api/v1/auditee/evidence-requests',
        queryParameters: {'auditId': auditId, 'requestId': requestId});
    return response.data as Map<String, dynamic>;
  }

  Future<AuditeeDashboard> auditeeDashboard(String cycle) async {
    final response = await _dio
        .get('/api/v1/auditee/metrics', queryParameters: {'cycle': cycle});
    return MobileSync.dashboard(response,
        () => AuditeeDashboard.fromJson(response.data as Map<String, dynamic>));
  }

  Future<AuditorDashboard> auditorDashboard(String cycle) async {
    final response = await _dio
        .get('/api/v1/auditor/metrics', queryParameters: {'cycle': cycle});
    return MobileSync.dashboard(response,
        () => AuditorDashboard.fromJson(response.data as Map<String, dynamic>));
  }

  Future<AssignedAuditsResponseModel> getAssignedAudits({
    int page = 1,
    int perPage = 12,
    String search = '',
    String departmentId = '',
    String status = '',
  }) async {
    final response = await _dio.get('/api/v1/auditor/audits', queryParameters: {
      'page': page,
      'perPage': perPage,
      if (search.isNotEmpty) 'search': search,
      if (departmentId.isNotEmpty) 'departmentId': departmentId,
      if (status.isNotEmpty) 'status': status,
    });
    final body = Map<String, dynamic>.from(response.data as Map);
    return AssignedAuditsResponseModel.fromJson(body);
  }

  Future<Map<String, dynamic>> getCorrectiveActions({
    int page = 1,
    String search = '',
    String departmentId = '',
    String status = '',
    String sort = 'newest',
  }) async {
    final response =
        await _dio.get('/api/v1/compliance-checks', queryParameters: {
      'correctiveActions': 1,
      'page': page,
      'sort': sort,
      'perPage': 10,
      'search': search,
      'departmentId': departmentId,
      'status': status,
    });
    final body = Map<String, dynamic>.from(response.data as Map);
    ApiResponse.list(body);
    if (body['summary'] is! Map ||
        body['meta'] is! Map ||
        body['departments'] is! List) {
      throw const FormatException('Invalid corrective action response.');
    }
    return body;
  }

  Future<List<ComplianceCheckModel>> getChecks({
    String? correctiveStatus,
    int perPage = 20,
  }) async {
    final response = await _dio.get(
      '/api/v1/compliance-checks',
      queryParameters: {
        if (correctiveStatus != null) 'correctiveStatus': correctiveStatus,
        'perPage': perPage,
      },
    );
    return ApiResponse.list(response.data)
        .map(ComplianceCheckModel.fromJson)
        .toList();
  }

  Future<ComplianceCheckModel> getCheck(String id) async {
    final response = await _dio.get('/api/v1/compliance-checks/$id');
    return ComplianceCheckModel.fromJson(ApiResponse.object(response.data));
  }

  Future<ComplianceCheckModel> createCheck({
    required String departmentId,
    required String auditeeId,
    required String referenceStandard,
    required String result,
    String? remarks,
    List<String> linkedArchiveIds = const [],
  }) async {
    final response = await _dio.post(
      '/api/v1/compliance-checks',
      data: {
        'departmentId': departmentId,
        'auditeeId': auditeeId,
        'referenceStandard': referenceStandard,
        'result': result,
        if (remarks != null && remarks.isNotEmpty) 'remarks': remarks,
        if (linkedArchiveIds.isNotEmpty) 'linkedArchiveIds': linkedArchiveIds,
      },
    );
    return ComplianceCheckModel.fromJson(ApiResponse.object(response.data));
  }

  Future<ComplianceCheckModel> updateStatus({
    required String checkId,
    required String correctiveStatus,
    String? remarks,
  }) async {
    final response = await _dio.patch(
      '/api/v1/compliance-checks/$checkId/status',
      data: {
        'correctiveStatus': correctiveStatus,
        if (remarks != null && remarks.isNotEmpty) 'remarks': remarks,
      },
    );
    return ComplianceCheckModel.fromJson(ApiResponse.object(response.data));
  }
}
