import '../../../core/services/mobile_telemetry.dart';
import '../../widgets/audit_badge.dart';
import '../../widgets/admin_totals.dart';
import '../../widgets/register_search.dart';
import '../../widgets/back_to_top.dart';
import '../../widgets/anchored_picker.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/repositories/audit_review_repository.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/ustp_app_bar.dart';
import 'admin_portal_section_screen.dart';

part 'audit_review_detail.dart';

typedef _ReviewData = Map<String, dynamic>;

extension on _ReviewData {
  String text(String key, [String fallback = '']) {
    final value = this[key];
    if (value is String && value.trim().isNotEmpty) return value;
    return value is num ? value.toString() : fallback;
  }

  int number(String key, [int fallback = 0]) =>
      this[key] is num ? (this[key] as num).toInt() : fallback;
  _ReviewData object(String key) =>
      this[key] is _ReviewData ? this[key] as _ReviewData : const {};
  List<_ReviewData> records(String key) => this[key] is List
      ? (this[key] as List).whereType<_ReviewData>().toList()
      : const [];
}

const _states = {
  'submitted': 'Submitted',
  'returned': 'Returned',
  'accepted': 'Accepted',
};

class AuditReviewsScreen extends StatefulWidget {
  const AuditReviewsScreen({super.key, this.repository});
  final AuditReviewRepository? repository;

  @override
  State<AuditReviewsScreen> createState() => _AuditReviewsScreenState();
}

class _AuditReviewsScreenState extends State<AuditReviewsScreen>
    with LiveScreen<AuditReviewsScreen> {
  @override
  Future<void> refreshVisible() async {
    await refreshFuture(() => _queue, _getQueue, (next) => _queue = next);
  }

  late final _repository = widget.repository ?? AuditReviewRepository();
  late Future<_ReviewData> _queue = _getQueue();
  CancelToken? _cancel;
  final _top = BackToTopController();
  final _search = TextEditingController();
  String _query = '';
  String _status = 'submitted';
  int _page = 1;
  Map<String, String> _filters = const {};

  Future<_ReviewData> _getQueue() {
    _cancel?.cancel();
    final token = CancelToken();
    _cancel = token;
    return _repository.queue(
      status: _status,
      page: _page,
      cancelToken: token,
      filters: {..._filters, if (_query.isNotEmpty) 'search': _query},
    );
  }

  Future<void> _reload([int? page]) async {
    _page = page ?? _page;
    final next = _getQueue();
    setState(() {
      _queue = next;
    });
    await next.then<void>((_) {}, onError: (Object _) {});
  }

  @override
  void dispose() {
    _cancel?.cancel();
    _top.dispose();
    _search.dispose();
    super.dispose();
  }

  Future<void> _showFilters(_ReviewData data) async {
    const fields = {
      'planId': 'Audit plan',
      'auditorId': 'Auditor',
      'departmentId': 'Department / office'
    };
    final options = data.object('filters');
    final draft = {..._filters};
    final selected = await showModalBottomSheet<Map<String, String>>(
      context: context,
      useRootNavigator: true,
      useSafeArea: true,
      showDragHandle: true,
      isScrollControlled: true,
      sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
          ? AnimationStyle.noAnimation
          : null,
      constraints: const BoxConstraints(maxWidth: 480),
      builder: (context) => SafeArea(
        top: false,
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              _title(context, 'Filter audit reviews'),
              for (final field in fields.entries)
                PickerField<String>(
                  value: options.object(field.key).containsKey(draft[field.key])
                      ? draft[field.key]
                      : '',
                  decoration: InputDecoration(labelText: field.value),
                  options: {
                    '': 'All',
                    for (final o in options.object(field.key).entries)
                      o.key: o.value?.toString() ?? 'Name unavailable'
                  },
                  onChanged: (value) {
                    if (value.isEmpty) {
                      draft.remove(field.key);
                    } else {
                      draft[field.key] = value;
                    }
                  },
                ),
              Wrap(
                alignment: WrapAlignment.end,
                spacing: 8,
                children: [
                  TextButton(
                      onPressed: () =>
                          Navigator.pop(context, <String, String>{}),
                      child: const Text('Reset')),
                  FilledButton(
                      onPressed: () => Navigator.pop(context, draft),
                      child: const Text('Apply filters')),
                ],
              ),
            ],
          ),
        ),
      ),
    );
    if (!mounted || selected == null) return;
    _filters = selected;
    _reload(1);
  }

  Future<void> _open(_ReviewData row) async {
    await Navigator.of(context, rootNavigator: true).push<void>(
      MaterialPageRoute(
          builder: (context) => _ReviewDetail(
                id: row.text('id'),
                repository: _repository,
              )),
    );
    if (mounted) _reload();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: AppColors.ustpLight,
        appBar: const UstpAppBar(),
        floatingActionButton: Padding(
            padding:
                EdgeInsets.only(bottom: MediaQuery.paddingOf(context).bottom),
            child: _top.button),
        body: NotificationListener<Notification>(
            onNotification: _top.trackList,
            child: FutureBuilder<_ReviewData>(
              future: _queue,
              builder: (context, snapshot) {
                final queue = snapshot.data;
                return RefreshIndicator.adaptive(
                  onRefresh: _reload,
                  child: _ReviewList(controller: _top.scroll, topPadding: 16, [
                    const DashboardHeading.workspace('Audit Reviews'),
                    if (snapshot.connectionState == ConnectionState.waiting)
                      const LinearProgressIndicator(
                          semanticsLabel: 'Loading audit reviews'),
                    if (snapshot.hasError)
                      _ReviewError(snapshot.error!, onRetry: _reload),
                    if (queue != null) ...[
                      _ReviewCounts(
                        queue.object('counts'),
                        selection: _status,
                        onSelected: (status) {
                          if (_status == status) return;
                          _status = status;
                          _reload(1);
                        },
                      ),
                      RegisterSearch(
                          controller: _search,
                          label: 'Search reference, title or department',
                          filterTooltip: 'Filter audit reviews',
                          filtered: _filters.isNotEmpty,
                          onFilter: () => _showFilters(queue),
                          onSearch: (value) {
                            _query = value.trim();
                            _reload(1);
                          },
                          count: queue.number('total'),
                          item: 'review'),
                      if (queue.records('records').isEmpty)
                        const _ReviewCard([
                          Text(
                              'No audits match this queue. Adjust the filters or choose another category.'),
                        ]),
                      for (final row in queue.records('records'))
                        _ReviewCard(onTap: () => _open(row), [
                          Text(row.text('code'),
                              style: Theme.of(context).textTheme.labelMedium),
                          Row(children: [
                            Expanded(
                                child: _title(
                                    context,
                                    row.text(
                                        'department', 'Unit not recorded'))),
                            const Icon(Icons.chevron_right_rounded,
                                color: AppColors.ustpNavy),
                          ]),
                          Text(row.text('title')),
                          _ReviewFact('Assigned auditor', row.text('auditor')),
                          _ReviewFact('Submitted', row.text('submitted')),
                          if (row['resubmitted'] == true)
                            const Text('Resubmission'),
                          _ReviewFact(
                              'DPM',
                              row.records('dpms').isEmpty
                                  ? 'No DPM assigned'
                                  : row
                                      .records('dpms')
                                      .map((dpm) => _line(
                                          dpm, ['code', 'title', 'revision']))
                                      .join('\n')),
                          Text(
                              '${row.text('statusLabel')} · ${_evaluated(row.object('progress'))}'),
                        ]),
                      if (queue.number('lastPage') > 1)
                        Row(children: [
                          Expanded(
                              child: Text(
                                  "Page ${queue.number('page', 1)} of ${queue.number('lastPage')}")),
                          IconButton(
                              tooltip: 'Previous page',
                              icon: const Icon(Icons.chevron_left),
                              onPressed:
                                  _page <= 1 ? null : () => _reload(_page - 1)),
                          IconButton(
                              tooltip: 'Next page',
                              icon: const Icon(Icons.chevron_right),
                              onPressed: _page >= queue.number('lastPage')
                                  ? null
                                  : () => _reload(_page + 1)),
                        ]),
                      if (queue.records('carReviews').isNotEmpty)
                        _ReviewCard([
                          _title(context,
                              'Recently submitted corrective action plans'),
                          for (final car in queue.records('carReviews'))
                            ListTile(
                              contentPadding: EdgeInsets.zero,
                              title: Text(car.text('code')),
                              subtitle:
                                  Text(_line(car, ['department', 'status'])),
                              trailing: const Icon(Icons.open_in_new_rounded),
                              onTap: () => openAdminPortal(context,
                                  '/admin/compliance-records?monitor=1&car=${Uri.encodeComponent(car.text('id'))}#car-history'),
                            ),
                        ]),
                      _ReviewCard([
                        ExpansionTile(
                          tilePadding: EdgeInsets.zero,
                          expandedCrossAxisAlignment: CrossAxisAlignment.start,
                          title: const Text(
                              'Scoped accepted-result consolidation'),
                          children: [
                            if (queue.records('consolidation').isEmpty)
                              const Text(
                                  'No accepted audits are available in your authorized scope.'),
                            for (final row
                                in queue.records('consolidation')) ...[
                              const Divider(),
                              _ReviewFact(row.text('unit'),
                                  _line(row, ['cycle', 'campus', 'process'])),
                              Text(
                                  "${row.number('audits')} audits · N ${row.number('N')} · C ${row.number('C')} · O ${row.number('O')}"),
                            ],
                          ],
                        ),
                      ]),
                    ],
                  ]),
                );
              },
            )),
      );
}

class _ReviewCounts extends StatelessWidget {
  const _ReviewCounts(this.counts,
      {required this.selection, required this.onSelected});
  final _ReviewData counts;
  final String selection;
  final ValueChanged<String> onSelected;

  @override
  Widget build(BuildContext context) => AdminTotals(children: [
        for (final state in _states.entries)
          AdminTotal(
            state.value,
            counts.number(state.key),
            switch (state.key) {
              'returned' => const Color(0xffac4215),
              'accepted' => const Color(0xff047456),
              _ => const Color(0xff205bbc),
            },
            selected: selection == state.key,
            onTap: () => onSelected(state.key),
          ),
      ]);
}

class _ReviewList extends StatelessWidget {
  const _ReviewList(this.children, {this.topPadding = 8, this.controller});
  final ScrollController? controller;
  final List<Widget> children;
  final double topPadding;

  @override
  Widget build(BuildContext context) => ListView.separated(
        controller: controller,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: EdgeInsets.fromLTRB(
            16,
            topPadding,
            16,
            (controller == null ? 20 : 80) +
                MediaQuery.paddingOf(context).bottom),
        itemCount: children.length,
        itemBuilder: (_, index) => children[index],
        separatorBuilder: (_, __) => const SizedBox(height: 12),
      );
}

class _ReviewCard extends StatelessWidget {
  const _ReviewCard(this.children, {this.onTap});
  final List<Widget> children;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Material(
        color: AppColors.ustpWhite,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(18),
          side: BorderSide(
              color: AppColors.ustpMuted.withValues(
                  alpha: MediaQuery.highContrastOf(context) ? 1 : .24)),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 8,
                children: children),
          ),
        ),
      );
}

class _ReviewFact extends StatelessWidget {
  const _ReviewFact(this.label, this.value);
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 2,
        children: [
          Text(label,
              style: Theme.of(context)
                  .textTheme
                  .labelMedium
                  ?.copyWith(color: AppColors.ustpMuted)),
          Text(value.isEmpty ? 'Not recorded' : value),
        ],
      );
}

class _ReviewError extends StatelessWidget {
  const _ReviewError(this.error, {required this.onRetry});
  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final status = error is DioException
        ? (error as DioException).response?.statusCode
        : null;
    return _ReviewCard([
      Semantics(
          liveRegion: true,
          child: Text(switch (status) {
            401 => 'Your session has expired. Sign in again to continue.',
            403 || 404 => 'This review is unavailable in your current scope.',
            _ => 'Could not load audit reviews.',
          })),
      if (status != 401 && status != 403 && status != 404)
        OutlinedButton(onPressed: onRetry, child: const Text('Retry')),
    ]);
  }
}

Widget _title(BuildContext context, String text) => Semantics(
      header: true,
      child: Text(text,
          style: Theme.of(context).textTheme.titleMedium?.copyWith(
                color: AppColors.ustpNavy,
                fontWeight: FontWeight.w700,
              )),
    );

String _line(_ReviewData value, List<String> keys) => keys
    .map((key) => value.text(key))
    .where((text) => text.isNotEmpty)
    .join(' · ');

String _evaluated(_ReviewData progress) =>
    "${progress.number('evaluated')} of ${progress.number('total')} checklist items evaluated";
