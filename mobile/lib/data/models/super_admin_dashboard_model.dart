class SuperAdminDashboardModel {
  final int totalUsers;
  final int? activeUsers;
  final int? activeAudits;
  final double? storageUsedGb;
  final List<UserGrowthData> userGrowth;
  final List<DepartmentComplianceData> deptCompliance;
  final String? growthUnavailable;
  final List<TechnicalActivityItem> recentTechnicalActivity;
  final String? generatedAt;

  const SuperAdminDashboardModel({
    required this.totalUsers,
    this.activeUsers,
    this.activeAudits,
    this.storageUsedGb,
    required this.userGrowth,
    this.deptCompliance = const [],
    this.growthUnavailable,
    required this.recentTechnicalActivity,
    this.generatedAt,
  });

  String? get storageUsedLabel {
    if (storageUsedGb == null) return 'Not available';
    var size = storageUsedGb! * 1024 * 1024 * 1024;
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    var unit = 0;
    while (size >= 1024 && unit < units.length - 1) {
      size /= 1024;
      unit++;
    }
    return '${size.toStringAsFixed(unit == 0 ? 0 : 2)} ${units[unit]}';
  }

  factory SuperAdminDashboardModel.fromJson(Map<String, dynamic> json) {
    final stats = json['stats'] is Map ? json['stats'] as Map<String, dynamic> : json;
    final totalUsers = _requiredInt(stats, 'totalUsers');
    final activeUsers = stats.containsKey('activeUsers') && stats['activeUsers'] != null
        ? _requiredInt(stats, 'activeUsers')
        : null;
    final activeAudits = json.containsKey('activeAudits') && json['activeAudits'] != null
        ? _requiredInt(json, 'activeAudits')
        : null;

    final growth = json['userGrowth'] ?? const [];
    final departments = json['deptCompliance'] ?? const [];
    final activity = json['recentTechnicalActivity'] ?? const [];

    return SuperAdminDashboardModel(
      totalUsers: totalUsers,
      activeUsers: activeUsers,
      activeAudits: activeAudits,
      storageUsedGb: _storageUsedGb(json),
      userGrowth: growth is List ? growth.map((item) => UserGrowthData.fromJson(_requireMap(item))).toList() : const [],
      deptCompliance: departments is List ? departments.map((item) => DepartmentComplianceData.fromJson(_requireMap(item))).toList() : const [],
      growthUnavailable: json['growthUnavailable'] as String?,
      recentTechnicalActivity: activity is List ? activity.map((item) => TechnicalActivityItem.fromJson(_requireMap(item))).toList() : const [],
      generatedAt: json['generatedAt'] as String?,
    );
  }

  static double? _storageUsedGb(Map<String, dynamic> json) {
    final stats = json['databaseStats'];
    if (stats is Map &&
        stats['storageSizeBytes'] != null &&
        stats['indexSizeBytes'] != null) {
      final storage = _requiredDouble({'bytes': stats['storageSizeBytes']}, 'bytes');
      final indexes = _requiredDouble({'bytes': stats['indexSizeBytes']}, 'bytes');
      if (storage < 0 || indexes < 0) {
        throw const FormatException('Invalid database storage size.');
      }
      return (storage + indexes) / (1024 * 1024 * 1024);
    }
    if (json.containsKey('storageUsedGb') && json['storageUsedGb'] != null) {
      final val = _requiredDouble(json, 'storageUsedGb');
      if (val < 0 || !val.isFinite) {
        throw const FormatException('Invalid database storage size.');
      }
      return val;
    }
    return null;
  }

  static int _requiredInt(Map<dynamic, dynamic> json, String key) {
    final value = json[key];
    if (value is int) return value;
    if (value is num) return value.toInt();
    throw FormatException('Missing or invalid "$key" field.');
  }

  static double _requiredDouble(Map<dynamic, dynamic> json, String key) {
    final value = json[key];
    if (value is num && value.isFinite) return value.toDouble();
    if (value is String) {
      final parsed = double.tryParse(value);
      if (parsed != null && parsed.isFinite) return parsed;
    }
    throw FormatException('Missing or invalid "$key" field.');
  }

  static Map<String, dynamic> _requireMap(dynamic value) {
    if (value is Map<String, dynamic>) return value;
    if (value is Map) {
      return value.map((key, value) => MapEntry(key.toString(), value));
    }
    throw const FormatException('Invalid dashboard entry.');
  }
}

class UserGrowthData {
  final String month;
  final int count;

  const UserGrowthData({required this.month, required this.count});

  factory UserGrowthData.fromJson(Map<String, dynamic> json) {
    final rawCount = json['count'] ?? json['compliancePercentage'];
    final count = rawCount is num ? rawCount.toInt() : int.tryParse('$rawCount');
    if (count == null || count < 0) {
      throw const FormatException('Invalid user growth count.');
    }
    return UserGrowthData(
      month: (json['month'] as String?) ?? 'Period',
      count: count,
    );
  }
}

class DepartmentComplianceData {
  final String departmentCode;
  final double compliancePercentage;
  final bool isAssessed;

  const DepartmentComplianceData({
    required this.departmentCode,
    required this.compliancePercentage,
    this.isAssessed = true,
  });

  factory DepartmentComplianceData.fromJson(Map<String, dynamic> json) {
    final percentage = json.containsKey('percentage')
        ? json['percentage']
        : json['compliancePercentage'];
    if (percentage != null &&
        (percentage is! num ||
            !percentage.isFinite ||
            percentage < 0 ||
            percentage > 100)) {
      throw const FormatException('Invalid department compliance percentage.');
    }
    return DepartmentComplianceData(
      departmentCode: (json['code'] ?? json['departmentCode'] ?? 'DEPT') as String,
      compliancePercentage: (percentage as num?)?.toDouble() ?? 0,
      isAssessed: percentage != null,
    );
  }
}

class TechnicalActivityItem {
  final String label;
  final String? at;

  const TechnicalActivityItem({required this.label, this.at});

  factory TechnicalActivityItem.fromJson(Map<String, dynamic> json) {
    String? validAt;
    final rawAt = json['at'];
    if (rawAt is String) {
      try {
        final parsed = DateTime.parse(rawAt);
        if (parsed.isUtc || !parsed.isUtc) {
          validAt = rawAt;
        }
      } catch (_) {
        validAt = null;
      }
    }
    return TechnicalActivityItem(
      label: json['label'] as String? ?? 'System Action',
      at: validAt,
    );
  }
}
