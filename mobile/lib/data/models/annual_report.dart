typedef ReportRow = Map<String, dynamic>;

const reportSections = {
  'Audit Lifecycle': {
    'planned': 'Planned',
    'assigned': 'Assigned',
    'inProgress': 'In progress',
    'submitted': 'Submitted',
    'returned': 'Returned',
    'accepted': 'Accepted'
  },
  'Compliance Results': {
    'N': 'Non-conformance',
    'C': 'Compliant',
    'O': 'Observation',
    'compliance': 'Compliance',
    'outstandingEvidence': 'Outstanding evidence'
  },
  'Corrective Actions': {
    'openCars': 'Open',
    'overdueCars': 'Overdue',
    'awaitingVerificationCars': 'Awaiting verification',
    'closedCars': 'Closed',
    'linkedCars': 'Checklist-linked CARs'
  },
  'Legacy Checks': {
    'unknownCars': 'Unknown legacy state',
    'legacyChecks': 'Legacy checks',
    'legacyCompliant': 'Compliant legacy checks'
  },
};

String reportValue(ReportRow row, String key) => key == 'compliance'
    ? (row[key] == null ? 'Not yet assessed' : '${row[key]}%')
    : (row[key] ?? 0).toString();

class AnnualReport {
  AnnualReport.fromJson(ReportRow data)
      : year = data['year'] as int,
        planId = data['planId'] as String? ?? '',
        scope = data['scope'] as String,
        generatedAt = DateTime.parse(data['generatedAt'] as String),
        plans = {
          for (final plan in (data['plans'] as List).cast<ReportRow>())
            plan['id'] as String:
                plan['title'] as String? ?? plan['id'] as String
        },
        rows = (data['rows'] as List).cast<ReportRow>() {
    for (final row in rows) {
      for (final field in row.entries) {
        if (field.value is num)
          _totals[field.key] = total(field.key) + (field.value as num).toInt();
      }
    }
  }
  final int year;
  final String planId, scope;
  final DateTime generatedAt;
  final Map<String, String> plans;
  final List<ReportRow> rows;
  final _totals = <String, int>{};
  int total(String key) => _totals[key] ?? 0;
  String get plan => plans[planId] ?? 'All authorized plans';
  String get rate {
    final denominator = total('C') + total('N');
    return denominator == 0
        ? 'Not yet assessed'
        : '${(100 * total('C') / denominator).toStringAsFixed(1)}%';
  }

  double get completion =>
      total('assigned') == 0 ? 0 : total('accepted') / total('assigned');
}
