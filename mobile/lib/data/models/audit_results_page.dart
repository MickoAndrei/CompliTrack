class AuditResultsPage {
  AuditResultsPage.fromJson(Map<String, dynamic> json)
      : total = json['summary']['total'],
        nonconformities = json['summary']['nonconformities'],
        openCars = json['summary']['openCars'],
        matches = json['total'],
        page = json['page'],
        pages = json['pages'],
        items = [
          for (final item in json['items']) AuditResultItem.fromJson(item)
        ];
  final int total, nonconformities, openCars, matches, page, pages;
  final List<AuditResultItem> items;
}

class AuditResultItem {
  AuditResultItem.fromJson(Map<String, dynamic> json)
      : code = json['code'] ?? 'Audit item',
        subtitle = json['subtitle'] ?? '',
        date = json['date'] ?? 'Date not recorded',
        result = json['result'] ?? 'unknown',
        carStatus = json['carStatus'],
        carCode = json['carCode'],
        checkId = json['checkId'],
        requestId = json['requestId'],
        auditId = json['auditId'],
        details = Map<String, String>.from(json['details'] ?? {}),
        files = [
          for (final f in json['files'] ?? [])
            (
              id: f['id'] as String,
              name: f['filename'] as String,
              size: f['size'] as int,
              preview: f['preview'] as bool
            )
        ];
  final String code, subtitle, date, result;
  final String? carStatus, carCode, checkId, requestId, auditId;
  final Map<String, String> details;
  final List<({String id, String name, int size, bool preview})> files;
  String get decision => switch (result) {
        'non_compliant' => 'N — Non-Conformance',
        'compliant' => 'C — Compliant',
        'observation' => 'O — Observation',
        _ => 'Unknown',
      };
  String get statusLabel {
    final s = carStatus?.replaceAll('_', ' ') ?? '';
    return s.isEmpty ? 'None' : s[0].toUpperCase() + s.substring(1);
  }

}
