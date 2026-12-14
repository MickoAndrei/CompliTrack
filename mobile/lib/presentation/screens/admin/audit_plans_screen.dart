import 'dart:convert' show jsonEncode;
import '../../widgets/blurred_dialog.dart';
import '../auditor/audit_file_preview.dart' show previewBytes;
import '../../widgets/car_history.dart';
import 'dart:typed_data';
import '../scanned_document.dart';
import '../../../core/services/mobile_telemetry.dart';
import '../../widgets/register_search.dart';
import '../../widgets/back_to_top.dart';
import '../../widgets/admin_totals.dart';
import '../../widgets/anchored_picker.dart';
import 'package:file_picker/file_picker.dart';
import 'dart:math' as math;

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/models/audit_plan_model.dart';
import '../../../data/repositories/audit_plan_repository.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/ustp_app_bar.dart';
import 'admin_portal_section_screen.dart';

part 'audit_plan_details.dart';
part 'audit_plan_review.dart';
part 'audit_plan_editor.dart';

const _planStatus = {
  '': 'All Plans',
  'draft': 'Draft',
  'submitted': 'Submitted',
  'published': 'Published',
  'returned': 'Returned',
};

class AuditPlansScreen extends StatefulWidget {
  const AuditPlansScreen({super.key, this.repository, this.initialPlanId});

  final String? initialPlanId;

  final AuditPlanRepository? repository;

  @override
  State<AuditPlansScreen> createState() => _AuditPlansScreenState();
}

class _AuditPlansScreenState extends State<AuditPlansScreen>
    with LiveScreen<AuditPlansScreen> {
  @override
  Future<void> refreshVisible() async {
    await refreshFuture(
        () => _plans, _repository.getPlans, (next) => _plans = next);
  }

  final _top = BackToTopController();
  @override
  void dispose() {
    _search.dispose();
    _top.dispose();
    super.dispose();
  }

  late final _repository = widget.repository ?? AuditPlanRepository();
  late Future<AuditPlanRegister> _plans = _repository.getPlans();
  String _status = '';
  String _query = '';
  Map<String, String> _filters = const {};

  void _searchPlans(String value) => setState(() {
        _query = value.trim().toLowerCase();
      });
  Future<void> _refresh() async {
    final next = _repository.getPlans();
    setState(() {
      _plans = next;
    });
    await next.then<void>((_) {}, onError: (Object _) {});
  }

  Future<void> _filter(AuditPlanRegister register) async {
    final value = await _showFilters(context, _filters, [
      (
        key: 'unit',
        label: 'Covered unit',
        choices: {'': 'All units', ...register.units}
      ),
      (
        key: 'sort',
        label: 'Sort by',
        choices: const {
          '': 'Newest first',
          'oldest': 'Oldest first',
          'title': 'Title A–Z',
        }
      ),
    ]);
    if (mounted && value != null)
      setState(() {
        _filters = value;
      });
  }

  Future<void> _prepare(AuditPlanRegister register, [AuditPlan? plan]) async {
    final result = await Navigator.of(context, rootNavigator: true)
        .push<String>(MaterialPageRoute(
            builder: (_) => _PlanEditor(register, _repository, plan)));
    if (!mounted || result == null) return;
    setState(() {
      _status = '';
      _query = '';
      _filters = const {};
      _search.clear();
    });
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(result)));
    await _refresh();
  }

  bool _handledLink = false;

  Future<void> _details(AuditPlanRegister register, AuditPlan plan) async {
    final result = await Navigator.of(context, rootNavigator: true)
        .push<Object>(MaterialPageRoute(
            builder: (_) => _PlanDetails(
                plan: plan, register: register, repository: _repository)));
    if (!mounted) return;
    if (result == true) await _prepare(register, plan);
    if (result is String) {
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(result)));
      await _refresh();
    }
  }

  final _search = TextEditingController();
  void _open(Widget page) {
    Navigator.of(context, rootNavigator: true).push<void>(
      MaterialPageRoute(builder: (context) => page),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: const UstpAppBar(),
      floatingActionButton: Padding(
          padding:
              EdgeInsets.only(bottom: MediaQuery.paddingOf(context).bottom),
          child: _top.button),
      body: FutureBuilder<AuditPlanRegister>(
        future: _plans,
        builder: (context, snapshot) {
          final register = snapshot.data;
          final linked = widget.initialPlanId;
          if (register != null && linked != null && !_handledLink) {
            _handledLink = true;
            WidgetsBinding.instance.addPostFrameCallback((_) {
              if (!mounted ||
                  ModalRoute.of(context)?.isCurrent != true ||
                  !TickerMode.valuesOf(context).enabled) return;
              final match =
                  register.plans.where((p) => p.id == linked).firstOrNull;
              if (match != null) {
                _details(register, match);
              } else {
                ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
                    content: Text(
                        'This plan is no longer available in your register.')));
              }
            });
          }
          final waiting = snapshot.connectionState == ConnectionState.waiting;
          final plans = register == null
              ? <AuditPlan>[]
              : register.plans.where((plan) {
                  final unit = _filters['unit'] ?? '';
                  return (_status.isEmpty || _status == plan.status) &&
                      (unit.isEmpty || plan.unitIds.contains(unit)) &&
                      plan.searchable.contains(_query);
                }).toList();
          plans.sort((a, b) {
            final sort = _filters['sort'];
            if (sort == 'title')
              return a.title.toLowerCase().compareTo(b.title.toLowerCase());
            final newest =
                b.plan.text('updatedAt').compareTo(a.plan.text('updatedAt'));
            return sort == 'oldest' ? -newest : newest;
          });
          return NotificationListener<Notification>(
              onNotification: _top.trackList,
              child: RefreshIndicator.adaptive(
                onRefresh: _refresh,
                child: ListView(
                  controller: _top.scroll,
                  physics: const AlwaysScrollableScrollPhysics(),
                  key: const PageStorageKey('audit-plans-register'),
                  padding: EdgeInsets.fromLTRB(
                      16, 16, 16, 80 + MediaQuery.paddingOf(context).bottom),
                  children: [
                    Row(children: [
                      const Expanded(
                          child: DashboardHeading.workspace('Audit Plans')),
                      if (register?.canPrepare == true) ...[
                        IconButton(
                            tooltip: 'Historical assignments',
                            onPressed: () => _open(_HistoricalAssignments(
                                repository: _repository)),
                            icon: const Icon(Icons.history_rounded,
                                color: AppColors.ustpNavy)),
                        IconButton.filled(
                            tooltip: 'Prepare plan',
                            onPressed: () => _prepare(register!),
                            icon: const Icon(Icons.add_rounded))
                      ]
                    ]),
                    const SizedBox(height: 16),
                    if (waiting)
                      const LinearProgressIndicator(
                          semanticsLabel: 'Loading audit plans'),
                    if (!waiting && snapshot.hasError)
                      _LoadFailure(error: snapshot.error!, retry: _refresh),
                    if (register != null) ...[
                      AdminTotals(children: [
                        AdminTotal('Total Plans', register.plans.length,
                            AppColors.ustpNavy),
                        for (final entry in const {
                          'submitted': Color(0xff205bbc),
                          'published': Color(0xff047456),
                          'returned': Color(0xffac4215)
                        }.entries)
                          AdminTotal(
                              _planStatus[entry.key]!,
                              register.plans
                                  .where((plan) => plan.status == entry.key)
                                  .length,
                              entry.value),
                      ]),
                      const SizedBox(height: 16),
                      SingleChildScrollView(
                        scrollDirection: Axis.horizontal,
                        child: Row(
                          spacing: 8,
                          children: [
                            for (final option in _planStatus.entries)
                              ChoiceChip(
                                label: Text(option.value),
                                selected: _status == option.key,
                                onSelected: (_) => setState(() {
                                  _status = option.key;
                                }),
                              ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 8),
                      RegisterSearch(
                        controller: _search,
                        count: plans.length,
                        item: 'plan',
                        maxLength: null,
                        label: 'Search title, IQA no. or reference',
                        onSearch: _searchPlans,
                        onChanged: _searchPlans,
                        onFilter: () => _filter(register),
                        filtered:
                            _filters.values.any((value) => value.isNotEmpty),
                      ),
                      if (plans.isEmpty)
                        EmptyState(
                          icon: Icons.assignment_outlined,
                          title: register.plans.isEmpty
                              ? 'No audit plans available'
                              : 'No matching audit plans',
                          subtitle: register.plans.isEmpty
                              ? 'Plans in your authorized scope will appear here.'
                              : 'Try another search or filter.',
                        ),
                      for (final plan in plans)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 10),
                          child: _PlanCard(
                            plan: plan,
                            register: register,
                            onEdit: plan.row['canEdit'] == true &&
                                    plan.row['inlinePreparation'] == true
                                ? () => _prepare(register, plan)
                                : null,
                            onTap: () => _details(register, plan),
                          ),
                        ),
                    ],
                  ],
                ),
              ));
        },
      ),
    );
  }
}

class _PlanCard extends StatelessWidget {
  const _PlanCard(
      {required this.plan,
      required this.register,
      required this.onTap,
      this.onEdit});
  final VoidCallback? onEdit;

  final AuditPlan plan;
  final AuditPlanRegister register;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final ids = [plan.iqa, if (plan.reference != plan.iqa) plan.reference]
        .where((value) => value.isNotEmpty)
        .join(' · ');
    return _Surface(
      onTap: onTap,
      children: [
        if (ids.isNotEmpty)
          Text(ids, style: Theme.of(context).textTheme.labelMedium),
        Row(
          children: [
            Expanded(child: _Heading(plan.title)),
            const SizedBox(width: 8),
            const Icon(Icons.chevron_right_rounded, color: AppColors.ustpNavy),
          ],
        ),
        Wrap(
          spacing: 10,
          runSpacing: 6,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            _Status(plan),
            if (onEdit != null)
              TextButton.icon(
                  onPressed: onEdit,
                  icon: const Icon(Icons.edit_outlined, size: 17),
                  label: const Text('Edit draft')),
            Text(_schedule(plan), style: Theme.of(context).textTheme.bodySmall),
          ],
        ),
        _Fact('Covered units', _names(plan.unitIds, register.units)),
      ],
    );
  }
}

class _Heading extends StatelessWidget {
  const _Heading(this.label, {this.large = false});

  final String label;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    return Semantics(
      header: true,
      child: Text(label,
          style: (large ? theme.headlineSmall : theme.titleMedium)?.copyWith(
            color: AppColors.ustpNavy,
            fontWeight: FontWeight.w700,
            letterSpacing: large ? -.6 : null,
          )),
    );
  }
}

class _Surface extends StatelessWidget {
  const _Surface({required this.children, this.onTap});

  final List<Widget> children;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final body = Padding(
      padding: const EdgeInsets.all(14),
      child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 7,
          children: children),
    );
    return Material(
      color: AppColors.ustpWhite,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(18),
        side: BorderSide(
            color: AppColors.ustpMuted.withValues(
          alpha: MediaQuery.highContrastOf(context) ? 1 : .22,
        )),
      ),
      clipBehavior: Clip.antiAlias,
      child: onTap == null ? body : InkWell(onTap: onTap, child: body),
    );
  }
}

class _Status extends StatelessWidget {
  const _Status(this.plan);

  final AuditPlan plan;

  @override
  Widget build(BuildContext context) {
    final color = switch (plan.status) {
      'returned' => AppColors.error,
      'published' => const Color(0xFF166534),
      _ => AppColors.ustpNavy,
    };
    return DecoratedBox(
      decoration: BoxDecoration(
        color: color.withValues(alpha: .09),
        borderRadius: BorderRadius.circular(10),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
        child: Text(
            plan.statusLabel.isEmpty
                ? _humanize(plan.status)
                : plan.statusLabel,
            style: TextStyle(color: color, fontWeight: FontWeight.w600)),
      ),
    );
  }
}

class _Counts extends StatelessWidget {
  const _Counts(this.values);

  final Map<String, int> values;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(builder: (context, constraints) {
      final wide = constraints.maxWidth >= 260 &&
          MediaQuery.textScalerOf(context).scale(1) < 1.6;
      return Wrap(
        spacing: 8,
        runSpacing: 8,
        children: [
          for (final item in values.entries)
            SizedBox(
              width: ((constraints.maxWidth - (wide ? 8 : 0)) / (wide ? 2 : 1))
                  .floorToDouble(),
              child: _Surface(children: [
                Text('${item.value}',
                    style: Theme.of(context).textTheme.titleLarge?.copyWith(
                          color: AppColors.ustpNavy,
                          fontWeight: FontWeight.w700,
                        )),
                Text(item.key),
              ]),
            ),
        ],
      );
    });
  }
}

class _Fact extends StatelessWidget {
  const _Fact(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: 4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 3,
          children: [
            Text(label,
                style: Theme.of(context)
                    .textTheme
                    .labelMedium
                    ?.copyWith(color: AppColors.ustpMuted)),
            Text(value.isEmpty ? 'Not recorded' : value),
          ],
        ),
      );
}

class _LoadFailure extends StatelessWidget {
  const _LoadFailure({required this.error, required this.retry});

  final Object error;
  final VoidCallback retry;

  @override
  Widget build(BuildContext context) {
    final code = error is DioException
        ? (error as DioException).response?.statusCode
        : null;
    final text = switch (code) {
      401 => 'Your session expired. Sign in again to continue.',
      403 => 'This register is outside your authorized scope.',
      404 => 'This audit plan is no longer available.',
      _
          when error is DioException &&
              ((error as DioException).type ==
                      DioExceptionType.connectionTimeout ||
                  (error as DioException).type ==
                      DioExceptionType.receiveTimeout) =>
        'Loading audit plans timed out. Please retry.',
      _ => 'The register could not be loaded.',
    };
    return _Surface(children: [
      Semantics(liveRegion: true, child: Text(text)),
      if (code != 401 && code != 403 && code != 404)
        Align(
            alignment: Alignment.centerLeft,
            child: TextButton(onPressed: retry, child: const Text('Retry'))),
    ]);
  }
}

class _Pagination extends StatelessWidget {
  const _Pagination(
      {required this.page,
      required this.lastPage,
      required this.total,
      required this.onChange});

  final int page;
  final int lastPage;
  final int total;
  final ValueChanged<int> onChange;

  @override
  Widget build(BuildContext context) => Wrap(
        alignment: WrapAlignment.spaceBetween,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          Text(
              '$total ${total == 1 ? 'record' : 'records'} · Page $page of $lastPage'),
          if (lastPage > 1)
            Row(mainAxisSize: MainAxisSize.min, children: [
              IconButton(
                tooltip: 'Previous page',
                onPressed: page > 1 ? () => onChange(page - 1) : null,
                icon: const Icon(Icons.chevron_left),
              ),
              IconButton(
                tooltip: 'Next page',
                onPressed: page < lastPage ? () => onChange(page + 1) : null,
                icon: const Icon(Icons.chevron_right),
              ),
            ]),
        ],
      );
}

typedef _FilterField = ({
  String key,
  String label,
  Map<String, String> choices
});

Future<Map<String, String>?> _showFilters(
  BuildContext context,
  Map<String, String> current,
  List<_FilterField> fields,
) {
  final draft = Map<String, String>.of(current);
  return showModalBottomSheet<Map<String, String>>(
    context: context,
    useRootNavigator: true,
    useSafeArea: true,
    isScrollControlled: true,
    showDragHandle: true,
    constraints: const BoxConstraints(maxWidth: 480),
    sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
        ? AnimationStyle.noAnimation
        : null,
    builder: (context) => SafeArea(
      top: false,
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            const _Heading('Filters and sort'),
            for (final field in fields)
              PickerField<String>(
                value: field.choices.containsKey(draft[field.key])
                    ? draft[field.key]
                    : '',
                decoration: InputDecoration(labelText: field.label),
                options: field.choices,
                onChanged: (value) => draft[field.key] = value,
              ),
            Wrap(
              alignment: WrapAlignment.end,
              spacing: 8,
              children: [
                TextButton(
                    onPressed: () => Navigator.pop(context, <String, String>{}),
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
}

String _names(Iterable<String> ids, Map<String, String> names) =>
    ids.map((id) => names[id]?.isNotEmpty == true ? names[id]! : id).join(', ');

String _humanize(String value) => value.replaceAll('_', ' ');

String _date(String value, [String format = 'MMM d, yyyy']) {
  final date = DateTime.tryParse(value);
  return date == null ? value : DateFormat(format).format(date);
}

String _schedule(AuditPlan plan) => [
      _date(plan.header.text('scheduleStart')),
      if (plan.header.text('scheduleEnd') != plan.header.text('scheduleStart'))
        _date(plan.header.text('scheduleEnd')),
    ].where((value) => value.isNotEmpty).join(' – ');
