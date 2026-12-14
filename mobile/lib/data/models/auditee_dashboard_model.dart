class AuditeeDashboard {
  AuditeeDashboard.fromJson(Map<String, dynamic> json) {
    final filter = json['auditFilter'] as Map;
    selectedCycle = filter['selected'] as String;
    cycles = [
      for (final option in filter['options'])
        (value: option['value'] as String, label: option['label'] as String)
    ];
    if (!cycles.any((option) => option.value == selectedCycle)) {
      throw const FormatException('Unknown audit cycle');
    }
    final data = json['data'] as Map;
    final results = data['results'] as Map;
    compliant = results['compliant'];
    nonConforming = results['nonConforming'];
    observations = results['observations'];
    openCars = data['openCars'];
    closedCars = data['closedCars'];
    pendingEvidence = data['pendingEvidence'];
    actionCount = data['actionCount'];
    evidence = [
      for (final row in data['evidence'])
        <String, dynamic>{
          'auditCode': row['code'] ?? '',
          'title': row['title'] ?? 'Evidence request',
          'status': row['statusCode'],
          'statusLabel': row['status'] ?? '',
          'referenceStandard': row['referenceStandard'],
          'description': row['description'] ?? '',
          'department': row['department'],
          'auditor': row['auditor'],
        }
    ];
    actions = [
      for (final row in data['actions'])
        DashboardItem(
            row['title'],
            row['description'],
            "${row['code']} · ${row['status'].toString().replaceAll('_', ' ')}",
            row['url'])
    ];
    activity = [
      for (final row in data['activity'])
        DashboardItem(row['title'] ?? 'Audit update', row['detail'] ?? '',
            row['at'] ?? '', row['url'])
    ];
    oversight = json['oversight'] == null
        ? null
        : Oversight.fromJson(json['oversight']);
  }

  late final String selectedCycle;
  late final List<({String value, String label})> cycles;
  late final int compliant,
      nonConforming,
      observations,
      openCars,
      closedCars,
      pendingEvidence,
      actionCount;
  int get total => compliant + nonConforming + observations;
  late final List<Map<String, dynamic>> evidence;
  late final List<DashboardItem> actions, activity;
  late final Oversight? oversight;
}

class DashboardItem {
  const DashboardItem(this.title, this.detail, this.caption, this.url);
  final String title, detail, caption, url;
}

class Oversight {
  Oversight.fromJson(Map<String, dynamic> json)
      : responsibility = json['responsibility'],
        units = json['units'],
        audits = json['audits'],
        openCars = json['openCars'],
        records = [
          for (final row in json['records'])
            DashboardItem(row['reference'] ?? 'Audit', row['department'] ?? '',
                row['status'], '/auditee/documents')
        ];
  final String responsibility;
  final int units, audits, openCars;
  final List<DashboardItem> records;
}
