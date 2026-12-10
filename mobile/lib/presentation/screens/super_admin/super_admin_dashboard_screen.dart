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
  const SuperAdminDashboardScreen({super.key});

  @override
  State<SuperAdminDashboardScreen> createState() =>
      _SuperAdminDashboardScreenState();
}

class _SuperAdminDashboardScreenState extends State<SuperAdminDashboardScreen> {
  final SuperAdminRepository _repository = SuperAdminRepository();
  late Future<TechnicalDashboardMetrics> _dashboardFuture;
  final _healthKey = GlobalKey<_SystemHealthCardState>();

  @override
  void initState() {
    super.initState();
    _dashboardFuture = _repository.getDashboardMetrics();
  }

  Future<void> _reload() async {
    final healthFuture = _healthKey.currentState?._checkHealth();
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
      body: FutureBuilder<TechnicalDashboardMetrics>(
        future: _dashboardFuture,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(
                child: CircularProgressIndicator(color: AppColors.ustpNavy));
          }
          if (snapshot.hasError || snapshot.data == null) {
            return Center(
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                const Text('Could not load dashboard metrics',
                    style: TextStyle(color: AppColors.ustpDark)),
                const SizedBox(height: 12),
                FilledButton(onPressed: _reload, child: const Text('Retry')),
              ]),
            );
          }
          final metrics = snapshot.data!;
          return RefreshIndicator(
            color: AppColors.ustpNavy,
            onRefresh: _reload,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(17, 12, 17, 24),
              children: [
                Row(children: [
                  Expanded(
                      child: _MetricCard(
                          value: '${metrics.totalUsers}',
                          label: 'Total Users',
                          icon: Icons.person_outline_rounded,
                          color: const Color(0xFF2878FF),
                          tint: const Color(0xFFEEF5FF))),
                  const SizedBox(width: 8),
                  Expanded(
                      child: _MetricCard(
                          value: '${metrics.activeUsers}',
                          label: 'Active Users',
                          icon: Icons.people_rounded,
                          color: const Color(0xFF8B3DFF),
                          tint: const Color(0xFFF5F0FF))),
                ]),
                const SizedBox(height: 24),
                _GrowthCard(data: metrics.userGrowth),
                const SizedBox(height: 20),
                const Text('Storage capacity and utilization: Not monitored.'),
                const SizedBox(height: 14),
                _SystemHealthCard(key: _healthKey),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _MetricCard extends StatelessWidget {
  const _MetricCard(
      {required this.value,
      required this.label,
      required this.icon,
      required this.color,
      required this.tint});
  final String value, label;
  final IconData icon;
  final Color color, tint;

  @override
  Widget build(BuildContext context) {
    final compact = MediaQuery.sizeOf(context).width < 340;
    return Container(
      height: compact ? 60 : 76,
      padding: EdgeInsets.symmetric(horizontal: compact ? 10 : 14),
      decoration: _cardDecoration(),
      child: Row(children: [
        Container(
            width: compact ? 32 : 40,
            height: compact ? 32 : 40,
            decoration: BoxDecoration(
                color: tint, borderRadius: BorderRadius.circular(9)),
            child: Icon(icon, size: compact ? 18 : 21, color: color)),
        SizedBox(width: compact ? 9 : 11),
        Expanded(
            child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
              Text(value,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                      fontFamily: 'Poppins',
                      fontSize: compact ? 14 : 18,
                      height: 1.25,
                      fontWeight: FontWeight.w700,
                      color: AppColors.ustpDark)),
              Text(label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                      fontFamily: 'Inter',
                      fontSize: compact ? 9 : 11,
                      color: AppColors.ustpMuted)),
            ])),
      ]),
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
      padding: EdgeInsets.fromLTRB(compact ? 12 : 16, compact ? 12 : 16,
          compact ? 8 : 12, compact ? 8 : 12),
      decoration: _cardDecoration(),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(
              child: Text(
                  hasGrowthData
                      ? 'User Growth Trend (${data.first.count} -> ${data.last.count})'
                      : 'User Growth Trend',
                  style: TextStyle(
                      fontFamily: 'Poppins',
                      fontSize: compact ? 10.5 : 13,
                      fontWeight: FontWeight.w700,
                      color: AppColors.ustpDark))),
          Text(
              data.length < 2 ? '' : '${data.first.month} - ${data.last.month}',
              style: TextStyle(
                  fontFamily: 'Inter',
                  fontSize: compact ? 9 : 11,
                  color: AppColors.ustpMuted)),
        ]),
        const SizedBox(height: 12),
        if (!hasGrowthData)
          const Expanded(
            child: Center(
              child: Text(
                'No user growth data available',
                style: TextStyle(
                    fontFamily: 'Inter',
                    fontSize: 11,
                    color: AppColors.ustpMuted),
              ),
            ),
          )
        else
          Expanded(
              child: LineChart(LineChartData(
            minX: 0,
            maxX: data.length < 2 ? 1 : (data.length - 1).toDouble(),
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
              topTitles:
                  const AxisTitles(sideTitles: SideTitles(showTitles: false)),
              rightTitles:
                  const AxisTitles(sideTitles: SideTitles(showTitles: false)),
              leftTitles:
                  const AxisTitles(sideTitles: SideTitles(showTitles: false)),
              bottomTitles: AxisTitles(
                  sideTitles: SideTitles(
                      showTitles: true,
                      interval: 1,
                      reservedSize: 18,
                      getTitlesWidget: (v, _) {
                        if (v != v.roundToDouble())
                          return const SizedBox.shrink();
                        final i = v.toInt();
                        if (i < 0 || i >= data.length)
                          return const SizedBox.shrink();
                        return Text(data[i].month,
                            style: const TextStyle(
                                fontFamily: 'Inter',
                                fontSize: 10,
                                color: AppColors.ustpMuted));
                      })),
            ),
            lineBarsData: [
              LineChartBarData(
                  spots: List.generate(data.length,
                      (i) => FlSpot(i.toDouble(), data[i].count.toDouble())),
                  isCurved: false,
                  color: AppColors.ustpNavy,
                  barWidth: 1.5,
                  dotData: FlDotData(
                      show: true,
                      getDotPainter: (_, __, ___, ____) => FlDotCirclePainter(
                          radius: 2,
                          color: AppColors.ustpWhite,
                          strokeWidth: 1.2,
                          strokeColor: AppColors.ustpNavy)),
                  belowBarData: BarAreaData(show: false))
            ],
          ))),
      ]),
    );
  }
}

class _SystemHealthCard extends StatefulWidget {
  const _SystemHealthCard({super.key});

  @override
  State<_SystemHealthCard> createState() => _SystemHealthCardState();
}

class _SystemHealthCardState extends State<_SystemHealthCard>
    with WidgetsBindingObserver {
  final SystemHealthRepository _repository = SystemHealthRepository();
  SystemHealthStatus? _status;
  bool _checking = false;
  Timer? _refreshTimer;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _checkHealth();
    _refreshTimer = Timer.periodic(const Duration(minutes: 1), (_) {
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
    _refreshTimer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  Future<void> _checkHealth() async {
    if (_checking) return;
    setState(() => _checking = true);
    final status = await _repository.check();
    if (!mounted) return;
    setState(() {
      _status = status;
      _checking = false;
    });
  }

  @override
  Widget build(BuildContext context) {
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
                onPressed: _checking ? null : _checkHealth,
                icon: const Icon(Icons.refresh_rounded, size: 12),
                label: const Text('Check now'),
                style: TextButton.styleFrom(
                  minimumSize: Size.zero,
                  padding:
                      const EdgeInsets.symmetric(horizontal: 4, vertical: 2),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  textStyle: const TextStyle(fontFamily: 'Inter', fontSize: 8),
                ),
              ),
            ],
          ),
          const SizedBox(height: 3),
          if (_status == null || _status!.components.isEmpty)
            for (final name in SystemHealthStatus.serviceNames)
              _HealthRow(
                label: name,
                status: 'Checking',
                healthy: false,
                checking: true,
              )
          else
            for (final entry in _status!.components.entries)
              _HealthRow(
                label: entry.key,
                status: _checking ? 'Checking' : entry.value,
                healthy: const ['Operational', 'Configured', 'Not monitored']
                    .contains(entry.value),
                checking: _checking || entry.value == 'Unknown',
              ),
          const SizedBox(height: 6),
          Text(
            _status?.error ??
                (_status?.checkedAt == null
                    ? 'Refreshes every minute'
                    : 'Checked ${DateFormat('MMM d, h:mm a').format(_status!.checkedAt!.toLocal())} · Refreshes every minute'),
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
