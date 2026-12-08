class OrganizationRegistryModel {
  final Map<String, dynamic> university;
  final List<Map<String, dynamic>> campuses;
  final List<Map<String, dynamic>> colleges;
  final List<Map<String, dynamic>> units;
  final List<Map<String, dynamic>> clusters;
  final bool canManage;
  final bool governanceEnforced;
  final String notice;

  const OrganizationRegistryModel({
    required this.university,
    required this.campuses,
    required this.colleges,
    required this.units,
    required this.clusters,
    required this.canManage,
    required this.governanceEnforced,
    required this.notice,
  });

  factory OrganizationRegistryModel.fromJson(Map<String, dynamic> json) {
    return OrganizationRegistryModel(
      university: json['university'] is Map ? Map<String, dynamic>.from(json['university']) : const {},
      campuses: json['campuses'] is List ? (json['campuses'] as List).map((e) => Map<String, dynamic>.from(e)).toList() : const [],
      colleges: json['colleges'] is List ? (json['colleges'] as List).map((e) => Map<String, dynamic>.from(e)).toList() : const [],
      units: json['units'] is List ? (json['units'] as List).map((e) => Map<String, dynamic>.from(e)).toList() : const [],
      clusters: json['clusters'] is List ? (json['clusters'] as List).map((e) => Map<String, dynamic>.from(e)).toList() : const [],
      canManage: json['canManage'] == true,
      governanceEnforced: json['governanceEnforced'] == true,
      notice: json['notice'] as String? ?? '',
    );
  }
}
