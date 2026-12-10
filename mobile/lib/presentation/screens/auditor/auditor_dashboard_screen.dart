import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:percent_indicator/circular_percent_indicator.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_icons.dart';
import '../../../data/models/assigned_audit_model.dart';
import '../../../data/models/compliance_check_model.dart';
import '../../../data/repositories/compliance_repository.dart';
import '../../widgets/auditor_page_header.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/status_badge.dart';
import '../../widgets/ustp_app_bar.dart';

class AuditorDashboardScreen extends StatefulWidget {
  const AuditorDashboardScreen({super.key});

  @override
  State<AuditorDashboardScreen> createState() => _AuditorDashboardScreenState();
}

class _AuditorDashboardScreenState extends State<AuditorDashboardScreen> {
  final _repository = ComplianceRepository();
  late Future<
      ({
        List<ComplianceCheckModel> checks,
        AssignedAuditsResponseModel assignedAudits
      })> _futureData;

  @override
  void initState() {
    super.initState();
    _futureData = _loadData();
  }

  Future<
      ({
        List<ComplianceCheckModel> checks,
        AssignedAuditsResponseModel assignedAudits
      })> _loadData() async {
    final checks = await _repository.getChecks(perPage: 100);
    final assignedAudits = await _repository.getAssignedAudits(perPage: 5);
    return (checks: checks, assignedAudits: assignedAudits);
  }

  Future<void> _refresh() async {
    setState(() => _futureData = _loadData());
    await _futureData;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: UstpAppBar(
        onProfileTap: () => context.go('/auditor/profile'),
        onNotificationTap: () async =>
            context.go('/auditor/profile/notifications'),
      ),
      body: FutureBuilder<
          ({
            List<ComplianceCheckModel> checks,
            AssignedAuditsResponseModel assignedAudits
          })>(
        future: _futureData,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return _LoadError(
              message: 'Could not load auditor overview.',
              onRetry: _refresh,
            );
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final data = snapshot.data!;
          final checks = data.checks;
          final assignedAudits = data.assignedAudits;

          final compliant =
              checks.where((check) => check.result == 'compliant').length;
          final nonCompliant =
              checks.where((check) => check.result == 'non_compliant').length;
          final open =
              checks.where((check) => check.correctiveStatus == 'open').length;

          return RefreshIndicator(
            onRefresh: _refresh,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(12, 0, 12, 18),
              children: [
                Row(
                  children: [
                    const Expanded(
                      child: AuditorPageHeader(
                        title: 'Performance Overview',
                        subtitle: 'Your compliance activity at a glance',
                      ),
                    ),
                    FilledButton.icon(
                      onPressed: () => context.go('/auditor/checks'),
                      style: FilledButton.styleFrom(
                        backgroundColor: AppColors.ustpGold,
                        foregroundColor: AppColors.ustpDark,
                        padding: const EdgeInsets.symmetric(
                          horizontal: 11,
                          vertical: 10,
                        ),
                        textStyle: const TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.bold,
                        ),
                      ),
                      icon: const Icon(AppIcons.compliance, size: 16),
                      label: const Text('My Assigned Audits'),
                    ),
                  ],
                ),
                GridView.count(
                  crossAxisCount: 2,
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  crossAxisSpacing: 8,
                  mainAxisSpacing: 8,
                  childAspectRatio: 1.85,
                  children: [
                    _MetricCard(
                      title: 'ASSIGNED AUDITS',
                      value: assignedAudits.summary.total,
                      icon: AppIcons.compliance,
                    ),
                    _MetricCard(
                      title: 'IN PROGRESS',
                      value: assignedAudits.summary.inProgress,
                      icon: AppIcons.inProgress,
                      iconColor: AppColors.warning,
                    ),
                    _MetricCard(
                      title: 'OPEN CARs ASSIGNED',
                      value: open,
                      icon: AppIcons.open,
                      iconColor: AppColors.error,
                    ),
                    _MetricCard(
                      title: 'COMPLETED AUDITS',
                      value: assignedAudits.summary.completed,
                      icon: AppIcons.closed,
                      iconColor: AppColors.success,
                    ),
                  ],
                ),
                const SizedBox(height: 14),
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: _cardDecoration(),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text(
                            'My Assigned Audits',
                            style: TextStyle(
                              fontFamily: 'Poppins',
                              fontSize: 13,
                              fontWeight: FontWeight.bold,
                              color: AppColors.ustpDark,
                            ),
                          ),
                          TextButton(
                            onPressed: () => context.go('/auditor/checks'),
                            style: TextButton.styleFrom(
                              visualDensity: VisualDensity.compact,
                              foregroundColor: AppColors.ustpNavy,
                            ),
                            child: const Row(
                              children: [
                                Text(
                                  'View All',
                                  style: TextStyle(
                                    fontSize: 11,
                                    fontWeight: FontWeight.bold,
                                  ),
                                ),
                                SizedBox(width: 4),
                                Icon(Icons.arrow_forward, size: 12),
                              ],
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 6),
                      if (assignedAudits.audits.isEmpty)
                        const EmptyState(
                          title: 'No assigned audits yet',
                          subtitle:
                              'Your audits will appear after an authorized assignment.',
                          icon: AppIcons.compliance,
                        )
                      else
                        for (final audit in assignedAudits.audits.take(3))
                          _AssignedAuditRow(audit: audit),
                    ],
                  ),
                ),
                const SizedBox(height: 14),
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: _cardDecoration(),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'Compliant vs Non-Compliant',
                        style: TextStyle(
                          fontFamily: 'Poppins',
                          fontSize: 13,
                          fontWeight: FontWeight.bold,
                          color: AppColors.ustpDark,
                        ),
                      ),
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          CircularPercentIndicator(
                            radius: 38,
                            lineWidth: 9,
                            percent:
                                checks.isEmpty ? 0 : compliant / checks.length,
                            circularStrokeCap: CircularStrokeCap.butt,
                            progressColor: AppColors.success,
                            backgroundColor: AppColors.error,
                            center: Column(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(
                                  '${checks.length}',
                                  style: const TextStyle(
                                    fontFamily: 'Poppins',
                                    fontWeight: FontWeight.bold,
                                    fontSize: 17,
                                    color: AppColors.ustpDark,
                                  ),
                                ),
                                const Text(
                                  'TOTAL',
                                  style: TextStyle(
                                    fontSize: 8,
                                    color: AppColors.ustpMuted,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(width: 18),
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              _LegendRow(
                                color: AppColors.success,
                                label: '$compliant Compliant',
                              ),
                              const SizedBox(height: 8),
                              _LegendRow(
                                color: AppColors.error,
                                label: '$nonCompliant Non-Compliant',
                              ),
                            ],
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 14),
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: _cardDecoration(),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'Recent Status Changes',
                        style: TextStyle(
                          fontFamily: 'Poppins',
                          fontSize: 13,
                          fontWeight: FontWeight.bold,
                          color: AppColors.ustpDark,
                        ),
                      ),
                      const SizedBox(height: 8),
                      if (checks.isEmpty)
                        const EmptyState(
                          title: 'No recent checks',
                          subtitle:
                              'Your latest check activity will appear here.',
                          icon: AppIcons.compliance,
                        )
                      else
                        for (final check in checks.take(3))
                          _RecentCheckRow(check: check),
                    ],
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _MetricCard extends StatelessWidget {
  const _MetricCard({
    required this.title,
    required this.value,
    required this.icon,
    this.iconColor = AppColors.ustpNavy,
  });

  final String title;
  final int value;
  final IconData icon;
  final Color iconColor;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(9),
      decoration: _cardDecoration(),
      child: Row(
        children: [
          Container(
            padding: const EdgeInsets.all(8),
            decoration: BoxDecoration(
              color: AppColors.ustpLight,
              borderRadius: BorderRadius.circular(9),
            ),
            child: Icon(icon, size: 18, color: iconColor),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 8,
                    color: AppColors.ustpMuted,
                  ),
                ),
                Text(
                  '$value',
                  style: const TextStyle(
                    fontFamily: 'Poppins',
                    fontSize: 17,
                    fontWeight: FontWeight.bold,
                    color: AppColors.ustpDark,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _AssignedAuditRow extends StatelessWidget {
  const _AssignedAuditRow({required this.audit});

  final AssignedAuditModel audit;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 6),
      padding: const EdgeInsets.all(8),
      decoration: BoxDecoration(
        color: AppColors.ustpLight,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${audit.code} · ${audit.department}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 10,
                    fontWeight: FontWeight.bold,
                    color: AppColors.ustpNavy,
                  ),
                ),
                Text(
                  audit.title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 9,
                    color: AppColors.ustpDark,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 6),
          StatusBadge(status: audit.status),
        ],
      ),
    );
  }
}

class _LegendRow extends StatelessWidget {
  const _LegendRow({required this.color, required this.label});

  final Color color;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Container(
          width: 7,
          height: 7,
          decoration: BoxDecoration(color: color, shape: BoxShape.circle),
        ),
        const SizedBox(width: 6),
        Text(
          label,
          style: const TextStyle(fontSize: 10, color: AppColors.ustpDark),
        ),
      ],
    );
  }
}

class _RecentCheckRow extends StatelessWidget {
  const _RecentCheckRow({required this.check});

  final ComplianceCheckModel check;

  @override
  Widget build(BuildContext context) {
    final status = check.correctiveStatus ?? check.result;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        children: [
          const Icon(Icons.circle, color: AppColors.ustpNavy, size: 5),
          const SizedBox(width: 7),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${check.checkCode} ${check.correctiveStatus == null ? 'marked ${check.result.replaceAll('_', '-')}' : 'moved to ${_label(check.correctiveStatus!)}'}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 9,
                    fontWeight: FontWeight.w600,
                    color: AppColors.ustpDark,
                  ),
                ),
                Text(
                  DateFormat('MMM d').format(check.createdAt.toLocal()),
                  style: const TextStyle(
                    fontSize: 8,
                    color: AppColors.ustpMuted,
                  ),
                ),
              ],
            ),
          ),
          StatusBadge(status: status),
        ],
      ),
    );
  }
}

class _LoadError extends StatelessWidget {
  const _LoadError({required this.message, required this.onRetry});

  final String message;
  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(message, textAlign: TextAlign.center),
            const SizedBox(height: 12),
            OutlinedButton.icon(
              onPressed: onRetry,
              icon: const Icon(AppIcons.refresh),
              label: const Text('Retry'),
            ),
          ],
        ),
      ),
    );
  }
}

BoxDecoration _cardDecoration() => BoxDecoration(
      color: AppColors.ustpWhite,
      borderRadius: BorderRadius.circular(12),
      border: Border.all(color: const Color(0xFFE2E8F0)),
    );

String _label(String status) => switch (status) {
      'in_progress' => 'In Progress',
      'open' => 'Open',
      'closed' => 'Closed',
      _ => status,
    };
