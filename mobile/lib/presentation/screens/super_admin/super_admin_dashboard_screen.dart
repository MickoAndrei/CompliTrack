import 'package:flutter/material.dart';
import 'package:fl_chart/fl_chart.dart';
import 'package:intl/intl.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/ustp_theme.dart';
import '../../../data/models/super_admin_dashboard_model.dart';
import '../../../data/repositories/super_admin_repository.dart';
import '../../../data/repositories/system_health_repository.dart';

class SuperAdminDashboardScreen extends StatefulWidget {
  const SuperAdminDashboardScreen({super.key});

  @override
  State<SuperAdminDashboardScreen> createState() => _SuperAdminDashboardScreenState();
}

class _SuperAdminDashboardScreenState extends State<SuperAdminDashboardScreen> {
  final SuperAdminRepository _superAdminRepository = SuperAdminRepository();
  final SystemHealthRepository _healthRepository = SystemHealthRepository();

  late Future<SuperAdminDashboardModel> _dashboardFuture;
  late Future<SystemHealthStatus> _healthFuture;

  @override
  void initState() {
    super.initState();
    _loadData();
  }

  void _loadData() {
    _dashboardFuture = _superAdminRepository.getDashboardMetrics();
    _healthFuture = _healthRepository.check();
  }

  Future<void> _refresh() async {
    setState(() {
      _loadData();
    });
    await Future.wait([_dashboardFuture, _healthFuture]);
  }

  @override
  Widget build(BuildContext context) {
    final tokens = Theme.of(context).extension<CompliTrackTokens>() ?? CompliTrackTokens.light;

    return FutureBuilder<SuperAdminDashboardModel>(
      future: _dashboardFuture,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator(color: AppColors.ustpNavy));
        }
        if (snapshot.hasError || snapshot.data == null) {
          return Center(
            child: Padding(
              padding: const EdgeInsets.all(24.0),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const Icon(Icons.error_outline_rounded, size: 48, color: AppColors.error),
                  const SizedBox(height: 16),
                  const Text(
                    'Failed to load dashboard metrics. Verify backend connectivity and permissions.',
                    textAlign: TextAlign.center,
                    style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 14, color: AppColors.ustpDark),
                  ),
                  const SizedBox(height: 20),
                  ElevatedButton(onPressed: _refresh, child: const Text('Retry')),
                ],
              ),
            ),
          );
        }

        final dashboard = snapshot.data!;
        final parsedGeneratedAt = dashboard.generatedAt != null ? DateTime.tryParse(dashboard.generatedAt!) : null;

        return RefreshIndicator(
          color: AppColors.ustpNavy,
          onRefresh: _refresh,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              // Header section
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  const Text(
                    'System Overview',
                    style: TextStyle(
                      fontFamily: 'Poppins',
                      fontSize: 18,
                      fontWeight: FontWeight.bold,
                      color: AppColors.ustpDark,
                    ),
                  ),
                  Text(
                    parsedGeneratedAt != null
                        ? 'Updated: ${DateFormat('MMM d, y • HH:mm').format(parsedGeneratedAt)}'
                        : 'Timestamp unavailable',
                    style: const TextStyle(
                      fontFamily: 'Instrument Sans',
                      fontSize: 11,
                      color: AppColors.ustpMuted,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 16),

              // KPI Grid
              Row(
                children: [
                  Expanded(
                    child: _KpiCard(
                      title: 'Total Users',
                      value: '${dashboard.totalUsers}',
                      icon: Icons.people_alt_rounded,
                      color: AppColors.ustpNavy,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: _KpiCard(
                      title: 'Active Accounts',
                      value: dashboard.activeUsers != null ? '${dashboard.activeUsers}' : 'Not recorded',
                      icon: Icons.verified_user_rounded,
                      color: AppColors.success,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 20),

              // User Growth Section (Cumulative Account Growth)
              Card(
                elevation: 0,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(16),
                  side: BorderSide(color: tokens.borderSubtle),
                ),
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'Cumulative Account Growth',
                        style: TextStyle(
                          fontFamily: 'Poppins',
                          fontSize: 15,
                          fontWeight: FontWeight.bold,
                          color: AppColors.ustpDark,
                        ),
                      ),
                      const SizedBox(height: 4),
                      const Text(
                        'Cumulative registered accounts through each reporting period',
                        style: TextStyle(
                          fontFamily: 'Instrument Sans',
                          fontSize: 12,
                          color: AppColors.ustpMuted,
                        ),
                      ),
                      const SizedBox(height: 24),
                      if (dashboard.growthUnavailable != null)
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: 20),
                          child: Center(
                            child: Text(
                              dashboard.growthUnavailable!,
                              style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 13, color: AppColors.warning),
                            ),
                          ),
                        )
                      else
                        SizedBox(
                          height: 180,
                          child: BarChart(
                            BarChartData(
                              alignment: BarChartAlignment.spaceAround,
                              maxY: _getMaxY(dashboard.userGrowth),
                              titlesData: FlTitlesData(
                                show: true,
                                bottomTitles: AxisTitles(
                                  sideTitles: SideTitles(
                                    showTitles: true,
                                    getTitlesWidget: (value, meta) {
                                      final index = value.toInt();
                                      if (index >= 0 && index < dashboard.userGrowth.length) {
                                        return Padding(
                                          padding: const EdgeInsets.only(top: 8.0),
                                          child: Text(
                                            dashboard.userGrowth[index].month.split(' ')[0],
                                            style: const TextStyle(fontSize: 10, fontFamily: 'Instrument Sans'),
                                          ),
                                        );
                                      }
                                      return const Text('');
                                    },
                                  ),
                                ),
                                leftTitles: AxisTitles(sideTitles: SideTitles(showTitles: false)),
                                topTitles: AxisTitles(sideTitles: SideTitles(showTitles: false)),
                                rightTitles: AxisTitles(sideTitles: SideTitles(showTitles: false)),
                              ),
                              gridData: FlGridData(show: false),
                              borderData: FlBorderData(show: false),
                              barGroups: dashboard.userGrowth.asMap().entries.map((entry) {
                                final idx = entry.key;
                                final item = entry.value;
                                return BarChartGroupData(
                                  x: idx,
                                  barRods: [
                                    BarChartRodData(
                                      toY: item.count.toDouble(),
                                      color: AppColors.ustpNavy,
                                      width: 20,
                                      borderRadius: BorderRadius.circular(6),
                                    ),
                                  ],
                                );
                              }).toList(),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 20),

              // System Health Section
              FutureBuilder<SystemHealthStatus>(
                future: _healthFuture,
                builder: (context, healthSnapshot) {
                  if (healthSnapshot.connectionState == ConnectionState.waiting) {
                    return const Card(
                      child: Padding(
                        padding: EdgeInsets.all(20),
                        child: Center(child: CircularProgressIndicator(color: AppColors.ustpNavy)),
                      ),
                    );
                  }
                  if (healthSnapshot.hasError || !healthSnapshot.hasData) {
                    return const Card(
                      child: Padding(
                        padding: EdgeInsets.all(16),
                        child: Text('Telemetry unavailable; monitored backend services status unknown.', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 13, color: AppColors.ustpMuted)),
                      ),
                    );
                  }
                  final health = healthSnapshot.data!;
                  return Card(
                    elevation: 0,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(16),
                      side: BorderSide(color: tokens.borderSubtle),
                    ),
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  const Text(
                                    'System Health',
                                    style: TextStyle(
                                      fontFamily: 'Poppins',
                                      fontSize: 15,
                                      fontWeight: FontWeight.bold,
                                      color: AppColors.ustpDark,
                                    ),
                                  ),
                                  if (health.checkedAt != null)
                                    Text(
                                      'Checked: ${DateFormat('HH:mm:ss').format(health.checkedAt!.toLocal())}${health.isStale ? ' (Stale)' : ''}',
                                      style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 11, color: AppColors.ustpMuted),
                                    ),
                                ],
                              ),
                              _StatusPill(status: health.overall),
                            ],
                          ),
                          const SizedBox(height: 12),
                          ...health.components.map((comp) => Padding(
                                padding: const EdgeInsets.symmetric(vertical: 6),
                                child: Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  children: [
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          Text(comp.name, style: const TextStyle(fontFamily: 'Instrument Sans', fontWeight: FontWeight.w600, fontSize: 13)),
                                          Text(comp.detail, style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 11, color: AppColors.ustpMuted)),
                                        ],
                                      ),
                                    ),
                                    _StatusIndicator(status: comp.status),
                                  ],
                                ),
                              )),
                          const Divider(height: 24),
                          // Database storage metrics & attention items
                          Text('Database Allocated Storage: ${health.allocatedBytesFormatted}', style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, color: AppColors.ustpDark)),
                          const SizedBox(height: 4),
                          Text('Last Successful Backup: ${health.lastSuccessfulBackup}', style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, color: AppColors.ustpMuted)),
                          if (health.attention.isNotEmpty) ...[
                            const SizedBox(height: 8),
                            const Text('Attention Items:', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.warning)),
                            ...health.attention.map((att) => Padding(
                                  padding: const EdgeInsets.only(top: 4),
                                  child: Text('• ${att is Map ? att['label'] : att}', style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 11, color: AppColors.ustpDark)),
                                )),
                          ],
                        ],
                      ),
                    ),
                  );
                },
              ),
              const SizedBox(height: 20),

              // Recent Technical Activity
              Card(
                elevation: 0,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(16),
                  side: BorderSide(color: tokens.borderSubtle),
                ),
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'Recent Technical Activity',
                        style: TextStyle(
                          fontFamily: 'Poppins',
                          fontSize: 15,
                          fontWeight: FontWeight.bold,
                          color: AppColors.ustpDark,
                        ),
                      ),
                      const SizedBox(height: 12),
                      if (dashboard.recentTechnicalActivity.isEmpty)
                        const Padding(
                          padding: EdgeInsets.symmetric(vertical: 12),
                          child: Text('No recent technical activity recorded.', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 13, color: AppColors.ustpMuted)),
                        )
                      else
                        ...dashboard.recentTechnicalActivity.map((activity) => ListTile(
                              contentPadding: EdgeInsets.zero,
                              leading: const CircleAvatar(
                                backgroundColor: Color(0xFFEBF3F9),
                                child: Icon(Icons.security_rounded, size: 18, color: AppColors.ustpNavy),
                              ),
                              title: Text(activity.label, style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 13, fontWeight: FontWeight.w600)),
                              subtitle: Text(
                                activity.at != null ? DateFormat('MMM d, y • HH:mm').format(DateTime.parse(activity.at!)) : 'Timestamp unavailable',
                                style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 11, color: AppColors.ustpMuted),
                              ),
                            )),
                    ],
                  ),
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  double _getMaxY(List<UserGrowthData> growth) {
    var max = 5.0;
    for (final item in growth) {
      if (item.count.toDouble() > max) max = item.count.toDouble();
    }
    return max * 1.2;
  }
}

class _KpiCard extends StatelessWidget {
  const _KpiCard({required this.title, required this.value, required this.icon, required this.color});
  final String title, value;
  final IconData icon;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Card(
      elevation: 0,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
      color: AppColors.ustpWhite,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(title, style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, color: AppColors.ustpMuted)),
                Icon(icon, size: 20, color: color),
              ],
            ),
            const SizedBox(height: 8),
            Text(value, style: const TextStyle(fontFamily: 'Poppins', fontSize: 24, fontWeight: FontWeight.bold, color: AppColors.ustpDark)),
          ],
        ),
      ),
    );
  }
}

class _StatusPill extends StatelessWidget {
  const _StatusPill({required this.status});
  final String status;

  @override
  Widget build(BuildContext context) {
    final color = status == 'Operational' ? AppColors.success : (status == 'Degraded' ? AppColors.warning : AppColors.ustpMuted);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        status,
        style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 11, fontWeight: FontWeight.bold, color: color),
      ),
    );
  }
}

class _StatusIndicator extends StatelessWidget {
  const _StatusIndicator({required this.status});
  final String status;

  @override
  Widget build(BuildContext context) {
    // Neutral indicator for Unknown and Not monitored (gray/neutral color #64748B)
    final color = status == 'Operational'
        ? AppColors.success
        : (status == 'Degraded' ? AppColors.warning : AppColors.ustpMuted);
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(width: 8, height: 8, decoration: BoxDecoration(color: color, shape: BoxShape.circle)),
        const SizedBox(width: 6),
        Text(status, style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.w500, color: color)),
      ],
    );
  }
}
