import '../../widgets/car_summary.dart';
import '../../widgets/car_history.dart';
import '../../widgets/car_sections.dart';
import '../../../core/services/mobile_telemetry.dart';
import 'dart:async';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/models/audit_results_page.dart';
import '../../../data/models/compliance_check_model.dart';
import '../../../data/repositories/compliance_repository.dart';
import '../../widgets/admin_totals.dart';
import '../../widgets/anchored_picker.dart';
import '../../widgets/audit_dashboard.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/register_search.dart';
import '../../widgets/ustp_app_bar.dart';
import '../auditor/audit_file_preview.dart';
import 'auditee_detail_route.dart';
import 'evidence_request_detail.dart' show EvidenceStatus;
import 'finding_detail_screen.dart';
import 'car_action_panel.dart';

const _filters = {
  '': 'All results',
  'non_compliant': 'Nonconformity',
  'compliant': 'Compliant',
  'observation': 'Observation'
};
const _sorts = {
  'recent': 'Recently shared',
  'item_asc': 'Audit item (A–Z)',
  'item_desc': 'Audit item (Z–A)',
  'result_asc': 'Audit result (A–Z)',
  'result_desc': 'Audit result (Z–A)',
  'status_asc': 'CAR status (A–Z)',
  'status_desc': 'CAR status (Z–A)'
};
const _muted = Color(0xff516480), _red = Color(0xffaf3036);

class MyFindingsScreen extends StatefulWidget {
  const MyFindingsScreen({super.key, this.repository});
  final ComplianceRepository? repository;
  @override
  State<MyFindingsScreen> createState() => _MyFindingsScreenState();
}

class _MyFindingsScreenState extends State<MyFindingsScreen>
    with LiveScreen<MyFindingsScreen> {
  @override
  Future<void> refreshVisible() async {
    if (!_loading && _timer?.isActive != true)
      await _load(_data?.page ?? 1, true);
  }

  late final _repo = widget.repository ?? ComplianceRepository();
  final _search = TextEditingController();
  final _scroll = ScrollController();
  Timer? _timer;
  int _sequence = 0;
  String _filter = '', _sort = 'recent';
  AuditResultsPage? _data;
  bool _loading = true, _error = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _search.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load([int page = 1, bool quiet = false]) async {
    _timer?.cancel();
    final seq = ++_sequence;
    setState(() {
      _loading = !quiet;
      _error = false;
    });
    try {
      final data = await _repo.auditeeResults(
          search: _search.text.trim(),
          result: _filter,
          sort: _sort,
          page: page);
      if (!mounted || seq != _sequence) return;
      setState(() {
        _data = data;
        _loading = false;
      });
    } catch (_) {
      if (mounted && seq == _sequence)
        setState(() {
          _loading = false;
          _error = !quiet || _data == null;
        });
    }
  }

  void _reset() {
    _search.clear();
    _filter = '';
    _sort = 'recent';
    _load();
  }

  void _page(int page) {
    _scroll.jumpTo(0);
    _load(page);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      appBar: const UstpAppBar(),
      backgroundColor: AppColors.ustpLight,
      body: RefreshIndicator.adaptive(
          onRefresh: () => _load(_data?.page ?? 1),
          child: ListView(
              controller: _scroll,
              physics: const AlwaysScrollableScrollPhysics(),
              padding: EdgeInsets.fromLTRB(
                  16, 16, 16, 24 + MediaQuery.paddingOf(context).bottom),
              children: [
                const DashboardHeading.workspace('My Audit Results'),
                const SizedBox(height: 14),
                if (_data case final data?) ...[
                  AdminTotals(children: [
                    AdminTotal('Total\nResults', data.total, AppColors.ustpNavy,
                        onTap: _reset),
                    AdminTotal('Nonconformities', data.nonconformities, _red,
                        onTap: () {
                      _filter = 'non_compliant';
                      _load();
                    }),
                    AdminTotal(
                        'Open\nCARs', data.openCars, const Color(0xffac4215)),
                  ]),
                  const SizedBox(height: 16),
                ],
                RegisterSearch(
                    label: 'Search audit items',
                    controller: _search,
                    maxLength: 120,
                    filtered: _sort != 'recent',
                    filterTooltip: 'Sort by',
                    onSearch: (_) => _load(),
                    onChanged: (_) {
                      _timer?.cancel();
                      _sequence++;
                      _timer = Timer(
                          const Duration(milliseconds: 320), () => _load());
                    },
                    onFilter: _chooseSort),
                const SizedBox(height: 10),
                PickerField<String>(
                    key: ValueKey(_filter),
                    options: _filters,
                    value: _filter,
                    decoration: const InputDecoration(
                        prefixIcon: Icon(Icons.filter_list_rounded)),
                    onChanged: (value) {
                      _filter = value;
                      _load();
                    }),
                Row(children: [
                  Expanded(
                      child: Text(
                          _data == null
                              ? ''
                              : '${_data!.matches} ${_data!.matches == 1 ? 'result' : 'results'}',
                          style: Theme.of(context).textTheme.labelLarge)),
                  const SizedBox(width: 8),
                  Expanded(
                    flex: 2,
                    child: Align(
                      alignment: Alignment.centerRight,
                      child: TextButton.icon(
                        onPressed: _chooseSort,
                        icon: const Icon(Icons.swap_vert, size: 17),
                        style: TextButton.styleFrom(
                          padding: const EdgeInsets.only(left: 8),
                          minimumSize: const Size(0, 44),
                        ),
                        label: Text(_sorts[_sort]!, textAlign: TextAlign.right),
                      ),
                    ),
                  ),
                ]),
                if (_loading)
                  const LinearProgressIndicator(
                      semanticsLabel: 'Loading results')
                else if (_error)
                  DashboardPanel(
                      child: Column(children: [
                    const Text('Audit results could not be loaded.'),
                    TextButton(
                        onPressed: () => _load(), child: const Text('Retry'))
                  ]))
                else if (_data case final data?) ...[
                  if (data.items.isEmpty)
                    DashboardPanel(
                        child: Column(children: [
                      const Icon(Icons.inbox_outlined, color: _muted),
                      const SizedBox(height: 10),
                      Text(
                          data.total == 0
                              ? 'No audit results are available yet.'
                              : 'No audit results match your search or filters.',
                          textAlign: TextAlign.center),
                      if (_search.text.isNotEmpty || _filter != '')
                        TextButton(
                            onPressed: _reset,
                            child: const Text('Clear filters')),
                    ])),
                  for (final item in data.items) ...[
                    AuditResultCard(
                        item: item,
                        onTap: () =>
                            AuditResultScreen.open(context, item, _repo)),
                    const SizedBox(height: 12),
                  ],
                  if (data.pages > 1)
                    Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          IconButton(
                              tooltip: 'Previous page',
                              onPressed: data.page > 1
                                  ? () => _page(data.page - 1)
                                  : null,
                              icon: const Icon(Icons.chevron_left)),
                          Text('Page ${data.page} of ${data.pages}'),
                          IconButton(
                              tooltip: 'Next page',
                              onPressed: data.page < data.pages
                                  ? () => _page(data.page + 1)
                                  : null,
                              icon: const Icon(Icons.chevron_right)),
                        ]),
                ]
              ])));

  Future<void> _chooseSort() async {
    final value = await showModalBottomSheet<String>(
        context: context,
        useRootNavigator: true,
        showDragHandle: true,
        useSafeArea: true,
        isScrollControlled: true,
        backgroundColor: AppColors.ustpLight,
        builder: (_) => AuditResultSortSheet(selected: _sort));
    if (!mounted || value == null || value == _sort) return;
    _sort = value;
    _load();
  }
}

class AuditResultSortSheet extends StatelessWidget {
  const AuditResultSortSheet({super.key, required this.selected});
  final String selected;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return SafeArea(
      top: false,
      minimum: const EdgeInsets.fromLTRB(16, 0, 16, 16),
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        Row(children: [
          Expanded(
              child: Text('Sort by',
                  style: text.titleMedium?.copyWith(
                      color: AppColors.ustpNavy, fontWeight: FontWeight.w700))),
          IconButton(
              tooltip: 'Close sort menu',
              onPressed: () => Navigator.pop(context),
              icon: const Icon(Icons.close_rounded, size: 20)),
        ]),
        const SizedBox(height: 6),
        Flexible(
            child: Material(
          color: Colors.white,
          shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(16),
              side: const BorderSide(color: Color(0xffdee5ee))),
          clipBehavior: Clip.antiAlias,
          child: SingleChildScrollView(
              child: Column(children: [
            for (final entry in _sorts.entries) ...[
              if (entry.key.endsWith('_asc'))
                const Divider(height: 1, color: Color(0xffe1e7ef)),
              ListTile(
                minTileHeight: 48,
                contentPadding: const EdgeInsets.symmetric(horizontal: 14),
                leading: Icon(
                    entry.key == 'recent'
                        ? Icons.schedule_rounded
                        : entry.key.endsWith('_asc')
                            ? Icons.arrow_upward_rounded
                            : Icons.arrow_downward_rounded,
                    size: 19),
                minLeadingWidth: 20,
                horizontalTitleGap: 10,
                title: Text(entry.value,
                    style: text.bodyMedium?.copyWith(
                        color: AppColors.ustpNavy,
                        fontWeight: selected == entry.key
                            ? FontWeight.w700
                            : FontWeight.w500)),
                selected: selected == entry.key,
                selectedTileColor: const Color(0xffedf3fc),
                selectedColor: AppColors.ustpNavy,
                iconColor: _muted,
                trailing: selected == entry.key
                    ? const Icon(Icons.check_rounded, size: 20)
                    : null,
                onTap: () => Navigator.pop(context, entry.key),
              ),
            ],
          ])),
        )),
      ]),
    );
  }
}

class AuditResultCard extends StatelessWidget {
  const AuditResultCard({super.key, required this.item, required this.onTap});
  final AuditResultItem item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return DashboardPanel(
        onTap: onTap,
        child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 8,
            children: [
              Row(children: [
                Expanded(
                    child: Text(item.code,
                        style: text.titleSmall?.copyWith(
                            color: AppColors.ustpNavy,
                            fontWeight: FontWeight.bold))),
                const Icon(Icons.chevron_right_rounded, color: _muted)
              ]),
              if (item.subtitle.isNotEmpty)
                Text(item.subtitle,
                    maxLines: 3,
                    overflow: TextOverflow.ellipsis,
                    style: text.bodyMedium),
              Text(item.date, style: text.bodySmall?.copyWith(color: _muted)),
              _Decision(item),
              Text('Corrective action: ${item.statusLabel}',
                  style: text.bodyMedium),
              Text(item.carCode ?? 'View details',
                  style: text.labelLarge?.copyWith(color: AppColors.ustpNavy)),
            ]));
  }
}

class _Decision extends StatelessWidget {
  const _Decision(this.item);
  final AuditResultItem item;
  @override
  Widget build(BuildContext context) {
    final color = switch (item.result) {
      'compliant' => const Color(0xff00745a),
      'non_compliant' => _red,
      'observation' => const Color(0xff945300),
      _ => _muted
    };
    return Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        decoration: BoxDecoration(
            color: color.withValues(alpha: 0.08),
            borderRadius: BorderRadius.circular(12)),
        child: Text(item.decision,
            style: Theme.of(context)
                .textTheme
                .labelMedium
                ?.copyWith(color: color, fontWeight: FontWeight.w700)));
  }
}

class AuditResultScreen extends StatefulWidget {
  const AuditResultScreen({super.key, required this.item, required this.repo});
  final AuditResultItem item;
  final ComplianceRepository repo;
  static Future<void> open(BuildContext context, AuditResultItem item,
      ComplianceRepository repo) async {
    await openAuditeeDetail<void>(context, 'audit-result-details',
        AuditResultScreen(item: item, repo: repo));
  }

  @override
  State<AuditResultScreen> createState() => _AuditResultScreenState();
}

class _AuditResultScreenState extends State<AuditResultScreen>
    with LiveScreen<AuditResultScreen> {
  @override
  Future<void> refreshVisible() async {
    if (_check != null) {
      await refreshFuture(() => _check!,
          () => widget.repo.getCheck(item.checkId!), (next) => _check = next);
    }
  }

  void _reload() {
    if (mounted)
      setState(() {
        _check = widget.repo.getCheck(item.checkId!);
      });
  }

  AuditResultItem get item => widget.item;
  late Future<ComplianceCheckModel>? _check =
      item.checkId == null ? null : widget.repo.getCheck(item.checkId!);
  late Future<Map<String, dynamic>>? _request =
      item.requestId?.isNotEmpty == true
          ? widget.repo.linkedRequest(item.auditId!, item.requestId!)
          : null;
  String? _download;
  bool _downloadFailed = false;

  Future<void> _save(String id, String name) async {
    setState(() {
      _download = id;
      _downloadFailed = false;
    });
    try {
      final bytes = await widget.repo.auditFile(id);
      if (mounted) await FilePicker.saveFile(fileName: name, bytes: bytes);
    } catch (_) {
      if (mounted) setState(() => _downloadFailed = true);
    } finally {
      if (mounted) setState(() => _download = null);
    }
  }

  Widget _field(String label, String value) => Padding(
      padding: const EdgeInsets.only(top: 12),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label,
            style: Theme.of(context)
                .textTheme
                .labelMedium
                ?.copyWith(color: _muted)),
        const SizedBox(height: 3),
        Text(value),
      ]));

  @override
  Widget build(BuildContext context) => Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: AppBar(
          backgroundColor: AppColors.ustpNavy,
          foregroundColor: Colors.white,
          surfaceTintColor: Colors.transparent,
          leading: const BackButton(),
          centerTitle: false,
          titleSpacing: 0,
          title: Text(_isCar ? 'CAR details' : 'Audit Result Details',
              style:
                  const TextStyle(fontSize: 18, fontWeight: FontWeight.w600))),
      body: FutureBuilder<ComplianceCheckModel>(
          future: _check,
          builder: (context, s) {
            final c = s.data;
            final summary = DashboardPanel(
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                  Text(item.code,
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(
                          color: AppColors.ustpNavy,
                          fontWeight: FontWeight.bold)),
                  const SizedBox(height: 10),
                  _Decision(item),
                  if (item.carCode != null || _check == null)
                    _field(
                        'Corrective action', item.carCode ?? item.statusLabel),
                  _field(
                      item.auditId == null ? 'Date recorded' : 'Result shared',
                      item.date),
                  if (item.auditId == null && item.subtitle.isNotEmpty)
                    _field('Reference standard', item.subtitle),
                ]));
            final findings = <Widget>[
              if (item.details.isNotEmpty)
                DashboardPanel(
                    title: 'Audit findings',
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          for (final entry in item.details.entries)
                            if (entry.value.isNotEmpty)
                              _field(entry.key, entry.value),
                        ])),
            ];
            final evidence = <Widget>[
              if (item.files.isNotEmpty || _request != null)
                DashboardPanel(
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                      for (final f in item.files) ...[
                        _field('Uploaded evidence',
                            '${f.name} · ${(f.size / 1024).toStringAsFixed(1)} KB'),
                        Wrap(children: [
                          if (f.preview)
                            TextButton(
                                onPressed: () => previewFile(
                                    context, widget.repo, f.id, f.name),
                                child: const Text('Preview')),
                          TextButton(
                              onPressed: _download != null
                                  ? null
                                  : () => _save(f.id, f.name),
                              child: Text(_download == f.id
                                  ? 'Downloading…'
                                  : 'Download')),
                        ]),
                      ],
                      if (_downloadFailed)
                        const Text(
                            'Could not download the file. Please try again.'),
                      if (_request != null)
                        FutureBuilder<Map<String, dynamic>>(
                            future: _request,
                            builder: (context, s) {
                              if (s.hasError)
                                return TextButton(
                                    onPressed: () => setState(() => _request =
                                        widget.repo.linkedRequest(
                                            item.auditId!, item.requestId!)),
                                    child: const Text('Retry linked request'));
                              if (!s.hasData)
                                return const LinearProgressIndicator();
                              final rows = s.data!['data'] as List;
                              if (rows.isEmpty)
                                return _field('Evidence request',
                                    'Unavailable for this account');
                              return _LinkedEvidenceRequest(rows.first);
                            }),
                    ])),
            ];
            if (c == null || c.result != 'non_compliant') {
              return SafeArea(
                  top: false,
                  child: SingleChildScrollView(
                      padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: 12,
                          children: [
                            summary,
                            ...findings,
                            ...evidence,
                            if (c != null)
                              DashboardPanel(
                                  child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.stretch,
                                      children: [
                                    ..._checkFields(c),
                                    const SizedBox(height: 16),
                                    OutlinedButton.icon(
                                        icon:
                                            const Icon(Icons.history, size: 20),
                                        style: OutlinedButton.styleFrom(
                                            minimumSize: const Size(0, 48),
                                            foregroundColor: AppColors.ustpNavy,
                                            side: const BorderSide(
                                                color: Color(0xffbac9df))),
                                        onPressed: () =>
                                            FindingDetailScreen.show(context,
                                                checkCode: c.checkCode,
                                                referenceStandard:
                                                    c.referenceStandard,
                                                auditor: c.auditorName ??
                                                    'Not recorded',
                                                status: c.correctiveStatus
                                                        ?.replaceAll(
                                                            '_', ' ') ??
                                                    item.decision,
                                                statusHistory: c.statusHistory,
                                                linkedEvidence:
                                                    c.linkedArchiveIds),
                                        label: const Text('View history')),
                                  ]))
                            else if (s.hasError)
                              TextButton(
                                  onPressed: _reload,
                                  child: const Text('Retry finding details'))
                            else if (_check != null)
                              const LinearProgressIndicator()
                          ])));
            }
            final status = c.correctiveStatus?.replaceAll('_', ' ') ?? '';
            final canAct = c.auditeeStage != 'read_only' || c.canUploadEvidence;
            final message = switch (c.auditeeStage) {
              'acknowledge' => 'Review the finding and acknowledge Part 1.',
              'plan' => c.planReview['decision'] == 'returned'
                  ? 'Revise your action plan and resubmit it for approval.'
                  : 'Prepare your corrective action plan for auditor approval.',
              'pending' =>
                'The assigned auditor will review your plan. You can attach evidence after approval.',
              'approved' =>
                'Attach supporting evidence, then describe the work completed and request verification.',
              _ => c.carSummary.str('nextAction', c.nextAction ?? ''),
            };
            return CarSections(summary: [
              carSummaryCard(c.carSummary.isNotEmpty
                  ? c.carSummary
                  : {
                      'checkCode': item.carCode ?? c.checkCode,
                      'statusLabel': status.isEmpty
                          ? item.statusLabel
                          : status[0].toUpperCase() + status.substring(1),
                      'departmentName': c.departmentName,
                      'official': {
                        'Issue': item.details['Finding description'] ??
                            c.remarks ??
                            c.referenceStandard,
                        'Assigned To': c.auditeeName,
                        'Target Closed-Out Date': carTargetDate(c.dueDate)
                      }
                    }),
              if (message.isNotEmpty || canAct) ...[
                const SizedBox(height: 12),
                carNextAction(
                    message: message,
                    controls: canAct && c.auditeeStage != 'pending'
                        ? IgnorePointer(
                            ignoring: s.connectionState != ConnectionState.done,
                            child: CarActionPanel(
                                check: c,
                                repo: widget.repo,
                                reload: _reload,
                                showDetails: false))
                        : null)
              ],
            ], sections: {
              'CAR log': [
                summary,
                ...findings,
                DashboardPanel(
                    title: 'Assignment',
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: _checkFields(c)))
              ],
              'Corrective action plan': [
                if (c.part2.isNotEmpty)
                  DashboardPanel(
                      title: 'Corrective action plan',
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            if (c.planReview['decision'] != null)
                              _field('Decision',
                                  c.planReview['decision'].toString()),
                            if ((c.planReview['remarks'] ?? '')
                                .toString()
                                .isNotEmpty)
                              _field('Auditor comments',
                                  c.planReview['remarks'].toString()),
                            CarPlanDetails(check: c, expanded: true)
                          ]))
              ],
              'Verification and closure': [
                DashboardPanel(
                    title: 'Verification and closure',
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          if (c.verificationHistory.isEmpty &&
                              c.closedAt == null)
                            const Text('No verification recorded yet.'),
                          for (final (index, v)
                              in c.verificationHistory.indexed) ...[
                            if (index > 0) const Divider(),
                            for (final field in const {
                              'method': 'Method',
                              'result': 'Outcome',
                              'remarks': 'Remarks',
                              'additionalAction': 'Further action'
                            }.entries)
                              if ((v[field.key] ?? '').toString().isNotEmpty)
                                _field(field.value, v[field.key].toString())
                          ],
                          if (c.closedAt != null)
                            _field(
                                'Closed on',
                                DateFormat.yMMMd().format(c.closedAt!
                                    .toUtc()
                                    .add(const Duration(hours: 8)))),
                        ]))
              ],
              'Evidence': [
                ...evidence,
                if (c.linkedArchiveIds.isNotEmpty)
                  DashboardPanel(
                      title: 'Linked evidence',
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            for (final id in c.linkedArchiveIds)
                              Text('Archive $id')
                          ]))
              ],
              'History': [
                if (c.timeline.isNotEmpty)
                  CarTimeline(title: 'Status history', events: [
                    for (final event in c.timeline)
                      CarHistoryEvent.fromPortal(event,
                          carStatus: c.correctiveStatus)
                  ])
                else
                  FindingDetailScreen.timeline(c.statusHistory,
                      title: 'Status history')
              ]
            });
          }));
  bool get _isCar => _check != null && item.result == 'non_compliant';
  List<Widget> _checkFields(ComplianceCheckModel c) => [
        if (c.correctiveStatus != null)
          _field('CAR status', c.correctiveStatus!.replaceAll('_', ' ')),
        if (item.auditId == null && c.remarks?.isNotEmpty == true)
          _field('Finding description', c.remarks!),
        _field('Auditor', c.auditorName ?? 'Not recorded'),
        if (c.dueDate != null)
          _field(
              'Due date',
              DateFormat.yMMMd()
                  .format(c.dueDate!.toUtc().add(const Duration(hours: 8)))),
      ];
}

class _LinkedEvidenceRequest extends StatelessWidget {
  const _LinkedEvidenceRequest(this.record);

  final Map<String, dynamic> record;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final description = (record['description'] as String?)?.trim() ?? '';
    return ExpansionTile(
      key: const PageStorageKey('linked-evidence-request'),
      shape: const Border(),
      collapsedShape: const Border(),
      tilePadding: EdgeInsets.zero,
      minTileHeight: 56,
      iconColor: AppColors.ustpNavy,
      collapsedIconColor: _muted,
      title: Text('Evidence request',
          style: text.titleSmall?.copyWith(
              color: AppColors.ustpNavy, fontWeight: FontWeight.w700)),
      subtitle: Padding(
          padding: const EdgeInsets.only(top: 6),
          child: EvidenceStatus(record)),
      expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Divider(height: 20, thickness: 1, color: Color(0xffe1e7ef)),
        Text(record['title'],
            style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
        if (description.isNotEmpty) ...[
          const SizedBox(height: 4),
          Text(description, style: text.bodyMedium?.copyWith(color: _muted)),
        ],
      ],
    );
  }
}
