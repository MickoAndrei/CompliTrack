import '../../../core/services/mobile_telemetry.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/models/annual_report.dart';
import '../../../data/repositories/report_repository.dart';
import '../../widgets/admin_totals.dart';
import '../../widgets/anchored_picker.dart';
import '../../widgets/back_to_top.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/ustp_app_bar.dart';
import 'annual_report_pdf.dart';

const _navy = AppColors.ustpNavy;
const _green = Color(0xff047456);
const _red = Color(0xffbf3029);
const _blue = Color(0xff205bbc);
const _muted = Color(0xff516480);

class ReportsViewScreen extends StatefulWidget {
  const ReportsViewScreen({super.key, this.repository});
  final ReportRepository? repository;
  @override
  State<ReportsViewScreen> createState() => _ReportsViewScreenState();
}

class _ReportsViewScreenState extends State<ReportsViewScreen>
    with LiveScreen<ReportsViewScreen> {
  @override
  Future<void> refreshVisible() async {
    if (_saving) return;
    await refreshFuture(() => _report, () => _repository.annual(_year, _plan),
        (next) => _report = next);
  }

  late final _repository = widget.repository ?? ReportRepository();
  final _top = BackToTopController();
  int _year = DateTime.now().year;
  String _plan = '';
  String _section = 'Overview';
  bool _saving = false;
  late Future<AnnualReport> _report = _repository.annual(_year, _plan);

  @override
  void dispose() {
    _top.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _report = _repository.annual(_year, _plan);
    });
    await _report.then<void>((_) {}, onError: (Object _) {});
  }

  Future<void> _filters(AnnualReport? report) async {
    var year = _year;
    var plan = _plan;
    final choice = await showModalBottomSheet<(int, String)>(
        context: context,
        useRootNavigator: true,
        useSafeArea: true,
        isScrollControlled: true,
        constraints: const BoxConstraints(maxWidth: 480),
        showDragHandle: true,
        sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
            ? AnimationStyle.noAnimation
            : null,
        builder: (ctx) => SafeArea(
            top: false,
            child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
                child: StatefulBuilder(
                    builder: (ctx, update) => Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            spacing: 16,
                            children: [
                              Text('Filter reports',
                                  style: Theme.of(ctx)
                                      .textTheme
                                      .titleLarge
                                      ?.copyWith(
                                          fontWeight: FontWeight.w700,
                                          color: _navy)),
                              PickerField<int>(
                                  value: year,
                                  decoration: const InputDecoration(
                                      labelText: 'Audit year'),
                                  options: {
                                    for (int i = 2200; i >= 2000; i--) i: '$i'
                                  },
                                  onChanged: (v) => update(() {
                                        year = v;
                                        plan = '';
                                      })),
                              PickerField<String>(
                                  key: ValueKey(year),
                                  value: plan,
                                  decoration: const InputDecoration(
                                      labelText: 'Audit plan'),
                                  options: {
                                    '': 'All authorized plans',
                                    ...?report?.plans
                                  },
                                  onChanged: (v) => plan = v),
                              Wrap(
                                  alignment: WrapAlignment.spaceBetween,
                                  children: [
                                    TextButton(
                                        onPressed: () => Navigator.pop(
                                            ctx, (DateTime.now().year, '')),
                                        child: const Text('Reset')),
                                    FilledButton(
                                        onPressed: () =>
                                            Navigator.pop(ctx, (year, plan)),
                                        child: const Text('Apply filters'))
                                  ])
                            ])))));
    if (!mounted || choice == null) return;
    _year = choice.$1;
    _plan = choice.$2;
    await _load();
  }

  Future<void> _save(AnnualReport report, String format) async {
    setState(() => _saving = true);
    try {
      final bytes = format == 'csv'
          ? await _repository.annualCsv(report.year, report.planId)
          : await annualReportPdf(report);
      if (!mounted) return;
      await FilePicker.saveFile(
          fileName: 'annual-iqa-${report.year}.$format', bytes: bytes);
    } catch (_) {
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('Could not export the report. Try again.')));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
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
          child: RefreshIndicator.adaptive(
              onRefresh: _load,
              child: FutureBuilder<AnnualReport>(
                  future: _report,
                  builder: (context, snapshot) {
                    final report =
                        snapshot.connectionState == ConnectionState.done
                            ? snapshot.data
                            : null;
                    final fields = reportSections[_section];
                    return ListView.builder(
                        controller: _top.scroll,
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: EdgeInsets.fromLTRB(16, 16, 16,
                            80 + MediaQuery.paddingOf(context).bottom),
                        itemCount: 1 +
                            (report == null || fields == null
                                ? 0
                                : report.rows.length),
                        itemBuilder: (ctx, index) {
                          if (index > 0) {
                            final row = report!.rows[index - 1];
                            return Padding(
                                padding: const EdgeInsets.only(top: 12),
                                child: _Panel(row['unit'].toString(), [
                                  for (final entry in fields!.entries)
                                    _Line(entry.value,
                                        reportValue(row, entry.key))
                                ]));
                          }
                          return Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              spacing: 12,
                              children: [
                                Row(children: [
                                  const Expanded(
                                      child: DashboardHeading.workspace(
                                          'Annual IQA Reports')),
                                  if (_saving)
                                    const SizedBox.square(
                                        dimension: 24,
                                        child: CircularProgressIndicator(
                                            strokeWidth: 2))
                                  else
                                    PopupMenuButton<String>(
                                        tooltip: 'Export report',
                                        icon: const Icon(
                                            Icons.file_download_outlined,
                                            color: _navy),
                                        enabled: report != null,
                                        onSelected: (format) =>
                                            _save(report!, format),
                                        itemBuilder: (_) => const [
                                              PopupMenuItem(
                                                  value: 'csv',
                                                  child: Text('Export CSV')),
                                              PopupMenuItem(
                                                  value: 'pdf',
                                                  child: Text('Printable PDF'))
                                            ])
                                ]),
                                if (report != null)
                                  AdminTotals(children: [
                                    AdminTotal('Planned',
                                        report.total('planned'), _navy),
                                    AdminTotal('Accepted',
                                        report.total('accepted'), _blue),
                                    AdminTotal.formatted(
                                        'Compliance', report.rate, _green),
                                    AdminTotal('Open CARs',
                                        report.total('openCars'), _red),
                                  ]),
                                Row(children: [
                                  Expanded(
                                      child: Text(
                                          '$_year · ${report?.plan ?? (_plan.isEmpty ? "All authorized plans" : "Selected plan")}',
                                          maxLines: 2,
                                          overflow: TextOverflow.ellipsis,
                                          style: Theme.of(ctx)
                                              .textTheme
                                              .titleSmall
                                              ?.copyWith(color: _navy))),
                                  IconButton.outlined(
                                      tooltip: 'Filter reports',
                                      onPressed: () => _filters(report),
                                      icon: Icon(_plan.isNotEmpty ||
                                              _year != DateTime.now().year
                                          ? Icons.filter_alt
                                          : Icons.tune_rounded))
                                ]),
                                if (snapshot.hasError) ...[
                                  const Text(
                                      'Could not load this report. Retry or reset the filters.'),
                                  OutlinedButton(
                                      onPressed: _load,
                                      child: const Text('Retry'))
                                ] else if (report == null)
                                  const LinearProgressIndicator(
                                      semanticsLabel: 'Loading report')
                                else ...[
                                  SingleChildScrollView(
                                      scrollDirection: Axis.horizontal,
                                      child: Row(spacing: 8, children: [
                                        for (final section in [
                                          'Overview',
                                          ...reportSections.keys
                                        ])
                                          ChoiceChip(
                                              label: Text(section),
                                              selected: _section == section,
                                              onSelected: (_) => setState(
                                                  () => _section = section))
                                      ])),
                                  Text(
                                      'Unofficial working analytics · ${DateFormat("MMM d, y · h:mm a").format(report.generatedAt.toLocal())}',
                                      style: Theme.of(ctx)
                                          .textTheme
                                          .bodySmall
                                          ?.copyWith(color: _muted)),
                                  if (report.rows.isEmpty)
                                    const Text(
                                        'No authorized units match this plan and year.')
                                  else if (fields == null)
                                    _Overview(report),
                                  if (fields == null || report.rows.isEmpty)
                                    ExpansionTile(
                                        tilePadding: EdgeInsets.zero,
                                        title: const Text('Report methodology'),
                                        children: [Text(report.scope)])
                                ]
                              ]);
                        });
                  }))));
}

class _Overview extends StatelessWidget {
  const _Overview(this.report);
  final AnnualReport report;
  @override
  Widget build(BuildContext context) {
    final total = report.total;
    final results = total('N') + total('C') + total('O');
    return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          _Panel('Audit Completion', [
            Row(children: [
              SizedBox.square(
                  dimension: 88,
                  child: Stack(alignment: Alignment.center, children: [
                    Positioned.fill(
                        child: CircularProgressIndicator(
                            value: report.completion,
                            strokeWidth: 8,
                            color: _green,
                            backgroundColor: const Color(0xffe2e8f0))),
                    FittedBox(
                        child: Text(
                            '${(100 * report.completion).toStringAsFixed(1)}%',
                            style: const TextStyle(
                                fontWeight: FontWeight.w700, color: _navy)))
                  ])),
              const SizedBox(width: 20),
              Expanded(
                  child: Column(spacing: 8, children: [
                _Line('Accepted', '${total("accepted")}'),
                _Line('Remaining', '${total("assigned") - total("accepted")}'),
                _Line('Assigned', '${total("assigned")}')
              ]))
            ])
          ]),
          _Panel('N/C/O Overview', [
            ClipRRect(
                borderRadius: BorderRadius.circular(6),
                child: SizedBox(
                    height: 10,
                    child: Row(children: [
                      if (results == 0)
                        const Expanded(
                            child: ColoredBox(
                                color: Color(0xffe2e8f0),
                                child: SizedBox.expand())),
                      for (final e in const {
                        'N': _red,
                        'C': _green,
                        'O': Color(0xffd97706)
                      }.entries)
                        if (total(e.key) > 0)
                          Expanded(
                              flex: total(e.key),
                              child: ColoredBox(
                                  color: e.value,
                                  child: const SizedBox.expand()))
                    ]))),
            _Line('Non-conformance', '${total("N")}', color: _red),
            _Line('Compliant', '${total("C")}', color: _green),
            _Line('Observation', '${total("O")}',
                color: const Color(0xffac4215)),
            Text('$results accepted checklist results',
                style: Theme.of(context).textTheme.bodySmall)
          ]),
          _Panel('Compliance Overview', [
            ConstrainedBox(
                constraints: const BoxConstraints(maxHeight: 260),
                child: ListView.separated(
                    shrinkWrap: true,
                    primary: false,
                    padding: EdgeInsets.zero,
                    itemCount: report.rows.length,
                    separatorBuilder: (_, __) => const SizedBox(height: 14),
                    itemBuilder: (ctx, i) {
                      final row = report.rows[i];
                      return Column(spacing: 6, children: [
                        _Line(row['unit'].toString(),
                            reportValue(row, 'compliance'),
                            truncate: true),
                        LinearProgressIndicator(
                            value: ((row['compliance'] as num?) ?? 0) / 100,
                            color: _navy,
                            backgroundColor: const Color(0xffe2e8f0),
                            borderRadius: BorderRadius.circular(6),
                            minHeight: 6)
                      ]);
                    }))
          ]),
          _Panel('Corrective Action Summary', [
            for (final field in reportSections['Corrective Actions']!.entries)
              if (field.key != 'linkedCars')
                _Line(field.value, '${total(field.key)}',
                    color: field.key == 'overdueCars' ? _red : _navy)
          ])
        ]);
  }
}

class _Panel extends StatelessWidget {
  const _Panel(this.title, this.children);
  final String title;
  final List<Widget> children;
  @override
  Widget build(BuildContext context) => Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: const Color(0xffdee5ee))),
      child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 10,
          children: [
            Text(title,
                style: Theme.of(context)
                    .textTheme
                    .titleMedium
                    ?.copyWith(color: _navy, fontWeight: FontWeight.w700)),
            ...children
          ]));
}

class _Line extends StatelessWidget {
  const _Line(this.label, this.value,
      {this.color = _navy, this.truncate = false});
  final String label, value;
  final Color color;
  final bool truncate;
  @override
  Widget build(BuildContext context) => Row(children: [
        Expanded(
            child: Text(label,
                maxLines: truncate ? 1 : null,
                overflow: truncate ? TextOverflow.ellipsis : null)),
        const SizedBox(width: 8),
        if (value.length < 9)
          Text(value,
              style: TextStyle(color: color, fontWeight: FontWeight.w600))
        else
          Flexible(
              child: Text(value,
                  textAlign: TextAlign.end,
                  style: TextStyle(color: color, fontWeight: FontWeight.w600)))
      ]);
}
