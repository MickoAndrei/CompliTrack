import '../../widgets/admin_totals.dart';
import '../../widgets/audit_dashboard.dart';
import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/models/atl_dashboard_model.dart';
import '../../../data/repositories/atl_workspace_repository.dart';
import '../../navigation/admin_shell.dart';
import 'admin_portal_section_screen.dart';

class AdminDashboardScreen extends StatefulWidget {
  const AdminDashboardScreen({super.key, this.repository});

  final AtlWorkspaceRepository? repository;

  @override
  State<AdminDashboardScreen> createState() => _AdminDashboardScreenState();
}

class _AdminDashboardScreenState extends State<AdminDashboardScreen> {
  late final _repository = widget.repository ?? AtlWorkspaceRepository();
  @override
  Widget build(BuildContext context) => AuditDashboard<AtlDashboard>(
        title: 'Audit Team Leader Dashboard',
        load: _repository.dashboard,
        cycles: (data) => data.cycles,
        selected: (data) => data.selectedCycle,
        sections: (context, dashboard) => [
          _Metrics(dashboard: dashboard),
          const SizedBox(height: 12),
          DashboardPanel(
            title: 'Organizational Compliance',
            subtitle: 'Accepted audits · C ÷ (C + N)',
            action: TextButton(
              onPressed: () => context.go(AdminSection.reports.path),
              child: const Text('Reports'),
            ),
            child: _OrganizationalCompliance(dashboard.departments),
          ),
          const SizedBox(height: 12),
          DashboardPanel(
            title: 'Audit Status',
            subtitle: 'All audit assignments within your scope',
            action: TextButton(
              onPressed: () => context.go(AdminSection.plans.path),
              child: const Text('Audit Plans'),
            ),
            child: DashboardBreakdown(
              totalLabel: 'Assignments',
              entries: [
                (
                  label: 'Pending review',
                  count: dashboard.pendingReviews,
                  color: _gold
                ),
                (
                  label: 'Other active',
                  count: math.max(
                      0, dashboard.activeAudits - dashboard.pendingReviews),
                  color: _blue
                ),
                (
                  label: 'Other statuses',
                  count: math.max(
                      0, dashboard.assignmentTotal - dashboard.activeAudits),
                  color: _slate
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          DashboardPanel(
            title: 'Audit Team Overview',
            subtitle: 'Active accounts within CET',
            child: DashboardBreakdown(
              totalLabel: 'Active accounts',
              entries: [
                (
                  label: 'Total Auditors',
                  count: dashboard.auditors,
                  color: _blue
                ),
                (
                  label: 'Total Auditees',
                  count: dashboard.auditees,
                  color: _gold
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          DashboardPanel(
            title: 'Requires Attention',
            child: Column(
              children: [
                DashboardAttentionRow(
                  count: dashboard.pendingReviews,
                  label: 'Pending audit reviews',
                  onTap: () => context.go(AdminSection.reviews.path),
                ),
                const Divider(),
                DashboardAttentionRow(
                  count: dashboard.overdueCars,
                  label: 'Overdue CARs',
                  onTap: () => openAdminPortal(
                      context, '/admin/compliance-records?monitor=1&overdue=1'),
                ),
                const Divider(),
                DashboardAttentionRow(
                  count:
                      math.max(0, dashboard.openCars - dashboard.overdueCars),
                  label: 'Other open CARs',
                  onTap: () => context.go(AdminSection.corrective.path),
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          DashboardPanel(
            title: 'Audit Assignment Progress',
            subtitle:
                'View checklist completion, individual assignments and returned submissions in the audit workspace.',
            child: Align(
              alignment: Alignment.centerLeft,
              child: OutlinedButton(
                onPressed: () => context.go(AdminSection.plans.path),
                child: const Text('View plan assignments'),
              ),
            ),
          ),
        ],
      );
}

const _blue = Color(0xFF254775);
const _gold = Color(0xFFD6AD48);
const _slate = Color(0xFF94A3B8);

class _Metrics extends StatelessWidget {
  const _Metrics({required this.dashboard});

  final AtlDashboard dashboard;

  @override
  Widget build(BuildContext context) {
    return AdminTotals(children: [
      AdminTotal('Active\nAudits', dashboard.activeAudits, AppColors.ustpNavy,
          semanticLabel: 'Active Audits',
          onTap: () => context.go(AdminSection.plans.path)),
      AdminTotal(
          'Pending\nReviews', dashboard.pendingReviews, const Color(0xff205bbc),
          semanticLabel: 'Pending Audit Reviews',
          onTap: () => context.go(AdminSection.reviews.path)),
      AdminTotal('Open\nCARs', dashboard.openCars, const Color(0xffac4215),
          semanticLabel: 'Open CARs',
          onTap: () => context.go(AdminSection.corrective.path)),
      AdminTotal('Overdue\nCARs', dashboard.overdueCars, AppColors.error,
          semanticLabel: 'Overdue Corrective Actions',
          onTap: () => openAdminPortal(
              context, '/admin/compliance-records?monitor=1&overdue=1'))
    ]);
  }
}

class _OrganizationalCompliance extends StatefulWidget {
  const _OrganizationalCompliance(this.units);
  final List<AtlDepartmentCompliance> units;
  @override
  State<_OrganizationalCompliance> createState() =>
      _OrganizationalComplianceState();
}

class _OrganizationalComplianceState extends State<_OrganizationalCompliance> {
  final controller = ScrollController();
  final percent = NumberFormat('0.#');
  @override
  void dispose() {
    controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final units = widget.units;
    if (units.isEmpty)
      return const Text(
          'No departments or offices are available in your scope.');
    const visible = 5;
    final scrollable = units.length > visible;
    final extent =
        math.max(44.0, MediaQuery.textScalerOf(context).scale(14) * 1.6 + 20);
    return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          SizedBox(
              height: extent * math.min(visible, units.length),
              child: Scrollbar(
                  controller: controller,
                  thumbVisibility: scrollable,
                  child: ListView.builder(
                      key: const ValueKey('organization-compliance-list'),
                      primary: false,
                      controller: controller,
                      physics: scrollable
                          ? const ClampingScrollPhysics()
                          : const NeverScrollableScrollPhysics(),
                      padding: EdgeInsets.only(right: scrollable ? 12 : 0),
                      itemExtent: extent,
                      itemCount: units.length,
                      itemBuilder: (context, index) {
                        final unit = units[index];
                        final value = unit.percentage;
                        final status = value == null
                            ? 'Not Yet Assessed'
                            : '${percent.format(value)}%';
                        return Tooltip(
                            message:
                                '${unit.name}\n${unit.completedAudits} accepted audits · C ${unit.compliant} · N ${unit.nonCompliant} · O ${unit.observations}',
                            child: Column(
                                mainAxisAlignment: MainAxisAlignment.center,
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                spacing: 4,
                                children: [
                                  Row(children: [
                                    Expanded(
                                        child: Text(unit.name,
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis)),
                                    const SizedBox(width: 8),
                                    ConstrainedBox(
                                        constraints: BoxConstraints(
                                            maxWidth: MediaQuery.sizeOf(context)
                                                    .width *
                                                .48),
                                        child: FittedBox(
                                            fit: BoxFit.scaleDown,
                                            child: Text(status,
                                                style: Theme.of(context)
                                                    .textTheme
                                                    .labelMedium)))
                                  ]),
                                  LinearProgressIndicator(
                                      value: (value ?? 0) / 100,
                                      minHeight: 6,
                                      borderRadius: BorderRadius.circular(3),
                                      backgroundColor: const Color(0xFFE2E8F0),
                                      color: _blue)
                                ]));
                      }))),
          Text('CAR closure does not change the original evaluation.',
              style: Theme.of(context).textTheme.bodySmall)
        ]);
  }
}
