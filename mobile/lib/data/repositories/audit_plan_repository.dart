import 'package:dio/dio.dart';

import '../../core/network/api_client.dart';
import '../models/audit_plan_model.dart';

class AuditPlanRepository {
  AuditPlanRepository({Dio? dio}) : _dio = dio ?? ApiClient().dio;

  final Dio _dio;

  Future<AuditPlanRegister> getPlans() async {
    final response = await _dio.get<PlanJson>('/api/v1/audit-plans');
    return AuditPlanRegister(response.data!);
  }

  Future<PlanJson> save(String? id, PlanJson payload) async {
    final response = await _dio.post<PlanJson>(
        '/api/v1/audit-plans${id == null ? '' : '/${Uri.encodeComponent(id)}'}',
        data: payload);
    return response.data!;
  }

  Future<PlanJson> team(PlanJson coverage) async {
    final response = await _dio.get<PlanJson>(
        '/api/v1/audit-plans/team-options',
        queryParameters: coverage,
        options: Options(listFormat: ListFormat.multiCompatible));
    return response.data!;
  }

  Future<PlanJson> attach(String id, int version, String requestId,
      String filename, List<int> bytes) async {
    final response = await _dio.post<PlanJson>(
        '/api/v1/audit-plans/${Uri.encodeComponent(id)}/attachment',
        data: FormData.fromMap({
          'version': version,
          'requestId': requestId,
          'file': MultipartFile.fromBytes(bytes, filename: filename)
        }));
    return response.data!;
  }

  Future<AuditAssignmentPage> getAssignments({
    String? planId,
    int page = 1,
    Map<String, String> filters = const {},
    CancelToken? cancelToken,
  }) async {
    final path = planId == null
        ? 'historical-assignments'
        : '${Uri.encodeComponent(planId)}/assignments';
    final response = await _dio.get<PlanJson>(
      '/api/v1/audit-plans/$path',
      queryParameters: {...filters, 'page': page, 'perPage': 10},
      cancelToken: cancelToken,
    );
    return AuditAssignmentPage(response.data!);
  }
}
