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
  bool _isLoading = true;
  List<UserModel> _users = [];
  Map<String, dynamic>? _summary;
  int _currentPage = 1;
  String? _errorMessage;

  @override
  void initState() {
    super.initState();
    _loadUsers();
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _loadUsers() async {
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
        search: _searchController.text.trim(),
        page: _currentPage,
        perPage: 20,
        management: isSuperAdmin,
        includeSummary: isSuperAdmin,
      );

      if (mounted) {
        setState(() {
          _users = result.users;
          _summary = result.summary;
          _isLoading = false;
        });
      }
    } catch (error) {
      if (mounted) {
        setState(() {
          _users = [];
          _isLoading = false;
          _errorMessage = 'Could not load user directory: $error';
        });
      }
    }
  }

  void _onSearchChanged(String query) {
    if (_debounce?.isActive ?? false) _debounce!.cancel();
    _debounce = Timer(const Duration(milliseconds: 500), () {
      _currentPage = 1;
      _loadUsers();
    });
  }

  @override
  Widget build(BuildContext context) {
    final tokens = Theme.of(context).extension<CompliTrackTokens>() ?? CompliTrackTokens.light;

    return Scaffold(
      backgroundColor: tokens.bg,
      body: Column(
        children: [
          // Filter & Search Header
          Container(
            padding: const EdgeInsets.all(16),
            color: AppColors.ustpWhite,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'User Directory & Access',
                  style: TextStyle(
                    fontFamily: 'Poppins',
                    fontSize: 18,
                    fontWeight: FontWeight.bold,
                    color: AppColors.ustpDark,
                  ),
                ),
                const SizedBox(height: 4),
                const Text(
                  'Manage institutional accounts, roles, and organizational scopes',
                  style: TextStyle(
                    fontFamily: 'Instrument Sans',
                    fontSize: 12,
                    color: AppColors.ustpMuted,
                  ),
                ),
                const SizedBox(height: 12),
                if (_summary != null) ...[
                  Row(
                    children: [
                      _SummaryChip(label: 'Total: ${_summary!['total'] ?? 0}', color: AppColors.ustpNavy),
                      const SizedBox(width: 8),
                      _SummaryChip(label: 'Active: ${_summary!['active'] ?? 0}', color: AppColors.success),
                      const SizedBox(width: 8),
                      _SummaryChip(label: 'Inactive: ${_summary!['inactive'] ?? 0}', color: AppColors.warning),
                    ],
                  ),
                  const SizedBox(height: 12),
                ],
                TextField(
                  controller: _searchController,
                  onChanged: _onSearchChanged,
                  decoration: InputDecoration(
                    hintText: 'Search by name, email, or code...',
                    prefixIcon: const Icon(Icons.search_rounded, color: AppColors.ustpMuted),
                    suffixIcon: _searchController.text.isNotEmpty
                        ? IconButton(
                            icon: const Icon(Icons.clear_rounded),
                            onPressed: () {
                              _searchController.clear();
                              _currentPage = 1;
                              _loadUsers();
                            },
                          )
                        : null,
                    filled: true,
                    fillColor: tokens.bg,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                    border: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(12),
                      borderSide: BorderSide.none,
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: [
                      FilterChip(
                        label: const Text('All Roles'),
                        selected: _selectedRoleId == null,
                        onSelected: (selected) {
                          setState(() {
                            _selectedRoleId = null;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const SizedBox(width: 8),
                      FilterChip(
                        label: const Text('Super Admin'),
                        selected: _selectedRoleId == 0,
                        onSelected: (selected) {
                          setState(() {
                            _selectedRoleId = selected ? 0 : null;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const SizedBox(width: 8),
                      FilterChip(
                        label: const Text('Admin / ATL'),
                        selected: _selectedRoleId == 1,
                        onSelected: (selected) {
                          setState(() {
                            _selectedRoleId = selected ? 1 : null;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const SizedBox(width: 8),
                      FilterChip(
                        label: const Text('Auditor'),
                        selected: _selectedRoleId == 2,
                        onSelected: (selected) {
                          setState(() {
                            _selectedRoleId = selected ? 2 : null;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                      const SizedBox(width: 8),
                      FilterChip(
                        label: const Text('Auditee'),
                        selected: _selectedRoleId == 3,
                        onSelected: (selected) {
                          setState(() {
                            _selectedRoleId = selected ? 3 : null;
                            _currentPage = 1;
                          });
                          _loadUsers();
                        },
                      ),
                    ],
                  ),
                ),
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
                              padding: const EdgeInsets.all(16),
                              itemCount: _users.length,
                              itemBuilder: (context, index) {
                                final user = _users[index];
                                return Card(
                                  elevation: 0,
                                  margin: const EdgeInsets.only(bottom: 12),
                                  shape: RoundedRectangleBorder(
                                    borderRadius: BorderRadius.circular(12),
                                    side: BorderSide(color: tokens.borderSubtle),
                                  ),
                                  child: ListTile(
                                    contentPadding: const EdgeInsets.all(12),
                                    leading: CircleAvatar(
                                      backgroundColor: AppColors.ustpNavy.withValues(alpha: 0.1),
                                      child: Text(
                                        user.fullName.isNotEmpty ? user.fullName[0].toUpperCase() : 'U',
                                        style: const TextStyle(
                                          fontFamily: 'Poppins',
                                          fontWeight: FontWeight.bold,
                                          color: AppColors.ustpNavy,
                                        ),
                                      ),
                                    ),
                                    title: Row(
                                      children: [
                                        Expanded(
                                          child: Text(
                                            user.fullName,
                                            style: const TextStyle(
                                              fontFamily: 'Poppins',
                                              fontSize: 14,
                                              fontWeight: FontWeight.bold,
                                              color: AppColors.ustpDark,
                                            ),
                                          ),
                                        ),
                                        _StatusDot(isActive: user.isActive),
                                      ],
                                    ),
                                    subtitle: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        const SizedBox(height: 4),
                                        Text(
                                          user.email,
                                          style: const TextStyle(
                                            fontFamily: 'Instrument Sans',
                                            fontSize: 12,
                                            color: AppColors.ustpMuted,
                                          ),
                                        ),
                                        const SizedBox(height: 8),
                                        Row(
                                          children: [
                                            RoleBadge(roleId: user.roleId),
                                            const SizedBox(width: 8),
                                            Text(
                                              user.officeName,
                                              style: const TextStyle(
                                                fontFamily: 'Instrument Sans',
                                                fontSize: 11,
                                                color: AppColors.ustpMuted,
                                              ),
                                            ),
                                          ],
                                        ),
                                      ],
                                    ),
                                    onTap: () {
                                      _showUserDetail(context, user);
                                    },
                                  ),
                                );
                              },
                            ),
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
      builder: (context) => Padding(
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
            const SizedBox(height: 8),
            _DetailRow(label: 'Full Name', value: user.fullName),
            _DetailRow(label: 'Email', value: user.email),
            _DetailRow(label: 'User Code', value: user.userCode),
            _DetailRow(label: 'Role', value: RoleHelper.getRoleName(user.roleId)),
            _DetailRow(label: 'Office / Unit', value: user.officeName),
            _DetailRow(label: 'Status', value: user.isActive ? 'Active' : 'Inactive'),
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
      ),
    );
  }
}

class _SummaryChip extends StatelessWidget {
  const _SummaryChip({required this.label, required this.color});
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        label,
        style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 11, fontWeight: FontWeight.bold, color: color),
      ),
    );
  }
}

class _StatusDot extends StatelessWidget {
  const _StatusDot({required this.isActive});
  final bool isActive;

  @override
  Widget build(BuildContext context) {
    final color = isActive ? AppColors.success : AppColors.error;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(width: 8, height: 8, decoration: BoxDecoration(color: color, shape: BoxShape.circle)),
        const SizedBox(width: 4),
        Text(
          isActive ? 'Active' : 'Inactive',
          style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 11, color: color, fontWeight: FontWeight.w600),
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
