import 'evidence_requests_screen.dart' show EvidenceRequestContent;
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/models/auditee_dashboard_model.dart';
import '../../../data/repositories/compliance_repository.dart';
import '../../widgets/admin_totals.dart';
import '../../widgets/anchored_picker.dart';
import '../../widgets/audit_dashboard.dart';
import 'my_findings_screen.dart';
import '../../../data/models/audit_results_page.dart';

class AuditeeDashboardScreen extends StatefulWidget {
  const AuditeeDashboardScreen({super.key, this.repository});
  final ComplianceRepository? repository;

  @override
  State<AuditeeDashboardScreen> createState() => _AuditeeDashboardScreenState();
}

class _AuditeeDashboardScreenState extends State<AuditeeDashboardScreen> {
  late final _repository = widget.repository ?? ComplianceRepository();

  @override
  Widget build(BuildContext context) => AuditDashboard<AuditeeDashboard>(
        title: 'Auditee Dashboard',
        load: _repository.auditeeDashboard,
        cycles: (data) => data.cycles,
        selected: (data) => data.selectedCycle,
        sections: (context, data) => auditeeSections(data, _open),
      );

  Future<void> _open(String url) async {
    if (url.startsWith('/auditee/finding-details/')) {
      try {
        final item =
            await _repository.getCheck(Uri.parse(url).pathSegments.last);
        if (!mounted) return;
        await AuditResultScreen.open(
            context,
            AuditResultItem.fromJson({
              'code': item.checkCode,
              'subtitle': item.referenceStandard,
              'result': item.result,
              'carStatus': item.correctiveStatus,
              'checkId': item.id,
              'carCode': item.checkCode,
              'date':
                  item.createdAt.toLocal().toIso8601String().split('T').first,
            }),
            _repository);
      } catch (_) {
        if (mounted)
          ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
              content: Text('Could not load this audit result.')));
      }
    } else if (url == '/auditee/notifications') {
      await context.push(url);
    } else {
      context.go(Uri.parse(url).path);
    }
  }
}

List<Widget> auditeeSections(AuditeeDashboard data, ValueChanged<String> open) {
  void results() => open('/auditee/status');
  void requests() => open('/auditee/evidence-requests');
  const gap = SizedBox(height: 12);
  const green = Color(0xff00745a);
  return [
    AdminTotals(children: [
      AdminTotal('Audit\nResults', data.total, AppColors.ustpNavy,
          onTap: results),
      AdminTotal('Open\nCARs', data.openCars, const Color(0xffbc3434),
          onTap: results),
      AdminTotal(
          'Pending\nEvidence', data.pendingEvidence, const Color(0xff7546bb),
          onTap: requests),
      AdminTotal('Closed\nCARs', data.closedCars, green, onTap: results),
    ]),
    gap,
    DashboardPanel(
        title: 'Compliance Summary',
        action:
            TextButton(onPressed: results, child: const Text('All results')),
        child: DashboardBreakdown(totalLabel: 'Results', entries: [
          (label: 'Compliant', count: data.compliant, color: green),
          (
            label: 'Non-conforming',
            count: data.nonConforming,
            color: AppColors.error
          ),
          (
            label: 'Observations',
            count: data.observations,
            color: const Color(0xffc17b09)
          ),
        ])),
    gap,
    DashboardPanel(
        title: 'Evidence Requests',
        action: TextButton(onPressed: requests, child: const Text('View all')),
        child: data.evidence.isEmpty
            ? _Records(const [], open,
                empty: 'No pending requests', icon: Icons.inbox_outlined)
            : Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                for (final (index, request) in data.evidence.indexed) ...[
                  if (index > 0)
                    const Divider(height: 26, color: Color(0xffe1e7ef)),
                  InkWell(
                      onTap: requests,
                      borderRadius: BorderRadius.circular(10),
                      child: EvidenceRequestContent(record: request)),
                ]
              ])),
    gap,
    DashboardPanel(
        title: 'My Next Actions',
        subtitle:
            '${data.actionCount} ${data.actionCount == 1 ? 'action' : 'actions'}',
        child:
            Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          _Records(data.actions, open,
              empty: "You're up to date", icon: Icons.check_circle_outline),
          if (data.actionCount > 4)
            Wrap(children: [
              TextButton(
                  onPressed: results,
                  child: const Text('All corrective actions')),
              TextButton(
                  onPressed: requests,
                  child: const Text('All evidence requests')),
            ]),
        ])),
    if (data.oversight case final oversight?) ...[
      gap,
      _OversightPanel(oversight, open)
    ],
    gap,
    DashboardPanel(
        title: 'Recent Activity',
        action: TextButton(
            onPressed: () => open('/auditee/notifications'),
            child: const Text('Notifications')),
        child: _Records(data.activity, open,
            empty: 'No activity yet', icon: Icons.notifications_none)),
  ];
}

class _Records extends StatelessWidget {
  const _Records(this.rows, this.open,
      {required this.empty, required this.icon});
  final List<DashboardItem> rows;
  final ValueChanged<String> open;
  final String empty;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    if (rows.isEmpty)
      return Padding(
          padding: const EdgeInsets.symmetric(vertical: 8),
          child: Row(children: [
            Icon(icon, color: AppColors.ustpMuted, size: 21),
            const SizedBox(width: 10),
            Expanded(child: Text(empty, style: text.bodyMedium)),
          ]));
    return Column(children: [
      for (final row in rows) ...[
        if (row != rows.first)
          const Divider(height: 1, color: Color(0xffe1e7ef)),
        InkWell(
            borderRadius: BorderRadius.circular(10),
            onTap: () => open(row.url),
            child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 12),
                child: Row(children: [
                  Expanded(
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          spacing: 4,
                          children: [
                        Text(row.title,
                            style: text.titleSmall?.copyWith(
                                color: AppColors.ustpNavy,
                                fontWeight: FontWeight.w600)),
                        if (row.detail.isNotEmpty)
                          Text(row.detail, style: text.bodyMedium),
                        if (row.caption.isNotEmpty)
                          Text(row.caption,
                              style: text.bodySmall
                                  ?.copyWith(color: const Color(0xff516480))),
                      ])),
                  const SizedBox(width: 8),
                  const Icon(Icons.chevron_right_rounded,
                      color: AppColors.ustpMuted, size: 20),
                ]))),
      ]
    ]);
  }
}

class _OversightPanel extends StatefulWidget {
  const _OversightPanel(this.data, this.open);
  final Oversight data;
  final ValueChanged<String> open;
  @override
  State<_OversightPanel> createState() => _OversightPanelState();
}

class _OversightPanelState extends State<_OversightPanel> {
  String query = '', status = '';
  @override
  Widget build(BuildContext context) {
    final data = widget.data;
    final statuses = data.records.map((r) => r.caption).toSet();
    final selected = statuses.contains(status) ? status : '';
    final records = data.records
        .where((r) =>
            (selected.isEmpty || r.caption == selected) &&
            '${r.title} ${r.detail}'.toLowerCase().contains(query))
        .toList();
    return DashboardPanel(
        title: data.responsibility,
        subtitle: 'Authorized Oversight · Read-only access',
        child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              AdminTotals(children: [
                AdminTotal('Authorized\nUnits', data.units, AppColors.ustpNavy,
                    semanticLabel: 'Authorized departments or offices'),
                AdminTotal(
                    'Department\nAudits', data.audits, const Color(0xff205bbc)),
                AdminTotal(
                    'Open\nCARs', data.openCars, const Color(0xffbc3434)),
              ]),
              Text('Department Audits',
                  style: Theme.of(context).textTheme.titleSmall),
              TextField(
                  decoration: const InputDecoration(
                      hintText: 'Search reference or department',
                      prefixIcon: Icon(Icons.search)),
                  onChanged: (s) =>
                      setState(() => query = s.trim().toLowerCase())),
              PickerField<String>(
                  key: ValueKey(selected),
                  options: {'': 'All statuses', for (final s in statuses) s: s},
                  value: selected,
                  decoration: const InputDecoration(
                      prefixIcon: Icon(Icons.filter_list_rounded)),
                  onChanged: (s) => setState(() => status = s)),
              _Records(records, widget.open,
                  empty: 'No matching audits', icon: Icons.search_off),
              TextButton(
                  onPressed: () => widget.open('/auditee/documents'),
                  child: const Text('Browse archives')),
            ]));
  }
}
