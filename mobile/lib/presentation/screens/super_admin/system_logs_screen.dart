import '../../widgets/blurred_dialog.dart';
import '../../../core/services/mobile_telemetry.dart';
import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_icons.dart';
import '../../../data/models/audit_log_model.dart';
import '../../../data/repositories/audit_log_repository.dart';
import '../../widgets/directory_filter_select.dart';
import '../../widgets/directory_pagination.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/ustp_app_bar.dart';
import '../admin/admin_notifications_screen.dart';

enum _LogSort {
  newest('Newest first', 'createdAt', 'desc'),
  oldest('Oldest first', 'createdAt', 'asc'),
  user('User name (A–Z)', 'userName', 'asc'),
  action('Action (A–Z)', 'action', 'asc');

  const _LogSort(this.label, this.field, this.direction);
  final String label, field, direction;
}

const _activityCategories = {
  '': 'All Activity',
  'authentication': 'Authentication',
  'security': 'Security',
  'accounts': 'Accounts',
  'organization': 'Organization',
  'permissions': 'Permissions',
  'system': 'System',
};

typedef _LogFilters = ({
  String category,
  String user,
  String action,
  DateTimeRange? dates,
  _LogSort sort,
});

const _LogFilters _defaultFilters = (
  category: '',
  user: '',
  action: '',
  dates: null,
  sort: _LogSort.newest,
);

const _tableBorder = Color(0xFFE2E8F0);
final _logDate = DateFormat('yyyy-MM-dd');
final _logTime = DateFormat('HH:mm');

String _actionLabel(String action) => switch (action) {
      'Reset password' => 'Password Reset',
      'Created department' => 'Department Created',
      'Uploaded evidence' => 'Evidence Uploaded',
      _ => action,
    };

class SystemLogsScreen extends StatefulWidget {
  const SystemLogsScreen({super.key});

  @override
  State<SystemLogsScreen> createState() => _SystemLogsScreenState();
}

class _SystemLogsScreenState extends State<SystemLogsScreen>
    with LiveScreen<SystemLogsScreen> {
  @override
  Future<void> refreshVisible() async {
    if (!_isLoading && _searchDebounce?.isActive != true)
      await _loadLogs(quiet: true);
  }

  final _repository = AuditLogRepository();
  final _searchController = TextEditingController();
  final _actions = <String>{
    'Reset password',
    'Closed CAR',
    'Created department',
    'Uploaded evidence',
  };

  _LogFilters _filters = _defaultFilters;
  List<AuditLogModel> _logs = [];
  Timer? _searchDebounce;
  int _request = 0;
  int _page = 1;
  int _pageSize = 20;
  int _total = 0;
  int _lastPage = 1;
  bool _isLoading = true;
  bool _hasError = false;

  @override
  void initState() {
    super.initState();
    _loadLogs();
  }

  @override
  void dispose() {
    _searchDebounce?.cancel();
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _loadLogs({int? page, bool quiet = false}) async {
    _searchDebounce?.cancel();
    final request = ++_request;
    setState(() {
      _page = page ?? _page;
      _isLoading = !quiet;
      _hasError = false;
    });

    try {
      final result = await _repository.getAuditLogs(
        category: _filters.category,
        userId: _filters.user,
        action: _filters.action,
        dateRange: _filters.dates,
        search: _searchController.text.trim(),
        sortBy: _filters.sort.field,
        sortDirection: _filters.sort.direction,
        page: _page,
        perPage: _pageSize,
      );
      if (!mounted || request != _request) return;
      setState(() {
        _logs = result.logs;
        _actions.addAll(result.logs.map((log) => log.action));
        _page = result.page;
        _total = result.total;
        _lastPage = result.lastPage;
        _isLoading = false;
      });
    } catch (_) {
      if (!mounted || request != _request) return;
      setState(() {
        if (quiet && _logs.isNotEmpty) return;
        _hasError = true;
        _isLoading = false;
      });
    }
  }

  void _searchChanged(String _) {
    _searchDebounce?.cancel();
    _request++;
    _searchDebounce =
        Timer(const Duration(milliseconds: 300), () => _loadLogs(page: 1));
  }

  Future<void> _showFilters() async {
    final options = _actions.toList()
      ..sort((a, b) => _actionLabel(a).compareTo(_actionLabel(b)));
    final filters = await showModalBottomSheet<_LogFilters>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      constraints: const BoxConstraints(maxWidth: 440),
      builder: (context) =>
          _LogFilterSheet(initial: _filters, actions: options),
    );
    if (!mounted || filters == null || filters == _filters) return;
    setState(() => _filters = filters);
    await _loadLogs(page: 1);
  }

  void _showExportDisabledNotice() {
    showBlurredDialog<void>(
      context,
      (context) => AlertDialog(
        title: const Text('Export CSV'),
        content: const Text(
          'Exporting system logs to CSV is restricted on mobile devices. Please use the Web Application to export full audit logs.',
        ),
        actions: [
          FilledButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Got it'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF8F9FA),
      appBar: UstpAppBar(
        onNotificationTap: () => AdminNotificationsScreen.showOverlay(context),
      ),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
            child: Semantics(
              header: true,
              child: const Text(
                'System Activity Logs',
                style: TextStyle(
                  fontFamily: 'Poppins',
                  fontSize: 20,
                  fontWeight: FontWeight.w700,
                  color: AppColors.ustpNavy,
                ),
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: [
                TextField(
                  controller: _searchController,
                  onChanged: _searchChanged,
                  decoration: InputDecoration(
                    hintText: 'Search logs...',
                    prefixIcon: const Icon(Icons.search_rounded, size: 20),
                    filled: true,
                    fillColor: Colors.white,
                    isDense: true,
                    enabledBorder: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(10),
                      borderSide: const BorderSide(color: _tableBorder),
                    ),
                  ),
                ),
                Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    OutlinedButton.icon(
                      onPressed: _showFilters,
                      icon: const Icon(Icons.filter_list_rounded, size: 18),
                      label: const Text('Filters & Sort'),
                      style: OutlinedButton.styleFrom(
                        backgroundColor: _filters == _defaultFilters
                            ? Colors.white
                            : const Color(0xFFE8EFFA),
                        foregroundColor: AppColors.ustpNavy,
                        minimumSize: const Size(0, 42),
                        padding: const EdgeInsets.symmetric(horizontal: 12),
                        side: const BorderSide(color: _tableBorder),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(10),
                        ),
                      ),
                    ),
                    FilledButton.icon(
                      onPressed: _showExportDisabledNotice,
                      icon: const Icon(Icons.file_download_outlined, size: 18),
                      label: const Text('Export CSV'),
                      style: FilledButton.styleFrom(
                        backgroundColor: const Color(0xFFFBBF24),
                        foregroundColor: AppColors.ustpDark,
                        minimumSize: const Size(0, 42),
                        padding: const EdgeInsets.symmetric(horizontal: 14),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(10),
                        ),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
          Expanded(child: _buildResults()),
        ],
      ),
    );
  }

  Widget _buildResults() {
    if (_isLoading) {
      return const Center(
        child: CircularProgressIndicator(color: AppColors.ustpNavy),
      );
    }
    if (_hasError) {
      return Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: 12,
          children: [
            const Text('Could not load system logs.'),
            OutlinedButton.icon(
              onPressed: _loadLogs,
              icon: const Icon(Icons.refresh_rounded, size: 16),
              label: const Text('Retry'),
            ),
          ],
        ),
      );
    }
    if (_logs.isEmpty && _page == 1) {
      return const EmptyState(
        title: 'No audit logs found',
        subtitle: 'No system logs match your filter criteria.',
        icon: AppIcons.settings,
      );
    }
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
      child: Material(
        color: Colors.white,
        clipBehavior: Clip.antiAlias,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(10),
          side: const BorderSide(color: _tableBorder),
        ),
        child: Column(
          children: [
            const ColoredBox(
              color: Color(0xFFEEF2F7),
              child: DefaultTextStyle(
                style: TextStyle(
                  color: AppColors.ustpNavy,
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                ),
                child: _LogColumns(
                  user: Text('User'),
                  action: Text('Action'),
                  date: Text('Date & time'),
                ),
              ),
            ),
            Expanded(
              child: RefreshIndicator(
                color: AppColors.ustpNavy,
                onRefresh: _loadLogs,
                child: ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: EdgeInsets.zero,
                  itemCount: _logs.length,
                  separatorBuilder: (context, index) =>
                      const Divider(height: 1, color: _tableBorder),
                  itemBuilder: (context, index) {
                    final log = _logs[index];
                    return DefaultTextStyle(
                      style: const TextStyle(
                          color: AppColors.ustpDark, fontSize: 12),
                      child: _LogColumns(
                        user: Text(
                          log.userName,
                          style: const TextStyle(fontWeight: FontWeight.w700),
                        ),
                        action: Text(_actionLabel(log.action)),
                        date: Text(
                          '${_logDate.format(log.createdAt)}\n${_logTime.format(log.createdAt)}',
                          style: const TextStyle(
                              color: AppColors.ustpMuted, fontSize: 11),
                        ),
                      ),
                    );
                  },
                ),
              ),
            ),
            const Divider(height: 1, color: _tableBorder),
            DirectoryPagination(
              total: _total,
              page: _page,
              lastPage: _lastPage,
              pageSize: _pageSize,
              onPageChanged: (page) => _loadLogs(page: page),
              onPageSizeChanged: (size) {
                _pageSize = size;
                _loadLogs(page: 1);
              },
            ),
          ],
        ),
      ),
    );
  }
}

class _LogColumns extends StatelessWidget {
  const _LogColumns({
    required this.user,
    required this.action,
    required this.date,
  });

  final Widget user, action, date;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 9),
        child: Row(
          spacing: 8,
          children: [
            Expanded(flex: 4, child: user),
            Expanded(flex: 4, child: action),
            Expanded(flex: 3, child: date),
          ],
        ),
      );
}

class _LogFilterSheet extends StatefulWidget {
  const _LogFilterSheet({required this.initial, required this.actions});

  final _LogFilters initial;
  final List<String> actions;

  @override
  State<_LogFilterSheet> createState() => _LogFilterSheetState();
}

class _LogFilterSheetState extends State<_LogFilterSheet> {
  late final _user = TextEditingController(text: widget.initial.user);
  late var _category = widget.initial.category;
  late var _action = widget.initial.action;
  late var _dates = widget.initial.dates;
  late var _sort = widget.initial.sort;

  @override
  void dispose() {
    _user.dispose();
    super.dispose();
  }

  Future<void> _pickDateRange() async {
    final dates = await showDateRangePicker(
      context: context,
      firstDate: DateTime(2025),
      lastDate: DateTime.now(),
      initialDateRange: _dates,
    );
    if (mounted && dates != null) setState(() => _dates = dates);
  }

  @override
  Widget build(BuildContext context) {
    final dates = _dates;
    final dateFormat = DateFormat.yMMMd();
    return SafeArea(
      top: false,
      child: SingleChildScrollView(
        padding: EdgeInsets.fromLTRB(
          16,
          0,
          16,
          16 + MediaQuery.viewInsetsOf(context).bottom,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            Text('Filters & Sort',
                style: Theme.of(context).textTheme.titleLarge),
            Semantics(
              label: 'Activity category',
              child: Wrap(
                spacing: 6,
                runSpacing: 4,
                children: [
                  for (final entry in _activityCategories.entries)
                    ChoiceChip(
                      label: Text(entry.value),
                      selected: _category == entry.key,
                      onSelected: (_) => setState(() => _category = entry.key),
                      showCheckmark: false,
                      selectedColor: const Color(0xFFEAF0F7),
                      backgroundColor: Colors.transparent,
                      side: BorderSide.none,
                      shape: const StadiumBorder(),
                      labelStyle: TextStyle(
                        color: _category == entry.key
                            ? AppColors.ustpNavy
                            : const Color(0xFF526580),
                        fontWeight: _category == entry.key
                            ? FontWeight.w700
                            : FontWeight.w500,
                      ),
                    ),
                ],
              ),
            ),
            TextField(
              controller: _user,
              decoration: const InputDecoration(
                labelText: 'User',
                hintText: 'All users',
              ),
            ),
            DirectoryFilterSelect<String>(
              label: 'Action',
              value: _action,
              options: {
                '': 'All actions',
                for (final action in widget.actions)
                  action: _actionLabel(action),
              },
              onChanged: (action) => setState(() => _action = action),
            ),
            OutlinedButton.icon(
              onPressed: _pickDateRange,
              icon: const Icon(Icons.calendar_today_outlined, size: 16),
              label: Text(dates == null
                  ? 'Date range'
                  : '${dateFormat.format(dates.start)} – ${dateFormat.format(dates.end)}'),
            ),
            if (dates != null)
              Align(
                alignment: Alignment.centerLeft,
                child: TextButton(
                  onPressed: () => setState(() => _dates = null),
                  child: const Text('Clear date range'),
                ),
              ),
            DirectoryFilterSelect<_LogSort>(
              label: 'Sort by',
              value: _sort,
              options: {for (final sort in _LogSort.values) sort: sort.label},
              onChanged: (sort) => setState(() => _sort = sort),
            ),
            Wrap(
              alignment: WrapAlignment.end,
              spacing: 8,
              children: [
                TextButton(
                  onPressed: () => Navigator.pop(context, _defaultFilters),
                  child: const Text('Clear filters'),
                ),
                FilledButton(
                  onPressed: () => Navigator.pop(context, (
                    category: _category,
                    user: _user.text.trim(),
                    action: _action,
                    dates: _dates,
                    sort: _sort,
                  )),
                  child: const Text('Apply'),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
