import '../../widgets/blurred_dialog.dart';
import '../../../core/services/mobile_telemetry.dart';
import 'package:flutter/material.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_icons.dart';
import '../../../core/utils/role_helper.dart';
import '../../../data/models/department_model.dart';
import '../../../data/models/user_model.dart';
import '../../../data/repositories/department_repository.dart';
import '../../../data/repositories/user_repository.dart';
import '../admin/admin_notifications_screen.dart';
import '../../widgets/directory_filter_select.dart';
import '../../widgets/directory_pagination.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/ustp_app_bar.dart';
import 'super_admin_user_edit_form.dart';
import 'user_details_dialog.dart';

class UserManagementScreen extends StatefulWidget {
  const UserManagementScreen({super.key, this.repository});

  final UserRepository? repository;

  @override
  State<UserManagementScreen> createState() => _UserManagementScreenState();
}

class _UserManagementScreenState extends State<UserManagementScreen>
    with LiveScreen<UserManagementScreen> {
  @override
  Future<void> refreshVisible() async {
    if (!_isLoading) await _loadUsers(quiet: true);
  }

  late final _userRepository = widget.repository ?? UserRepository();
  final TextEditingController _searchController = TextEditingController();

  _UserFilters _filters = _defaultUserFilters;
  int _requestVersion = 0;
  int _page = 1;
  int _lastPage = 1;
  int _pageSize = 20;
  int _total = 0;
  bool _isLoading = true;
  Object? _error;
  List<UserModel> _users = [];
  UserModel? _editingUser;
  bool _isCreatingUser = false;
  List<DepartmentModel> _editDepartments = [];
  Map<String, dynamic>? _userOptions;
  String? _loadingFormUserId;
  bool _isLoadingCreateForm = false;
  bool _isPreloadingMetadata = false;

  @override
  void initState() {
    super.initState();
    _loadUsers();
    _preloadFormData();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _preloadFormData() async {
    if (_editDepartments.isNotEmpty && _userOptions != null) return;
    if (_isPreloadingMetadata) return;
    _isPreloadingMetadata = true;
    try {
      final results = await Future.wait([
        DepartmentRepository().getDepartments(),
        _userRepository.getOptions(),
      ]);
      if (mounted) {
        setState(() {
          _editDepartments = results[0] as List<DepartmentModel>;
          _userOptions = results[1] as Map<String, dynamic>;
        });
      }
    } catch (_) {
      // Non-critical background failure; fallback fetch happens when editing
    } finally {
      _isPreloadingMetadata = false;
    }
  }

  Future<void> _loadUsers({int? page, bool quiet = false}) async {
    final version = ++_requestVersion;
    final requestedPage = page ?? _page;
    setState(() {
      _page = requestedPage;
      _isLoading = !quiet;
      _error = null;
    });
    try {
      final results = await _userRepository.getUsersPage(
        roleId: int.tryParse(_filters.role),
        departmentId: _filters.department.isEmpty ? null : _filters.department,
        responsibility: _filters.position.isEmpty ? null : _filters.position,
        status: _filters.status.isEmpty ? null : _filters.status,
        sortBy: _filters.sort.field,
        sortDirection: _filters.sort.direction,
        search: _searchController.text.trim(),
        page: requestedPage,
        perPage: _pageSize,
      );
      if (!mounted || version != _requestVersion) return;
      if (requestedPage > results.lastPage) {
        await _loadUsers(page: results.lastPage);
        return;
      }
      setState(() {
        _users = results.users;
        _page = results.currentPage;
        _lastPage = results.lastPage;
        _total = results.total;
        _isLoading = false;
      });
    } catch (error) {
      if (mounted && version == _requestVersion) {
        setState(() {
          if (quiet && _users.isNotEmpty) return;
          _error = error;
          _users = [];
          _isLoading = false;
        });
      }
    }
  }

  Future<void> _showEditUser(UserModel user) async {
    if (_editDepartments.isNotEmpty && _userOptions != null) {
      setState(() {
        _editingUser = user;
        _isCreatingUser = false;
      });
      return;
    }

    setState(() => _loadingFormUserId = user.id);
    try {
      final results = await Future.wait([
        DepartmentRepository().getDepartments(),
        _userRepository.getOptions().then<Map<String, dynamic>?>(
              (opt) => opt,
              onError: (_) => null,
            ),
      ]);
      if (!mounted) return;
      setState(() {
        _editDepartments = results[0] as List<DepartmentModel>;
        _userOptions = results[1] as Map<String, dynamic>?;
        _editingUser = user;
        _isCreatingUser = false;
        _loadingFormUserId = null;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _editingUser = user;
        _isCreatingUser = false;
        _loadingFormUserId = null;
      });
    }
  }

  Future<void> _showCreateUserForm() async {
    if (_editDepartments.isNotEmpty && _userOptions != null) {
      setState(() {
        _editingUser = null;
        _isCreatingUser = true;
      });
      return;
    }

    setState(() => _isLoadingCreateForm = true);
    try {
      final results = await Future.wait([
        DepartmentRepository().getDepartments(),
        _userRepository.getOptions().then<Map<String, dynamic>?>(
              (opt) => opt,
              onError: (_) => null,
            ),
      ]);
      if (!mounted) return;
      setState(() {
        _editDepartments = results[0] as List<DepartmentModel>;
        _userOptions = results[1] as Map<String, dynamic>?;
        _editingUser = null;
        _isCreatingUser = true;
        _isLoadingCreateForm = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _editingUser = null;
        _isCreatingUser = true;
        _isLoadingCreateForm = false;
      });
    }
  }

  void _showDeactivateDialog(UserModel user) {
    showBlurredDialog(
      context,
      (context) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        title: Text(user.isActive ? 'Deactivate User' : 'Activate User'),
        content: Text(
          user.isActive
              ? 'Are you sure you want to deactivate ${user.fullName}?'
              : 'Are you sure you want to activate ${user.fullName}?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Cancel'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor:
                  user.isActive ? AppColors.error : AppColors.success,
              foregroundColor: AppColors.ustpWhite,
            ),
            onPressed: () async {
              Navigator.pop(context);
              try {
                if (user.isActive) {
                  await _userRepository.deactivateUser(user.id);
                } else {
                  await _userRepository.reactivateUser(user.id);
                }
                if (!mounted) return;
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                      content: Text(user.isActive
                          ? '${user.fullName} deactivated'
                          : '${user.fullName} activated')),
                );
                _loadUsers();
              } catch (_) {
                if (!mounted) return;
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(
                      content: Text('Account status could not be changed.')),
                );
              }
            },
            child: Text(user.isActive ? 'Deactivate' : 'Activate'),
          ),
        ],
      ),
    );
  }

  void _showResetPasswordDialog(UserModel user) {
    showBlurredDialog(
      context,
      (context) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        title: const Text('Reset Password'),
        content: Text('Send a password reset link to ${user.email}?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Cancel'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.ustpNavy,
              foregroundColor: AppColors.ustpWhite,
            ),
            onPressed: () async {
              Navigator.pop(context);
              try {
                await _userRepository.resetPassword(user.id);
              } catch (_) {}
              if (mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text('Reset link sent to ${user.email}')),
                );
              }
            },
            child: const Text('Send Reset Link'),
          ),
        ],
      ),
    );
  }

  Future<void> _showFilters() async {
    final options = _userOptions;
    final filters = await showModalBottomSheet<_UserFilters>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      constraints: const BoxConstraints(maxWidth: 440),
      builder: (context) => _UserFilterSheet(
        initial: _filters,
        loadOptions: () async => options ?? await _userRepository.getOptions(),
      ),
    );
    if (!mounted || filters == null || filters == _filters) return;
    setState(() => _filters = filters);
    _loadUsers(page: 1);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF8F9FA),
      appBar: UstpAppBar(
        onNotificationTap: () => AdminNotificationsScreen.showOverlay(context),
      ),
      body: _editingUser == null && !_isCreatingUser
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Padding(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
                  child: Semantics(
                    header: true,
                    child: const Text(
                      'User Management',
                      style: TextStyle(
                        fontFamily: 'Poppins',
                        fontSize: 20,
                        fontWeight: FontWeight.w700,
                        color: AppColors.ustpNavy,
                      ),
                    ),
                  ),
                ),
                // Search & Filter Header Section
                Container(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
                  color: const Color(0xFFF8F9FA),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      // Search Bar
                      Container(
                        height: 44,
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: const Color(0xFFE2E8F0)),
                        ),
                        child: TextField(
                          controller: _searchController,
                          onChanged: (_) => _loadUsers(page: 1),
                          textAlignVertical: TextAlignVertical.center,
                          style: const TextStyle(
                            fontFamily: 'Inter',
                            fontSize: 14,
                            color: Color(0xFF0F172A),
                          ),
                          decoration: const InputDecoration(
                            isDense: true,
                            hintText: 'Search users...',
                            hintStyle: TextStyle(
                              fontFamily: 'Inter',
                              fontSize: 14,
                              color: Color(0xFF94A3B8),
                            ),
                            prefixIcon: Icon(
                              Icons.search_rounded,
                              color: Color(0xFF94A3B8),
                              size: 20,
                            ),
                            prefixIconConstraints: BoxConstraints.tightFor(
                              width: 44,
                              height: 42,
                            ),
                            border: InputBorder.none,
                            enabledBorder: InputBorder.none,
                            focusedBorder: InputBorder.none,
                            disabledBorder: InputBorder.none,
                            filled: false,
                            contentPadding: EdgeInsets.only(right: 12),
                          ),
                        ),
                      ),
                      const SizedBox(height: 8),

                      // Filters and account creation controls
                      Wrap(
                        alignment: WrapAlignment.spaceBetween,
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          OutlinedButton.icon(
                            onPressed: _showFilters,
                            icon:
                                const Icon(Icons.filter_list_rounded, size: 18),
                            label: const Text('Filters & sort'),
                            style: OutlinedButton.styleFrom(
                              backgroundColor: _filters == _defaultUserFilters
                                  ? Colors.white
                                  : const Color(0xFFE8EFFA),
                              foregroundColor: AppColors.ustpNavy,
                              minimumSize: const Size(0, 42),
                              padding:
                                  const EdgeInsets.symmetric(horizontal: 12),
                              side: const BorderSide(color: Color(0xFFE2E8F0)),
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(10),
                              ),
                            ),
                          ),

                          // Create User CTA Button
                          Material(
                            color: const Color(0xFFFBBF24),
                            borderRadius: BorderRadius.circular(10),
                            child: InkWell(
                              onTap: _isLoadingCreateForm
                                  ? null
                                  : _showCreateUserForm,
                              borderRadius: BorderRadius.circular(10),
                              child: Container(
                                height: 42,
                                padding: const EdgeInsets.symmetric(
                                    horizontal: 14, vertical: 8),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    if (_isLoadingCreateForm)
                                      const SizedBox(
                                        width: 16,
                                        height: 16,
                                        child: CircularProgressIndicator(
                                          strokeWidth: 2,
                                          color: Color(0xFF0F172A),
                                        ),
                                      )
                                    else
                                      const Icon(
                                        Icons.person_add_alt_1_rounded,
                                        size: 18,
                                        color: Color(0xFF0F172A),
                                      ),
                                    const SizedBox(width: 6),
                                    const Text(
                                      'Create User',
                                      style: TextStyle(
                                        fontFamily: 'Inter',
                                        fontSize: 14,
                                        fontWeight: FontWeight.bold,
                                        color: Color(0xFF0F172A),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),

                Expanded(
                  child: _isLoading
                      ? const Center(
                          child: CircularProgressIndicator(
                              color: AppColors.ustpNavy))
                      : _error != null
                          ? Center(
                              child: Column(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Padding(
                                    padding: const EdgeInsets.symmetric(
                                        horizontal: 24),
                                    child: Text(
                                      'Could not load users from database.\n$_error',
                                      textAlign: TextAlign.center,
                                      style: const TextStyle(
                                        fontFamily: 'Inter',
                                        fontSize: 13.5,
                                        color: Color(0xFF64748B),
                                      ),
                                    ),
                                  ),
                                  const SizedBox(height: 12),
                                  OutlinedButton.icon(
                                    onPressed: _loadUsers,
                                    icon: const Icon(Icons.refresh_rounded,
                                        size: 16),
                                    label: const Text('Retry'),
                                  ),
                                ],
                              ),
                            )
                          : _users.isEmpty
                              ? const EmptyState(
                                  title: 'No users found',
                                  subtitle:
                                      'No users match your filter or search query.',
                                  icon: AppIcons.users,
                                )
                              : _buildUsersTable(),
                ),
              ],
            )
          : SuperAdminUserEditForm(
              user: _editingUser,
              departments: _editDepartments,
              options: _userOptions,
              onCancel: () => setState(() {
                _editingUser = null;
                _isCreatingUser = false;
              }),
              onSaved: () {
                final wasCreating = _isCreatingUser;
                setState(() {
                  _editingUser = null;
                  _isCreatingUser = false;
                });
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(
                      wasCreating ? 'User created.' : 'User updated.',
                    ),
                  ),
                );
                _loadUsers();
              },
            ),
    );
  }

  Widget _buildUsersTable() {
    const headerStyle = TextStyle(
      color: AppColors.ustpNavy,
      fontSize: 12,
      fontWeight: FontWeight.w700,
    );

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
                style: headerStyle,
                child: _tableColumns(
                  user: const Text('User'),
                  role: const Text('Role'),
                  status: const Text('Status'),
                  actions: const SizedBox(height: 34),
                ),
              ),
            ),
            Expanded(
              child: RefreshIndicator(
                color: AppColors.ustpNavy,
                onRefresh: _loadUsers,
                child: ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: EdgeInsets.zero,
                  itemCount: _users.length,
                  separatorBuilder: (_, __) => const Divider(
                    height: 1,
                    color: Color(0xFFE2E8F0),
                  ),
                  itemBuilder: (context, index) => _buildUserRow(_users[index]),
                ),
              ),
            ),
            const Divider(height: 1, color: Color(0xFFE2E8F0)),
            DirectoryPagination(
              total: _total,
              page: _page,
              lastPage: _lastPage,
              pageSize: _pageSize,
              onPageChanged: (page) => _loadUsers(page: page),
              onPageSizeChanged: (value) {
                setState(() => _pageSize = value);
                _loadUsers(page: 1);
              },
            ),
          ],
        ),
      ),
    );
  }

  Widget _tableColumns({
    required Widget user,
    required Widget role,
    required Widget status,
    required Widget actions,
  }) {
    return Padding(
      padding: const EdgeInsets.only(left: 10),
      child: Row(
        children: [
          Expanded(flex: 5, child: user),
          const SizedBox(width: 6),
          Expanded(flex: 3, child: role),
          const SizedBox(width: 6),
          Expanded(flex: 2, child: status),
          SizedBox(width: 44, child: actions),
        ],
      ),
    );
  }

  Widget _buildUserRow(UserModel user) {
    final status = user.isActive ? 'Active' : 'Inactive';
    final role = RoleHelper.getRoleName(user.roleId);
    return _tableColumns(
      user: Padding(
        padding: const EdgeInsets.symmetric(vertical: 6),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              user.fullName,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                color: AppColors.ustpDark,
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
            ),
            if (user.userCode.isNotEmpty)
              Text(
                user.userCode,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style:
                    const TextStyle(color: AppColors.ustpMuted, fontSize: 11),
              ),
          ],
        ),
      ),
      role: Text(role, style: const TextStyle(fontSize: 11)),
      status: Text(
        status,
        style: TextStyle(
          fontSize: 11,
          fontWeight: FontWeight.w600,
          color: user.isActive ? const Color(0xFF087647) : AppColors.ustpMuted,
        ),
      ),
      actions: _loadingFormUserId == user.id
          ? const SizedBox(
              height: 48,
              child: Center(
                child: SizedBox.square(
                  dimension: 16,
                  child: CircularProgressIndicator(strokeWidth: 2),
                ),
              ),
            )
          : PopupMenuButton<_UserAction>(
              tooltip: 'Actions for ${user.fullName}',
              padding: EdgeInsets.zero,
              icon: const Icon(Icons.more_vert, size: 19),
              itemBuilder: (_) => [
                const PopupMenuItem(
                  value: _UserAction.details,
                  child: Text('View details'),
                ),
                PopupMenuItem(
                  value: _UserAction.edit,
                  enabled: _loadingFormUserId == null,
                  child: const Text('Edit'),
                ),
                PopupMenuItem(
                  value: _UserAction.changeStatus,
                  child: Text(user.isActive ? 'Deactivate' : 'Activate'),
                ),
                const PopupMenuItem(
                  value: _UserAction.reset,
                  child: Text('Reset password'),
                ),
              ],
              onSelected: (action) {
                switch (action) {
                  case _UserAction.details:
                    _showUserDetails(user);
                  case _UserAction.edit:
                    _showEditUser(user);
                  case _UserAction.changeStatus:
                    _showDeactivateDialog(user);
                  case _UserAction.reset:
                    _showResetPasswordDialog(user);
                }
              },
            ),
    );
  }

  void _showUserDetails(UserModel user) {
    showBlurredDialog<void>(
      context,
      (context) => UserDetailsDialog(
        user: user,
        repository: _userRepository,
        organizationOptions: _userOptions,
      ),
    );
  }
}

enum _UserAction { details, edit, changeStatus, reset }

enum _UserSort {
  nameAscending('Name: A to Z', 'fullName', 'asc'),
  nameDescending('Name: Z to A', 'fullName', 'desc'),
  newest('Newest first', 'createdAt', 'desc'),
  oldest('Oldest first', 'createdAt', 'asc');

  const _UserSort(this.label, this.field, this.direction);

  final String label, field, direction;
}

typedef _UserFilters = ({
  String role,
  String department,
  String position,
  String status,
  _UserSort sort,
});

const _UserFilters _defaultUserFilters = (
  role: '',
  department: '',
  position: '',
  status: '',
  sort: _UserSort.nameAscending,
);

class _UserFilterSheet extends StatefulWidget {
  const _UserFilterSheet({required this.initial, required this.loadOptions});

  final _UserFilters initial;
  final Future<Map<String, dynamic>> Function() loadOptions;

  @override
  State<_UserFilterSheet> createState() => _UserFilterSheetState();
}

class _UserFilterSheetState extends State<_UserFilterSheet> {
  late var _role = widget.initial.role;
  late var _department = widget.initial.department;
  late var _position = widget.initial.position;
  late var _status = widget.initial.status;
  late var _sort = widget.initial.sort;
  late var _options = widget.loadOptions();

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      top: false,
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            Text('Filters & sort',
                style: Theme.of(context).textTheme.titleLarge),
            _select(
              'Primary role',
              _role,
              {
                '': 'All roles',
                for (final role in [0, 1, 2, 3])
                  '$role': RoleHelper.getRoleName(role),
              },
              (value) => _role = value,
            ),
            FutureBuilder<Map<String, dynamic>>(
              future: _options,
              builder: (context, snapshot) {
                if (snapshot.connectionState != ConnectionState.done) {
                  return const LinearProgressIndicator(
                    semanticsLabel: 'Loading department and position options',
                  );
                }
                if (snapshot.hasError) {
                  return TextButton.icon(
                    onPressed: () =>
                        setState(() => _options = widget.loadOptions()),
                    icon: const Icon(Icons.refresh),
                    label:
                        const Text('Retry loading departments and positions'),
                  );
                }
                final departments = snapshot.data?['departments'];
                final positions = snapshot.data?['responsibilities'];
                return Column(
                  spacing: 12,
                  children: [
                    _select(
                      'Department / office',
                      _department,
                      {
                        '': 'All departments / offices',
                        if (departments is List)
                          for (final unit in departments)
                            if (unit is Map &&
                                unit['_id'] is String &&
                                unit['name'] is String)
                              unit['_id'] as String: unit['name'] as String,
                      },
                      (value) => _department = value,
                    ),
                    _select(
                      'Position',
                      _position,
                      {
                        '': 'All positions',
                        if (positions is List)
                          for (final position in positions.whereType<String>())
                            position: _positionLabel(position),
                      },
                      (value) => _position = value,
                    ),
                  ],
                );
              },
            ),
            _select(
              'Account status',
              _status,
              const {
                '': 'All statuses',
                'active': 'Active',
                'inactive': 'Inactive'
              },
              (value) => _status = value,
            ),
            _select(
              'Sort by',
              _sort,
              {for (final sort in _UserSort.values) sort: sort.label},
              (value) => _sort = value,
            ),
            Wrap(
              alignment: WrapAlignment.end,
              spacing: 8,
              children: [
                TextButton(
                  onPressed: () => Navigator.pop(context, _defaultUserFilters),
                  child: const Text('Clear filters'),
                ),
                FilledButton(
                  onPressed: () => Navigator.pop(
                    context,
                    (
                      role: _role,
                      department: _department,
                      position: _position,
                      status: _status,
                      sort: _sort,
                    ),
                  ),
                  child: const Text('Apply'),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _select<T>(
    String label,
    T value,
    Map<T, String> options,
    ValueChanged<T> onChanged,
  ) =>
      DirectoryFilterSelect<T>(
        label: label,
        value: value,
        options: options,
        onChanged: (value) => setState(() => onChanged(value)),
      );

  String _positionLabel(String position) => position == 'faculty_staff'
      ? 'Faculty / Staff'
      : position
          .split('_')
          .where((word) => word.isNotEmpty)
          .map((word) => '${word[0].toUpperCase()}${word.substring(1)}')
          .join(' ');
}
