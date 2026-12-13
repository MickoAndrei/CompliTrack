class AtlDashboard {
  const AtlDashboard({
    required this.activeAudits,
    required this.pendingReviews,
    required this.openCars,
    required this.overdueCars,
    required this.assignmentTotal,
    required this.auditors,
    required this.auditees,
    required this.departments,
    required this.selectedCycle,
    required this.cycles,
  });

  final int activeAudits;
  final int pendingReviews;
  final int openCars;
  final int overdueCars;
  final int assignmentTotal;
  final int auditors;
  final int auditees;
  final List<AtlDepartmentCompliance> departments;
  final String selectedCycle;
  final List<({String value, String label})> cycles;

  factory AtlDashboard.fromJson(Map<String, dynamic> json) {
    final stats = json['stats'] as Map<String, dynamic>;
    final people = json['people'] as Map<String, dynamic>;
    final filter = json['auditFilter'] as Map<String, dynamic>;
    return AtlDashboard(
      activeAudits: stats['activeAudits'] as int,
      pendingReviews: stats['pendingReviews'] as int,
      openCars: stats['openCars'] as int,
      overdueCars: stats['overdueCars'] as int,
      assignmentTotal: json['assignmentTotal'] as int,
      auditors: people['auditors'] as int,
      auditees: people['auditees'] as int,
      departments: (json['departmentCompliance'] as List)
          .cast<Map<String, dynamic>>()
          .map(AtlDepartmentCompliance.fromJson)
          .toList(),
      selectedCycle: filter['selected'] as String,
      cycles: [
        for (final option
            in (filter['options'] as List).cast<Map<String, dynamic>>())
          (value: option['value'] as String, label: option['label'] as String),
      ],
    );
  }
}

class AtlDepartmentCompliance {
  const AtlDepartmentCompliance({
    required this.name,
    required this.percentage,
    required this.completedAudits,
    required this.compliant,
    required this.nonCompliant,
    required this.observations,
  });

  final String name;
  final num? percentage;
  final int completedAudits;
  final int compliant;
  final int nonCompliant;
  final int observations;

  factory AtlDepartmentCompliance.fromJson(Map<String, dynamic> json) {
    final counts = json['counts'] as Map<String, dynamic>;
    return AtlDepartmentCompliance(
      name: json['name'] as String,
      percentage: json['percentage'] as num?,
      completedAudits: json['completedAudits'] as int,
      compliant: counts['C'] as int,
      nonCompliant: counts['N'] as int,
      observations: counts['O'] as int,
    );
  }
}
