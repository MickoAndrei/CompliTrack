import '../../../core/services/mobile_telemetry.dart';
import 'dart:async';
import 'package:flutter/material.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/repositories/evidence_repository.dart';
import '../../widgets/admin_totals.dart';
import '../../widgets/back_to_top.dart';
import '../../widgets/anchored_picker.dart';
import '../../widgets/audit_dashboard.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/register_search.dart';
import '../../widgets/ustp_app_bar.dart';
import 'auditee_detail_route.dart';
import 'evidence_request_detail.dart';

const _requestFilters = {
  '': 'All request statuses',
  'requested': 'Awaiting response',
  'needs_information': 'More information requested',
  'response_submitted': 'Response submitted',
  'under_review': 'Pending review in submitted audits',
  'reviewed': 'Response reviewed'
};
const _auditFilters = {
  '': 'All audit statuses',
  'draft': 'Draft',
  'ready': 'In progress',
  'returned': 'Returned for revision',
  'submitted': 'Submitted for ATL review',
  'accepted': 'Accepted / completed'
};

class EvidenceRequestsScreen extends StatefulWidget {
  const EvidenceRequestsScreen({super.key, this.repository});
  final EvidenceRepository? repository;
  @override
  State<EvidenceRequestsScreen> createState() => _EvidenceRequestsScreenState();
}

class _EvidenceRequestsScreenState extends State<EvidenceRequestsScreen>
    with LiveScreen<EvidenceRequestsScreen> {
  @override
  Future<void> refreshVisible() async {
    if (!loading && !fetchingMore && timer?.isActive != true)
      await load(quiet: true);
  }

  late final repo = widget.repository ?? EvidenceRepository();
  final search = TextEditingController();

  String status = '', audit = '';
  bool compact = false, loading = true, error = false;
  EvidenceData? data;
  int sequence = 0;
  Timer? timer;

  @override
  void initState() {
    super.initState();
    load();
  }

  @override
  void dispose() {
    timer?.cancel();
    search.dispose();

    super.dispose();
  }

  Future<void> load({bool quiet = false}) async {
    timer?.cancel();
    final id = ++sequence;
    setState(() {
      loading = true;
      fetchingMore = false;
      moreFailed = false;
      error = false;
    });
    try {
      Future<EvidenceData> fetch(int page) => repo.list(
          page: page,
          search: search.text.trim(),
          requestStatus: status,
          auditStatus: audit);
      var result = await fetch(1);
      if (!mounted || id != sequence) return;
      final through = quiet ? (data?['current_page'] ?? 1) : 1;
      for (var i = 2; i <= through && i <= result['last_page']; i++) {
        final next = await fetch(i);
        if (!mounted || id != sequence) return;
        result = _merge(result, next);
      }
      setState(() {
        data = result;
        loading = false;
      });
    } catch (_) {
      if (mounted && id == sequence)
        setState(() {
          error = !quiet || data == null;
          loading = false;
        });
    }
  }

  bool fetchingMore = false, moreFailed = false;

  EvidenceData _merge(EvidenceData current, EvidenceData next) {
    final rows = <String, EvidenceData>{
      for (final record in [...current['data'], ...next['data']])
        "${record['auditId']}/${record['id']}": record,
    };
    return {...next, 'data': rows.values.toList()};
  }

  Future<void> loadMore() async {
    if (!mounted ||
        fetchingMore ||
        loading ||
        error ||
        timer?.isActive == true ||
        data == null) return;
    final current = data!;
    final page = current['current_page'] as int;
    if (page >= current['last_page']) return;
    final id = sequence;
    setState(() {
      fetchingMore = true;
      moreFailed = false;
    });
    try {
      final next = await repo.list(
          page: page + 1,
          search: search.text.trim(),
          requestStatus: status,
          auditStatus: audit);
      if (!mounted || sequence != id) return;
      setState(() {
        data = _merge(current, next);
        fetchingMore = false;
      });
    } catch (_) {
      if (mounted && id == sequence)
        setState(() {
          fetchingMore = false;
          moreFailed = true;
        });
    }
  }

  // The lazy list builds this footer as it approaches the end of a batch.
  Widget _more(BuildContext context) {
    if (moreFailed)
      return TextButton.icon(
          onPressed: loadMore,
          icon: const Icon(Icons.refresh),
          label: const Text('Retry loading more requests'));
    if (!fetchingMore)
      WidgetsBinding.instance.addPostFrameCallback((_) {
        loadMore();
      });
    return const Padding(
        padding: EdgeInsets.symmetric(vertical: 16),
        child: Center(
            child: CircularProgressIndicator.adaptive(
                semanticsLabel: 'Loading more requests')));
  }

  Future<void> filters() async {
    FocusScope.of(context).unfocus();
    var s = status, a = audit;
    final choice = await showModalBottomSheet<(String, String)>(
        context: context,
        useRootNavigator: true,
        useSafeArea: true,
        isScrollControlled: true,
        showDragHandle: true,
        backgroundColor: Colors.white,
        builder: (ctx) => SafeArea(
            top: false,
            child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(18, 0, 18, 20),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 16,
                    children: [
                      Row(children: [
                        Expanded(
                            child: Text('Filter requests',
                                style: Theme.of(ctx)
                                    .textTheme
                                    .titleMedium
                                    ?.copyWith(fontWeight: FontWeight.w700))),
                        IconButton(
                            tooltip: 'Close filters',
                            onPressed: () => Navigator.pop(ctx),
                            icon: const Icon(Icons.close))
                      ]),
                      PickerField<String>(
                          options: _requestFilters,
                          value: s,
                          onChanged: (v) => s = v,
                          decoration: const InputDecoration(
                              labelText: 'Request status')),
                      PickerField<String>(
                          options: _auditFilters,
                          value: a,
                          onChanged: (v) => a = v,
                          decoration:
                              const InputDecoration(labelText: 'Audit status')),
                      Wrap(alignment: WrapAlignment.spaceBetween, children: [
                        TextButton(
                            onPressed: () => Navigator.pop(ctx, ('', '')),
                            child: const Text('Reset')),
                        FilledButton(
                            onPressed: () => Navigator.pop(ctx, (s, a)),
                            child: const Text('Apply filters')),
                      ]),
                    ]))));
    if (!mounted || choice == null) return;
    status = choice.$1;
    audit = choice.$2;
    load();
  }

  Future<void> open(EvidenceData request) async {
    final message = await openAuditeeDetail<String>(
        context,
        'evidence-request-details',
        EvidenceRequestDetail(record: request, repository: repo));
    if (!mounted || message == null) return;
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(message)));
    load();
  }

  @override
  Widget build(BuildContext context) {
    final summary = data?['summary'];
    final page = data?['current_page'] ?? 1;
    final pages = data?['last_page'] ?? 1;
    return Scaffold(
        backgroundColor: AppColors.ustpLight,
        appBar: const UstpAppBar(),
        body: RefreshIndicator.adaptive(
            onRefresh: load,
            child: BackToTopList(
                builder: (scroll) => ListView(
                        controller: scroll,
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: EdgeInsets.fromLTRB(16, 16, 16,
                            84 + MediaQuery.paddingOf(context).bottom),
                        children: [
                          const DashboardHeading.workspace('Evidence Requests'),
                          const SizedBox(height: 14),
                          if (summary != null) ...[
                            AdminTotals(children: [
                              AdminTotal('Active\nRequests', summary['active'],
                                  AppColors.ustpNavy),
                              AdminTotal('Awaiting\nResponse',
                                  summary['awaiting'], const Color(0xffa54c10)),
                              AdminTotal(
                                  'Responses\nSubmitted',
                                  summary['submitted'],
                                  const Color(0xff205bbc)),
                              AdminTotal(
                                  'Responses\nReviewed',
                                  summary['completed'],
                                  const Color(0xff00745a)),
                            ]),
                            const SizedBox(height: 16),
                          ],
                          RegisterSearch(
                              label: 'Search requests',
                              controller: search,
                              filtered: status != '' || audit != '',
                              maxLength: 120,
                              onFilter: filters,
                              filterTooltip: 'Filter requests',
                              onSearch: (_) => load(),
                              onChanged: (_) {
                                timer?.cancel();
                                sequence++;
                                timer = Timer(const Duration(milliseconds: 320),
                                    () => load());
                              }),
                          if (status != '' || audit != '')
                            Wrap(spacing: 6, children: [
                              if (status != '')
                                InputChip(
                                    label: Text(_requestFilters[status]!),
                                    onDeleted: () {
                                      status = '';
                                      load();
                                    }),
                              if (audit != '')
                                InputChip(
                                    label: Text(_auditFilters[audit]!),
                                    onDeleted: () {
                                      audit = '';
                                      load();
                                    }),
                            ]),
                          Row(children: [
                            Expanded(
                                child: Text(
                                    data == null
                                        ? ''
                                        : '${data!['total']} ${data!['total'] == 1 ? 'request' : 'requests'}',
                                    style: Theme.of(context)
                                        .textTheme
                                        .labelLarge)),
                            IconButton(
                                tooltip: compact
                                    ? 'Show cards'
                                    : 'Show compact list',
                                onPressed: () =>
                                    setState(() => compact = !compact),
                                icon: Icon(
                                    compact
                                        ? Icons.grid_view_rounded
                                        : Icons.view_list_outlined,
                                    color: AppColors.ustpNavy)),
                          ]),
                          if (loading && data == null)
                            const LinearProgressIndicator(
                                semanticsLabel: 'Loading requests')
                          else if (error)
                            DashboardPanel(
                                child: Column(children: [
                              const Text('Could not load evidence requests.'),
                              TextButton(
                                  onPressed: load, child: const Text('Retry'))
                            ]))
                          else if (data?['total'] == 0)
                            DashboardPanel(
                                child: Column(children: [
                              const Icon(Icons.inbox_outlined,
                                  color: AppColors.ustpMuted),
                              const SizedBox(height: 8),
                              if (search.text.isEmpty &&
                                  status == '' &&
                                  audit == '')
                                const Text(
                                    'No evidence requests assigned to you.')
                              else ...[
                                const Text('No matching requests.'),
                                TextButton(
                                    onPressed: () {
                                      search.clear();
                                      status = '';
                                      audit = '';
                                      load();
                                    },
                                    child: const Text('Clear filters'))
                              ],
                            ]))
                          else ...[
                            for (final record in data!['data']) ...[
                              EvidenceRequestCard(
                                  record: record,
                                  compact: compact,
                                  onTap: () => open(record)),
                              SizedBox(height: compact ? 6 : 12),
                            ],
                            if (page < pages) Builder(builder: _more),
                          ]
                        ]))));
  }
}

class EvidenceRequestCard extends StatelessWidget {
  const EvidenceRequestCard(
      {super.key,
      required this.record,
      required this.compact,
      required this.onTap});
  final EvidenceData record;
  final bool compact;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    return DashboardPanel(
        onTap: onTap,
        child: EvidenceRequestContent(record: record, compact: compact));
  }
}

class EvidenceRequestContent extends StatelessWidget {
  const EvidenceRequestContent(
      {super.key, required this.record, this.compact = false});
  final EvidenceData record;
  final bool compact;
  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 8,
        children: [
          Row(children: [
            Expanded(
                child: Text(record['auditCode'],
                    style: text.labelLarge?.copyWith(
                        color: AppColors.ustpNavy,
                        fontWeight: FontWeight.bold))),
            const Icon(Icons.chevron_right_rounded, color: AppColors.ustpMuted)
          ]),
          Text(record['title'],
              style: text.titleSmall?.copyWith(fontWeight: FontWeight.w600)),
          EvidenceStatus(record),
          if (!compact) ...[
            if (record['referenceStandard']?.isNotEmpty == true)
              Text(record['referenceStandard'], style: text.bodySmall),
            Text(record['description'],
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: text.bodyMedium),
            if ([record['department'], record['auditor']]
                .whereType<String>()
                .any((s) => s.isNotEmpty))
              Text(
                  [record['department'], record['auditor']]
                      .whereType<String>()
                      .where((s) => s.isNotEmpty)
                      .join(' · '),
                  style:
                      text.bodySmall?.copyWith(color: const Color(0xff516480))),
          ],
          if (record['dueDate'] != null)
            Text('Due ${record['dueDate']}', style: text.labelMedium),
          if (record['canRespond'] == true)
            Text(
                record['hasDraft'] == true
                    ? 'Continue draft'
                    : 'Provide evidence',
                style: text.labelLarge?.copyWith(color: AppColors.ustpNavy)),
        ]);
  }
}
