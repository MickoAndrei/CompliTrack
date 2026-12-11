import 'dart:async';

import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/models/super_admin_dashboard_model.dart';
import '../../../data/repositories/super_admin_repository.dart';
import '../../../data/repositories/system_health_repository.dart';
import '../admin/admin_notifications_screen.dart';
import '../../widgets/ustp_app_bar.dart';

class SuperAdminDashboardScreen extends StatefulWidget {
  const SuperAdminDashboardScreen({
    super.key,
    this.repository,
    this.healthRepository,
  });

  final SuperAdminRepository? repository;
  final SystemHealthRepository? healthRepository;

  @override
  State<SuperAdminDashboardScreen> createState() =>
      _SuperAdminDashboardScreenState();
}

class _SuperAdminDashboardScreenState extends State<SuperAdminDashboardScreen>
    with WidgetsBindingObserver {
  late final _repository = widget.repository ?? SuperAdminRepository();
  late Future<TechnicalDashboardMetrics> _dashboardFuture;
  late final _healthRepository =
      widget.healthRepository ?? SystemHealthRepository();
  SystemHealthStatus? _health;
  bool _checkingHealth = false;
  Timer? _healthTimer;

  @override
  void initState() {
    super.initState();
    _dashboardFuture = _repository.getDashboardMetrics();
    WidgetsBinding.instance.addObserver(this);
    _checkHealth();
    _healthTimer = Timer.periodic(const Duration(minutes: 1), (_) {
      if (WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed) {
        _checkHealth();
      }
    });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _checkHealth();
  }

  @override
  void dispose() {
    _healthTimer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  Future<void> _checkHealth() async {
    if (_checkingHealth) return;
    setState(() => _checkingHealth = true);
    final health = await _healthRepository.check();
    if (!mounted) return;
    setState(() {
      _health = health;
      _checkingHealth = false;
    });
  }

  Future<void> _reload() async {
    final healthFuture = _checkHealth();
    final future = _repository.getDashboardMetrics();
    setState(() {
      _dashboardFuture = future;
    });
    await future;
    await healthFuture;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: UstpAppBar(
        onProfileTap: () => context.go('/common/profile'),
        onNotificationTap: () => AdminNotificationsScreen.showOverlay(context),
      ),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 17, vertical: 9),
            child: Semantics(
              header: true,
              child: const Text(
                'Super Admin Dashboard',
                style: TextStyle(
                  fontFamily: 'Poppins',
                  fontSize: 20,
                  fontWeight: FontWeight.w700,
                  color: AppColors.ustpNavy,
                ),
              ),
            ),
          ),
          Expanded(child: _buildMetrics()),
        ],
      ),
    );
  }

  Widget _buildMetrics() {
    return FutureBuilder<TechnicalDashboardMetrics>(
      future: _dashboardFuture,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(
            child: CircularProgressIndicator(color: AppColors.ustpNavy),
          );
        }
        if (snapshot.hasError || snapshot.data == null) {
          return Center(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Text(
                  'Could not load dashboard metrics',
                  style: TextStyle(color: AppColors.ustpDark),
                ),
                const SizedBox(height: 12),
                FilledButton(onPressed: _reload, child: const Text('Retry')),
              ],
            ),
          );
        }
        final metrics = snapshot.data!;
        return RefreshIndicator(
          color: AppColors.ustpNavy,
          onRefresh: _reload,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(17, 0, 17, 24),
            children: [
              Row(
                spacing: 5,
                children: [
                  Expanded(
                    child: _MetricCard(
                      value: metrics.totalUsers?.toString() ?? 'Unknown',
                      label: 'Total\nAccounts',
                      icon: Icons.people_outline_rounded,
                      color: const Color(0xFF7C3AED),
                      tint: const Color(0xFFF5F3FF),
                    ),
                  ),
                  Expanded(
                    child: _MetricCard(
                      value: metrics.activeUsers?.toString() ?? 'Unknown',
                      label: 'Active\nAccounts',
                      icon: Icons.people_outline_rounded,
                      color: const Color(0xFF2563EB),
                      tint: const Color(0xFFEFF6FF),
                    ),
                  ),
                  Expanded(
                    child: _MetricCard(
                      value: metrics.inactiveAccounts?.toString() ?? 'Unknown',
                      label: 'Inactive\nAccounts',
                      icon: Icons.people_outline_rounded,
                      color: const Color(0xFF475569),
                      tint: const Color(0xFFF1F5F9),
                    ),
                  ),
                  Expanded(
                    child: _MetricCard(
                      value: _health?.overallAt(DateTime.now()) ??
                          (_checkingHealth ? 'Checking…' : 'Unknown'),
                      label: 'System\nHealth',
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              _GrowthCard(data: metrics.userGrowth),
              const SizedBox(height: 14),
              _SystemHealthCard(
                status: _health,
                checking: _checkingHealth,
                onCheck: _checkHealth,
              ),
              const SizedBox(height: 14),
              _DatabaseOverviewCard(status: _health),
            ],
          ),
        );
      },
    );
  }
}

class _MetricCard extends StatelessWidget {
  const _MetricCard({
    required this.value,
    required this.label,
    this.icon,
    this.color,
    this.tint,
  });
  final String value, label;
  final IconData? icon;
  final Color? color, tint;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 6),
      decoration: _cardDecoration(),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          SizedBox(
            height: MediaQuery.textScalerOf(context).scale(24),
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(
                label,
                semanticsLabel: label.replaceAll('\n', ' '),
                textAlign: TextAlign.center,
                softWrap: false,
                style: const TextStyle(
                  fontFamily: 'Inter',
                  fontSize: 10,
                  height: 1.15,
                  color: AppColors.ustpMuted,
                ),
              ),
            ),
          ),
          const SizedBox(height: 4),
          SizedBox(
            height: MediaQuery.textScalerOf(context).scale(22),
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    value,
                    style: const TextStyle(
                      fontFamily: 'Poppins',
                      fontSize: 16,
                      height: 1.2,
                      fontWeight: FontWeight.w700,
                      color: AppColors.ustpDark,
                    ),
                  ),
                  if (icon != null) ...[
                    const SizedBox(width: 4),
                    Container(
                      width: 19,
                      height: 19,
                      decoration: BoxDecoration(
                        color: tint,
                        shape: BoxShape.circle,
                      ),
                      child: Icon(icon, size: 12, color: color),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _GrowthCard extends StatelessWidget {
  const _GrowthCard({required this.data});
  final List<UserGrowthData> data;

  @override
  Widget build(BuildContext context) {
    final compact = MediaQuery.sizeOf(context).width < 340;
    final hasGrowthData = data.any((point) => point.count > 0);
    final counts = data.map((point) => point.count).toList();
    final minCount =
        counts.isEmpty ? 0 : counts.reduce((a, b) => a < b ? a : b);
    final maxCount =
        counts.isEmpty ? 0 : counts.reduce((a, b) => a > b ? a : b);
    final padding = ((maxCount - minCount) * .15).ceil().clamp(1, 1000000);
    final minY = (minCount - padding).clamp(0, maxCount).toDouble();
    final maxY = (maxCount + padding).toDouble();
    return Container(
      height: compact ? 164 : 209,
      padding: EdgeInsets.fromLTRB(
        compact ? 12 : 16,
        compact ? 12 : 16,
        compact ? 8 : 12,
        compact ? 8 : 12,
      ),
      decoration: _cardDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  hasGrowthData
                      ? 'User Growth Trend (${data.first.count} -> ${data.last.count})'
                      : 'User Growth Trend',
                  style: TextStyle(
                    fontFamily: 'Poppins',
                    fontSize: compact ? 10.5 : 13,
                    fontWeight: FontWeight.w700,
                    color: AppColors.ustpDark,
                  ),
                ),
              ),
              Text(
                data.length < 2
                    ? ''
                    : '${data.first.month} - ${data.last.month}',
                style: TextStyle(
                  fontFamily: 'Inter',
                  fontSize: compact ? 9 : 11,
                  color: AppColors.ustpMuted,
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          if (!hasGrowthData)
            const Expanded(
              child: Center(
                child: Text(
                  'No user growth data available',
                  style: TextStyle(
                    fontFamily: 'Inter',
                    fontSize: 11,
                    color: AppColors.ustpMuted,
                  ),
                ),
              ),
            )
          else
            Expanded(
              child: LineChart(
                LineChartData(
                  // Give every month a full label slot, including both endpoints.
                  minX: -.5,
                  maxX: data.length - .5,
                  minY: minY,
                  maxY: maxY,
                  gridData: FlGridData(
                    show: true,
                    drawVerticalLine: true,
                    horizontalInterval: (maxY - minY) / 4,
                    verticalInterval: 1,
                    getDrawingHorizontalLine: (_) =>
                        const FlLine(color: Color(0xFFE8EDF4), strokeWidth: 1),
                    getDrawingVerticalLine: (_) =>
                        const FlLine(color: Color(0xFFF1F4F8), strokeWidth: 1),
                  ),
                  borderData: FlBorderData(show: false),
                  titlesData: FlTitlesData(
                    topTitles: const AxisTitles(
                      sideTitles: SideTitles(showTitles: false),
                    ),
                    rightTitles: const AxisTitles(
                      sideTitles: SideTitles(showTitles: false),
                    ),
                    leftTitles: const AxisTitles(
                      sideTitles: SideTitles(showTitles: false),
                    ),
                    bottomTitles: AxisTitles(
                      sideTitles: SideTitles(
                        showTitles: true,
                        interval: 1,
                        reservedSize: 18,
                        minIncluded: false,
                        maxIncluded: false,
                        getTitlesWidget: (v, meta) {
                          if (v != v.roundToDouble()) {
                            return const SizedBox.shrink();
                          }
                          final i = v.toInt();
                          if (i < 0 || i >= data.length) {
                            return const SizedBox.shrink();
                          }
                          return SideTitleWidget(
                            meta: meta,
                            space: 3,
                            child: ConstrainedBox(
                              constraints: BoxConstraints(
                                maxWidth:
                                    meta.parentAxisSize / data.length * .95,
                              ),
                              child: FittedBox(
                                fit: BoxFit.scaleDown,
                                child: Text(
                                  data[i].month,
                                  style: const TextStyle(
                                    fontFamily: 'Inter',
                                    fontSize: 10,
                                    color: AppColors.ustpMuted,
                                  ),
                                ),
                              ),
                            ),
                          );
                        },
                      ),
                    ),
                  ),
                  lineBarsData: [
                    LineChartBarData(
                      spots: List.generate(
                        data.length,
                        (i) => FlSpot(i.toDouble(), data[i].count.toDouble()),
                      ),
                      isCurved: false,
                      color: AppColors.ustpNavy,
                      barWidth: 1.5,
                      dotData: FlDotData(
                        show: true,
                        getDotPainter: (_, __, ___, ____) => FlDotCirclePainter(
                          radius: 2,
                          color: AppColors.ustpWhite,
                          strokeWidth: 1.2,
                          strokeColor: AppColors.ustpNavy,
                        ),
                      ),
                      belowBarData: BarAreaData(show: false),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _SystemHealthCard extends StatelessWidget {
  const _SystemHealthCard({
    required this.status,
    required this.checking,
    required this.onCheck,
  });

  final SystemHealthStatus? status;
  final bool checking;
  final VoidCallback onCheck;

  @override
  Widget build(BuildContext context) {
    final components = status?.components ?? const <String, String>{};
    final isChecking = checking || status == null;

    return Container(
      padding: const EdgeInsets.fromLTRB(12, 10, 12, 9),
      decoration: _cardDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Expanded(
                child: Text(
                  'System Health',
                  style: TextStyle(
                    fontFamily: 'Poppins',
                    fontSize: 10.5,
                    fontWeight: FontWeight.w700,
                    color: AppColors.ustpDark,
                  ),
                ),
              ),
              TextButton.icon(
                onPressed: checking ? null : onCheck,
                icon: const Icon(Icons.refresh_rounded, size: 12),
                label: const Text('Check now'),
                style: TextButton.styleFrom(
                  minimumSize: Size.zero,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 4,
                    vertical: 2,
                  ),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  textStyle: const TextStyle(fontFamily: 'Inter', fontSize: 8),
                ),
              ),
            ],
          ),
          const SizedBox(height: 3),
          for (final name in SystemHealthStatus.dashboardServiceNames)
            _HealthRow(
              label: name,
              status: isChecking ? 'Checking' : components[name] ?? 'Unknown',
              healthy: const [
                'Operational',
                'Configured',
                'Not monitored',
              ].contains(components[name]),
              checking:
                  isChecking || (components[name] ?? 'Unknown') == 'Unknown',
            ),
          const SizedBox(height: 6),
          Text(
            status?.error ??
                (status?.checkedAt == null
                    ? 'Refreshes every minute'
                    : 'Checked ${DateFormat('MMM d, h:mm a').format(status!.checkedAt!.toLocal())} · Refreshes every minute'),
            style: const TextStyle(
              fontFamily: 'Inter',
              fontSize: 9,
              color: AppColors.ustpMuted,
            ),
          ),
        ],
      ),
    );
  }
}

class _DatabaseOverviewCard extends StatelessWidget {
  const _DatabaseOverviewCard({required this.status});

  final SystemHealthStatus? status;

  @override
  Widget build(BuildContext context) {
    final fresh = status?.isFreshAt(DateTime.now()) ?? false;
    final details = fresh ? status?.database : null;
    final mongoStatus = fresh ? status?.components['MongoDB'] : null;
    final statusColor = switch (mongoStatus) {
      'Operational' => AppColors.success,
      'Unavailable' => AppColors.error,
      'Degraded' => const Color(0xFF9A5700),
      _ => AppColors.ustpMuted,
    };
    final rows = [
      ('MongoDB connection', mongoStatus ?? 'Unknown', statusColor),
      (
        'Storage and index allocation',
        _bytes(details?.allocatedBytes),
        AppColors.ustpDark
      ),
      (
        'Storage capacity',
        _bytes(details?.capacityBytes, fallback: 'Not monitored'),
        AppColors.ustpDark
      ),
      (
        'Available database storage',
        _bytes(details?.availableBytes),
        AppColors.ustpDark
      ),
      (
        'Last successful backup',
        _date(status?.database?.lastSuccessfulBackup),
        AppColors.ustpDark
      ),
      (
        'Last successful restoration test',
        _date(status?.database?.lastSuccessfulRestorationTest),
        AppColors.ustpDark
      ),
    ];

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: _cardDecoration(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            'Database Overview',
            style: TextStyle(
              fontFamily: 'Poppins',
              fontSize: 12,
              fontWeight: FontWeight.w700,
              color: AppColors.ustpDark,
            ),
          ),
          const SizedBox(height: 8),
          for (final (label, value, color) in rows)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    flex: 3,
                    child: Text(label, style: const TextStyle(fontSize: 11)),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    flex: 2,
                    child: Text(
                      value,
                      textAlign: TextAlign.end,
                      style: TextStyle(
                        color: color,
                        fontSize: 11,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }

  String _bytes(int? bytes, {String fallback = 'Unknown'}) {
    if (bytes == null) return fallback;
    if (bytes < 1024) return '$bytes B';
    const units = ['KiB', 'MiB', 'GiB', 'TiB'];
    var value = bytes / 1024;
    var unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
      value /= 1024;
      unit++;
    }
    return '${NumberFormat('0.#').format(value)} ${units[unit]}';
  }

  String _date(DateTime? date) =>
      date == null ? 'Not recorded' : DateFormat.yMMMd().format(date.toLocal());
}

class _HealthRow extends StatelessWidget {
  const _HealthRow({
    required this.label,
    required this.status,
    required this.healthy,
    required this.checking,
  });

  final String label;
  final String status;
  final bool healthy;
  final bool checking;
  @override
  Widget build(BuildContext context) {
    final color = checking
        ? AppColors.ustpMuted
        : healthy
            ? const Color(0xFF00A874)
            : AppColors.error;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        children: [
          Expanded(
            child: Text(
              label,
              style: const TextStyle(
                fontFamily: 'Inter',
                fontSize: 9,
                color: AppColors.ustpDark,
              ),
            ),
          ),
          Icon(Icons.circle, size: 7, color: color),
          const SizedBox(width: 5),
          SizedBox(
            width: 90,
            child: Text(
              status,
              textAlign: TextAlign.left,
              style: TextStyle(
                fontFamily: 'Inter',
                fontSize: 8.5,
                color: color,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

BoxDecoration _cardDecoration() => BoxDecoration(
      color: Colors.white,
      borderRadius: BorderRadius.circular(11),
      border: Border.all(color: const Color(0xFFE3EAF2)),
    );
