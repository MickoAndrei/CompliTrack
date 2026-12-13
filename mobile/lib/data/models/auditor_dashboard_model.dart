import 'assigned_audit_model.dart';

class AuditorDashboard {
  AuditorDashboard.fromJson(Map<String, dynamic> json) {
    final stats = json['data'] as Map;
    final filter = json['auditFilter'] as Map;
    selectedCycle = filter['selected'] as String;
    cycles = [
      for (final option in filter['options'] as List)
        (value: option['value'] as String, label: option['label'] as String)
    ];
    if (!cycles.any((entry) => entry.value == selectedCycle))
      throw const FormatException('Invalid audit cycle');
    assigned = stats['assignedAudits'] as int;
    pending = stats['pendingChecks'] as int;
    open = stats['openCars'] as int;
    closed = stats['closedCars'] as int;
    overdue = stats['overdueCars'] as int;
    verifying = stats['awaitingVerificationCars'] as int;
    stages = Map<String, int>.from(stats['assignmentStatuses'] as Map);
    final results = stats['checklistResults'] as Map;
    compliant = results['C'] as int;
    nonconforming = results['N'] as int;
    observations = results['O'] as int;
    assignments =
        ((json['dashboardAssignments'] ?? json['assignments'] ?? []) as List)
            .take(5)
            .cast<Map<String, dynamic>>()
            .map(AssignedAuditModel.fromJson)
            .toList();
    changes = [
      for (final change in ((json['changes'] ?? []) as List).take(4))
        (
          id: change['id'] as String,
          audit: change['url']?.toString().startsWith('/audits/') == true,
          label: '${change['code'] ?? ''} ${change['label'] ?? ''}'.trim(),
          at: DateTime.tryParse(change['at'].toString())?.toLocal(),
        )
    ];
  }
  late final String selectedCycle;
  late final List<({String value, String label})> cycles;
  late final int assigned,
      pending,
      open,
      closed,
      overdue,
      verifying,
      compliant,
      nonconforming,
      observations;
  late final Map<String, int> stages;
  late final List<AssignedAuditModel> assignments;
  late final List<({String id, bool audit, String label, DateTime? at})>
      changes;

  static String _rate(int n, int d) =>
      d == 0 ? '—' : '${(100 * n / d).toStringAsFixed(1)}%';
  String get completion => assigned == 0
      ? 'Not yet assigned'
      : '${_rate(stages['accepted'] ?? 0, assigned)} completed';
  String get compliance => _rate(compliant, compliant + nonconforming);
  String get closure => _rate(closed, open + closed);
}
