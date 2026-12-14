import 'dart:typed_data';
import 'package:dio/dio.dart';

import '../../core/network/api_client.dart';
import '../models/audit_plan_model.dart';

class AuditPlanRepository {
  AuditPlanRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;

  final Dio _dio;

  Future<AuditPlanRegister> getPlans() async {
    // Dio web counts the wait for response headers against connectTimeout.
    const timeout = Duration(seconds: 45);
    final response = await _dio.get<PlanJson>(
      '/api/v1/audit-plans',
      options: Options(connectTimeout: timeout, receiveTimeout: timeout),
    );
    return AuditPlanRegister(response.data!);
  }

  Future<PlanJson> save(String? id, PlanJson payload) async {
    final response = await _dio.post<PlanJson>(
        '/api/v1/audit-plans${id == null ? '' : '/${Uri.encodeComponent(id)}'}',
        data: payload);
    return response.data!;
  }

  Future<PlanJson> recordAuthorization(AuditPlan plan, PlanJson evidence) =>
      _authorization(plan, 'authorization-evidence', evidence);

  Future<PlanJson> publish(AuditPlan plan, String evidenceId, String remarks) =>
      _authorization(plan, 'publish', {
        'evidenceId': evidenceId,
        'remarks': remarks,
        'confirmed': true,
      });

  Future<PlanJson> _authorization(
      AuditPlan plan, String action, PlanJson data) async {
    final response = await _dio.post<PlanJson>(
      '/api/v1/audit-plans/${Uri.encodeComponent(plan.id)}/$action',
      data: {
        ...data,
        'planVersion': plan.plan['version'],
        'snapshotHash': plan.row.text('preparationSnapshotHash')
      },
      options: Options(
          connectTimeout: const Duration(seconds: 45),
          receiveTimeout: const Duration(seconds: 45)),
    );
    return response.data!;
  }

  Future<PlanJson> team(PlanJson coverage) async {
    final response = await _dio.get<PlanJson>(
        '/api/v1/audit-plans/team-options',
        queryParameters: coverage,
        options: Options(listFormat: ListFormat.multiCompatible));
    return response.data!;
  }

  Future<Uint8List> supportingCopy(String id) async {
    final response = await _dio.get<List<int>>(
        '/api/v1/audit-plans/${Uri.encodeComponent(id)}/attachment/preview',
        options: ApiClient.downloadOptions());
    return ApiClient.bytes(response.data!);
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
