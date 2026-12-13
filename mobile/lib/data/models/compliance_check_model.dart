import '../../core/utils/car_status.dart';
import 'model_json.dart';

class ComplianceCheckModel {
  const ComplianceCheckModel({
    required this.id,
    required this.checkCode,
    required this.departmentId,
    required this.auditorId,
    required this.auditeeId,
    required this.referenceStandard,
    required this.result,
    this.departmentName,
    this.auditorName,
    this.auditeeName,
    this.remarks,
    this.correctiveStatus,
    this.recordVersion = 0,
    this.auditeeStage = 'read_only',
    this.part2 = const {},
    this.carPart1 = const {},
    this.planReview = const {},
    this.furtherAction,
    this.allowedTransitions = const [],
    this.nextAction,
    this.dueDate,
    this.closedAt,
    this.linkedArchiveIds = const [],
    this.statusHistory = const [],
    this.carSummary = const {},
    this.timeline = const [],
    this.verificationHistory = const [],
    required this.createdAt,
  });

  final Map<String, dynamic> carSummary;
  final List<Map<String, dynamic>> timeline;
  final String id;
  final String checkCode;
  final String departmentId;
  final String auditorId;
  final String auditeeId;
  final String referenceStandard;
  final String result;
  final String? departmentName;
  final String? auditorName;
  final String? auditeeName;
  final String? remarks;
  final String? correctiveStatus;
  final String? furtherAction;
  final int recordVersion;
  final String auditeeStage;
  final Map<String, dynamic> part2, carPart1, planReview;
  bool get canUploadEvidence =>
      result == 'non_compliant' &&
      auditeeStage == 'approved' &&
      planReview['decision'] == 'approved' &&
      const {'open', 'in_progress', 'returned_for_revision'}
          .contains(correctiveStatus);
  final List<String> allowedTransitions;
  final String? nextAction;
  final DateTime? dueDate;
  final DateTime? closedAt;
  final List<String> linkedArchiveIds;
  final List<Map<String, dynamic>> statusHistory;
  final List<Map<String, dynamic>> verificationHistory;
  final DateTime createdAt;

  factory ComplianceCheckModel.fromJson(Map<String, dynamic> json) {
    final attempts = json['verificationHistory'];
    final latest =
        attempts is List && attempts.isNotEmpty ? attempts.last : null;
    return ComplianceCheckModel(
      carSummary: json['carSummary'] is Map
          ? Map<String, dynamic>.from(json['carSummary'])
          : const {},
      timeline: json['timeline'] is List
          ? (json['timeline'] as List)
              .whereType<Map>()
              .map((v) => Map<String, dynamic>.from(v))
              .toList()
          : const [],
      verificationHistory: attempts is List
          ? attempts
              .whereType<Map>()
              .map((v) => Map<String, dynamic>.from(v))
              .toList()
          : const [],
      furtherAction: latest is Map && latest['result'] == 'fail'
          ? latest['additionalAction']?.toString()
          : null,
      id: ModelJson.requiredString(json, '_id', alias: 'id'),
      checkCode: ModelJson.requiredString(json, 'checkCode'),
      departmentId: ModelJson.requiredString(json, 'departmentId'),
      auditorId: ModelJson.requiredString(json, 'auditorId'),
      auditeeId: ModelJson.requiredString(json, 'auditeeId'),
      referenceStandard: ModelJson.requiredString(json, 'referenceStandard'),
      result: ModelJson.requiredString(json, 'result'),
      departmentName: ModelJson.optionalString(json, 'departmentName'),
      auditorName: ModelJson.optionalString(json, 'auditorName'),
      auditeeName: ModelJson.optionalString(json, 'auditeeName'),
      remarks: ModelJson.optionalString(json, 'remarks'),
      recordVersion: json['recordVersion'] as int? ?? 0,
      auditeeStage: json['auditeeStage'] as String? ?? 'read_only',
      part2: json['part2'] is Map
          ? Map<String, dynamic>.from(json['part2'])
          : const {},
      carPart1: json['carPart1'] is Map
          ? Map<String, dynamic>.from(json['carPart1'])
          : const {},
      planReview: json['planReview'] is Map
          ? Map<String, dynamic>.from(json['planReview'])
          : const {},
      correctiveStatus: canonicalCarStatus(
          ModelJson.optionalString(json, 'correctiveStatus')),
      allowedTransitions: (json['allowedTransitions'] as List? ?? const [])
          .whereType<String>()
          .toList(),
      nextAction: ModelJson.optionalString(json, 'nextAction'),
      dueDate: json['dueDate'] == null
          ? null
          : ModelJson.requiredDateTime(json, 'dueDate'),
      closedAt: json['closedAt'] == null
          ? null
          : ModelJson.requiredDateTime(json, 'closedAt'),
      linkedArchiveIds: json['linkedArchiveIds'] is List
          ? (json['linkedArchiveIds'] as List)
              .map((id) => id.toString())
              .toList()
          : const [],
      statusHistory: json['statusHistory'] is List
          ? (json['statusHistory'] as List)
              .whereType<Map>()
              .map((entry) => Map<String, dynamic>.from(entry))
              .toList()
          : const [],
      createdAt: ModelJson.requiredDateTime(json, 'createdAt'),
    );
  }
}
