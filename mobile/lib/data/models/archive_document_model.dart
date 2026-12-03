import 'model_json.dart';

class ArchiveDocumentModel {
  final String id;
  final String fileCode;
  final String originalName;
  final String mimeType;
  final int fileSize;
  final String checksum;
  final String departmentCode;
  final String referenceStandard;
  final String uploadedBy;
  final bool isVerified;
  final bool isEncrypted;
  final DateTime createdAt;
  final String? documentClass;
  final String? revisionKind;
  final String? revisionState;
  final bool canDownload;

  String get revisionLabel => revisionKind == 'working' && revisionState == 'draft'
      ? 'Working draft'
      : revisionKind == 'official' ? 'Official revision' : 'Status unresolved';

  String get classLabel => switch (documentClass) {
    'controlled_reference' => 'Controlled reference',
    'organizational_record' => 'Organizational / operational record',
    'audit_working_document' => 'Audit working document',
    'official_audit_record' => 'Official audit record',
    _ => 'Unknown / unclassified',
  };

  const ArchiveDocumentModel({
    required this.id,
    required this.fileCode,
    required this.originalName,
    required this.mimeType,
    required this.fileSize,
    required this.checksum,
    required this.departmentCode,
    required this.referenceStandard,
    required this.uploadedBy,
    required this.isVerified,
    this.isEncrypted = true,
    required this.createdAt,
    this.documentClass,
    this.revisionKind,
    this.revisionState,
    this.canDownload = false,
  });

  factory ArchiveDocumentModel.fromJson(Map<String, dynamic> json) {
    return ArchiveDocumentModel(
      id: ModelJson.requiredString(json, '_id', alias: 'id'),
      fileCode: ModelJson.requiredString(json, 'fileCode'),
      originalName: ModelJson.requiredString(json, 'originalName'),
      mimeType: ModelJson.optionalString(json, 'mimeType') ?? '',
      fileSize: json['fileSize'] is int ? json['fileSize'] as int : 0,
      checksum: ModelJson.optionalString(json, 'checksum') ?? '',
      departmentCode: ModelJson.optionalString(json, 'departmentCode') ?? ModelJson.optionalString(json, 'departmentName') ?? 'Not recorded',
      referenceStandard: ModelJson.optionalString(json, 'referenceStandard') ?? 'Not recorded',
      uploadedBy: ModelJson.optionalString(json, 'uploadedBy') ?? 'Not recorded',
      isVerified: json['isVerified'] == true,
      isEncrypted: ModelJson.optionalBool(json, 'isEncrypted') ?? false,
      createdAt: ModelJson.requiredDateTime(json, 'createdAt'),
      documentClass: ModelJson.optionalString(json, 'documentClass'),
      revisionKind: ModelJson.optionalString(json, 'revisionKind'),
      revisionState: ModelJson.optionalString(json, 'revisionState'),
      canDownload: json['canDownload'] == true,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      '_id': id,
      'fileCode': fileCode,
      'originalName': originalName,
      'mimeType': mimeType,
      'fileSize': fileSize,
      'checksum': checksum,
      'departmentCode': departmentCode,
      'referenceStandard': referenceStandard,
      'uploadedBy': uploadedBy,
      'isVerified': isVerified,
      'isEncrypted': isEncrypted,
      'createdAt': createdAt.toIso8601String(),
      'documentClass': documentClass,
      'revisionKind': revisionKind,
      'revisionState': revisionState,
      'canDownload': canDownload,
    };
  }
}
