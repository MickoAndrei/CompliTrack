import '../../../core/services/mobile_telemetry.dart';
import 'audit_file_preview.dart';
import 'dart:async';

import 'package:flutter/material.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/models/assigned_audit_model.dart';
import '../../../data/repositories/compliance_repository.dart';
import '../../widgets/admin_totals.dart';
import '../../widgets/anchored_picker.dart';
import '../../widgets/audit_dashboard.dart';
import '../../widgets/back_to_top.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/register_search.dart';
import '../../widgets/ustp_app_bar.dart';
import 'audit_workspace.dart';
import 'historical_checks.dart';

const _statuses = {
  '': 'All',
  'draft': 'Draft',
  'ready': 'Ready',
  'in_progress': 'In Progress',
  'submitted': 'Submitted',
  'returned': 'Returned',
  'accepted': 'Completed',
};
const _blue = Color(0xff205bbc),
    _green = Color(0xff047456),
    _amber = Color(0xffac4215),
    _muted = Color(0xff516480);

class ChecksListScreen extends StatefulWidget {
  const ChecksListScreen({super.key, this.initialStatus = '', this.repository});
  final String initialStatus;
  final ComplianceRepository? repository;
  @override
  State<ChecksListScreen> createState() => _ChecksListScreenState();
}

class _ChecksListScreenState extends State<ChecksListScreen>
    with LiveScreen<ChecksListScreen> {
  @override
  Future<void> refreshVisible() async {
    if (!_loading && _timer?.isActive != true) await _load(quiet: true);
  }

  late final _repository = widget.repository ?? ComplianceRepository();
  final _search = TextEditingController();
  late String _status = widget.initialStatus;
  String _unit = '';
  Timer? _timer;
  int _request = 0;
  bool _loading = false, _failed = false;
  AssignedAuditsResponseModel? _page;
  final _items = <AssignedAuditModel>[];

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void didUpdateWidget(ChecksListScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.initialStatus != widget.initialStatus)
      _reset(widget.initialStatus);
  }

  @override
  void dispose() {
    _timer?.cancel();
    _search.dispose();
    super.dispose();
  }

  void _reset([String status = '']) {
    _search.clear();
    _status = status;
    _unit = '';
    _load();
  }

  Future<void> _load({bool more = false, bool quiet = false}) async {
    _timer?.cancel();
    final request = ++_request;
    final page = more ? _page!.currentPage + 1 : 1;
    setState(() {
      _loading = true;
      _failed = false;
      if (!more && !quiet) _items.clear();
    });
    try {
      Future<AssignedAuditsResponseModel> fetch(int page) =>
          _repository.getAssignedAudits(
              page: page,
              search: _search.text.trim(),
              departmentId: _unit,
              status: _status);
      var response = await fetch(page);
      if (!mounted || request != _request) return;
      final through = quiet ? _page?.currentPage ?? 1 : 1;
      final audits = {for (final audit in response.audits) audit.id: audit};
      for (var i = 2; i <= through && i <= response.lastPage; i++) {
        response = await fetch(i);
        if (!mounted || request != _request) return;
        for (final audit in response.audits) {
          audits[audit.id] = audit;
        }
      }
      setState(() {
        if (!more) _items.clear();
        _page = response;
        _items.addAll(audits.values);
        _loading = false;
      });
    } catch (_) {
      if (!mounted || request != _request) return;
      setState(() {
        _failed = !quiet || _page == null;
        _loading = false;
      });
    }
  }

  void _changed(String value) {
    _timer?.cancel();
    ++_request;
    setState(() => _loading = true);
    _timer = Timer(const Duration(milliseconds: 300), _load);
  }

  Future<void> _filter() async {
    FocusScope.of(context).unfocus();
    var unit = _unit, status = _status;
    final applied = await showModalBottomSheet<bool>(
        context: context,
        useRootNavigator: true,
        useSafeArea: true,
        isScrollControlled: true,
        showDragHandle: true,
        sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
            ? AnimationStyle.noAnimation
            : null,
        constraints: const BoxConstraints(maxWidth: 480),
        builder: (ctx) => SafeArea(
            top: false,
            child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 16,
                    children: [
                      Text('Filter audits',
                          style: Theme.of(ctx).textTheme.titleLarge?.copyWith(
                              fontWeight: FontWeight.w700,
                              color: AppColors.ustpNavy)),
                      PickerField<String>(
                          options: {
                            '': 'All departments & offices',
                            for (final d in _page!.departments)
                              d['id']!: d['name']!
                          },
                          value: unit,
                          onChanged: (v) => unit = v,
                          decoration: const InputDecoration(
                              labelText: 'Department / office')),
                      PickerField<String>(
                          options: {
                            ..._statuses,
                            '': 'All statuses',
                            'ready': 'In Progress — Checklist prepared',
                            'in_progress': 'In Progress — Evaluation started',
                            'submitted': 'Submitted — Awaiting ATL Review',
                            'returned': 'Returned for Revision',
                            'accepted': 'Accepted / Completed'
                          },
                          value: status,
                          onChanged: (v) => status = v,
                          decoration:
                              const InputDecoration(labelText: 'Audit status')),
                      Wrap(
                          alignment: WrapAlignment.spaceBetween,
                          spacing: 8,
                          children: [
                            TextButton(
                                onPressed: () => Navigator.pop(ctx, false),
                                child: const Text('Clear filters')),
                            FilledButton(
                                onPressed: () => Navigator.pop(ctx, true),
                                child: const Text('Apply filters')),
                          ])
                    ]))));
    if (!mounted || applied == null) return;
    if (!applied) {
      _reset();
      return;
    }
    _unit = unit;
    _status = status;
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final page = _page;
    final summary = page?.summary;
    final more =
        _items.isNotEmpty && page != null && page.currentPage < page.lastPage;
    return Scaffold(
        backgroundColor: AppColors.ustpLight,
        appBar: const UstpAppBar(),
        body: RefreshIndicator.adaptive(
            onRefresh: _load,
            child: BackToTopList(
                builder: (controller) => ListView(
                        controller: controller,
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: EdgeInsets.fromLTRB(16, 16, 16,
                            80 + MediaQuery.paddingOf(context).bottom),
                        children: [
                          Row(children: [
                            const Expanded(
                                child: DashboardHeading.workspace(
                                    'My Assigned Audits')),
                            IconButton(
                                tooltip: 'Historical Compliance Records',
                                onPressed: () =>
                                    Navigator.of(context, rootNavigator: true)
                                        .push<void>(MaterialPageRoute(
                                            builder: (_) => HistoricalChecks(
                                                repository: _repository))),
                                icon: const Icon(Icons.history_rounded,
                                    color: AppColors.ustpNavy)),
                          ]),
                          const SizedBox(height: 16),
                          if (summary != null) ...[
                            AdminTotals(children: [
                              AdminTotal('Total\nAssigned', summary.total,
                                  AppColors.ustpNavy),
                              AdminTotal(
                                  'In\nProgress', summary.inProgress, _blue),
                              AdminTotal('Awaiting\nReview',
                                  summary.awaitingReview, _amber),
                              AdminTotal(
                                  'Completed', summary.completed, _green),
                            ]),
                            const SizedBox(height: 16),
                            SingleChildScrollView(
                                scrollDirection: Axis.horizontal,
                                child: Row(spacing: 8, children: [
                                  for (final option in _statuses.entries)
                                    ChoiceChip(
                                        label: Text(option.value),
                                        selected: _status == option.key,
                                        onSelected: (_) {
                                          _status = option.key;
                                          _load();
                                        }),
                                ])),
                            const SizedBox(height: 8),
                            RegisterSearch(
                                controller: _search,
                                label: 'Search DPM, audit or department',
                                filtered:
                                    _unit.isNotEmpty || _status.isNotEmpty,
                                filterTooltip: 'Filter audits',
                                onFilter: _filter,
                                onChanged: _changed,
                                onSearch: (_) => _load(),
                                count: (_loading || _failed) && !more
                                    ? null
                                    : page!.total,
                                action: (_unit.isNotEmpty || _status.isNotEmpty)
                                    ? TextButton(
                                        onPressed: _reset,
                                        child: const Text('Clear filters'))
                                    : null),
                            if (_items.isNotEmpty) ...[
                              Text(
                                  'Progress shows how many checklist items have been evaluated.',
                                  style: Theme.of(context)
                                      .textTheme
                                      .bodySmall
                                      ?.copyWith(color: _muted)),
                              const SizedBox(height: 12),
                            ],
                            if (!_failed && !_loading && _items.isEmpty)
                              DashboardPanel(
                                  title: summary.total == 0
                                      ? 'No Assigned Audits Yet'
                                      : 'No matching audits',
                                  child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Text(summary.total == 0
                                            ? 'Your audits will appear here when assigned.'
                                            : 'Try a different title, department, or status.'),
                                        if (summary.total != 0 &&
                                            _unit.isEmpty &&
                                            _status.isEmpty)
                                          TextButton(
                                              onPressed: _reset,
                                              child:
                                                  const Text('Clear filters')),
                                      ])),
                            for (final audit in _items)
                              Padding(
                                  key: ValueKey(audit.id),
                                  padding: const EdgeInsets.only(bottom: 12),
                                  child:
                                      _AuditCard(audit, _repository, () async {
                                    await openAudit(
                                        context, _repository, audit.id);
                                    if (mounted) await _load();
                                  })),
                          ],
                          if (_loading)
                            const Padding(
                                padding: EdgeInsets.symmetric(vertical: 16),
                                child: LinearProgressIndicator(
                                    semanticsLabel: 'Loading assigned audits'))
                          else if (_failed)
                            DashboardPanel(
                                title: 'Assigned audits unavailable',
                                child: TextButton(
                                    onPressed: () => _load(more: more),
                                    child: const Text('Retry loading audits')))
                          else if (more)
                            OutlinedButton(
                                onPressed: () => _load(more: true),
                                child: Text(
                                    'Load more audits (${_items.length} of ${page.total})')),
                        ]))));
  }
}

class _AuditCard extends StatelessWidget {
  const _AuditCard(this.audit, this.repository, this.open);
  final ComplianceRepository repository;
  final VoidCallback open;
  final AssignedAuditModel audit;
  @override
  Widget build(BuildContext context) {
    final a = audit;
    final progress = a.progress;
    final percent = progress.percent.clamp(0, 100);
    final color = switch (a.status) {
      'accepted' => _green,
      'returned' => _amber,
      'draft' => _muted,
      _ => _blue
    };

    final feedback = a.feedback;
    final text = Theme.of(context).textTheme;
    final review =
        const ['submitted', 'returned', 'accepted'].contains(a.status);
    return DashboardPanel(
        child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
          Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 6,
              children: [
                Text(a.code, style: text.labelMedium?.copyWith(color: _muted)),
                DecoratedBox(
                    decoration: BoxDecoration(
                        color: color.withValues(alpha: .09),
                        borderRadius: BorderRadius.circular(10)),
                    child: Padding(
                        padding: const EdgeInsets.symmetric(
                            horizontal: 10, vertical: 5),
                        child: Text(a.label,
                            style: text.labelMedium?.copyWith(
                                color: color, fontWeight: FontWeight.w700)))),
              ]),
          if (a.dpms.isNotEmpty) DpmHeading(a.dpms, repository),
          Text(a.title,
              style: a.dpms.isNotEmpty
                  ? text.bodySmall
                  : text.titleMedium?.copyWith(
                      fontWeight: FontWeight.w700, color: AppColors.ustpNavy)),
          _fact(Icons.business_outlined, 'Department', a.department),
          _fact(Icons.calendar_today_outlined, 'Schedule', a.scheduled),
          _fact(Icons.repeat_rounded, 'Cycle', a.cycle),
          _fact(Icons.account_tree_outlined, 'Process', a.process),
          ExpansionTile(
              tilePadding: EdgeInsets.zero,
              childrenPadding: const EdgeInsets.only(bottom: 12),
              expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
              title: Text('Scope and objectives',
                  style: text.titleSmall?.copyWith(color: AppColors.ustpNavy)),
              shape: const Border(),
              collapsedShape: const Border(),
              expansionAnimationStyle: MediaQuery.disableAnimationsOf(context)
                  ? AnimationStyle.noAnimation
                  : null,
              children: [
                Text('Objectives', style: text.labelMedium),
                Text(a.objectives),
                const SizedBox(height: 10),
                Text('Scope', style: text.labelMedium),
                Text(a.scope)
              ]),
          Wrap(alignment: WrapAlignment.spaceBetween, spacing: 8, children: [
            const Text('Checklist evaluated'),
            Text('${progress.evaluated} of ${progress.total} · $percent%',
                style: const TextStyle(fontWeight: FontWeight.w700))
          ]),
          LinearProgressIndicator(
              value: percent / 100,
              minHeight: 6,
              color: color,
              backgroundColor: const Color(0xffe2e8f0),
              borderRadius: BorderRadius.circular(4),
              semanticsLabel: 'Checklist evaluated'),
          if (review)
            Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                    color: color.withValues(alpha: .06),
                    borderRadius: BorderRadius.circular(12)),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 5,
                    children: [
                      if (a.status == 'returned') ...[
                        Text('ATL review feedback',
                            style: text.titleSmall?.copyWith(color: color)),
                        if (feedback == null)
                          const Text(
                              'Open the workspace to review the return decision.')
                        else ...[
                          if (feedback.notes.length > 220)
                            ExpansionTile(
                                tilePadding: EdgeInsets.zero,
                                title: const Text('Read full feedback'),
                                subtitle: Text(feedback.notes,
                                    maxLines: 3,
                                    overflow: TextOverflow.ellipsis),
                                children: [Text(feedback.notes)])
                          else
                            Text(feedback.notes),
                          if (feedback.at.isNotEmpty)
                            Text(feedback.at, style: text.bodySmall),
                        ]
                      ] else if (a.status == 'submitted') ...[
                        Text(
                            a.awaitingAtl
                                ? 'Awaiting Audit Team Leader Review'
                                : 'Submitted · Review assignment unavailable',
                            style: text.titleSmall?.copyWith(color: color)),
                        const Text(
                            'Editing is locked until the audit is returned for revision.'),
                      ] else
                        const Text(
                            'Accepted by the Audit Team Leader. Final results are read-only.'),
                    ])),
          FilledButton.icon(
              onPressed: open,
              style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
              icon: const Icon(Icons.arrow_forward_rounded, size: 17),
              label: Text(a.action, textAlign: TextAlign.center))
        ]));
  }

  Widget _fact(IconData icon, String label, String value) =>
      Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Icon(icon, size: 18, color: _muted),
        const SizedBox(width: 10),
        Expanded(child: Text(value, semanticsLabel: '$label, $value'))
      ]);
}
