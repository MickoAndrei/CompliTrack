import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../providers/auth_provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_icons.dart';
import '../../../data/models/department_model.dart';
import '../../../data/repositories/department_repository.dart';
import '../../widgets/directory_filter_select.dart';
import '../../widgets/directory_pagination.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/ustp_app_bar.dart';
import '../admin/admin_notifications_screen.dart';
import 'department_edit_form.dart';
import 'organization_registration_form.dart';

class DepartmentManagementScreen extends StatefulWidget {
  const DepartmentManagementScreen({super.key, this.repository});

  final DepartmentRepository? repository;

  @override
  State<DepartmentManagementScreen> createState() =>
      _DepartmentManagementScreenState();
}

class _DepartmentManagementScreenState
    extends State<DepartmentManagementScreen> {
  late final _departmentsRepository =
      widget.repository ?? DepartmentRepository();
  final _searchController = TextEditingController();
  var _filters = _defaultRegistryFilters;
  int _page = 1;
  int _lastPage = 1;
  int _pageSize = 20;
  int _total = 0;
  int _requestVersion = 0;
  bool _isLoading = true;
  Object? _error;
  List<DepartmentModel> _departments = [];

  DepartmentModel? _editingDepartment;
  bool _isRegistering = false;
  bool get _canManage => context.read<AuthProvider>().roleId == 0;

  @override
  void initState() {
    super.initState();
    _loadDepartments();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _loadDepartments({int? page}) async {
    final requestedPage = page ?? _page;
    final version = ++_requestVersion;
    setState(() {
      _page = requestedPage;
      _isLoading = true;
      _error = null;
    });
    try {
      final results = await _departmentsRepository.getDepartmentsPage(
        page: requestedPage,
        perPage: _pageSize,
        search: _searchController.text.trim(),
        campus: _filters.campus,
        status: _filters.status,
        sortBy: _filters.sort.field,
        sortDirection: _filters.sort.direction,
      );
      if (!mounted || version != _requestVersion) return;
      if (requestedPage > results.lastPage) {
        await _loadDepartments(page: results.lastPage);
        return;
      }
      setState(() {
        _departments = results.departments;
        _page = results.currentPage;
        _lastPage = results.lastPage;
        _total = results.total;
        _isLoading = false;
      });
    } catch (error) {
      if (mounted && version == _requestVersion) {
        setState(() {
          _error = error;
          _isLoading = false;
        });
      }
    }
  }

  void _showDepartmentForm(DepartmentModel department) {
    if (!_canManage) return;
    setState(() {
      _editingDepartment = department;
    });
  }

  Future<void> _deleteDepartment(DepartmentModel department) async {
    if (!_canManage) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        title: const Text('Delete Department'),
        content: Text(
            'Are you sure you want to delete ${department.departmentName}?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancel'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: const Color(0xFFEF4444),
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted || !_canManage) return;
    try {
      await _departmentsRepository.deleteDepartment(department.id);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Department deleted.')),
        );
        await _loadDepartments();
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Could not delete department: $error')),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final canManage = context.watch<AuthProvider>().roleId == 0;
    return Scaffold(
      backgroundColor: const Color(0xFFF8F9FA),
      appBar: UstpAppBar(
        onNotificationTap: () => AdminNotificationsScreen.showOverlay(context),
      ),
      body: canManage && _isRegistering
          ? OrganizationRegistrationForm(
              repository: _departmentsRepository,
              onCancel: () => setState(() => _isRegistering = false),
              onRegistered: () {
                setState(() => _isRegistering = false);
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(content: Text('Organization registered.')),
                );
                _loadDepartments(page: 1);
              },
            )
          : !canManage || _editingDepartment == null
              ? _buildRegistry(canManage)
              : DepartmentEditForm(
                  department: _editingDepartment,
                  onCancel: () => setState(() {
                    _editingDepartment = null;
                  }),
                  onSaved: () {
                    setState(() {
                      _editingDepartment = null;
                    });
                    ScaffoldMessenger.of(context).showSnackBar(
                      const SnackBar(content: Text('Department updated.')),
                    );
                    _loadDepartments();
                  },
                ),
    );
  }

  Widget _buildRegistry(bool canManage) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
          child: Semantics(
            header: true,
            child: const Text(
              'Organizational Registry',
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
              SizedBox(
                height: 44,
                child: TextField(
                  controller: _searchController,
                  onChanged: (_) => _loadDepartments(page: 1),
                  textAlignVertical: TextAlignVertical.center,
                  style: const TextStyle(fontFamily: 'Inter', fontSize: 14),
                  decoration: InputDecoration(
                    isDense: true,
                    hintText: 'Search organizations...',
                    prefixIcon: const Icon(Icons.search_rounded, size: 20),
                    border: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(10),
                      borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                    ),
                    enabledBorder: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(10),
                      borderSide: const BorderSide(color: Color(0xFFE2E8F0)),
                    ),
                    fillColor: Colors.white,
                    filled: true,
                    contentPadding: const EdgeInsets.only(right: 12),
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
                    label: const Text('Filters & sort'),
                    style: OutlinedButton.styleFrom(
                      backgroundColor: _filters == _defaultRegistryFilters
                          ? Colors.white
                          : const Color(0xFFE8EFFA),
                      foregroundColor: AppColors.ustpNavy,
                      minimumSize: const Size(0, 42),
                      padding: const EdgeInsets.symmetric(horizontal: 12),
                      side: const BorderSide(color: Color(0xFFE2E8F0)),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(10),
                      ),
                    ),
                  ),
                  if (canManage)
                    FilledButton.icon(
                      onPressed: () => setState(() => _isRegistering = true),
                      icon: const Icon(Icons.add, size: 18),
                      label: const Text('Register organization'),
                      style: FilledButton.styleFrom(
                        backgroundColor: AppColors.ustpGold,
                        foregroundColor: AppColors.ustpDark,
                        minimumSize: const Size(0, 42),
                        padding: const EdgeInsets.symmetric(horizontal: 12),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(10),
                        ),
                      ),
                    ),
                ],
              ),
              if (!canManage)
                const Text(
                  'View only. Offices are managed by the Super Admin.',
                  style: TextStyle(fontSize: 12, color: AppColors.ustpMuted),
                ),
            ],
          ),
        ),
        Expanded(
          child: _isLoading
              ? const Center(
                  child: CircularProgressIndicator(color: AppColors.ustpNavy),
                )
              : _error != null
                  ? _LoadError(error: _error!, onRetry: _loadDepartments)
                  : _departments.isEmpty
                      ? const EmptyState(
                          title: 'No organizations found',
                          subtitle:
                              'Try a different search or clear the filters.',
                          icon: AppIcons.department,
                        )
                      : _buildTable(canManage),
        ),
      ],
    );
  }

  Widget _buildTable(bool canManage) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
      child: Material(
        color: Colors.white,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(10),
          side: const BorderSide(color: Color(0xFFE2E8F0)),
        ),
        clipBehavior: Clip.antiAlias,
        child: Column(
          children: [
            ColoredBox(
              color: const Color(0xFFEEF2F7),
              child: DefaultTextStyle(
                style: const TextStyle(
                  color: AppColors.ustpNavy,
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                ),
                child: _columns(
                  organization: const Text('Organization'),
                  campus: const Text('Campus'),
                  status: const Text('Status'),
                  actions: const SizedBox(height: 34),
                ),
              ),
            ),
            Expanded(
              child: RefreshIndicator(
                color: AppColors.ustpNavy,
                onRefresh: _loadDepartments,
                child: ListView.separated(
                  padding: EdgeInsets.zero,
                  physics: const AlwaysScrollableScrollPhysics(),
                  itemCount: _departments.length,
                  separatorBuilder: (_, __) => const Divider(
                    height: 1,
                    color: Color(0xFFE2E8F0),
                  ),
                  itemBuilder: (context, index) =>
                      _buildRow(_departments[index], canManage),
                ),
              ),
            ),
            const Divider(height: 1, color: Color(0xFFE2E8F0)),
            DirectoryPagination(
              total: _total,
              page: _page,
              lastPage: _lastPage,
              pageSize: _pageSize,
              onPageChanged: (page) => _loadDepartments(page: page),
              onPageSizeChanged: (size) {
                setState(() => _pageSize = size);
                _loadDepartments(page: 1);
              },
            ),
          ],
        ),
      ),
    );
  }

  Widget _columns({
    required Widget organization,
    required Widget campus,
    required Widget status,
    required Widget actions,
  }) =>
      Padding(
        padding: const EdgeInsets.only(left: 10),
        child: Row(
          children: [
            Expanded(flex: 5, child: organization),
            const SizedBox(width: 6),
            Expanded(flex: 3, child: campus),
            const SizedBox(width: 6),
            Expanded(flex: 2, child: status),
            SizedBox(width: 44, child: actions),
          ],
        ),
      );

  Widget _buildRow(DepartmentModel department, bool canManage) => _columns(
        organization: _twoLines(
            department.departmentName, department.departmentCode,
            bold: true),
        campus: _twoLines(department.campusName, department.collegeName),
        status: Text(
          department.isActive ? 'Active' : 'Inactive',
          style: TextStyle(
            fontSize: 11,
            fontWeight: FontWeight.w600,
            color: department.isActive
                ? const Color(0xFF087647)
                : AppColors.ustpMuted,
          ),
        ),
        actions: PopupMenuButton<_RegistryAction>(
          tooltip: 'Actions for ${department.departmentName}',
          padding: EdgeInsets.zero,
          icon: const Icon(Icons.more_vert, size: 19),
          itemBuilder: (_) => [
            const PopupMenuItem(
                value: _RegistryAction.details, child: Text('View details')),
            if (canManage) ...[
              const PopupMenuItem(
                  value: _RegistryAction.edit, child: Text('Edit')),
              const PopupMenuItem(
                  value: _RegistryAction.delete, child: Text('Delete')),
            ],
          ],
          onSelected: (action) {
            switch (action) {
              case _RegistryAction.details:
                _showDetails(department);
              case _RegistryAction.edit:
                _showDepartmentForm(department);
              case _RegistryAction.delete:
                _deleteDepartment(department);
            }
          },
        ),
      );

  Widget _twoLines(String primary, String secondary, {bool bold = false}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            primary.isEmpty ? '—' : primary,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              color: AppColors.ustpDark,
              fontSize: bold ? 13 : 11,
              fontWeight: bold ? FontWeight.w700 : FontWeight.normal,
            ),
          ),
          if (secondary.isNotEmpty)
            Text(
              secondary,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: AppColors.ustpMuted, fontSize: 11),
            ),
        ],
      ),
    );
  }

  Future<void> _showFilters() async {
    var campus = _filters.campus;
    var status = _filters.status;
    var sort = _filters.sort;
    var campuses = _departmentsRepository.getCampusNames();
    final filters = await showModalBottomSheet<_RegistryFilters>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      constraints: const BoxConstraints(maxWidth: 440),
      builder: (context) => StatefulBuilder(
        builder: (context, updateSheet) => SafeArea(
          top: false,
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                Text('Filters & sort',
                    style: Theme.of(context).textTheme.titleLarge),
                FutureBuilder<List<String>>(
                  future: campuses,
                  builder: (context, snapshot) {
                    final names = {
                      ...?snapshot.data,
                      for (final department in _departments)
                        if (department.campusName.isNotEmpty)
                          department.campusName,
                      if (campus.isNotEmpty) campus,
                    }.toList()
                      ..sort();
                    return Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        DirectoryFilterSelect<String>(
                          label: 'Campus',
                          value: campus,
                          options: {
                            '': 'All campuses',
                            for (final name in names) name: name
                          },
                          onChanged: (value) =>
                              updateSheet(() => campus = value),
                        ),
                        if (snapshot.connectionState == ConnectionState.waiting)
                          const LinearProgressIndicator(
                              semanticsLabel: 'Loading campuses')
                        else if (snapshot.hasError)
                          TextButton(
                            onPressed: () => updateSheet(() => campuses =
                                _departmentsRepository.getCampusNames()),
                            child: const Text('Retry loading campuses'),
                          ),
                      ],
                    );
                  },
                ),
                DirectoryFilterSelect<String>(
                  label: 'Status',
                  value: status,
                  options: const {
                    '': 'All statuses',
                    'active': 'Active',
                    'inactive': 'Inactive'
                  },
                  onChanged: (value) => updateSheet(() => status = value),
                ),
                DirectoryFilterSelect<_RegistrySort>(
                  label: 'Sort by',
                  value: sort,
                  options: {
                    for (final item in _RegistrySort.values) item: item.label
                  },
                  onChanged: (value) => updateSheet(() => sort = value),
                ),
                Wrap(
                  alignment: WrapAlignment.end,
                  spacing: 8,
                  children: [
                    TextButton(
                      onPressed: () =>
                          Navigator.pop(context, _defaultRegistryFilters),
                      child: const Text('Clear filters'),
                    ),
                    FilledButton(
                      onPressed: () => Navigator.pop(context,
                          (campus: campus, status: status, sort: sort)),
                      child: const Text('Apply'),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
    if (!mounted || filters == null || filters == _filters) return;
    setState(() => _filters = filters);
    await _loadDepartments(page: 1);
  }

  void _showDetails(DepartmentModel department) {
    final fields = {
      'Code': department.departmentCode,
      'Campus': department.campusName,
      'College': department.collegeName,
      'Status': department.isActive ? 'Active' : 'Inactive',
    };
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(department.departmentName),
        scrollable: true,
        content: SelectionArea(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            spacing: 8,
            children: [
              for (final entry in fields.entries)
                if (entry.value.isNotEmpty)
                  Text('${entry.key} · ${entry.value}'),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Close'),
          ),
        ],
      ),
    );
  }
}

enum _RegistryAction { details, edit, delete }

enum _RegistrySort {
  nameAscending('Name: A to Z', 'departmentName', 'asc'),
  nameDescending('Name: Z to A', 'departmentName', 'desc'),
  codeAscending('Code: A to Z', 'departmentCode', 'asc'),
  codeDescending('Code: Z to A', 'departmentCode', 'desc'),
  campusAscending('Campus: A to Z', 'campusName', 'asc'),
  campusDescending('Campus: Z to A', 'campusName', 'desc'),
  collegeAscending('College: A to Z', 'collegeName', 'asc'),
  collegeDescending('College: Z to A', 'collegeName', 'desc');

  const _RegistrySort(this.label, this.field, this.direction);

  final String label, field, direction;
}

typedef _RegistryFilters = ({String campus, String status, _RegistrySort sort});

const _RegistryFilters _defaultRegistryFilters = (
  campus: '',
  status: '',
  sort: _RegistrySort.nameAscending,
);

class _LoadError extends StatelessWidget {
  const _LoadError({required this.error, required this.onRetry});

  final Object error;
  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) => Center(
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TopErrorDisplay(error: error, onRetry: onRetry),
            ],
          ),
        ),
      );
}

class TopErrorDisplay extends StatelessWidget {
  const TopErrorDisplay({required this.error, required this.onRetry});
  final Object error;
  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) => Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            'Could not load departments.\n$error',
            textAlign: TextAlign.center,
            style: const TextStyle(color: Color(0xFF64748B)),
          ),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: onRetry,
            icon: const Icon(AppIcons.refresh, size: 16),
            label: const Text('Retry'),
          ),
        ],
      );
}
