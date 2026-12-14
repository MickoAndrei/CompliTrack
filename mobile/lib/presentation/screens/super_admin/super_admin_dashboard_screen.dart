import '../../../core/services/mobile_telemetry.dart';

import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/models/super_admin_dashboard_model.dart';
import '../../../data/repositories/super_admin_repository.dart';
import '../../../data/repositories/system_health_repository.dart';
import '../admin/admin_notifications_screen.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/audit_dashboard.dart' show DashboardPanel;
import '../../widgets/admin_totals.dart';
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
    with LiveScreen<SuperAdminDashboardScreen> {
  @override
  Future<void> refreshVisible() async {
    if (_health?.checkedAt == null ||
        DateTime.now().difference(_health!.checkedAt!).inMinutes >= 1)
      _checkHealth();
    await refreshFuture(() => _dashboardFuture, _repository.getDashboardMetrics,
        (next) => _dashboardFuture = next);
  }

  late final _repository = widget.repository ?? SuperAdminRepository();
  late Future<TechnicalDashboardMetrics> _dashboardFuture;
  late final _healthRepository =
      widget.healthRepository ?? SystemHealthRepository();
  SystemHealthStatus? _health;
  bool _checkingHealth = false;

  @override
  void initState() {
    super.initState();
    _dashboardFuture = _repository.getDashboardMetrics();

    _checkHealth();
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
      body: _buildMetrics(),
    );
  }

  Widget _buildMetrics() {
    return FutureBuilder<TechnicalDashboardMetrics>(
        future: _dashboardFuture,
        builder: (context, snapshot) {
          if (!snapshot.hasData &&
              snapshot.connectionState == ConnectionState.waiting) {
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
          return RefreshIndicator.adaptive(
              onRefresh: _reload,
              child: ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: EdgeInsets.fromLTRB(
                      16, 16, 16, 20 + MediaQuery.paddingOf(context).bottom),
                  children: [
                    const DashboardHeading.workspace('Super Admin Dashboard'),
                    const SizedBox(height: 16),
                    AdminTotals(children: [
                      AdminTotal.formatted(
                          'Total accounts',
                          metrics.totalUsers?.toString() ?? '—',
                          AppColors.ustpNavy),
                      AdminTotal.formatted(
                          'Active',
                          metrics.activeUsers?.toString() ?? '—',
                          const Color(0xff057857)),
                      AdminTotal.formatted('Inactive',
                          metrics.inactiveAccounts?.toString() ?? '—', _muted),
                    ]),
                    const SizedBox(height: 16),
                    _GrowthCard(data: metrics.userGrowth),
                    const SizedBox(height: 16),
                    _SystemHealthCard(
                        status: _health,
                        checking: _checkingHealth,
                        onCheck: _checkHealth),
                    const SizedBox(height: 16),
                    _DatabaseOverviewCard(status: _health),
                  ]));
        });
  }
}

const _muted = Color(0xff516480);
const _rule = Color(0xffe5ebf3);

class _GrowthCard extends StatelessWidget {
  const _GrowthCard({required this.data});
  final List<UserGrowthData> data;

  @override
  Widget build(BuildContext context) {
    final peak = data.fold(0, (v, p) => p.count > v ? p.count : v);
    if (peak == 0)
      return const DashboardPanel(
          title: 'User Growth', child: Text('No user growth data available.'));
    final first = data.first;
    final last = data.last;
    final range =
        data.length == 1 ? first.month : '${first.month} – ${last.month}';
    final delta = last.count - first.count;
    final change =
        delta == 0 ? 'No change' : '${delta > 0 ? "+" : ""}$delta accounts';
    final color = delta > 0 ? const Color(0xff057857) : _muted;
    return DashboardPanel(
        title: 'User Growth',
        child:
            Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 4,
              children: [
                Text(range,
                    style: Theme.of(context)
                        .textTheme
                        .bodySmall
                        ?.copyWith(color: _muted)),
                if (data.length > 1)
                  Text(change,
                      style: TextStyle(
                          color: color,
                          fontWeight: FontWeight.w600,
                          fontSize: 13)),
              ]),
          const SizedBox(height: 14),
          Semantics(
              label: data.map((p) => '${p.month}: ${p.count}').join(', '),
              child: SizedBox(
                  height: 122,
                  child: LineChart(
                      LineChartData(
                          minX: -.35,
                          maxX: data.length - .65,
                          minY: 0,
                          maxY: peak * 1.15,
                          borderData: FlBorderData(show: false),
                          gridData: FlGridData(
                              drawVerticalLine: false,
                              horizontalInterval: peak / 3,
                              getDrawingHorizontalLine: (_) =>
                                  const FlLine(color: _rule, strokeWidth: 1)),
                          titlesData: const FlTitlesData(show: false),
                          lineBarsData: [
                            LineChartBarData(
                                spots: [
                                  for (final (i, p) in data.indexed)
                                    FlSpot(i.toDouble(), p.count.toDouble())
                                ],
                                color: AppColors.ustpNavy,
                                barWidth: 2.5,
                                belowBarData: BarAreaData(
                                    show: true,
                                    gradient: const LinearGradient(
                                        begin: Alignment.topCenter,
                                        end: Alignment.bottomCenter,
                                        colors: [
                                          Color(0x263466da),
                                          Color(0x033466da)
                                        ])),
                                dotData: FlDotData(
                                    getDotPainter: (_, __, ___, ____) =>
                                        FlDotCirclePainter(
                                            radius: 3,
                                            color: Colors.white,
                                            strokeWidth: 2,
                                            strokeColor: AppColors.ustpNavy)))
                          ]),
                      duration: MediaQuery.disableAnimationsOf(context)
                          ? Duration.zero
                          : const Duration(milliseconds: 240)))),
          const SizedBox(height: 10),
          Row(children: [
            for (final p in data)
              Expanded(
                  child: FittedBox(
                      fit: BoxFit.scaleDown,
                      child: Column(children: [
                        Text(p.month.split(' ').first,
                            style:
                                const TextStyle(fontSize: 12, color: _muted)),
                        Text('${p.count}',
                            style: const TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w600,
                                color: AppColors.ustpNavy))
                      ])))
          ])
        ]));
  }
}

Color _statusColor(String value) => switch (value) {
      'Operational' || 'Configured' => const Color(0xff057857),
      'Unavailable' => AppColors.error,
      'Degraded' || 'Not Configured' => const Color(0xff995000),
      _ => _muted
    };

class _InfoRow extends StatelessWidget {
  const _InfoRow(this.label, this.value, {this.health = false});
  final String label, value;
  final bool health;
  @override
  Widget build(BuildContext context) {
    final color = health ? _statusColor(value) : AppColors.ustpDark;
    final name =
        Text(label, style: const TextStyle(fontSize: 13, color: _muted));
    final detail = Text(value,
        style:
            TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: color));
    return Container(
        decoration:
            const BoxDecoration(border: Border(top: BorderSide(color: _rule))),
        padding: const EdgeInsets.symmetric(vertical: 10),
        child: MediaQuery.textScalerOf(context).scale(13) > 17
            ? Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [name, detail])
            : Row(children: [
                Expanded(flex: 3, child: name),
                const SizedBox(width: 10),
                Flexible(
                    flex: 2,
                    child: Row(
                        mainAxisAlignment: MainAxisAlignment.end,
                        children: [
                          if (health) ...[
                            Icon(Icons.circle, size: 7, color: color),
                            const SizedBox(width: 6)
                          ],
                          Flexible(
                              child: DefaultTextStyle.merge(
                                  textAlign: TextAlign.end, child: detail))
                        ]))
              ]));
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
    final fresh = status?.isFreshAt(DateTime.now()) ?? false;
    final overall = checking
        ? 'Checking…'
        : fresh
            ? status!.overall
            : 'Unknown';
    final checked = status?.checkedAt?.toLocal();
    return DashboardPanel(
        title: 'System Health',
        action: IconButton(
            tooltip: 'Check now',
            onPressed: checking ? null : onCheck,
            icon: checking
                ? const SizedBox.square(
                    dimension: 18,
                    child: CircularProgressIndicator(strokeWidth: 2))
                : const Icon(Icons.refresh_rounded, color: AppColors.ustpNavy)),
        child:
            Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          if (status?.error != null && !checking)
            Text(status!.error!, style: const TextStyle(color: _muted))
          else ...[
            Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: Text(overall,
                    style: TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w700,
                        color: _statusColor(overall)))),
            for (final name in SystemHealthStatus.dashboardServiceNames)
              _InfoRow(
                  name,
                  fresh
                      ? status!.components[name] ?? 'Unknown'
                      : checking
                          ? 'Checking…'
                          : 'Unknown',
                  health: true),
            if (checked != null)
              Text(
                  'Checked ${DateFormat('MMM d, h:mm a').format(checked)} · Refreshes every minute',
                  style: Theme.of(context)
                      .textTheme
                      .bodySmall
                      ?.copyWith(color: _muted))
          ]
        ]));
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
    final rows = [
      ('MongoDB connection', mongoStatus ?? 'Unknown'),
      ('Storage and index allocation', _bytes(details?.allocatedBytes)),
      (
        'Storage capacity',
        _bytes(details?.capacityBytes, fallback: 'Not monitored')
      ),
      ('Available database storage', _bytes(details?.availableBytes)),
      ('Last successful backup', _date(status?.database?.lastSuccessfulBackup)),
      (
        'Last successful restoration test',
        _date(status?.database?.lastSuccessfulRestorationTest)
      ),
    ];

    return DashboardPanel(
        title: 'Database Overview',
        child: !fresh
            ? Text(
                status == null
                    ? 'Checking database…'
                    : 'Database details are unavailable until the next successful health check.',
                style: const TextStyle(color: _muted))
            : Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                for (final (label, value) in rows)
                  _InfoRow(label, value, health: label == 'MongoDB connection')
              ]));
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
