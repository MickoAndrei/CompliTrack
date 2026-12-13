typedef PlanJson = Map<String, dynamic>;

extension AuditPlanJson on PlanJson {
  String text(String key) {
    final value = this[key];
    return value is String || value is num ? value.toString().trim() : '';
  }

  PlanJson object(String key) =>
      this[key] is PlanJson ? this[key] as PlanJson : const {};

  List<PlanJson> records(String key) => this[key] is List
      ? (this[key] as List).whereType<PlanJson>().toList()
      : const [];

  List<String> strings(String key) => this[key] is List
      ? (this[key] as List)
          .whereType<String>()
          .where((s) => s.trim().isNotEmpty)
          .toList()
      : const [];
}

class AuditPlan {
  AuditPlan(this.row)
      : plan = row.object('plan'),
        header = row.object('plan').object('header');

  final PlanJson row;
  final PlanJson plan;
  final PlanJson header;

  String get id => row.text('id');
  String get reference => row.text('reference');
  String get status => plan.text('status');
  String get statusLabel => row.text('stateLabel');
  String get iqa => header.text('iqaNumber');
  String get title => [
        header.text('cycle'),
        row.text('title'),
        'Untitled audit plan'
      ].firstWhere((value) => value.isNotEmpty);
  String get searchable =>
      [title, iqa, row.text('title'), reference].join(' ').toLowerCase();
  List<String> get unitIds => header.strings('unitIds');
}

Map<String, String> planNames(PlanJson json, String field) => {
      for (final item in json.records(field))
        item.text('id'): item.text('name'),
    };

class AuditPlanRegister {
  AuditPlanRegister(PlanJson json)
      : plans = (json['plans'] as List)
            .cast<PlanJson>()
            .map(AuditPlan.new)
            .toList(),
        units = planNames(json, 'units'),
        campuses = planNames(json, 'campuses'),
        reviewers = planNames(json, 'reviewers'),
        auditors = planNames(json, 'auditors'),
        references = {
          for (final row in json.records('references'))
            row.text('revisionId'): row,
        },
        preparer = json.object('currentPreparer'),
        unitCampuses = {
          for (final u in json.records('units'))
            u.text('id'): u.text('campusId')
        },
        earliestStart = json.text('earliestStartDate'),
        attachmentPolicy = json.object('attachmentPolicy'),
        today = DateTime.tryParse(json.text('today')),
        canViewAssignments =
            json['canPrepare'] == true || json['canApprove'] == true,
        canPrepare = json['canPrepare'] == true;

  final List<AuditPlan> plans;
  final Map<String, String> units;
  final Map<String, String> campuses;
  final Map<String, String> reviewers;
  final Map<String, String> auditors;
  final Map<String, PlanJson> references;
  final PlanJson preparer, attachmentPolicy;
  final Map<String, String> unitCampuses;
  final String earliestStart;
  final DateTime? today;
  final bool canViewAssignments;
  final bool canPrepare;
}

class AuditAssignmentPage {
  AuditAssignmentPage(PlanJson json)
      : assignments = (json['data'] as List).cast<PlanJson>(),
        summary = json.object('summary'),
        units = planNames(json.object('filters'), 'units'),
        auditors = planNames(json.object('filters'), 'auditors'),
        page = json.object('meta')['page'] as int,
        lastPage = json.object('meta')['lastPage'] as int,
        total = json.object('meta')['total'] as int,
        hasPublishedAssignments =
            json.object('planContext')['hasPublishedAssignments'] == true;

  final List<PlanJson> assignments;
  final PlanJson summary;
  final Map<String, String> units;
  final Map<String, String> auditors;
  final int page;
  final int lastPage;
  final int total;
  final bool hasPublishedAssignments;

  int count(String key) => (summary[key] as num?)?.toInt() ?? 0;
}
