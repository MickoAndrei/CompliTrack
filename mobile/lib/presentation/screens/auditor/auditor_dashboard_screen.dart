import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/models/assigned_audit_model.dart';
import '../../../data/models/auditor_dashboard_model.dart';
import '../../../data/repositories/compliance_repository.dart';
import '../../widgets/admin_totals.dart';
import '../../widgets/audit_dashboard.dart';
import '../../widgets/ustp_app_bar.dart';
import 'audit_workspace.dart';

const _blue = Color(0xff205bbc),
    _green = Color(0xff00745a),
    _amber = Color(0xffac4215);
const _stages = {
  'draft': ('Draft', Color(0xff94a3b8)),
  'ready': ('Ready', Color(0xff5279ad)),
  'in_progress': ('In Progress', _blue),
  'submitted': ('Awaiting Review', Color(0xff7546bb)),
  'returned': ('Returned', _amber),
  'accepted': ('Completed', _green),
  'other': ('Other', Color(0xff64748b)),
};

class AuditorDashboardScreen extends StatefulWidget {
  const AuditorDashboardScreen({super.key, this.repository});
  final ComplianceRepository? repository;
  @override
  State<AuditorDashboardScreen> createState() => _AuditorDashboardScreenState();
}

class _AuditorDashboardScreenState extends State<AuditorDashboardScreen> {
  late final _repository = widget.repository ?? ComplianceRepository();
  int _refresh = 0;
  Future<void> _open(String id) async {
    await openAudit(context, _repository, id);
    if (mounted) setState(() => _refresh++);
  }

  @override
  Widget build(BuildContext context) => AuditDashboard<AuditorDashboard>(
      key: ValueKey(_refresh),
      title: 'Auditor Dashboard',
      appBar: const UstpAppBar(),
      load: _repository.auditorDashboard,
      cycles: (data) => data.cycles,
      selected: (data) => data.selectedCycle,
      sections: _sections);

  List<Widget> _sections(BuildContext context, AuditorDashboard data) {
    void audits() => context.go('/auditor/checks');
    void cars() => context.go('/auditor/corrective');
    const gap = SizedBox(height: 12);
    final stages = [
      for (final e in _stages.entries)
        if (e.key != 'other' || (data.stages[e.key] ?? 0) > 0)
          (label: e.value.$1, count: data.stages[e.key] ?? 0, color: e.value.$2)
    ];
    return [
      AdminTotals(children: [
        AdminTotal('Assigned\nAudits', data.assigned, AppColors.ustpNavy,
            onTap: audits),
        AdminTotal('Pending\nChecks', data.pending, _blue, onTap: audits),
        AdminTotal('Open\nCARs', data.open, _amber, onTap: cars),
        AdminTotal('Closed\nCARs', data.closed, _green, onTap: cars),
      ]),
      gap,
      DashboardPanel(
          title: 'Audit Assignment Progress',
          action:
              TextButton(onPressed: audits, child: const Text('View audits')),
          child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                _summary(
                    '${data.assigned} assigned ${data.assigned == 1 ? 'audit' : 'audits'}',
                    data.completion),
                ClipRRect(
                    borderRadius: BorderRadius.circular(6),
                    child: SizedBox(
                        height: 10,
                        child: data.assigned == 0
                            ? const ColoredBox(color: Color(0xffe2e8f0))
                            : Row(children: [
                                for (final stage in stages)
                                  if (stage.count > 0)
                                    Expanded(
                                        flex: stage.count,
                                        child: ColoredBox(
                                            color: stage.color,
                                            child: const SizedBox.expand())),
                              ]))),
                for (final stage in stages)
                  Row(children: [
                    Icon(Icons.square_rounded, size: 10, color: stage.color),
                    const SizedBox(width: 8),
                    Expanded(child: Text(stage.label)),
                    Text('${stage.count}',
                        style: const TextStyle(fontWeight: FontWeight.w700))
                  ])
              ])),
      gap,
      DashboardPanel(
          title: 'N/C/O Overview',
          subtitle: 'My evaluated checklist items',
          child: Column(spacing: 12, children: [
            DashboardBreakdown(totalLabel: 'Evaluated', entries: [
              (
                label: 'Non-Conformance',
                count: data.nonconforming,
                color: AppColors.error
              ),
              (label: 'Compliant', count: data.compliant, color: _green),
              (label: 'Observation', count: data.observations, color: _amber)
            ]),
            _summary('Overall compliance rate', data.compliance)
          ])),
      gap,
      DashboardPanel(
          title: 'Corrective Action Overview',
          subtitle: 'Corrective actions under my responsibility',
          child: Column(spacing: 12, children: [
            DashboardBreakdown(totalLabel: 'Total CARs', entries: [
              (label: 'Open', count: data.open, color: _amber),
              (label: 'Closed', count: data.closed, color: _green)
            ]),
            _summary('CAR closure rate', data.closure)
          ])),
      gap,
      DashboardPanel(
          title: 'Requires Attention',
          child: Column(children: [
            DashboardAttentionRow(
                count: data.stages['returned'] ?? 0,
                label: 'Returned audits',
                onTap: () => context.go('/auditor/checks?status=returned')),
            DashboardAttentionRow(
                count: data.pending, label: 'Pending checks', onTap: audits),
            DashboardAttentionRow(
                count: data.overdue, label: 'Overdue CARs', onTap: cars),
            DashboardAttentionRow(
                count: data.verifying,
                label: 'Awaiting verification',
                onTap: cars),
          ])),
      gap,
      DashboardPanel(
          title: 'Recent Activity',
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            if (data.changes.isEmpty) const Text('No recent activity yet.'),
            for (final change in data.changes)
              ListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(change.label),
                  subtitle: Text(_time(change.at)),
                  trailing: const Icon(Icons.chevron_right_rounded,
                      size: 20, color: AppColors.ustpNavy),
                  onTap: () {
                    final id = Uri.encodeComponent(change.id);
                    if (change.audit) {
                      _open(change.id);
                    } else {
                      context.go('/auditor/checks/$id');
                    }
                  })
          ])),
      gap,
      DashboardPanel(
          title: 'My Assigned Audits',
          action: TextButton(onPressed: audits, child: const Text('View all')),
          child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 12,
              children: [
                if (data.assignments.isEmpty)
                  const Text(
                      'No assigned audits yet. Your audits will appear after an authorized assignment.'),
                for (final audit in data.assignments) ...[
                  if (audit != data.assignments.first) const Divider(height: 1),
                  _assignment(context, audit),
                ]
              ]))
    ];
  }

  Widget _summary(String label, String value) => Row(children: [
        Expanded(child: Text(label)),
        const SizedBox(width: 8),
        Flexible(
            fit: FlexFit.loose,
            child: Align(
                alignment: Alignment.centerRight,
                child: Text(value,
                    textAlign: TextAlign.end,
                    style: const TextStyle(
                        color: _green, fontWeight: FontWeight.w700))))
      ]);

  String _time(DateTime? at) {
    if (at == null) return '—';
    final ago = DateTime.now().difference(at);
    if (ago.inMinutes < 1) return 'Just now';
    if (ago.inHours < 1) return '${ago.inMinutes}m ago';
    if (ago.inDays < 1) return '${ago.inHours}h ago';
    if (ago.inDays == 1) return 'Yesterday';
    return DateFormat.yMMMd().format(at);
  }

  Widget _assignment(BuildContext context, AssignedAuditModel audit) {
    final stage = _stages[audit.status] ?? _stages['other']!;
    final percent = audit.progress.percent.clamp(0, 100);
    final action = switch (audit.status) {
      'draft' => 'Prepare',
      'ready' => 'Open',
      'in_progress' => 'Continue',
      'returned' => 'Revise',
      'accepted' => 'View Results',
      _ => 'View'
    };
    return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          Text(audit.code, style: Theme.of(context).textTheme.labelMedium),
          Text(audit.title,
              style: Theme.of(context).textTheme.titleSmall?.copyWith(
                  color: AppColors.ustpNavy, fontWeight: FontWeight.w700)),
          Text(audit.department),
          Row(children: [Expanded(child: Text(stage.$1)), Text('$percent%')]),
          LinearProgressIndicator(
              value: percent / 100,
              color: stage.$2,
              backgroundColor: const Color(0xffe2e8f0),
              minHeight: 6,
              borderRadius: BorderRadius.circular(4),
              semanticsLabel: '${audit.code} checklist progress'),
          Align(
              alignment: Alignment.centerRight,
              child: TextButton.icon(
                  onPressed: () => _open(audit.id),
                  icon: const Icon(Icons.arrow_forward_rounded, size: 16),
                  label: Text(action)))
        ]);
  }
}
