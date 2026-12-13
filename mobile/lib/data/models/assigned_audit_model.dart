class AuditProgressModel {
  const AuditProgressModel({
    required this.percent,
    required this.evaluated,
    required this.total,
    required this.pending,
    required this.c,
    required this.n,
    required this.o,
  });

  factory AuditProgressModel.fromJson(Map<String, dynamic> json) {
    return AuditProgressModel(
      percent: (json['percent'] as num?)?.toInt() ?? 0,
      evaluated: (json['evaluated'] as num?)?.toInt() ?? 0,
      total: (json['total'] as num?)?.toInt() ?? 0,
      pending: (json['pending'] as num?)?.toInt() ?? 0,
      c: (json['C'] as num?)?.toInt() ?? 0,
      n: (json['N'] as num?)?.toInt() ?? 0,
      o: (json['O'] as num?)?.toInt() ?? 0,
    );
  }

  final int percent;
  final int evaluated;
  final int total;
  final int pending;
  final int c;
  final int n;
  final int o;

  Map<String, dynamic> toJson() => {
        'percent': percent,
        'evaluated': evaluated,
        'total': total,
        'pending': pending,
        'C': c,
        'N': n,
        'O': o,
      };
}

class AuditFeedbackModel {
  const AuditFeedbackModel({
    required this.notes,
    required this.at,
  });

  factory AuditFeedbackModel.fromJson(Map<String, dynamic> json) {
    return AuditFeedbackModel(
      notes: json['notes'] as String? ?? '',
      at: json['at'] as String? ?? '',
    );
  }

  final String notes;
  final String at;

  Map<String, dynamic> toJson() => {
        'notes': notes,
        'at': at,
      };
}

class AssignedAuditModel {
  const AssignedAuditModel({
    required this.id,
    required this.title,
    required this.code,
    required this.departmentId,
    required this.department,
    required this.scheduled,
    required this.status,
    required this.label,
    this.iqaNumber,
    this.auditType,
    required this.cycle,
    required this.process,
    required this.objectives,
    required this.scope,
    this.dpms = const [],
    required this.referenceCount,
    required this.preparationStatus,
    required this.progress,
    required this.action,
    this.feedback,
    required this.awaitingAtl,
    this.url,
  });

  factory AssignedAuditModel.fromJson(Map<String, dynamic> json) {
    return AssignedAuditModel(
      id: json['id'] as String? ?? '',
      title: json['title'] as String? ?? '',
      code: json['code'] as String? ?? '',
      departmentId: json['departmentId'] as String? ?? '',
      department: json['department'] as String? ?? '',
      scheduled: json['scheduled'] as String? ?? 'Not scheduled',
      status: json['status'] as String? ?? 'draft',
      label: json['label'] as String? ?? 'Draft',
      iqaNumber: json['iqaNumber'] as String?,
      auditType: json['auditType'] as String?,
      cycle: json['cycle'] as String? ?? '',
      process: json['process'] as String? ?? '',
      objectives: json['objectives'] as String? ?? '',
      scope: json['scope'] as String? ?? '',
      dpms: (json['dpms'] as List? ?? []).cast<Map<String, dynamic>>(),
      referenceCount: (json['referenceCount'] as num?)?.toInt() ?? 0,
      preparationStatus: json['preparationStatus'] as String? ?? 'assigned',
      progress: json['progress'] is Map<String, dynamic>
          ? AuditProgressModel.fromJson(
              json['progress'] as Map<String, dynamic>)
          : (json['progress'] is Map
              ? AuditProgressModel.fromJson(
                  Map<String, dynamic>.from(json['progress'] as Map))
              : const AuditProgressModel(
                  percent: 0,
                  evaluated: 0,
                  total: 0,
                  pending: 0,
                  c: 0,
                  n: 0,
                  o: 0,
                )),
      action: json['action'] as String? ?? 'View Audit',
      feedback: json['feedback'] is Map
          ? AuditFeedbackModel.fromJson(
              Map<String, dynamic>.from(json['feedback'] as Map))
          : null,
      awaitingAtl: json['awaitingAtl'] as bool? ?? false,
      url: json['url'] as String?,
    );
  }

  final String id;
  final String title;
  final String code;
  final String departmentId;
  final String department;
  final String scheduled;
  final String status;
  final String label;
  final String? iqaNumber;
  final String? auditType;
  final String cycle;
  final String process;
  final String objectives;
  final String scope;
  final List<Map<String, dynamic>> dpms;
  final int referenceCount;
  final String preparationStatus;
  final AuditProgressModel progress;
  final String action;
  final AuditFeedbackModel? feedback;
  final bool awaitingAtl;
  final String? url;
}

class AssignedAuditsSummaryModel {
  const AssignedAuditsSummaryModel({
    required this.total,
    required this.inProgress,
    required this.awaitingReview,
    required this.completed,
  });

  factory AssignedAuditsSummaryModel.fromJson(Map<String, dynamic> json) {
    return AssignedAuditsSummaryModel(
      total: (json['total'] as num?)?.toInt() ?? 0,
      inProgress: (json['inProgress'] as num?)?.toInt() ?? 0,
      awaitingReview: (json['awaitingReview'] as num?)?.toInt() ?? 0,
      completed: (json['completed'] as num?)?.toInt() ?? 0,
    );
  }

  final int total;
  final int inProgress;
  final int awaitingReview;
  final int completed;
}

class AssignedAuditsResponseModel {
  const AssignedAuditsResponseModel({
    required this.audits,
    required this.total,
    required this.currentPage,
    required this.lastPage,
    required this.summary,
    required this.departments,
  });

  factory AssignedAuditsResponseModel.fromJson(Map<String, dynamic> json) {
    final auditsJson = json['audits'];
    List<AssignedAuditModel> auditsList = [];
    int total = 0;
    int currentPage = 1;
    int lastPage = 1;

    if (auditsJson is Map) {
      total = (auditsJson['total'] as num?)?.toInt() ?? 0;
      currentPage = (auditsJson['current_page'] as num?)?.toInt() ?? 1;
      lastPage = (auditsJson['last_page'] as num?)?.toInt() ?? 1;
      final dataList = auditsJson['data'];
      if (dataList is List) {
        auditsList = dataList
            .map((e) => AssignedAuditModel.fromJson(
                Map<String, dynamic>.from(e as Map)))
            .toList();
      }
    } else if (auditsJson is List) {
      auditsList = auditsJson
          .map((e) =>
              AssignedAuditModel.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList();
      total = auditsList.length;
    }

    final summaryMap = json['summary'] is Map
        ? Map<String, dynamic>.from(json['summary'] as Map)
        : <String, dynamic>{};

    final deptList = json['departments'] is List
        ? (json['departments'] as List)
            .map((e) => Map<String, String>.from({
                  'id': (e as Map)['id']?.toString() ?? '',
                  'name': e['name']?.toString() ?? '',
                }))
            .toList()
        : <Map<String, String>>[];

    return AssignedAuditsResponseModel(
      audits: auditsList,
      total: total,
      currentPage: currentPage,
      lastPage: lastPage,
      summary: AssignedAuditsSummaryModel.fromJson(summaryMap),
      departments: deptList,
    );
  }

  final List<AssignedAuditModel> audits;
  final int total;
  final int currentPage;
  final int lastPage;
  final AssignedAuditsSummaryModel summary;
  final List<Map<String, String>> departments;
}
