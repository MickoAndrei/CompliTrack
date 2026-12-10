import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../providers/auth_provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_icons.dart';
import '../../../data/models/department_model.dart';
import '../../../data/repositories/department_repository.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/ustp_app_bar.dart';
import '../admin/admin_notifications_screen.dart';
import 'department_edit_form.dart';

class DepartmentManagementScreen extends StatefulWidget {
  const DepartmentManagementScreen({super.key, this.repository});

  final DepartmentRepository? repository;

  @override
  State<DepartmentManagementScreen> createState() =>
      _DepartmentManagementScreenState();
}

class _DepartmentManagementScreenState
    extends State<DepartmentManagementScreen> {
  late final _departmentsRepository = widget.repository ?? DepartmentRepository();
  bool _isLoading = true;
  Object? _error;
  List<DepartmentModel> _departments = [];

  DepartmentModel? _editingDepartment;
  bool _isCreatingDepartment = false;
  bool get _canManage => context.read<AuthProvider>().roleId == 0;

  @override
  void initState() {
    super.initState();
    _loadDepartments();
  }

  Future<void> _loadDepartments() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final results = await _departmentsRepository.getDepartments();
      if (!mounted) return;
      setState(() {
        _departments = results;
        _isLoading = false;
      });
    } catch (error) {
      if (mounted) {
        setState(() {
          _error = error;
          _isLoading = false;
        });
      }
    }
  }

  void _showDepartmentForm([DepartmentModel? department]) {
    if (!_canManage) return;
    setState(() {
      _editingDepartment = department;
      _isCreatingDepartment = department == null;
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
      body: !canManage || (_editingDepartment == null && !_isCreatingDepartment)
          ? Column(
              children: [
                // Header Controls Row: Campus Dropdown + Add Dept CTA
                Container(
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 14),
                  color: const Color(0xFFF8F9FA),
                  child: Row(
                    children: [
                      // Campus / Scope Dropdown Badge
                      Expanded(
                        child: Container(
                          height: 42,
                          padding: const EdgeInsets.symmetric(
                              horizontal: 12, vertical: 8),
                          decoration: BoxDecoration(
                            color: Colors.white,
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: const Color(0xFFE2E8F0)),
                          ),
                          child: const Row(
                            children: [
                              Expanded(
                                child: Text(
                                  'Assigned organizational scope',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontFamily: 'Inter',
                                    fontSize: 13,
                                    fontWeight: FontWeight.w500,
                                    color: Color(0xFF1E293B),
                                  ),
                                ),
                              ),
                              SizedBox(width: 4),
                              Icon(
                                Icons.arrow_downward,
                                size: 14,
                                color: Color(0xFF64748B),
                              ),
                            ],
                          ),
                        ),
                      ),
                      if (canManage) ...[
                        const SizedBox(width: 8),
                        // Add Dept CTA Button
                        Material(
                          color: const Color(0xFFFBBF24),
                          borderRadius: BorderRadius.circular(10),
                          child: InkWell(
                            onTap: () => _showDepartmentForm(),
                            borderRadius: BorderRadius.circular(10),
                            child: Container(
                              height: 42,
                              padding: const EdgeInsets.symmetric(
                                  horizontal: 12, vertical: 8),
                              child: const Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Icon(
                                    Icons.add,
                                    size: 18,
                                    color: Color(0xFF0F172A),
                                  ),
                                  SizedBox(width: 4),
                                  Text(
                                    'Add Dept',
                                    style: TextStyle(
                                      fontFamily: 'Inter',
                                      fontSize: 13,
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
                    ],
                  ),
                ),

                if (!canManage)
                  const Padding(
                    padding: EdgeInsets.fromLTRB(16, 0, 16, 12),
                    child: Text(
                        'View only. Offices are managed by the Super Admin.'),
                  ),
                // Departments List
                Expanded(
                  child: _isLoading
                      ? const Center(
                          child: CircularProgressIndicator(
                              color: AppColors.ustpNavy),
                        )
                      : _error != null
                          ? _LoadError(
                              error: _error!, onRetry: _loadDepartments)
                          : _departments.isEmpty
                              ? RefreshIndicator(
                                  color: AppColors.ustpNavy,
                                  onRefresh: _loadDepartments,
                                  child: ListView(
                                    physics:
                                        const AlwaysScrollableScrollPhysics(),
                                    children: const [
                                      SizedBox(height: 80),
                                      EmptyState(
                                        title: 'No departments found',
                                        subtitle:
                                            'No departments are available in Assigned organizational scope.',
                                        icon: AppIcons.department,
                                      ),
                                    ],
                                  ),
                                )
                              : RefreshIndicator(
                                  color: AppColors.ustpNavy,
                                  onRefresh: _loadDepartments,
                                  child: ListView.builder(
                                    physics:
                                        const AlwaysScrollableScrollPhysics(),
                                    padding: const EdgeInsets.fromLTRB(
                                        16, 0, 16, 16),
                                    itemCount: _departments.length,
                                    itemBuilder: (context, index) {
                                      final department = _departments[index];
                                      return _DepartmentCard(
                                        department: department,
                                        canManage: canManage,
                                        onEdit: () =>
                                            _showDepartmentForm(department),
                                        onDelete: () =>
                                            _deleteDepartment(department),
                                      );
                                    },
                                  ),
                                ),
                ),
              ],
            )
          : DepartmentEditForm(
              department: _editingDepartment,
              onCancel: () => setState(() {
                _editingDepartment = null;
                _isCreatingDepartment = false;
              }),
              onSaved: () {
                final wasCreating = _isCreatingDepartment;
                setState(() {
                  _editingDepartment = null;
                  _isCreatingDepartment = false;
                });
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(
                      wasCreating
                          ? 'Department created.'
                          : 'Department updated.',
                    ),
                  ),
                );
                _loadDepartments();
              },
            ),
    );
  }
}

class _DepartmentCard extends StatelessWidget {
  const _DepartmentCard({
    required this.department,
    required this.canManage,
    required this.onEdit,
    required this.onDelete,
  });

  final DepartmentModel department;
  final bool canManage;
  final VoidCallback onEdit;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 6),
      padding: const EdgeInsets.fromLTRB(10, 8, 10, 8),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Top Row: Code Badge (Left) & Campus (Right)
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                decoration: BoxDecoration(
                  color: const Color(0xFFFEF3C7),
                  borderRadius: BorderRadius.circular(4),
                ),
                child: Text(
                  department.departmentCode,
                  style: const TextStyle(
                    fontFamily: 'Inter',
                    fontSize: 11,
                    fontWeight: FontWeight.bold,
                    color: Color(0xFF0F172A),
                  ),
                ),
              ),
              Text(
                department.campusName,
                style: const TextStyle(
                  fontFamily: 'Inter',
                  fontSize: 11.5,
                  color: Color(0xFF64748B),
                ),
              ),
            ],
          ),
          const SizedBox(height: 4),

          // Department Name
          Text(
            department.departmentName,
            style: const TextStyle(
              fontFamily: 'Inter',
              fontSize: 13.5,
              fontWeight: FontWeight.bold,
              color: Color(0xFF0F172A),
            ),
          ),
          if (department.collegeName.isNotEmpty) ...[
            const SizedBox(height: 2),
            // College Name
            Text(
              department.collegeName,
              style: const TextStyle(
                fontFamily: 'Inter',
                fontSize: 11,
                color: Color(0xFF64748B),
              ),
            ),
          ],

          if (canManage) ...[
            // Divider Line
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 4),
              child: Divider(
                height: 1,
                thickness: 1,
                color: Color(0xFFF1F5F9),
              ),
            ),

            // Bottom Actions Row (Right aligned: Edit · Delete)
            Row(
              mainAxisAlignment: MainAxisAlignment.end,
              children: [
                GestureDetector(
                  onTap: onEdit,
                  child: const Text(
                    'Edit',
                    style: TextStyle(
                      fontFamily: 'Inter',
                      fontSize: 12,
                      fontWeight: FontWeight.bold,
                      color: Color(0xFF2563EB),
                    ),
                  ),
                ),
                const Padding(
                  padding: EdgeInsets.symmetric(horizontal: 6),
                  child: Text(
                    '·',
                    style: TextStyle(
                      color: Color(0xFF94A3B8),
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                ),
                GestureDetector(
                  onTap: onDelete,
                  child: const Text(
                    'Delete',
                    style: TextStyle(
                      fontFamily: 'Inter',
                      fontSize: 12.5,
                      fontWeight: FontWeight.bold,
                      color: Color(0xFFEF4444),
                    ),
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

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
