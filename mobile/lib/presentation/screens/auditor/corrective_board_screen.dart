import '../../widgets/car_summary.dart';
import '../../widgets/car_sections.dart';
import '../../widgets/car_history.dart';
import '../../../core/services/mobile_telemetry.dart';
import 'package:go_router/go_router.dart';
import '../../navigation/auditor_shell.dart';
import 'car_evidence.dart';
import 'audit_forms.dart';
import 'dart:async';
import '../../../core/utils/date_formatter.dart';
import 'package:flutter/material.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_icons.dart';
import '../../../data/repositories/compliance_repository.dart';
import '../../widgets/ustp_app_bar.dart';

import '../../widgets/admin_totals.dart';
import '../../widgets/anchored_picker.dart';
import '../../widgets/audit_dashboard.dart';
import '../../widgets/back_to_top.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/register_search.dart';

const _statuses = {
  'proposed': 'Pending issuance',
  'open': 'Open',
  'in_progress': 'In Progress',
  'awaiting_verification': 'Awaiting Verification',
  'returned_for_revision': 'Returned for Revision',
  'closure_recommended': 'Closure recommended',
  'atl_endorsed': 'ATL concurrence recorded',
  'pending_official_closure': 'Official closure pending',
  'officially_closed': 'Officially closed',
  'closed': 'Legacy closed',
};

const _muted = Color(0xFF64748B);

class CorrectiveBoardScreen extends StatefulWidget {
  const CorrectiveBoardScreen({super.key, this.repository, this.initialCar});
  final String? initialCar;
  final ComplianceRepository? repository;

  @override
  State<CorrectiveBoardScreen> createState() => _CorrectiveBoardScreenState();
}

class _CorrectiveBoardScreenState extends State<CorrectiveBoardScreen>
    with LiveScreen<CorrectiveBoardScreen> {
  @override
  Future<void> refreshVisible() async {
    if (!_loading && _debounce?.isActive != true && !_sending)
      await _refresh(quiet: true);
  }

  bool _sending = false;
  Future<void> _act(Map row) async {
    if (_sending) return;
    setState(() => _sending = true);
    final id = row['_id'];
    try {
      final d = await _repository.carDetails(id);
      if (!mounted) return;
      final release = d['releasePending'] == true;
      final plan = d['canReviewPlan'] == true;
      if (!release && !plan && d['canVerify'] != true) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('No action is available on this CAR.')));
        return;
      }
      final part = d['part2'] ?? {};
      final answer = await auditForm(
          context,
          release
              ? 'Approved CAR'
              : plan
                  ? 'Review action plan'
                  : 'Verify correction',
          release
              ? 'Send to auditee'
              : plan
                  ? 'Submit review'
                  : 'Record verification',
          useRootNavigator: true,
          summary:
              "${d['auditeeName']} · ${d['departmentName']}\n${d['finding']}",
          details:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            if (release)
              Text(
                  "ATL approved · ${d['classification']}\nResponse due ${d['approvedDue']}\n${d['carPart1']['criterion']}\n${d['carPart1']['evidence']}")
            else ...[
              for (final e in const {
                'rootCause': 'Root cause',
                'correction': 'Correction',
                'correctiveAction': 'Corrective action',
                'targetDate': 'Target date',
                'implementation': 'Implementation'
              }.entries)
                if (part[e.key] != null) Text("${e.value}\n${part[e.key]}\n"),
              for (final r in d['responses'] ?? [])
                Text([r['method'], r['reference'], r['notes']]
                    .whereType<String>()
                    .join(' · ')),
              if ((d['evidence'] ?? []).isNotEmpty)
                CarEvidenceFiles(files: d['evidence'], repository: _repository),
            ],
            const SizedBox(height: 16)
          ]),
          planReview: plan,
          verification: !release && !plan,
          fields: release
              ? {}
              : plan
                  ? {
                      'decision': 'Decision',
                      'remarks': 'Comments (required for return)'
                    }
                  : {
                      'method': 'Verification method',
                      'result': 'Outcome',
                      'remarks': 'Verification notes'
                    },
          options: const {
            'decision': {'approve': 'Approve', 'return': 'Return for revision'},
            'method': {
              'documentary': 'Documentary',
              'on-site': 'On site',
              'physical-original': 'Physical original',
              'interview-process': 'Interview or process observation'
            },
            'result': {
              'pass': 'Pass · Recommend closure',
              'fail': 'Fail · Request more action'
            }
          });
      if (answer == null || !mounted) return;
      if (answer['result'] == 'fail') {
        final further = await auditForm(
            context, 'Further action', 'Return to auditee',
            useRootNavigator: true,
            fields: const {'additionalAction': 'Further action required'});
        if (further == null || !mounted) return;
        answer.addAll(further);
      }
      final message = await _repository.auditPost(
          release
              ? 'auditor/cars/$id/release'
              : plan
                  ? 'auditor/cars/$id/plan-review'
                  : 'compliance-checks/$id/verification',
          d['recordVersion'],
          answer);
      if (mounted)
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(message)));
    } catch (e) {
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text(
                'Could not confirm the CAR action. Check the latest status and your access.')));
    } finally {
      if (mounted) {
        setState(() => _sending = false);
        _refresh();
      }
    }
  }

  late final _repository = widget.repository ?? ComplianceRepository();
  final _search = TextEditingController();
  Timer? _debounce;
  final _rows = <Map>[];
  Map _summary = {};
  final _departments = <String, String>{};
  String _department = '', _status = '', _sort = 'newest';
  bool _loading = false, _failed = false;
  int _page = 0, _last = 1, _total = 0, _request = 0;
  bool get filtered =>
      _department.isNotEmpty ||
      _status.isNotEmpty ||
      _sort != 'newest' ||
      _search.text.isNotEmpty;
  @override
  void initState() {
    super.initState();
    _handleLink();
    _refresh();
  }

  @override
  void didUpdateWidget(CorrectiveBoardScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.initialCar != oldWidget.initialCar) _handleLink();
  }

  void _handleLink() {
    final id = widget.initialCar;
    if (id == null || !RegExp(r'^[a-fA-F0-9]{24}$').hasMatch(id)) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || widget.initialCar != id) return;
      context.go(AuditorSection.corrective.path);
      _openDetails(id, false);
    });
  }

  Future<void> _openDetails(String id, bool history) async {
    final proceed = await Navigator.of(context, rootNavigator: true).push<bool>(
        MaterialPageRoute(
            builder: (_) => _CarDetails(_repository, id, history)));
    if (mounted && proceed == true) await _act({'_id': id});
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  Future<void> _refresh({bool more = false, bool quiet = false}) async {
    _debounce?.cancel();
    final token = ++_request;
    setState(() {
      _loading = true;
      _failed = false;
      if (!more && !quiet) {
        _rows.clear();
        _page = 0;
      }
    });
    try {
      Future<Map<String, dynamic>> fetch(int page) =>
          _repository.getCorrectiveActions(
              page: page,
              search: _search.text.trim(),
              departmentId: _department,
              status: _status,
              sort: _sort);
      var data = await fetch(more ? _page + 1 : 1);
      if (!mounted || token != _request) return;
      final rows = [...data['data']];
      for (var i = 2;
          quiet && i <= _page && i <= data['meta']['lastPage'];
          i++) {
        data = await fetch(i);
        if (!mounted || token != _request) return;
        rows.addAll(data['data']);
      }
      final meta = data['meta'];
      setState(() {
        if (!more) _rows.clear();
        _summary = data['summary'];
        _total = meta['total'];
        _page = meta['currentPage'];
        _last = meta['lastPage'];
        final chosen = _departments[_department];
        _departments
          ..clear()
          ..addAll({for (final d in data['departments']) d['id']: d['name']});
        if (chosen != null) _departments.putIfAbsent(_department, () => chosen);
        final ids = _rows.map((r) => r['_id']).toSet();
        for (final row in rows) {
          if (ids.add(row['_id'])) _rows.add(row);
        }
        _loading = false;
      });
    } catch (_) {
      if (mounted && token == _request)
        setState(() {
          _failed = !quiet || _page == 0;
          _loading = false;
        });
    }
  }

  void _reset() {
    _department = '';
    _status = '';
    _sort = 'newest';
    _search.clear();
    _refresh();
  }

  void _changed(String _) {
    ++_request;
    _debounce?.cancel();
    setState(() {
      _loading = true;
      _failed = false;
      _rows.clear();
    });
    _debounce = Timer(const Duration(milliseconds: 300), _refresh);
  }

  Future<void> _filter() async {
    FocusScope.of(context).unfocus();
    var unit = _department, status = _status, sort = _sort;
    final apply = await showModalBottomSheet<bool>(
        context: context,
        useRootNavigator: true,
        isScrollControlled: true,
        useSafeArea: true,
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
                      const DashboardHeading.workspace('Filter CARs'),
                      PickerField<String>(
                          options: {'': 'All departments', ..._departments},
                          value: unit,
                          onChanged: (v) => unit = v,
                          decoration: const InputDecoration(
                              labelText: 'Department / office')),
                      PickerField<String>(
                          options: const {'': 'All statuses', ..._statuses},
                          value: status,
                          onChanged: (v) => status = v,
                          decoration: const InputDecoration(
                              labelText: 'Workflow status')),
                      PickerField<String>(
                          options: const {
                            'newest': 'Newest first',
                            'oldest': 'Oldest first',
                            'due': 'Due date',
                            'reference': 'Reference'
                          },
                          value: sort,
                          onChanged: (v) => sort = v,
                          decoration:
                              const InputDecoration(labelText: 'Sort by')),
                      Wrap(alignment: WrapAlignment.spaceBetween, children: [
                        TextButton(
                            onPressed: () => Navigator.pop(ctx, false),
                            child: const Text('Reset')),
                        FilledButton(
                            onPressed: () => Navigator.pop(ctx, true),
                            child: const Text('Apply filters'))
                      ])
                    ]))));
    if (!mounted || apply == null) return;
    if (!apply) {
      _reset();
      return;
    }
    _department = unit;
    _status = status;
    _sort = sort;
    _refresh();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: const UstpAppBar(),
      body: RefreshIndicator.adaptive(
          onRefresh: _refresh,
          child: BackToTopList(
              builder: (scroll) => ListView.builder(
                  controller: scroll,
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: EdgeInsets.fromLTRB(
                      16, 16, 16, 88 + MediaQuery.paddingOf(context).bottom),
                  itemCount: _rows.length + 2,
                  itemBuilder: (ctx, i) {
                    if (i == 0)
                      return Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            const DashboardHeading.workspace(
                                'Corrective Actions'),
                            const SizedBox(height: 16),
                            if (_summary.isNotEmpty) ...[
                              AdminTotals(children: [
                                AdminTotal('Total Actions',
                                    _summary['total'] ?? 0, AppColors.ustpNavy),
                                AdminTotal(
                                    'In Progress',
                                    _summary['inProgress'] ?? 0,
                                    const Color(0xff1d5ac8)),
                                AdminTotal(
                                    'To verify',
                                    _summary['awaitingVerification'] ?? 0,
                                    const Color(0xffb45309),
                                    semanticLabel: 'Awaiting verification'),
                                AdminTotal('Closed', _summary['closed'] ?? 0,
                                    const Color(0xff047857))
                              ]),
                              const SizedBox(height: 16)
                            ],
                            RegisterSearch(
                                controller: _search,
                                label: 'Search CARs',
                                maxLength: 255,
                                filterTooltip: 'Filter CARs',
                                filtered: filtered,
                                onFilter: _filter,
                                onChanged: _changed,
                                onSearch: (_) => _refresh(),
                                count: _page == 0 ? null : _total,
                                item: 'CAR',
                                action: filtered
                                    ? TextButton(
                                        onPressed: _reset,
                                        child: const Text('Clear filters'))
                                    : null),
                            if (_department.isNotEmpty ||
                                _status.isNotEmpty ||
                                _sort != 'newest')
                              Padding(
                                  padding: const EdgeInsets.only(bottom: 10),
                                  child: Wrap(spacing: 6, children: [
                                    if (_department.isNotEmpty)
                                      InputChip(
                                          label: Text(
                                              _departments[_department] ??
                                                  'Department',
                                              overflow: TextOverflow.ellipsis),
                                          onDeleted: () {
                                            _department = '';
                                            _refresh();
                                          }),
                                    if (_status.isNotEmpty)
                                      InputChip(
                                          label: Text(_statuses[_status]!),
                                          onDeleted: () {
                                            _status = '';
                                            _refresh();
                                          }),
                                    if (_sort != 'newest')
                                      InputChip(
                                          label: Text({
                                            'oldest': 'Oldest first',
                                            'due': 'Due date',
                                            'reference': 'Reference'
                                          }[_sort]!),
                                          onDeleted: () {
                                            _sort = 'newest';
                                            _refresh();
                                          })
                                  ])),
                            if (_sending) const LinearProgressIndicator()
                          ]);
                    if (i > _rows.length) {
                      if (_failed)
                        return _BoardError(
                            onRetry: () => _refresh(more: _page > 0));
                      if (!_loading && _page < _last) {
                        final token = _request;
                        WidgetsBinding.instance.addPostFrameCallback((_) {
                          if (mounted && token == _request && !_loading)
                            _refresh(more: true);
                        });
                      }
                      if (_loading || _page < _last)
                        return const Padding(
                            padding: EdgeInsets.all(20),
                            child: Center(
                                child: CircularProgressIndicator.adaptive()));
                      if (_rows.isEmpty)
                        return DashboardPanel(
                            title: filtered
                                ? 'No matching CARs'
                                : 'No corrective actions',
                            child: Text(filtered
                                ? 'Try another search, department or status.'
                                : 'Corrective actions assigned to you will appear here.'));
                      return const SizedBox.shrink();
                    }
                    final row = _rows[i - 1];
                    return _CarCard(row,
                        act: _sending ? null : () => _act(row),
                        open: (history) => _openDetails(row['_id'], history));
                  }))));
}

String? _action(Map row) {
  if (row['releasePending'] == true) return 'Send to auditee';
  if (row['canReviewPlan'] == true) return 'Review action plan';
  if (row['canVerify'] == true) return 'Verify correction';
  return null;
}

Widget _statusPill(Map row) {
  final status = row['displayStatus'];
  final color = switch (status) {
    'officially_closed' || 'closed' => const Color(0xff077351),
    'returned_for_revision' => const Color(0xffb42318),
    'awaiting_verification' || 'proposed' => const Color(0xff965309),
    _ => const Color(0xff2055a0)
  };
  return Align(
      alignment: Alignment.centerLeft,
      child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
          decoration: BoxDecoration(
              color: color.withValues(alpha: .09),
              borderRadius: BorderRadius.circular(12)),
          child: Text(
              row['statusLabel'] ?? _statuses[status] ?? 'Status unavailable',
              style: TextStyle(
                  color: color, fontSize: 13, fontWeight: FontWeight.w600))));
}

String _due(Map row) => row['dueDate'] != null
    ? 'Due ${_formatDate(row['dueDate'])}'
    : row['approvedDue'] != null
        ? 'Response due ${row['approvedDue']}'
        : 'Due date not recorded';

class _CarCard extends StatelessWidget {
  const _CarCard(this.row, {required this.act, required this.open});
  final Map row;
  final VoidCallback? act;
  final ValueChanged<bool> open;
  @override
  Widget build(BuildContext context) {
    final action = _action(row);
    return Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: DashboardPanel(
            title: row['checkCode'] ?? 'CAR',
            action: IconButton(
                tooltip: 'View History',
                onPressed: () => open(true),
                icon: const Icon(Icons.history_rounded,
                    color: AppColors.ustpNavy)),
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 10,
                children: [
                  _statusPill(row),
                  Text(row['auditItem'] ?? 'Corrective action',
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(
                          fontWeight: FontWeight.w700,
                          color: AppColors.ustpNavy)),
                  if (row['finding'] != row['auditItem'])
                    Text(row['finding'] ?? 'Finding not recorded',
                        maxLines: 3, overflow: TextOverflow.ellipsis),
                  _Assignment(
                      icon: Icons.business_outlined,
                      text: row['departmentName'] ?? 'Department not recorded'),
                  _Assignment(
                      icon: Icons.person_outline,
                      text: row['auditeeName'] ?? 'Auditee not assigned'),
                  _Assignment(
                      icon: Icons.calendar_today_outlined, text: _due(row)),
                  if (row['nextAction'] != null && action == null)
                    Text(row['nextAction'],
                        style: Theme.of(context).textTheme.bodySmall),
                  if (action != null)
                    FilledButton(
                        style: FilledButton.styleFrom(
                            minimumSize: const Size(0, 48)),
                        onPressed: act,
                        child: Text(action)),
                  OutlinedButton.icon(
                      onPressed: () => open(false),
                      icon: const Icon(Icons.description_outlined, size: 18),
                      label: const Text('View Details'),
                      style: OutlinedButton.styleFrom(
                          minimumSize: const Size(0, 44)))
                ])));
  }
}

class _CarDetails extends StatefulWidget {
  const _CarDetails(this.repository, this.id, this.history);
  final ComplianceRepository repository;
  final String id;
  final bool history;
  @override
  State<_CarDetails> createState() => _CarDetailsState();
}

class _CarDetailsState extends State<_CarDetails> with LiveScreen<_CarDetails> {
  @override
  Future<void> refreshVisible() => refreshFuture(() => _request,
      () => widget.repository.carDetails(widget.id), (next) => _request = next);
  late Future<Answers> _request = widget.repository.carDetails(widget.id);
  Widget section(String title, Map source, Map<String, String> labels) {
    final entries = labels.entries
        .where((e) => source[e.key]?.toString().trim().isNotEmpty == true);
    if (entries.isEmpty)
      return DashboardPanel(
          title: title, child: const Text('Nothing recorded.'));
    return DashboardPanel(
        title: title,
        child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              for (final e in entries)
                Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(e.value,
                      style: Theme.of(context)
                          .textTheme
                          .labelMedium
                          ?.copyWith(color: _muted)),
                  Text(source[e.key].toString())
                ])
            ]));
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      appBar: AppBar(
          title: Text(widget.history ? 'Status history' : 'CAR details')),
      backgroundColor: AppColors.ustpLight,
      body: SafeArea(
          child: FutureBuilder<Answers>(
              future: _request,
              builder: (ctx, snap) {
                if (snap.hasError)
                  return _BoardError(onRetry: () async {
                    setState(() =>
                        _request = widget.repository.carDetails(widget.id));
                  });
                final d = snap.data;
                if (d == null)
                  return const Center(
                      child: CircularProgressIndicator.adaptive());
                final action = _action(d);
                final timeline = d['timeline'] as List? ?? [];
                final header = d.obj('carSummary');
                final message = d.str('nextAction');
                return CarSections(initialHistory: widget.history, summary: [
                  carSummaryCard(header.isNotEmpty
                      ? header
                      : {
                          ...d,
                          'statusLabel':
                              d['statusLabel'] ?? _statuses[d['displayStatus']],
                          'official': {
                            'Issue': d['finding'] ?? d['auditItem'],
                            'Assigned To': d['auditeeName'],
                            'Target Closed-Out Date':
                                carTargetDate(d['dueDate'] ?? d['approvedDue'])
                          }
                        }),
                  if (message.isNotEmpty || action != null) ...[
                    const SizedBox(height: 12),
                    carNextAction(
                        message: message,
                        action: action,
                        onPressed: () => Navigator.pop(ctx, true))
                  ],
                ], sections: {
                  'CAR log': [
                    section('Finding details', d, {
                      'finding': 'Original finding',
                      'referenceStandard': 'Applicable standard',
                      'auditorRemarks': 'Auditor remarks',
                      'auditorName': 'Auditor',
                      'auditeeName': 'Responsible auditee',
                      'departmentName': 'Department / office'
                    }),
                    if (d['carPart1'] is Map) ...[
                      section('Part 1 · Audit details', d['carPart1'], {
                        'auditDate': 'Audit date',
                        'scope': 'Scope',
                        'criterion': 'Criterion',
                        'evidence': 'Objective evidence',
                        'proposedClassification': 'Proposed classification',
                        'finalClassification': 'Final classification'
                      })
                    ],
                  ],
                  'Corrective action plan': [
                    if (d['planReview'] is Map) ...[
                      section('Plan review', d['planReview'], {
                        'decision': 'Decision',
                        'remarks': 'Review comments'
                      }),
                    ],
                    if (d['part2'] is Map) ...[
                      section('Part 2 · Action plan', d['part2'], {
                        'rootCause': 'Root cause',
                        'correction': 'Correction',
                        'correctiveAction': 'Corrective action',
                        'targetDate': 'Target date',
                        'implementation': 'Implementation'
                      })
                    ],
                  ],
                  'Verification and closure': [
                    for (final v in d['verificationHistory'] ?? []) ...[
                      section('Verification', v, {
                        'method': 'Method',
                        'result': 'Outcome',
                        'remarks': 'Remarks',
                        'additionalAction': 'Further action'
                      })
                    ],
                    if (d['officialClosure'] is Map) ...[
                      section('Official closure', d['officialClosure'], {
                        'closedDate': 'Closed on',
                        'approvalReference': 'Approval reference',
                        'recordedByName': 'Recorded by',
                        'remarks': 'Remarks'
                      })
                    ],
                  ],
                  'Evidence': [
                    DashboardPanel(
                        title: 'Evidence and responses',
                        action: (d['evidence'] ?? []).isEmpty
                            ? null
                            : EvidenceCount(d['evidence'].length),
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            spacing: 8,
                            children: [
                              if ((d['responses'] ?? []).isEmpty &&
                                  (d['evidence'] ?? []).isEmpty)
                                const Text('No evidence submitted yet.'),
                              for (final r in d['responses'] ?? [])
                                Text([
                                  r['actor'],
                                  r['method'],
                                  r['reference'],
                                  r['notes'],
                                  r['review']?['feedback']
                                ].whereType<String>().join(' · ')),
                              if ((d['evidence'] ?? []).isNotEmpty)
                                CarEvidenceFiles(
                                    files: d['evidence'],
                                    repository: widget.repository)
                            ])),
                  ],
                  'History': [
                    CarTimeline(title: 'Status history', events: [
                      for (final event in timeline.whereType<Map>())
                        CarHistoryEvent.fromPortal(event,
                            carStatus: d['correctiveStatus']),
                    ])
                  ]
                });
              })));
}

class _Assignment extends StatelessWidget {
  const _Assignment({required this.icon, required this.text});
  final IconData icon;
  final String text;
  @override
  Widget build(BuildContext context) =>
      Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Icon(icon, size: 16, color: _muted),
        const SizedBox(width: 7),
        Expanded(
            child: Text(text,
                style:
                    const TextStyle(fontSize: 14, color: _muted, height: 1.4))),
      ]);
}

class _BoardError extends StatelessWidget {
  const _BoardError({required this.onRetry});

  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Text('Could not load corrective actions.'),
          const SizedBox(height: 10),
          OutlinedButton.icon(
            onPressed: onRetry,
            icon: const Icon(AppIcons.refresh),
            label: const Text('Retry'),
          ),
        ],
      ),
    );
  }
}

String _formatDate(dynamic timestamp) {
  final parsed = timestamp is DateTime
      ? timestamp
      : DateTime.tryParse(timestamp?.toString() ?? '');
  return parsed == null ? 'Date unavailable' : formatPortalDate(timestamp);
}
