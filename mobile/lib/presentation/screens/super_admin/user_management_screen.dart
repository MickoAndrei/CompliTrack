import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/ustp_theme.dart';
import '../../../core/utils/role_helper.dart';
import '../../../data/models/user_model.dart';
import '../../../data/repositories/user_repository.dart';
import '../../providers/auth_provider.dart';
import '../../widgets/role_badge.dart';

class UserManagementScreen extends StatefulWidget {
  const UserManagementScreen({super.key});

  @override
  State<UserManagementScreen> createState() => _UserManagementScreenState();
}

class _UserManagementScreenState extends State<UserManagementScreen> {
  final UserRepository _userRepository = UserRepository();
  final TextEditingController _searchController = TextEditingController();
  Timer? _debounce;

  int? _selectedRoleId;
  String? _selectedStatus;
  String? _selectedDepartmentId;
  bool _isLoading = true;
  List<UserModel> _users = [];
  Map<String, dynamic> _meta = {};
  Map<String, dynamic>? _summary;
  Map<String, dynamic>? _options;
  int _currentPage = 1;
  int _requestSequence = 0;
  String? _errorMessage;

  @override
  void initState() {
    super.initState();
    _loadOptions();
    _loadUsers();
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _loadOptions() async {
    try {
      final authProvider = context.read<AuthProvider>();
      if (authProvider.roleId == 0) {
        final options = await _userRepository.getOptions();
        if (mounted) {
          setState(() {
            _options = options;
          });
        }
      }
    } catch (_) {
      // Non-critical background failure for options reference
    }
  }

  Future<void> _loadUsers() async {
    final currentSeq = ++_requestSequence;
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final authProvider = context.read<AuthProvider>();
      final isSuperAdmin = authProvider.roleId == 0;

      final result = await _userRepository.getUsersPaged(
        roleId: _selectedRoleId,
        status: _selectedStatus,
        departmentId: _selectedDepartmentId,
        search: _searchController.text.trim(),
        page: _currentPage,
        perPage: 20,
        management: isSuperAdmin,
        includeSummary: isSuperAdmin,
        includeOptions: isSuperAdmin,
      );

      if (mounted && currentSeq == _requestSequence) {
        setState(() {
          _users = result.users;
          _meta = result.meta;
          _summary = result.summary;
          if (_options == null && result.options != null) {
            _options = result.options;
          }
          _isLoading = false;
        });
      }
    } catch (error) {
      if (mounted && currentSeq == _requestSequence) {
        String friendlyMessage = 'Could not load user directory.';
        final errStr = error.toString().toLowerCase();
        if (errStr.contains('401') || errStr.contains('unauthorized')) {
          friendlyMessage = 'Session expired. Please sign in again.';
        } else if (errStr.contains('403') || errStr.contains('forbidden')) {
          friendlyMessage = 'Access denied. Insufficient administrative privileges.';
        } else if (errStr.contains('socket') || errStr.contains('network') || errStr.contains('timeout')) {
          friendlyMessage = 'Network connection error. Please verify ngrok / backend connectivity.';
        }
        setState(() {
          _users = [];
          _isLoading = false;
          _errorMessage = friendlyMessage;
        });
      }
    }
  }

  void _onSearchChanged(String query) {
    if (_debounce?.isActive ?? false) _debounce!.cancel();
    _debounce = Timer(const Duration(milliseconds: 500), () {
      setState(() => _currentPage = 1);
      _loadUsers();
    });
  }

  @override
  Widget build(BuildContext context) {
    final tokens = Theme.of(context).extension<CompliTrackTokens>() ?? CompliTrackTokens.light;
    final totalPages = (_meta['lastPage'] as num?)?.toInt() ?? 1;
    final totalUsers = (_meta['total'] as num?)?.toInt() ?? _users.length;

    int totalCount = (_summary?['total'] as num?)?.toInt() ?? totalUsers;
    int activeCount = (_summary?['active'] as num?)?.toInt() ?? _users.where((u) => u.isActive).length;
    int inactiveCount = _summary?['inactive'] != null
        ? (_summary!['inactive'] as num).toInt()
        : (totalCount >= activeCount ? totalCount - activeCount : 0);

    final depts = _options?['departments'] is List ? (_options!['departments'] as List) : [];

    return Scaffold(
      backgroundColor: tokens.bg,
      body: Column(
        children: [
          // Polished Header & Search/Filters
          Container(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 12),
            decoration: BoxDecoration(
              color: AppColors.ustpWhite,
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: 0.03),
                  blurRadius: 4,
                  offset: const Offset(0, 2),
                ),
              ],
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'User Directory & Access',
                      style: TextStyle(
                        fontFamily: 'Poppins',
                        fontSize: 17,
                        fontWeight: FontWeight.bold,
                        color: AppColors.ustpDark,
                      ),
                    ),
                    const SizedBox(height: 6),
                    Wrap(
                      spacing: 6,
                      runSpacing: 4,
                      children: [
                        _SummaryBadge(label: 'Total: $totalCount', color: AppColors.ustpNavy),
                        _SummaryBadge(label: 'Active: $activeCount', color: AppColors.success),
                        _SummaryBadge(label: 'Inactive: $inactiveCount', color: AppColors.warning),
                      ],
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: _searchController,
                  onChanged: _onSearchChanged,
                  decoration: InputDecoration(
                    hintText: 'Search by name, email, or code...',
                    hintStyle: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 13, color: AppColors.ustpMuted),
                    prefixIcon: const Icon(Icons.search_rounded, color: AppColors.ustpMuted, size: 20),
                    suffixIcon: _searchController.text.isNotEmpty
                        ? IconButton(
                            icon: const Icon(Icons.clear_rounded, size: 18),
                            onPressed: () {
                              _searchController.clear();
                              setState(() => _currentPage = 1);
                              _loadUsers();
                            },
                          )
                        : null,
                    filled: true,
                    fillColor: tokens.bg,
                    isDense: true,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                    border: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(10),
                      borderSide: BorderSide.none,
                    ),
                  ),
                ),
                const SizedBox(height: 10),
                // Compact Filter Chips
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: [
                      _FilterTab(
                        label: 'All Status',
                        isSelected: _selectedStatus == null,
                        onTap: () {
                          setState(() {
                            _selectedStatus = null;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const SizedBox(width: 6),
                      _FilterTab(
                        label: 'Active',
                        isSelected: _selectedStatus == 'active',
                        onTap: () {
                          setState(() {
                            _selectedStatus = 'active';
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const SizedBox(width: 6),
                      _FilterTab(
                        label: 'Inactive',
                        isSelected: _selectedStatus == 'inactive',
                        onTap: () {
                          setState(() {
                            _selectedStatus = 'inactive';
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const ContainerDivider(),
                      _FilterTab(
                        label: 'All Roles',
                        isSelected: _selectedRoleId == null,
                        onTap: () {
                          setState(() {
                            _selectedRoleId = null;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const SizedBox(width: 6),
                      _FilterTab(
                        label: 'Super Admin',
                        isSelected: _selectedRoleId == 0,
                        onTap: () {
                          setState(() {
                            _selectedRoleId = 0;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const SizedBox(width: 6),
                      _FilterTab(
                        label: 'ATL',
                        isSelected: _selectedRoleId == 1,
                        onTap: () {
                          setState(() {
                            _selectedRoleId = 1;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const SizedBox(width: 6),
                      _FilterTab(
                        label: 'Auditor',
                        isSelected: _selectedRoleId == 2,
                        onTap: () {
                          setState(() {
                            _selectedRoleId = 2;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const SizedBox(width: 6),
                      _FilterTab(
                        label: 'Auditee',
                        isSelected: _selectedRoleId == 3,
                        onTap: () {
                          setState(() {
                            _selectedRoleId = 3;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                    ],
                  ),
                ),
                if (depts.isNotEmpty) ...[
                  const SizedBox(height: 8),
                  SizedBox(
                    height: 38,
                    child: DropdownButtonFormField<String>(
                      initialValue: _selectedDepartmentId,
                      isExpanded: true,
                      decoration: InputDecoration(
                        isDense: true,
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(8), borderSide: BorderSide(color: tokens.borderSubtle)),
                        hintText: 'Filter by Department / Office',
                        hintStyle: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 12),
                      ),
                      style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, color: AppColors.ustpDark),
                      items: [
                        const DropdownMenuItem<String>(value: null, child: Text('All Departments')),
                        ...depts.map((d) => DropdownMenuItem<String>(
                              value: d['id']?.toString() ?? d['_id']?.toString(),
                              child: Text(d['name']?.toString() ?? 'Department', overflow: TextOverflow.ellipsis),
                            )),
                      ],
                      onChanged: (val) {
                        setState(() {
                          _selectedDepartmentId = val;
                          _currentPage = 1;
                        });
                        _loadUsers();
                      },
                    ),
                  ),
                ],
              ],
            ),
          ),
          const Divider(height: 1),

          // User List / Content
          Expanded(
            child: _isLoading
                ? const Center(child: CircularProgressIndicator(color: AppColors.ustpNavy))
                : _errorMessage != null
                    ? Center(
                        child: Padding(
                          padding: const EdgeInsets.all(24.0),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              const Icon(Icons.error_outline_rounded, size: 48, color: AppColors.error),
                              const SizedBox(height: 16),
                              Text(_errorMessage!, textAlign: TextAlign.center, style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 14)),
                              const SizedBox(height: 20),
                              ElevatedButton(onPressed: _loadUsers, child: const Text('Retry')),
                            ],
                          ),
                        ),
                      )
                    : _users.isEmpty
                        ? Center(
                            child: Column(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                const Icon(Icons.person_off_outlined, size: 48, color: AppColors.ustpMuted),
                                const SizedBox(height: 12),
                                const Text('No users found matching criteria.', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 14, color: AppColors.ustpMuted)),
                              ],
                            ),
                          )
                        : RefreshIndicator(
                            color: AppColors.ustpNavy,
                            onRefresh: _loadUsers,
                            child: ListView.builder(
                              padding: const EdgeInsets.all(12),
                              itemCount: _users.length,
                              itemBuilder: (context, index) {
                                final user = _users[index];
                                return Card(
                                  elevation: 0,
                                  margin: const EdgeInsets.only(bottom: 10),
                                  shape: RoundedRectangleBorder(
                                    borderRadius: BorderRadius.circular(12),
                                    side: BorderSide(color: tokens.borderSubtle),
                                  ),
                                  child: InkWell(
                                    borderRadius: BorderRadius.circular(12),
                                    onTap: () => _showUserDetail(context, user),
                                    child: Padding(
                                      padding: const EdgeInsets.all(12),
                                      child: Row(
                                        children: [
                                          CircleAvatar(
                                            radius: 20,
                                            backgroundColor: AppColors.ustpNavy.withValues(alpha: 0.1),
                                            child: Text(
                                              user.fullName.isNotEmpty ? user.fullName[0].toUpperCase() : 'U',
                                              style: const TextStyle(
                                                fontFamily: 'Poppins',
                                                fontWeight: FontWeight.bold,
                                                fontSize: 14,
                                                color: AppColors.ustpNavy,
                                              ),
                                            ),
                                          ),
                                          const SizedBox(width: 12),
                                          Expanded(
                                            child: Column(
                                              crossAxisAlignment: CrossAxisAlignment.start,
                                              children: [
                                                Row(
                                                  children: [
                                                    Expanded(
                                                      child: Text(
                                                        user.fullName,
                                                        maxLines: 1,
                                                        overflow: TextOverflow.ellipsis,
                                                        style: const TextStyle(
                                                          fontFamily: 'Poppins',
                                                          fontSize: 14,
                                                          fontWeight: FontWeight.bold,
                                                          color: AppColors.ustpDark,
                                                        ),
                                                      ),
                                                    ),
                                                    const SizedBox(width: 8),
                                                    _StatusIndicator(isActive: user.isActive),
                                                  ],
                                                ),
                                                const SizedBox(height: 2),
                                                Text(
                                                  user.email,
                                                  maxLines: 1,
                                                  overflow: TextOverflow.ellipsis,
                                                  style: const TextStyle(
                                                    fontFamily: 'Instrument Sans',
                                                    fontSize: 12,
                                                    color: AppColors.ustpMuted,
                                                  ),
                                                ),
                                                const SizedBox(height: 6),
                                                Row(
                                                  children: [
                                                    RoleBadge(roleId: user.roleId),
                                                    const SizedBox(width: 8),
                                                    Expanded(
                                                      child: Text(
                                                        user.officeName,
                                                        maxLines: 1,
                                                        overflow: TextOverflow.ellipsis,
                                                        style: const TextStyle(
                                                          fontFamily: 'Instrument Sans',
                                                          fontSize: 11,
                                                          color: AppColors.ustpMuted,
                                                        ),
                                                      ),
                                                    ),
                                                  ],
                                                ),
                                              ],
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                  ),
                                );
                              },
                            ),
                          ),
          ),

          // Pagination Footer
          if (totalPages > 1)
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              color: AppColors.ustpWhite,
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  TextButton.icon(
                    onPressed: _currentPage > 1
                        ? () {
                            setState(() => _currentPage--);
                            _loadUsers();
                          }
                        : null,
                    icon: const Icon(Icons.chevron_left_rounded, size: 18),
                    label: const Text('Previous', style: TextStyle(fontSize: 12)),
                  ),
                  Text(
                    'Page $_currentPage of $totalPages',
                    style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.w600),
                  ),
                  TextButton.icon(
                    onPressed: _currentPage < totalPages
                        ? () {
                            setState(() => _currentPage++);
                            _loadUsers();
                          }
                        : null,
                    icon: const Icon(Icons.chevron_right_rounded, size: 18),
                    label: const Text('Next', style: TextStyle(fontSize: 12)),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }

  void _showUserDetail(BuildContext context, UserModel user) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.ustpWhite,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) => FutureBuilder<UserModel>(
        future: _userRepository.getUser(user.id),
        builder: (context, snapshot) {
          final detailUser = snapshot.hasData ? snapshot.data! : user;
          return Padding(
            padding: const EdgeInsets.all(24.0),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text(
                      'User Account Details',
                      style: TextStyle(
                        fontFamily: 'Poppins',
                        fontSize: 18,
                        fontWeight: FontWeight.bold,
                        color: AppColors.ustpDark,
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.close_rounded),
                      onPressed: () => Navigator.pop(context),
                    ),
                  ],
                ),
                const Divider(),
                if (snapshot.connectionState == ConnectionState.waiting)
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 32),
                    child: Center(child: CircularProgressIndicator(color: AppColors.ustpNavy)),
                  )
                else if (snapshot.hasError)
                  Padding(
                    padding: EdgeInsets.symmetric(vertical: 24),
                    child: Text(
                      'Could not load live details: ${snapshot.error}',
                      style: const TextStyle(fontFamily: 'Instrument Sans', color: AppColors.error),
                    ),
                  )
                else ...[
                  const SizedBox(height: 8),
                  _DetailRow(label: 'Full Name', value: detailUser.fullName),
                  _DetailRow(label: 'Email', value: detailUser.email),
                  _DetailRow(label: 'User Code', value: detailUser.userCode),
                  _DetailRow(label: 'Role', value: RoleHelper.getRoleName(detailUser.roleId)),
                  _DetailRow(label: 'Office / Unit', value: detailUser.officeName),
                  _DetailRow(label: 'Status', value: detailUser.isActive ? 'Active' : 'Inactive'),
                ],
                const SizedBox(height: 24),
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton(
                    onPressed: () => Navigator.pop(context),
                    child: const Text('Close'),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _SummaryBadge extends StatelessWidget {
  const _SummaryBadge({required this.label, required this.color});
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 3),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(6),
      ),
      child: Text(
        label,
        style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 10, fontWeight: FontWeight.bold, color: color),
      ),
    );
  }
}

class _FilterTab extends StatelessWidget {
  const _FilterTab({required this.label, required this.isSelected, required this.onTap});
  final String label;
  final bool isSelected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      borderRadius: BorderRadius.circular(8),
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
        decoration: BoxDecoration(
          color: isSelected ? AppColors.ustpNavy : AppColors.ustpWhite,
          borderRadius: BorderRadius.circular(8),
          border: Border.all(color: isSelected ? AppColors.ustpNavy : AppColors.ustpMuted.withValues(alpha: 0.3)),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontFamily: 'Instrument Sans',
            fontSize: 11,
            fontWeight: FontWeight.w600,
            color: isSelected ? AppColors.ustpWhite : AppColors.ustpDark,
          ),
        ),
      ),
    );
  }
}

class ContainerDivider extends StatelessWidget {
  const ContainerDivider({super.key});

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 20,
      width: 1,
      margin: const EdgeInsets.symmetric(horizontal: 6),
      color: AppColors.ustpMuted.withValues(alpha: 0.3),
    );
  }
}

class _StatusIndicator extends StatelessWidget {
  const _StatusIndicator({required this.isActive});
  final bool isActive;

  @override
  Widget build(BuildContext context) {
    final color = isActive ? AppColors.success : AppColors.error;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(width: 6, height: 6, decoration: BoxDecoration(color: color, shape: BoxShape.circle)),
        const SizedBox(width: 4),
        Text(
          isActive ? 'Active' : 'Inactive',
          style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 10, color: color, fontWeight: FontWeight.w600),
        ),
      ],
    );
  }
}

class _DetailRow extends StatelessWidget {
  const _DetailRow({required this.label, required this.value});
  final String label, value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 110,
            child: Text(label, style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 13, color: AppColors.ustpMuted)),
          ),
          Expanded(
            child: Text(value, style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 13, fontWeight: FontWeight.w600, color: AppColors.ustpDark)),
          ),
        ],
      ),
    );
  }
}
