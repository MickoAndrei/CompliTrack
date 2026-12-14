import '../../widgets/blurred_dialog.dart';
import '../../widgets/review_confirmation.dart';
import '../../widgets/car_summary.dart';
import '../../widgets/car_sections.dart';
import '../../../core/services/mobile_telemetry.dart';
import '../../widgets/register_search.dart';
import '../../widgets/car_history.dart';
import '../../widgets/back_to_top.dart';
import '../../widgets/anchored_picker.dart';
import 'dart:async';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/utils/date_formatter.dart';
import '../../../data/repositories/car_register_repository.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/ustp_app_bar.dart';
import 'package:file_picker/file_picker.dart';
import '../auditor/car_evidence.dart';
import '../../widgets/audit_dashboard.dart' show DashboardPanel;

part 'car_action_sheet.dart';

typedef _Data = Map<String, dynamic>;
const _navy = AppColors.ustpNavy;
const _muted = Color(0xff516480);
const _red = Color(0xffb42318);
const _line = Color(0xffdee5ee);
const _statuses = {
  '': 'All statuses',
  'proposed': 'Pending ATL Approval',
  'open': 'Issued / Open',
  'in_progress': 'In Progress',
  'awaiting_verification': 'Awaiting Verification',
  'returned_for_revision': 'Returned for Further Action',
  'closure_review': 'Closure review',
  'closure_recommended': 'Closure Recommended',
  'atl_endorsed': 'ATL Concurrence Recorded',
  'pending_official_closure': 'Official Closure Pending',
  'officially_closed': 'Officially Closed',
  'closed': 'Legacy Closed'
};

class CarRegisterScreen extends StatefulWidget {
  const CarRegisterScreen({super.key, this.repository});
  final CarRegisterRepository? repository;
  @override
  State<CarRegisterScreen> createState() => _CarRegisterScreenState();
}

class _CarRegisterScreenState extends State<CarRegisterScreen>
    with LiveScreen<CarRegisterScreen> {
  @override
  Future<void> refreshVisible() async {
    if (loadingMore || timer?.isActive == true) return;
    int through = 1;
    final previous = request;
    try {
      through = (await previous)['page'] as int;
    } catch (_) {/* Retry the first page. */}
    if (!mounted || previous != request || loadingMore) return;
    await refreshFuture(
        () => request, () => load(through: through), (next) => request = next);
  }

  late final repo = widget.repository ?? CarRegisterRepository();
  final search = TextEditingController();
  Map<String, String> filters = {};
  Timer? timer;
  CancelToken? cancel;
  final top = BackToTopController();
  late Future<_Data> request = load();
  bool loadingMore = false;
  bool failedMore = false;
  Map<String, String> get params => {
        ...filters,
        if (search.text.trim().isNotEmpty) 'search': search.text.trim()
      };
  late Map<String, String> activeFilters;
  Future<_Data> load({int through = 1}) async {
    cancel?.cancel();
    final token = CancelToken();
    cancel = token;
    loadingMore = false;
    failedMore = false;
    final query = activeFilters = params;
    var data = await repo.index(query, 1, token);
    for (var i = 2; i <= through && i <= data['pages']; i++) {
      final next = await repo.index(query, i, token);
      data = merge(data, next);
    }
    return data;
  }

  _Data merge(_Data previous, _Data next) {
    final rows = {
      for (final r in [...previous.rows('records'), ...next.rows('records')])
        r.str('_id'): r
    };
    return {...next, 'records': rows.values.toList()};
  }

  Future<void> append(_Data data) async {
    if (!mounted || loadingMore || timer?.isActive == true) return;
    final token = cancel!;
    setState(() {
      loadingMore = true;
      failedMore = false;
    });
    try {
      final next = await repo.index(activeFilters, data['page'] + 1, token);
      if (!mounted || token.isCancelled) return;
      setState(() {
        request = Future.value(merge(data, next));
        loadingMore = false;
      });
    } catch (_) {
      if (mounted && !token.isCancelled)
        setState(() {
          loadingMore = false;
          failedMore = true;
        });
    }
  }

  Future<void> refresh({int through = 1}) async {
    timer?.cancel();
    setState(() {
      request = load(through: through);
    });
    try {
      await request;
    } on Exception {/* FutureBuilder shows retry. */}
  }

  @override
  void dispose() {
    timer?.cancel();
    cancel?.cancel();
    top.dispose();
    search.dispose();
    super.dispose();
  }

  Future<void> filter(List<_Data> units) async {
    final draft = {...filters};
    final choices = {
      'status': ('Workflow status', _statuses),
      'departmentId': (
        'Department',
        {
          '': 'All departments',
          for (final u in units)
            if (u.str('id').isNotEmpty) u.str('id'): u.str('name')
        }
      ),
      'kind': (
        'Record type',
        {'': 'All records', 'formal': 'Issued CARs', 'legacy': 'Legacy checks'}
      ),
      'sort': (
        'Sort by',
        {'': 'Target date', 'reference': 'Reference', 'newest': 'Newest first'}
      ),
    };
    final result = await showModalBottomSheet<Map<String, String>>(
        context: context,
        useRootNavigator: true,
        useSafeArea: true,
        isScrollControlled: true,
        showDragHandle: true,
        backgroundColor: Colors.white,
        builder: (ctx) => StatefulBuilder(
            builder: (ctx, update) => SafeArea(
                child: SingleChildScrollView(
                    padding: const EdgeInsets.fromLTRB(20, 0, 20, 16),
                    child: Column(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          const DashboardHeading.workspace('Filter CARs'),
                          for (final e in choices.entries)
                            Padding(
                                padding: const EdgeInsets.only(top: 14),
                                child: PickerField<String>(
                                    options: e.value.$2,
                                    value: e.value.$2.containsKey(draft[e.key])
                                        ? draft[e.key]
                                        : '',
                                    decoration:
                                        InputDecoration(labelText: e.value.$1),
                                    onChanged: (v) {
                                      if (v.isEmpty) {
                                        draft.remove(e.key);
                                      } else {
                                        draft[e.key] = v;
                                      }
                                    })),
                          SwitchListTile.adaptive(
                              contentPadding: EdgeInsets.zero,
                              title: const Text('Overdue only'),
                              value: draft.containsKey('overdue'),
                              onChanged: (v) => update(() {
                                    if (v) {
                                      draft['overdue'] = '1';
                                    } else {
                                      draft.remove('overdue');
                                    }
                                  })),
                          Wrap(
                              alignment: WrapAlignment.spaceBetween,
                              children: [
                                TextButton(
                                    onPressed: () =>
                                        Navigator.pop(ctx, <String, String>{}),
                                    child: const Text('Reset')),
                                FilledButton(
                                    onPressed: () => Navigator.pop(ctx, draft),
                                    child: const Text('Apply filters'))
                              ])
                        ])))));
    if (!mounted || result == null) return;
    filters = result;
    refresh();
  }

  bool exporting = false;
  Future<void> exportLog() async {
    if (exporting) return;
    final format = await showModalBottomSheet<String>(
        context: context,
        useRootNavigator: true,
        showDragHandle: true,
        backgroundColor: Colors.white,
        builder: (ctx) => SafeArea(
            child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      const DashboardHeading.workspace('Export CAR Log'),
                      const Padding(
                          padding: EdgeInsets.symmetric(vertical: 12),
                          child: Text(
                              'Includes formal CARs matching your current search and filters. Legacy checks are excluded.')),
                      for (final type in ['PDF', 'CSV'])
                        ListTile(
                            leading: Icon(
                                type == 'PDF'
                                    ? Icons.picture_as_pdf_outlined
                                    : Icons.table_chart_outlined,
                                color: _navy),
                            title: Text(type),
                            subtitle: Text(type == 'PDF'
                                ? 'Landscape report'
                                : 'Spreadsheet data'),
                            trailing: const Icon(Icons.chevron_right),
                            onTap: () => Navigator.pop(ctx, type.toLowerCase()))
                    ]))));
    if (!mounted || format == null) return;
    setState(() => exporting = true);
    try {
      final log = await repo.exportLog(params);
      if (!mounted) return;
      if (log.rows.isEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('No formal CARs match these filters.')));
        return;
      }
      final bytes = format == 'pdf' ? await log.pdf() : log.csv();
      if (!mounted) return;
      await FilePicker.saveFile(
          fileName:
              'CAR-Log-${DateTime.now().toIso8601String().substring(0, 10)}.$format',
          bytes: bytes);
    } catch (_) {
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('Could not export the CAR log. Please try again.')));
    } finally {
      if (mounted) setState(() => exporting = false);
    }
  }

  Future<void> open(_Data row, int through) async {
    await Navigator.of(context, rootNavigator: true)
        .push(MaterialPageRoute<void>(builder: (_) => _Details(repo, row)));
    if (mounted) refresh(through: through);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: const UstpAppBar(),
      floatingActionButton: Padding(
          padding:
              EdgeInsets.only(bottom: MediaQuery.paddingOf(context).bottom),
          child: top.button),
      body: NotificationListener<Notification>(
          onNotification: top.trackList,
          child: FutureBuilder<_Data>(
              future: request,
              builder: (context, snap) {
                final data = snap.data;
                final busy = snap.connectionState == ConnectionState.waiting;
                final current = data?['page'] ?? 1;
                final pages = data?['pages'] ?? 1;
                final header = <Widget>[
                  const DashboardHeading.workspace('Corrective Monitoring'),
                  const SizedBox(height: 14),
                  if (data != null) _Summary(data.obj('summary')),
                  const SizedBox(height: 14),
                  RegisterSearch(
                      controller: search,
                      label: 'Search CARs',
                      maxLength: 255,
                      filterTooltip: 'Filter CARs',
                      filtered: filters.isNotEmpty,
                      onFilter: () => filter(data?.rows('departments') ?? []),
                      onChanged: (_) {
                        timer?.cancel();
                        timer = Timer(
                            const Duration(milliseconds: 300), () => refresh());
                      },
                      onSearch: (_) => refresh(),
                      count: data?['total'],
                      action: TextButton.icon(
                          onPressed: exporting || busy ? null : exportLog,
                          icon: const Icon(Icons.file_download_outlined,
                              size: 18),
                          label: Text(
                              exporting ? 'Preparing…' : 'Export CAR Log'))),
                  if (busy)
                    const LinearProgressIndicator(
                        semanticsLabel: 'Loading CARs'),
                  if (snap.hasError) _Retry(() => refresh()),
                  if (data != null) ...[
                    if (data.rows('records').isEmpty && !busy)
                      carPanel([
                        const Text(
                            'No corrective actions match these filters.'),
                        if (params.isNotEmpty)
                          TextButton(
                              onPressed: () {
                                filters = {};
                                search.clear();
                                refresh();
                              },
                              child: const Text('Clear filters'))
                      ]),
                  ]
                ];
                final rows = data?.rows('records') ?? const <_Data>[];
                final more = data != null && current < pages;
                return RefreshIndicator.adaptive(
                    onRefresh: refresh,
                    child: ListView.builder(
                        controller: top.scroll,
                        physics: const AlwaysScrollableScrollPhysics(),
                        keyboardDismissBehavior:
                            ScrollViewKeyboardDismissBehavior.onDrag,
                        padding: EdgeInsets.fromLTRB(16, 16, 16,
                            80 + MediaQuery.paddingOf(context).bottom),
                        itemCount: header.length + rows.length + (more ? 1 : 0),
                        itemBuilder: (ctx, index) {
                          if (index < header.length) return header[index];
                          final i = index - header.length;
                          if (i < rows.length) {
                            final row = rows[i];
                            return Padding(
                                padding: const EdgeInsets.only(bottom: 12),
                                child: carSummaryCard(row,
                                    tap: () => open(row, current)));
                          }
                          if (failedMore) return _Retry(() => append(data!));
                          if (!busy && !loadingMore) {
                            final pending = request;
                            WidgetsBinding.instance.addPostFrameCallback((_) {
                              if (mounted && request == pending) append(data!);
                            });
                          }
                          return const Center(
                              child: CircularProgressIndicator.adaptive(
                                  semanticsLabel: 'Loading more CARs'));
                        }));
              })));
}

const _heading =
    TextStyle(fontWeight: FontWeight.w700, color: _navy, fontSize: 17);

class _Summary extends StatelessWidget {
  const _Summary(this.counts);
  final _Data counts;
  @override
  Widget build(BuildContext context) {
    Widget metric(
            String key, String label, Color color, IconData icon, int flex) =>
        Expanded(
            flex: flex,
            child: Semantics(
                label: '$key, ${counts[key] ?? 0}',
                excludeSemantics: true,
                child: Tooltip(
                    message: key,
                    child: Column(children: [
                      Icon(icon, color: color, size: 18),
                      const SizedBox(height: 3),
                      Text('${counts[key] ?? 0}',
                          style: TextStyle(
                              color: color,
                              fontSize: 20,
                              fontWeight: FontWeight.w700,
                              height: 1.15)),
                      const SizedBox(height: 4),
                      Text(label,
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                              fontSize: 11,
                              color: _muted,
                              fontWeight: FontWeight.w500))
                    ]))));
    return Material(
        color: Colors.white,
        shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(18),
            side: const BorderSide(color: _line)),
        clipBehavior: Clip.antiAlias,
        child: LayoutBuilder(builder: (context, box) {
          final scale = MediaQuery.textScalerOf(context).scale(11) / 11;
          return SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: SizedBox(
                  width: box.maxWidth.clamp(284 * scale, double.infinity),
                  child: Padding(
                      padding: const EdgeInsets.symmetric(
                          vertical: 12, horizontal: 4),
                      child: Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            metric('Open', 'Open', _navy,
                                Icons.assignment_outlined, 15),
                            metric('In Progress', 'In progress',
                                const Color(0xff175bb2), Icons.timelapse, 25),
                            metric(
                                'Awaiting Verification',
                                'To verify',
                                const Color(0xff6850a4),
                                Icons.fact_check_outlined,
                                21),
                            metric('Overdue', 'Overdue', _red,
                                Icons.warning_amber_rounded, 21),
                            metric('Closed', 'Closed', const Color(0xff047456),
                                Icons.check_circle_outline, 18)
                          ]))));
        }));
  }
}

Widget _field(String label, String value) => Padding(
    padding: const EdgeInsets.only(top: 10),
    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(label, style: const TextStyle(color: _muted, fontSize: 12)),
      Text(value)
    ]));

class _Retry extends StatelessWidget {
  const _Retry(this.retry);
  final VoidCallback retry;
  @override
  Widget build(BuildContext context) => Center(
      child: TextButton.icon(
          onPressed: retry,
          icon: const Icon(Icons.refresh),
          label: const Text('Could not load CAR data. Retry')));
}

Future<void> openReviewCar(
        BuildContext context, CarRegisterRepository repo, String id) =>
    Navigator.of(context, rootNavigator: true).push<void>(
        MaterialPageRoute(builder: (_) => _Details(repo, {'_id': id})));

class _Details extends StatefulWidget {
  const _Details(this.repo, this.row);
  final CarRegisterRepository repo;
  final _Data row;
  @override
  State<_Details> createState() => _DetailsState();
}

class _DetailsState extends State<_Details> with LiveScreen<_Details> {
  @override
  Future<void> refreshVisible() => refreshFuture(
      () => request, () => widget.repo.detail(id), (next) => request = next);
  late final id = widget.row.str('_id');
  late Future<_Data> request = widget.repo.detail(id);
  Future<void> act(_Data data, String title) async {
    final message = await showModalBottomSheet<String>(
        context: context,
        isScrollControlled: true,
        useSafeArea: true,
        showDragHandle: true,
        backgroundColor: Colors.white,
        builder: (_) => _CarAction(data, title, widget.repo));
    if (!mounted || message == null) return;
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(message)));
    setState(() {
      request = widget.repo.detail(id);
    });
  }

  List<Widget> fields(_Data data, Map<String, String> labels) => [
        for (final e in labels.entries)
          if (data.str(e.key).isNotEmpty) _field(e.value, data.str(e.key))
      ];
  @override
  Widget build(BuildContext context) => Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: AppBar(title: const Text('CAR details')),
      body: FutureBuilder<_Data>(
          future: request,
          builder: (context, snap) {
            final d = snap.data;
            if (snap.hasError)
              return _Retry(() => setState(() {
                    request = widget.repo.detail(id);
                  }));
            if (d == null)
              return const Center(child: CircularProgressIndicator.adaptive());
            final action = d['canIssuePart1'] == true
                ? (d.obj('carPart1')['auditorReleaseRequired'] == true
                    ? 'Approve for auditor release'
                    : 'Issue Part 1')
                : d['canConcur'] == true
                    ? 'Review concurrence'
                    : d['canRecordClosure'] == true
                        ? 'Record official closure'
                        : null;
            final files = d.rows('evidence');
            return _CarSections(fileCount: files.length, summary: [
              carSummaryCard(d),
              if (d.str('nextAction').isNotEmpty || action != null) ...[
                const SizedBox(height: 12),
                carNextAction(
                    message: d.str('nextAction'),
                    action: action,
                    onPressed: action == null ||
                            snap.connectionState == ConnectionState.waiting
                        ? null
                        : () => act(d, action))
              ],
            ], sections: {
              'CAR log': [
                for (final e in d.obj('official').entries)
                  _field(e.key, e.value?.toString() ?? 'Not recorded'),
                ...fields(d, {'auditorName': 'Auditor'})
              ],
              'Corrective action plan': [
                ...fields(d.obj('carPart1'), {
                  'criterion': 'Unmet requirement',
                  'evidence': 'Objective evidence',
                  'proposedClassification': 'Proposed classification',
                  'finalClassification': 'Final classification'
                }),
                ...fields(d.obj('planReview'), {
                  'decision': 'Auditor review',
                  'remarks': 'Review comments'
                }),
                ...fields(d.obj('submittedPlan'), {
                  'rootCause': 'Root cause analysis',
                  'correction': 'Correction / containment',
                  'correctiveAction': 'Corrective action',
                  'implementation': 'Implementation',
                  'targetDate': 'Target completion date'
                })
              ],
              'Verification and closure': [
                for (final a in d.rows('verificationHistory')) ...[
                  _field(formatPortalDate(a['verifiedAt']), a.str('result')),
                  ...fields(a, {
                    'remarks': 'Remarks',
                    'additionalAction': 'Further action'
                  })
                ],
                ...fields(d.obj('officialClosure'), {
                  'closedDate': 'Actual close-out',
                  'approvalReference': 'Approval reference',
                  'recordedByName': 'Recorded by',
                  'remarks': 'Closure remarks'
                })
              ],
              'Evidence': [
                for (final a in d.rows('responses')) ...[
                  _field(formatPortalDate(a['at']),
                      a.str('actor', 'Not recorded')),
                  ...fields(a, {
                    'method': 'Method',
                    'reference': 'Reference',
                    'notes': 'Notes',
                    'availability': 'Availability'
                  }),
                  ...fields(a.obj('review'), {'feedback': 'Review feedback'})
                ],
                if (files.isNotEmpty)
                  CarEvidenceFiles.downloadable(
                      files: files, load: widget.repo.evidenceFile)
              ],
              'History': [
                CarTimeline(title: 'Status history', events: [
                  for (final event in d.rows('timeline'))
                    CarHistoryEvent.fromPortal(event,
                        carStatus: d['displayStatus']),
                ]),
              ]
            });
          }));
}

class _CarSections extends StatelessWidget {
  const _CarSections(
      {required this.summary, required this.sections, required this.fileCount});
  final int fileCount;
  final List<Widget> summary;
  final Map<String, List<Widget>> sections;

  @override
  Widget build(BuildContext context) =>
      CarSections(summary: summary, sections: {
        for (final entry in sections.entries)
          entry.key: [
            if (entry.key == 'History')
              ...entry.value
            else if (entry.key == 'Evidence')
              DashboardPanel(
                  title: 'Evidence and responses',
                  action: fileCount == 0 ? null : EvidenceCount(fileCount),
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 8,
                      children: entry.value.isEmpty
                          ? const [Text('No evidence submitted yet.')]
                          : entry.value))
            else
              carPanel([
                Semantics(
                    header: true, child: Text(entry.key, style: _heading)),
                if (entry.value.isEmpty)
                  const Padding(
                      padding: EdgeInsets.only(top: 10),
                      child: Text('Nothing recorded.',
                          style: TextStyle(color: _muted)))
                else
                  ...entry.value,
              ]),
          ]
      });
}
