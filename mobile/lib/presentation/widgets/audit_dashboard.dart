import '../../core/services/mobile_telemetry.dart';
import 'package:dio/dio.dart';
import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';

import '../../core/constants/app_colors.dart';
import 'anchored_picker.dart';
import 'ustp_app_bar.dart';

class AuditDashboard<T extends Object> extends StatefulWidget {
  const AuditDashboard(
      {super.key,
      required this.title,
      required this.load,
      required this.cycles,
      required this.selected,
      required this.sections,
      this.appBar = const UstpAppBar()});
  final String title;
  final Future<T> Function(String) load;
  final List<({String value, String label})> Function(T) cycles;
  final String Function(T) selected;
  final List<Widget> Function(BuildContext, T) sections;
  final UstpAppBar appBar;
  @override
  State<AuditDashboard<T>> createState() => _AuditDashboardState<T>();
}

class _AuditDashboardState<T extends Object> extends State<AuditDashboard<T>>
    with LiveScreen<AuditDashboard<T>> {
  @override
  Future<void> refreshVisible() async {
    if (!_loading) await _reload(null, true);
  }

  T? _data;
  String _cycle = 'latest';
  int _request = 0;
  bool _loading = true;
  String? _loadError;

  @override
  void initState() {
    super.initState();
    _reload();
  }

  Future<void> _reload([String? cycle, bool automatic = false]) async {
    final request = ++_request;
    final quiet = automatic && _data != null && _loadError == null;
    if (!quiet)
      setState(() {
        _cycle = cycle ?? _cycle;
        _loading = true;
        _loadError = null;
      });

    try {
      final data = await widget.load(_cycle);
      if (!mounted || request != _request) return;
      if (quiet && identical(data, _data)) return;
      setState(() {
        _data = data;
        _loading = false;
      });
    } catch (error) {
      if (!mounted || request != _request) return;
      final status = error is DioException ? error.response?.statusCode : null;
      setState(() {
        if (status == 401 || status == 403) _data = null;
        _loading = false;
        _loadError = switch (status) {
          401 =>
            'Your session has expired. Sign in again to view the dashboard.',
          403 => 'Your account does not have access to this dashboard.',
          _ => _data == null
              ? 'Could not load dashboard data.'
              : 'Could not update. Showing the last loaded results.',
        };
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final dashboard = _data;
    return Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: widget.appBar,
      body: RefreshIndicator.adaptive(
        onRefresh: _reload,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(
            16,
            16,
            16,
            20 + MediaQuery.paddingOf(context).bottom,
          ),
          children: [
            Semantics(
              header: true,
              child: Text(
                widget.title,
                style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                      color: AppColors.ustpNavy,
                      fontWeight: FontWeight.w700,
                      letterSpacing: -0.6,
                      height: 1.15,
                    ),
              ),
            ),
            const SizedBox(height: 16),
            if (_loadError case final message?) ...[
              _LoadError(message: message, onRetry: _reload),
              const SizedBox(height: 12),
            ],
            if (dashboard == null && _loading)
              const Padding(
                padding: EdgeInsets.all(32),
                child: Center(child: CircularProgressIndicator.adaptive()),
              ),
            if (dashboard != null) ...[
              _CycleSelector(
                  cycles: widget.cycles(dashboard),
                  selectedCycle: widget.selected(dashboard),
                  onSelected: _reload),
              const SizedBox(height: 5),
              SizedBox(
                height: 3,
                child: _loading
                    ? const LinearProgressIndicator(
                        semanticsLabel: 'Updating dashboard')
                    : null,
              ),
              const SizedBox(height: 8),
              ...widget.sections(context, dashboard),
            ],
          ],
        ),
      ),
    );
  }
}

class _LoadError extends StatelessWidget {
  const _LoadError({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return DashboardPanel(
      child: Row(
        children: [
          const Icon(Icons.info_outline, color: AppColors.error),
          const SizedBox(width: 12),
          Expanded(
            child: Semantics(
              liveRegion: true,
              child: Text(message),
            ),
          ),
          TextButton(onPressed: onRetry, child: const Text('Retry')),
        ],
      ),
    );
  }
}

class _CycleSelector extends StatelessWidget {
  const _CycleSelector(
      {required this.cycles,
      required this.selectedCycle,
      required this.onSelected});

  final List<({String value, String label})> cycles;
  final String selectedCycle;
  final ValueChanged<String> onSelected;

  @override
  Widget build(BuildContext context) {
    final label =
        cycles.firstWhere((option) => option.value == selectedCycle).label;
    return DashboardPanel(
      onTap: () => pickOption<String>(
          context,
          {for (final c in cycles) c.value: c.label},
          selectedCycle,
          onSelected),
      child: Row(
        children: [
          const _IconTile(Icons.calendar_month_outlined, color: _blue),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 3,
              children: [
                Text('Internal Quality Audit',
                    style: Theme.of(context).textTheme.labelMedium?.copyWith(
                          color: AppColors.ustpMuted,
                        )),
                Text(label,
                    style: Theme.of(context).textTheme.titleSmall?.copyWith(
                          color: AppColors.ustpNavy,
                          fontWeight: FontWeight.w700,
                        )),
              ],
            ),
          ),
          const SizedBox(width: 8),
          const Icon(Icons.unfold_more_rounded, size: 20, color: _blue),
        ],
      ),
    );
  }
}

const _blue = Color(0xFF254775);
const _tabular = [FontFeature.tabularFigures()];

class DashboardPanel extends StatelessWidget {
  const DashboardPanel(
      {super.key,
      this.title,
      this.subtitle,
      this.action,
      this.onTap,
      required this.child});

  final String? title;
  final String? subtitle;
  final Widget? action;

  final VoidCallback? onTap;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final shape = RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(18),
      side: BorderSide(
          color: MediaQuery.highContrastOf(context)
              ? AppColors.ustpMuted
              : const Color(0xFFE1E7EF)),
    );
    final content = Container(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (title != null) ...[
            Row(children: [
              Expanded(
                  child: Semantics(
                      header: true,
                      child: Text(title!,
                          style: Theme.of(context)
                              .textTheme
                              .titleSmall
                              ?.copyWith(
                                  color: AppColors.ustpNavy,
                                  fontWeight: FontWeight.w700)))),
              if (action != null) action!,
            ]),
            if (subtitle != null)
              Text(subtitle!, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 10),
          ],
          child,
        ],
      ),
    );
    return Material(
      color: AppColors.ustpWhite,
      shape: shape,
      clipBehavior: Clip.antiAlias,
      child: onTap == null
          ? content
          : InkWell(
              onTap: onTap,
              splashFactory: NoSplash.splashFactory,
              highlightColor: AppColors.ustpNavy.withValues(alpha: .07),
              child: content,
            ),
    );
  }
}

class _IconTile extends StatelessWidget {
  const _IconTile(this.icon, {required this.color});

  final IconData icon;
  final Color color;

  @override
  Widget build(BuildContext context) => DecoratedBox(
        decoration: BoxDecoration(
          color: color.withValues(alpha: .09),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Padding(
          padding: const EdgeInsets.all(7),
          child: Icon(icon, color: color, size: 18),
        ),
      );
}

class DashboardBreakdown extends StatelessWidget {
  const DashboardBreakdown(
      {super.key, required this.totalLabel, required this.entries});

  final String totalLabel;
  final List<({String label, int count, Color color})> entries;

  @override
  Widget build(BuildContext context) {
    final total = entries.fold(0, (sum, entry) => sum + entry.count);
    return Row(
      children: [
        SizedBox(
          width: 104,
          height: 96,
          child: Stack(
            alignment: Alignment.center,
            children: [
              ExcludeSemantics(
                child: PieChart(
                    PieChartData(
                      centerSpaceRadius: 33,
                      sectionsSpace: 0,
                      pieTouchData: PieTouchData(enabled: false),
                      sections: total == 0
                          ? [
                              PieChartSectionData(
                                  value: 1,
                                  radius: 8,
                                  color: const Color(0xFFE2E8F0),
                                  showTitle: false)
                            ]
                          : [
                              for (final entry
                                  in entries.where((entry) => entry.count > 0))
                                PieChartSectionData(
                                    value: entry.count.toDouble(),
                                    radius: 8,
                                    color: entry.color,
                                    showTitle: false),
                            ],
                    ),
                    duration: MediaQuery.disableAnimationsOf(context)
                        ? Duration.zero
                        : const Duration(milliseconds: 150)),
              ),
              SizedBox(
                width: 62,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text('$total',
                        style: Theme.of(context).textTheme.titleMedium),
                    Text(totalLabel,
                        textAlign: TextAlign.center,
                        style: const TextStyle(fontSize: 9)),
                  ],
                ),
              ),
            ],
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            spacing: 6,
            children: [
              for (final entry in entries)
                Row(
                  children: [
                    Icon(Icons.square_rounded, size: 10, color: entry.color),
                    const SizedBox(width: 6),
                    Expanded(child: Text(entry.label)),
                    const SizedBox(width: 6),
                    Text('${entry.count}',
                        style: const TextStyle(fontWeight: FontWeight.w700)),
                  ],
                ),
            ],
          ),
        ),
      ],
    );
  }
}

class DashboardAttentionRow extends StatelessWidget {
  const DashboardAttentionRow(
      {super.key,
      required this.count,
      required this.label,
      required this.onTap});

  final int count;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      contentPadding: EdgeInsets.zero,
      minTileHeight: 52,
      leading: Text(
        '$count',
        style: Theme.of(context).textTheme.titleMedium?.copyWith(
              color: _blue,
              fontFeatures: _tabular,
            ),
      ),
      title: Text(label),
      trailing: const Icon(Icons.chevron_right_rounded, color: _blue),
      onTap: onTap,
    );
  }
}
