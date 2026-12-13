import 'package:flutter/material.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/models/department_model.dart';
import '../../../data/models/user_model.dart';
import '../../../data/repositories/user_repository.dart';

class SuperAdminUserEditForm extends StatefulWidget {
  const SuperAdminUserEditForm({
    super.key,
    required this.user,
    required this.departments,
    this.options,
    required this.onCancel,
    required this.onSaved,
    this.repository,
  });

  final UserModel? user;
  final List<DepartmentModel> departments;
  final Map<String, dynamic>? options;
  final VoidCallback onCancel;
  final VoidCallback onSaved;
  final UserRepository? repository;

  @override
  State<SuperAdminUserEditForm> createState() => _SuperAdminUserEditFormState();
}

class _SuperAdminUserEditFormState extends State<SuperAdminUserEditForm> {
  final _formKey = GlobalKey<FormState>();

  late final UserRepository _userRepository;

  late final TextEditingController _nameController;
  late final TextEditingController _emailController;

  late int _selectedRole;
  String? _selectedDepartment;
  String? _archiveResponsibility;
  String? _archiveCluster;
  late List<String> _archiveCollegeIds;
  late List<String> _archiveUnitIds;
  late List<Map<String, String>> _administrativeScopes;

  String? _orgCampusFilter;
  String? _orgCollegeFilter;

  bool _isSaving = false;
  bool _reviewingUser = false;
  String? _formError;

  // Email validation state
  String? _emailCheckText;
  bool? _emailCheckValid;
  bool _isCheckingEmail = false;

  @override
  void initState() {
    super.initState();
    _userRepository = widget.repository ?? UserRepository();
    _nameController = TextEditingController(text: widget.user?.fullName);
    _emailController = TextEditingController(text: widget.user?.email);
    _selectedRole = widget.user?.roleId ?? 3;
    _selectedDepartment = widget.user?.departmentId ??
        (widget.user == null && widget.departments.isNotEmpty
            ? widget.departments.first.id
            : null);
    _archiveResponsibility = widget.user?.archiveResponsibility;
    _archiveCluster = widget.user?.archiveCluster;
    _archiveCollegeIds = List.from(widget.user?.archiveCollegeIds ?? []);
    _archiveUnitIds = List.from(widget.user?.archiveUnitIds ?? []);
    _administrativeScopes = List.from(
      widget.user?.administrativeScopes.map((s) => Map<String, String>.from(s)) ??
          [],
    );
  }

  @override
  void dispose() {
    _nameController.dispose();
    _emailController.dispose();
    super.dispose();
  }

  bool get _collegeResponsibility => [
        'college_dean',
        'college_secretary',
        'cluster_administrator',
      ].contains(_archiveResponsibility);

  bool get _clusterPosition => _archiveResponsibility == 'cluster_administrator';

  bool get _departmentHeadPosition =>
      _archiveResponsibility == 'department_head';

  String _roleName(int roleId) => switch (roleId) {
        0 => 'Super Admin',
        1 => 'Admin',
        2 => 'Auditor',
        3 => 'Auditee',
        _ => 'Unknown role',
      };

  String _responsibilityName(String? value) => switch (value) {
        'department_head' => 'Department Head',
        'college_dean' => 'College Dean',
        'college_secretary' => 'College Secretary',
        'cluster_administrator' => 'Cluster Administrator',
        'faculty_staff' => 'Faculty / Staff',
        _ => 'Not assigned',
      };

  List<_EditOption> get _roleOptions {
    final roles = widget.user?.roleId == 0 ? [0] : [0, 1, 2, 3];
    return [
      for (final role in roles)
        _EditOption(value: role, label: '$role - ${_roleName(role)}'),
    ];
  }

  List<_EditOption> get _responsibilityOptions {
    final list = widget.options?['responsibilities'] as List<dynamic>? ??
        [
          'department_head',
          'college_dean',
          'college_secretary',
          'cluster_administrator',
          'faculty_staff',
        ];
    return [
      const _EditOption(value: '', label: 'Not assigned'),
      for (final resp in list)
        _EditOption(
          value: resp.toString(),
          label: _responsibilityName(resp.toString()),
        ),
    ];
  }

  List<_EditOption> get _clusterOptions {
    final clusters = widget.options?['clusters'] as List<dynamic>? ?? [];
    return [
      const _EditOption(value: '', label: 'Choose a cluster'),
      for (final cluster in clusters)
        _EditOption(
          value: cluster['id']?.toString() ?? cluster['_id']?.toString() ?? '',
          label: cluster['name']?.toString() ?? '',
        ),
    ];
  }

  List<_EditOption> get _collegeOptions {
    final colleges = widget.options?['colleges'] as List<dynamic>? ?? [];
    return [
      const _EditOption(value: '', label: 'Choose a college'),
      for (final college in colleges)
        _EditOption(
          value: college['_id']?.toString() ?? '',
          label: college['name']?.toString() ?? '',
        ),
    ];
  }

  List<_EditOption> get _campusFilterOptions {
    final campuses = widget.options?['campuses'] as List<dynamic>? ?? [];
    return [
      const _EditOption(value: '', label: 'All campuses'),
      for (final campus in campuses)
        _EditOption(
          value: campus['_id']?.toString() ?? '',
          label: campus['name']?.toString() ?? '',
        ),
    ];
  }

  List<_EditOption> get _collegeFilterOptions {
    final colleges = widget.options?['colleges'] as List<dynamic>? ?? [];
    return [
      const _EditOption(value: '', label: 'All colleges'),
      for (final college in colleges)
        if (_orgCampusFilter == null ||
            _orgCampusFilter!.isEmpty ||
            college['campusId']?.toString() == _orgCampusFilter)
          _EditOption(
            value: college['_id']?.toString() ?? '',
            label: college['name']?.toString() ?? '',
          ),
    ];
  }

  List<_EditOption> get _departmentOptions {
    final optDepartments =
        widget.options?['departments'] as List<dynamic>? ?? [];
    if (optDepartments.isNotEmpty) {
      return [
        const _EditOption(value: '', label: 'Choose home department / office'),
        for (final dept in optDepartments)
          if ((_orgCampusFilter == null ||
                  _orgCampusFilter!.isEmpty ||
                  dept['campusId']?.toString() == _orgCampusFilter) &&
              (_orgCollegeFilter == null ||
                  _orgCollegeFilter!.isEmpty ||
                  dept['collegeId']?.toString() == _orgCollegeFilter))
            _EditOption(
              value: dept['_id']?.toString() ?? '',
              label: dept['name']?.toString() ?? '',
            ),
      ];
    }
    return [
      const _EditOption(value: '', label: 'Choose home department / office'),
      for (final department in widget.departments)
        _EditOption(
          value: department.id,
          label: _departmentLabel(department),
        ),
    ];
  }

  List<_EditOption> get _headUnitOptions {
    final optDepartments =
        widget.options?['departments'] as List<dynamic>? ?? [];
    return [
      const _EditOption(value: '', label: 'Search departments or offices...'),
      for (final dept in optDepartments)
        if (dept['active'] != false)
          _EditOption(
            value: dept['_id']?.toString() ?? '',
            label: dept['name']?.toString() ?? '',
          ),
    ];
  }

  List<_EditOption> get _scopeUnitOptions {
    final optDepartments =
        widget.options?['departments'] as List<dynamic>? ?? [];
    return [
      const _EditOption(value: '', label: 'Search departments or offices'),
      for (final dept in optDepartments)
        if (dept['active'] != false)
          _EditOption(
            value: dept['_id']?.toString() ?? '',
            label: dept['name']?.toString() ?? '',
          ),
    ];
  }

  String _departmentLabel(DepartmentModel department) =>
      department.collegeName.isNotEmpty
          ? '${department.collegeName} - ${department.departmentName}'
          : department.departmentName;

  String? get _selectedDepartmentName {
    if (_selectedDepartment == null || _selectedDepartment!.isEmpty) return null;
    final optDepartments =
        widget.options?['departments'] as List<dynamic>? ?? [];
    for (final dept in optDepartments) {
      if (dept['_id']?.toString() == _selectedDepartment) {
        return dept['name']?.toString();
      }
    }
    for (final department in widget.departments) {
      if (department.id == _selectedDepartment) {
        return _departmentLabel(department);
      }
    }
    return _selectedDepartment;
  }

  String? get _selectedClusterName {
    if (_archiveCluster == null || _archiveCluster!.isEmpty) return null;
    final clusters = widget.options?['clusters'] as List<dynamic>? ?? [];
    for (final cluster in clusters) {
      if ((cluster['id']?.toString() ?? cluster['_id']?.toString()) ==
          _archiveCluster) {
        return cluster['name']?.toString();
      }
    }
    return _archiveCluster;
  }

  String? get _selectedCollegeName {
    if (_archiveCollegeIds.isEmpty) return null;
    final colleges = widget.options?['colleges'] as List<dynamic>? ?? [];
    for (final college in colleges) {
      if (college['_id']?.toString() == _archiveCollegeIds.first) {
        return college['name']?.toString();
      }
    }
    return _archiveCollegeIds.first;
  }

  String? get _selectedHeadUnitName {
    if (_archiveUnitIds.isEmpty) return null;
    final optDepartments =
        widget.options?['departments'] as List<dynamic>? ?? [];
    for (final dept in optDepartments) {
      if (dept['_id']?.toString() == _archiveUnitIds.first) {
        return dept['name']?.toString();
      }
    }
    return _archiveUnitIds.first;
  }

  String? get _selectedCampusFilterName {
    if (_orgCampusFilter == null || _orgCampusFilter!.isEmpty) return null;
    final campuses = widget.options?['campuses'] as List<dynamic>? ?? [];
    for (final c in campuses) {
      if (c['_id']?.toString() == _orgCampusFilter) {
        return c['name']?.toString();
      }
    }
    return _orgCampusFilter;
  }

  String? get _selectedCollegeFilterName {
    if (_orgCollegeFilter == null || _orgCollegeFilter!.isEmpty) return null;
    final colleges = widget.options?['colleges'] as List<dynamic>? ?? [];
    for (final c in colleges) {
      if (c['_id']?.toString() == _orgCollegeFilter) {
        return c['name']?.toString();
      }
    }
    return _orgCollegeFilter;
  }

  Future<void> _checkEmail() async {
    final email = _emailController.text.trim();
    if (email.isEmpty) {
      setState(() {
        _emailCheckText = 'Please enter an email address.';
        _emailCheckValid = false;
      });
      return;
    }
    if (!email.contains('@') || !email.contains('.')) {
      setState(() {
        _emailCheckText = 'Please enter a valid email address.';
        _emailCheckValid = false;
      });
      return;
    }
    if (widget.user != null &&
        email.toLowerCase() == widget.user!.email.toLowerCase()) {
      setState(() {
        _emailCheckText = null;
        _emailCheckValid = true;
      });
      return;
    }

    setState(() {
      _isCheckingEmail = true;
      _emailCheckText = 'Checking email availability...';
      _emailCheckValid = null;
    });

    try {
      final res = await _userRepository.checkEmail(email);
      if (!mounted) return;
      setState(() {
        _isCheckingEmail = false;
        _emailCheckText =
            res['message']?.toString() ?? 'Email is available for registration.';
        _emailCheckValid = true;
      });
    } catch (err) {
      if (!mounted) return;
      String msg = 'Email already registered';
      if (err.toString().contains('422')) {
        msg = 'Invalid email format';
      }
      setState(() {
        _isCheckingEmail = false;
        _emailCheckText = msg;
        _emailCheckValid = false;
      });
    }
  }

  Future<void> _showSearchablePicker({
    required String title,
    required List<_EditOption> options,
    required Object? selectedValue,
    required ValueChanged<_EditOption> onSelected,
    String placeholder = 'Search options...',
  }) async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (context) {
        String query = '';
        return StatefulBuilder(
          builder: (context, setPickerState) {
            final filtered = options.where((opt) {
              if (opt.value.toString().isEmpty) return true;
              if (query.trim().isEmpty) return true;
              final q = query.trim().toLowerCase();
              return opt.label.toLowerCase().contains(q);
            }).toList();

            return Container(
              constraints: BoxConstraints(
                maxHeight: MediaQuery.of(context).size.height * 0.75,
              ),
              decoration: const BoxDecoration(
                color: AppColors.ustpWhite,
                borderRadius: BorderRadius.vertical(top: Radius.circular(16)),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                    decoration: const BoxDecoration(
                      border: Border(bottom: BorderSide(color: Color(0xFFE4EAF1))),
                    ),
                    child: Column(
                      children: [
                        Container(
                          width: 36,
                          height: 4,
                          decoration: BoxDecoration(
                            color: const Color(0xFFCBD5E1),
                            borderRadius: BorderRadius.circular(2),
                          ),
                        ),
                        const SizedBox(height: 12),
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                title,
                                style: const TextStyle(
                                  color: AppColors.ustpNavy,
                                  fontSize: 15,
                                  fontWeight: FontWeight.bold,
                                ),
                              ),
                            ),
                            IconButton(
                              onPressed: () => Navigator.pop(context),
                              icon: const Icon(Icons.close, color: AppColors.ustpMuted, size: 20),
                              visualDensity: VisualDensity.compact,
                              padding: EdgeInsets.zero,
                              constraints: const BoxConstraints.tightFor(width: 32, height: 32),
                            ),
                          ],
                        ),
                        if (options.length > 5) ...[
                          const SizedBox(height: 8),
                          TextField(
                            autofocus: false,
                            onChanged: (val) => setPickerState(() => query = val),
                            decoration: InputDecoration(
                              hintText: placeholder,
                              prefixIcon: const Icon(Icons.search, size: 18, color: AppColors.ustpMuted),
                              isDense: true,
                              contentPadding: const EdgeInsets.symmetric(vertical: 8, horizontal: 10),
                              filled: true,
                              fillColor: AppColors.ustpLight,
                              border: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(8),
                                borderSide: const BorderSide(color: Color(0xFFDCE4EF)),
                              ),
                              enabledBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(8),
                                borderSide: const BorderSide(color: Color(0xFFDCE4EF)),
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                  Flexible(
                    child: filtered.isEmpty
                        ? const Padding(
                            padding: EdgeInsets.all(24),
                            child: Text(
                              'No matching options found.',
                              style: TextStyle(color: AppColors.ustpMuted, fontSize: 13),
                            ),
                          )
                        : ListView.separated(
                            shrinkWrap: true,
                            padding: const EdgeInsets.symmetric(vertical: 6),
                            itemCount: filtered.length,
                            separatorBuilder: (_, __) => const Divider(height: 1, color: Color(0xFFF1F5F9)),
                            itemBuilder: (context, index) {
                              final option = filtered[index];
                              final isSelected = option.value == selectedValue;
                              return InkWell(
                                onTap: () {
                                  Navigator.pop(context);
                                  onSelected(option);
                                },
                                child: Container(
                                  constraints: const BoxConstraints(minHeight: 48),
                                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                                  color: isSelected ? const Color(0xFFEAF3FF) : Colors.transparent,
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          option.label,
                                          style: TextStyle(
                                            color: isSelected ? AppColors.ustpNavy : AppColors.ustpDark,
                                            fontWeight: isSelected ? FontWeight.bold : FontWeight.normal,
                                            fontSize: 13,
                                          ),
                                        ),
                                      ),
                                      if (isSelected)
                                        const Icon(
                                          Icons.check_circle,
                                          color: AppColors.ustpNavy,
                                          size: 18,
                                        ),
                                    ],
                                  ),
                                ),
                              );
                            },
                          ),
                  ),
                ],
              ),
            );
          },
        );
      },
    );
  }

  void _handleOptionSelect(String groupType, _EditOption option) {
    _formError = null;
    switch (groupType) {
      case 'responsibility':
        _archiveResponsibility =
            option.value.toString().isEmpty ? null : option.value.toString();
        _archiveUnitIds = [];
        _archiveCollegeIds = [];
        _archiveCluster = null;
        break;
      case 'cluster':
        _archiveCluster =
            option.value.toString().isEmpty ? null : option.value.toString();
        break;
      case 'college':
        if (option.value.toString().isNotEmpty) {
          _archiveCollegeIds = [option.value.toString()];
        } else {
          _archiveCollegeIds = [];
        }
        break;
      case 'headUnit':
        if (option.value.toString().isNotEmpty) {
          _archiveUnitIds = [option.value.toString()];
          if (widget.user == null && _selectedRole != 2) {
            _selectedDepartment = option.value.toString();
          }
        } else {
          _archiveUnitIds = [];
        }
        break;
      case 'campusFilter':
        _orgCampusFilter =
            option.value.toString().isEmpty ? null : option.value.toString();
        _orgCollegeFilter = null;
        _selectedDepartment = null;
        break;
      case 'collegeFilter':
        _orgCollegeFilter =
            option.value.toString().isEmpty ? null : option.value.toString();
        _selectedDepartment = null;
        break;
      case 'department':
        _selectedDepartment =
            option.value.toString().isEmpty ? null : option.value.toString();
        break;
      case 'scopeUnit':
        final val = option.value.toString();
        if (val.isNotEmpty &&
            !_administrativeScopes
                .any((s) => s['level'] == 'unit' && s['organizationId'] == val)) {
          _administrativeScopes.add({'level': 'unit', 'organizationId': val});
        }
        break;
      case 'role':
        if (option.value is int) {
          _selectedRole = option.value as int;
        }
        break;
    }
  }

  Future<void> _reviewUser() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;

    if (_clusterPosition &&
        (_archiveCluster == null || _archiveCluster!.isEmpty)) {
      setState(() => _formError = 'Please select an IQA Cluster.');
      return;
    }

    if (_collegeResponsibility &&
        !_clusterPosition &&
        _archiveCollegeIds.isEmpty) {
      setState(() => _formError = 'Please select a College.');
      return;
    }

    if (_departmentHeadPosition && _archiveUnitIds.isEmpty) {
      setState(() => _formError = 'Please select a Department / Office.');
      return;
    }

    if (widget.user == null && _emailCheckValid == false) {
      await _checkEmail();
      if (_emailCheckValid == false) return;
    }

    setState(() {
      _formError = null;
      _reviewingUser = true;
    });
  }

  Future<void> _save() async {
    setState(() {
      _isSaving = true;
      _formError = null;
    });

    final String? finalCluster = _clusterPosition ? _archiveCluster : null;
    final List<String> finalCollegeIds =
        (_collegeResponsibility && !_clusterPosition) ? _archiveCollegeIds : [];
    final List<String> finalUnitIds =
        _departmentHeadPosition ? _archiveUnitIds : [];
    final List<Map<String, String>> finalScopes =
        (_selectedRole == 1 && !_clusterPosition) ? _administrativeScopes : [];

    try {
      if (widget.user == null) {
        await _userRepository.createUser(
          fullName: _nameController.text.trim(),
          email: _emailController.text.trim(),
          roleId: _selectedRole,
          departmentId: _selectedDepartment,
          archiveResponsibility: _archiveResponsibility,
          archiveUnitIds: finalUnitIds,
          archiveCollegeIds: finalCollegeIds,
          archiveCluster: finalCluster,
          administrativeScopes: finalScopes,
        );
      } else {
        await _userRepository.updateUser(
          widget.user!.id,
          fullName: _nameController.text.trim(),
          email: _emailController.text.trim(),
          roleId: _selectedRole,
          departmentId: _selectedDepartment,
          archiveResponsibility: _archiveResponsibility,
          archiveUnitIds: finalUnitIds,
          archiveCollegeIds: finalCollegeIds,
          archiveCluster: finalCluster,
          administrativeScopes: finalScopes,
        );
      }
      if (mounted) widget.onSaved();
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _isSaving = false;
        _formError = 'Could not save user: $error';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        // Header
        Container(
          height: 56,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          color: AppColors.ustpWhite,
          child: Row(
            children: [
              Expanded(
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'USER ACCOUNT',
                      style: TextStyle(
                        color: AppColors.ustpMuted,
                        fontSize: 10,
                        fontWeight: FontWeight.bold,
                        letterSpacing: 0.8,
                      ),
                    ),
                    Text(
                      widget.user == null
                          ? 'Create User'
                          : 'Edit User',
                      style: const TextStyle(
                        color: AppColors.ustpDark,
                        fontFamily: 'Poppins',
                        fontWeight: FontWeight.bold,
                        fontSize: 16,
                      ),
                    ),
                  ],
                ),
              ),
              IconButton(
                onPressed: _isSaving ? null : widget.onCancel,
                padding: EdgeInsets.zero,
                visualDensity: VisualDensity.compact,
                constraints:
                    const BoxConstraints.tightFor(width: 32, height: 32),
                icon: const Icon(
                  Icons.close,
                  color: AppColors.ustpMuted,
                  size: 20,
                ),
              ),
            ],
          ),
        ),
        const Divider(height: 1, color: Color(0xFFE4EAF1)),
        Expanded(
          child: Container(
            color: AppColors.ustpLight,
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(16),
              child: _reviewingUser ? _buildReviewContent() : _buildFormContent(),
            ),
          ),
        ),
        // Footer
        Container(
          height: 68,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          decoration: const BoxDecoration(
            color: AppColors.ustpWhite,
            border: Border(top: BorderSide(color: Color(0xFFE4EAF1))),
          ),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.end,
            children: [
              TextButton(
                onPressed: _isSaving
                    ? null
                    : () {
                        if (_reviewingUser) {
                          setState(() => _reviewingUser = false);
                        } else {
                          widget.onCancel();
                        }
                      },
                style: TextButton.styleFrom(
                  backgroundColor: AppColors.ustpLight,
                  foregroundColor: AppColors.ustpDark,
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(8),
                  ),
                ),
                child: Text(_reviewingUser ? 'Back to edit' : 'Cancel'),
              ),
              const SizedBox(width: 10),
              ElevatedButton(
                onPressed: _isSaving
                    ? null
                    : (_reviewingUser ? _save : _reviewUser),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.ustpGold,
                  foregroundColor: AppColors.ustpDark,
                  elevation: 0,
                  padding: const EdgeInsets.symmetric(horizontal: 18),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(8),
                  ),
                ),
                child: Text(
                  _isSaving
                      ? 'Saving...'
                      : (_reviewingUser
                          ? (widget.user == null
                              ? 'Create User'
                              : 'Save Changes')
                          : 'Review Account'),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildFormContent() {
    return Form(
      key: _formKey,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            '* Required field',
            style: TextStyle(
              color: AppColors.error,
              fontSize: 11,
              fontWeight: FontWeight.w500,
            ),
          ),
          const SizedBox(height: 12),

          // Account Information Fieldset
          _buildSectionHeader('Account Information'),
          const SizedBox(height: 10),
          _EditTextField(
            controller: _nameController,
            label: 'Full Name',
            isRequired: true,
            validator: _requiredValidator,
          ),
          const SizedBox(height: 14),
          _EditTextField(
            controller: _emailController,
            label: 'Email Address',
            isRequired: true,
            keyboardType: TextInputType.emailAddress,
            onChanged: (_) {
              if (_emailCheckText != null) {
                setState(() {
                  _emailCheckText = null;
                  _emailCheckValid = null;
                });
              }
            },
            onBlur: _checkEmail,
            validator: (value) {
              final required = _requiredValidator(value);
              if (required != null) return required;
              if (!value!.contains('@') || !value.contains('.')) {
                return 'Enter a valid email address.';
              }
              if (_emailCheckValid == false) {
                return _emailCheckText ?? 'Email address is unavailable.';
              }
              return null;
            },
          ),
          if (_isCheckingEmail || _emailCheckText != null) ...[
            const SizedBox(height: 4),
            Row(
              children: [
                if (_isCheckingEmail)
                  const SizedBox(
                    width: 12,
                    height: 12,
                    child: CircularProgressIndicator(
                      strokeWidth: 2,
                      color: AppColors.ustpNavy,
                    ),
                  )
                else
                  Icon(
                    _emailCheckValid == true
                        ? Icons.check_circle_outline
                        : Icons.error_outline,
                    size: 14,
                    color: _emailCheckValid == true
                        ? AppColors.success
                        : AppColors.error,
                  ),
                const SizedBox(width: 5),
                Expanded(
                  child: Text(
                    _emailCheckText ?? '',
                    style: TextStyle(
                      color: _emailCheckValid == true
                          ? AppColors.success
                          : (_emailCheckValid == false
                              ? AppColors.error
                              : AppColors.ustpMuted),
                      fontSize: 11,
                    ),
                  ),
                ),
              ],
            ),
          ],
          if (widget.user?.userCode != null) ...[
            const SizedBox(height: 6),
            Text(
              'User code: ${widget.user!.userCode}',
              style: const TextStyle(
                color: AppColors.ustpMuted,
                fontSize: 12,
              ),
            ),
          ],
          const SizedBox(height: 20),

          // Organizational Affiliation Fieldset
          _buildSectionHeader('Organizational Affiliation'),
          const SizedBox(height: 10),
          _EditSelectionField(
            label: 'Position',
            value: _responsibilityName(_archiveResponsibility),
            hint: 'Select a position to show its relevant organizational fields.',
            onTap: () => _showSearchablePicker(
              title: 'Select Position',
              options: _responsibilityOptions,
              selectedValue: _archiveResponsibility ?? '',
              onSelected: (option) => setState(() {
                _handleOptionSelect('responsibility', option);
              }),
            ),
          ),
          const SizedBox(height: 14),

          if (_clusterPosition) ...[
            _EditSelectionField(
              label: 'IQA Cluster',
              isRequired: true,
              value: _selectedClusterName,
              placeholder: 'Choose a cluster',
              onTap: () => _showSearchablePicker(
                title: 'Select IQA Cluster',
                options: _clusterOptions,
                selectedValue: _archiveCluster ?? '',
                placeholder: 'Search clusters...',
                onSelected: (option) => setState(() {
                  _handleOptionSelect('cluster', option);
                }),
              ),
            ),
            const SizedBox(height: 14),
          ],

          if (_collegeResponsibility && !_clusterPosition) ...[
            _EditSelectionField(
              label: 'College',
              isRequired: true,
              value: _selectedCollegeName,
              placeholder: 'Choose a college',
              hint:
                  'College-level positions apply to the selected college, not an individual department.',
              onTap: () => _showSearchablePicker(
                title: 'Select College',
                options: _collegeOptions,
                selectedValue: _archiveCollegeIds.isNotEmpty
                    ? _archiveCollegeIds.first
                    : '',
                placeholder: 'Search colleges...',
                onSelected: (option) => setState(() {
                  _handleOptionSelect('college', option);
                }),
              ),
            ),
            const SizedBox(height: 14),
          ],

          if (_departmentHeadPosition) ...[
            _EditSelectionField(
              label: 'Department / Office',
              isRequired: true,
              value: _selectedHeadUnitName,
              placeholder: 'Search departments or offices...',
              onTap: () => _showSearchablePicker(
                title: 'Select Department / Office',
                options: _headUnitOptions,
                selectedValue: _archiveUnitIds.isNotEmpty
                    ? _archiveUnitIds.first
                    : '',
                placeholder: 'Search departments or offices...',
                onSelected: (option) => setState(() {
                  _handleOptionSelect('headUnit', option);
                }),
              ),
            ),
            const SizedBox(height: 14),
          ],

          if (_selectedRole == 2 ||
              (!_collegeResponsibility && !_departmentHeadPosition)) ...[
            _EditSelectionField(
              label: 'Campus (Filter)',
              value: _selectedCampusFilterName,
              placeholder: 'All campuses',
              onTap: () => _showSearchablePicker(
                title: 'Filter by Campus',
                options: _campusFilterOptions,
                selectedValue: _orgCampusFilter ?? '',
                placeholder: 'Search campuses...',
                onSelected: (option) => setState(() {
                  _handleOptionSelect('campusFilter', option);
                }),
              ),
            ),
            const SizedBox(height: 14),
            _EditSelectionField(
              label: 'College (Filter)',
              value: _selectedCollegeFilterName,
              placeholder: 'All colleges',
              onTap: () => _showSearchablePicker(
                title: 'Filter by College',
                options: _collegeFilterOptions,
                selectedValue: _orgCollegeFilter ?? '',
                placeholder: 'Search colleges...',
                onSelected: (option) => setState(() {
                  _handleOptionSelect('collegeFilter', option);
                }),
              ),
            ),
            const SizedBox(height: 14),
            _EditSelectionField(
              label: 'Home Department / Office',
              isRequired: !_collegeResponsibility &&
                  !_departmentHeadPosition &&
                  _selectedRole != 0,
              value: _selectedDepartmentName,
              placeholder: 'Choose home department / office',
              onTap: () => _showSearchablePicker(
                title: 'Select Home Department / Office',
                options: _departmentOptions,
                selectedValue: _selectedDepartment ?? '',
                placeholder: 'Search home department or office...',
                onSelected: (option) => setState(() {
                  _handleOptionSelect('department', option);
                }),
              ),
            ),
            const SizedBox(height: 14),
          ],
          const SizedBox(height: 6),

          // Account Access / Security and Permissions Fieldset
          _buildSectionHeader('Account Access'),
          const SizedBox(height: 10),
          _EditSelectionField(
            label: 'Primary Account Role',
            isRequired: true,
            value: _roleName(_selectedRole),
            onTap: () {
              if (widget.user?.roleId == 0 ||
                  (widget.user?.isAuditTeamLeader ?? false)) {
                return; // Locked
              }
              _showSearchablePicker(
                title: 'Select Primary Account Role',
                options: _roleOptions,
                selectedValue: _selectedRole,
                onSelected: (option) => setState(() {
                  _handleOptionSelect('role', option);
                }),
              );
            },
          ),
          if (widget.user?.roleId == 0 ||
              (widget.user?.isAuditTeamLeader ?? false))
            const Padding(
              padding: EdgeInsets.only(top: 4),
              child: Text(
                'Locked to preserve system role authority.',
                style: TextStyle(color: AppColors.ustpMuted, fontSize: 11),
              ),
            ),
          const SizedBox(height: 14),

          if (_selectedRole == 2) ...[
            Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: const Color(0xFFEAF3FF),
                borderRadius: BorderRadius.circular(8),
                border: const Border(
                  left: BorderSide(color: AppColors.info, width: 3),
                ),
              ),
              child: const Text(
                'Auditors receive access only to explicitly assigned audits and permitted evidence.',
                style: TextStyle(color: AppColors.info, fontSize: 11),
              ),
            ),
            const SizedBox(height: 14),
          ],

          // Administrative Access Fieldset (For Admin role)
          if (_selectedRole == 1 && !_clusterPosition) ...[
            _buildSectionHeader('Administrative Access'),
            const SizedBox(height: 6),
            const Text(
              'Authorized administrative scope',
              style: TextStyle(
                color: AppColors.ustpNavy,
                fontSize: 12,
                fontWeight: FontWeight.bold,
              ),
            ),
            const SizedBox(height: 4),
            const Text(
              'Select the organizations this administrator manages. Audit-plan approval remains a separate permission.',
              style: TextStyle(color: AppColors.ustpMuted, fontSize: 11),
            ),
            const SizedBox(height: 10),
            _EditSelectionField(
              label: 'Add Department / Office to Scope',
              value: 'Search departments or offices',
              onTap: () => _showSearchablePicker(
                title: 'Add Administrative Scope',
                options: _scopeUnitOptions,
                selectedValue: '',
                placeholder: 'Search departments or offices...',
                onSelected: (option) => setState(() {
                  _handleOptionSelect('scopeUnit', option);
                }),
              ),
            ),
            const SizedBox(height: 8),
            Text(
              '${_administrativeScopes.length} selected',
              style: const TextStyle(
                color: AppColors.ustpMuted,
                fontSize: 11,
              ),
            ),
            const SizedBox(height: 6),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: [
                for (int i = 0; i < _administrativeScopes.length; i++)
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 6,
                    ),
                    decoration: BoxDecoration(
                      color: AppColors.ustpWhite,
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: const Color(0xFFDCE4EF)),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          _getDepartmentName(
                            _administrativeScopes[i]['organizationId'] ?? '',
                          ),
                          style: const TextStyle(
                            color: AppColors.ustpDark,
                            fontSize: 12,
                          ),
                        ),
                        const SizedBox(width: 6),
                        GestureDetector(
                          onTap: () {
                            setState(() {
                              _administrativeScopes.removeAt(i);
                            });
                          },
                          child: const Icon(
                            Icons.close,
                            size: 14,
                            color: AppColors.ustpMuted,
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 16),
          ],

          if (widget.user == null)
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: const Color(0xFFFFF8E6),
                borderRadius: BorderRadius.circular(8),
                border: Border.all(color: const Color(0xFFFFE0B2)),
              ),
              child: const Row(
                children: [
                  Icon(
                    Icons.mark_email_read_outlined,
                    color: Color(0xFFE65100),
                    size: 18,
                  ),
                  SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'An account activation link valid for 24 hours will be emailed to the user.',
                      style: TextStyle(
                        color: Color(0xFFE65100),
                        fontSize: 11,
                        height: 1.3,
                      ),
                    ),
                  ),
                ],
              ),
            ),

          if (_formError != null)
            Padding(
              padding: const EdgeInsets.only(top: 12),
              child: Container(
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: const Color(0xFFFFEBEE),
                  borderRadius: BorderRadius.circular(6),
                ),
                child: Text(
                  _formError!,
                  style: const TextStyle(
                    color: AppColors.error,
                    fontSize: 12,
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _buildReviewContent() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text(
          'Review Account',
          style: TextStyle(
            color: AppColors.ustpNavy,
            fontSize: 16,
            fontWeight: FontWeight.bold,
          ),
        ),
        const SizedBox(height: 4),
        const Text(
          'Please confirm the details below before creating or updating the user account.',
          style: TextStyle(color: AppColors.ustpMuted, fontSize: 12),
        ),
        const SizedBox(height: 16),
        Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: AppColors.ustpWhite,
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: const Color(0xFFDCE4EF)),
          ),
          child: Column(
            children: [
              _buildReviewRow('Full name', _nameController.text.trim()),
              const Divider(height: 16),
              _buildReviewRow('Email', _emailController.text.trim()),
              const Divider(height: 16),
              _buildReviewRow('Account role', _roleName(_selectedRole)),
              const Divider(height: 16),
              _buildReviewRow('Account status', 'Active'),
              if (_clusterPosition) ...[
                const Divider(height: 16),
                _buildReviewRow(
                  'IQA Cluster',
                  _selectedClusterName ?? 'Not selected',
                ),
              ],
              if (_collegeResponsibility && !_clusterPosition) ...[
                const Divider(height: 16),
                _buildReviewRow(
                  'College',
                  _selectedCollegeName ?? 'Not selected',
                ),
              ],
              if (_departmentHeadPosition) ...[
                const Divider(height: 16),
                _buildReviewRow(
                  'Department / Office',
                  _selectedHeadUnitName ?? 'Not selected',
                ),
              ],
              if (!_collegeResponsibility && !_departmentHeadPosition) ...[
                const Divider(height: 16),
                _buildReviewRow(
                  'Home department / office',
                  _selectedDepartmentName ?? 'Not selected',
                ),
              ],
              if (_selectedRole == 1 && !_clusterPosition) ...[
                const Divider(height: 16),
                _buildReviewRow(
                  'Administrative scopes',
                  '${_administrativeScopes.length} selected',
                ),
              ],
            ],
          ),
        ),
        if (_selectedRole == 1) ...[
          const SizedBox(height: 14),
          const Text(
            'Plan preparation currently depends on an active Admin account and resolved administrative scope. Administrative scope does not grant plan approval.',
            style: TextStyle(
              color: AppColors.ustpMuted,
              fontSize: 11,
              height: 1.3,
            ),
          ),
        ],
        if (_formError != null)
          Padding(
            padding: const EdgeInsets.only(top: 14),
            child: Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: const Color(0xFFFFEBEE),
                borderRadius: BorderRadius.circular(6),
              ),
              child: Text(
                _formError!,
                style: const TextStyle(
                  color: AppColors.error,
                  fontSize: 12,
                ),
              ),
            ),
          ),
      ],
    );
  }

  Widget _buildReviewRow(String label, String value) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 130,
          child: Text(
            label,
            style: const TextStyle(
              color: AppColors.ustpMuted,
              fontSize: 12,
              fontWeight: FontWeight.w500,
            ),
          ),
        ),
        Expanded(
          child: Text(
            value,
            style: const TextStyle(
              color: AppColors.ustpDark,
              fontSize: 13,
              fontWeight: FontWeight.w600,
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildSectionHeader(String title) {
    return Text(
      title,
      style: const TextStyle(
        color: AppColors.ustpNavy,
        fontSize: 14,
        fontWeight: FontWeight.bold,
      ),
    );
  }

  String _getDepartmentName(String id) {
    for (final dept in widget.departments) {
      if (dept.id == id) return _departmentLabel(dept);
    }
    final optDepartments =
        widget.options?['departments'] as List<dynamic>? ?? [];
    for (final dept in optDepartments) {
      if (dept['_id']?.toString() == id) {
        return dept['name']?.toString() ?? id;
      }
    }
    return id;
  }

  String? _requiredValidator(String? value) =>
      value == null || value.trim().isEmpty ? 'This field is required.' : null;
}

class _EditOption {
  const _EditOption({required this.value, required this.label});

  final Object value;
  final String label;
}

class _EditTextField extends StatelessWidget {
  const _EditTextField({
    required this.controller,
    required this.label,
    this.isRequired = false,
    this.keyboardType,
    this.validator,
    this.onChanged,
    this.onBlur,
  });

  final TextEditingController controller;
  final String label;
  final bool isRequired;
  final TextInputType? keyboardType;
  final FormFieldValidator<String>? validator;
  final ValueChanged<String>? onChanged;
  final VoidCallback? onBlur;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _EditFieldLabel(label, isRequired: isRequired),
        const SizedBox(height: 6),
        Focus(
          onFocusChange: (hasFocus) {
            if (!hasFocus && onBlur != null) {
              onBlur!();
            }
          },
          child: TextFormField(
            controller: controller,
            keyboardType: keyboardType,
            validator: validator,
            onChanged: onChanged,
            style: const TextStyle(
              color: AppColors.ustpDark,
              fontSize: 13,
            ),
            decoration: _editFieldDecoration(),
          ),
        ),
      ],
    );
  }
}

class _EditSelectionField extends StatelessWidget {
  const _EditSelectionField({
    required this.label,
    required this.value,
    required this.onTap,
    this.isRequired = false,
    this.placeholder,
    this.hint,
  });

  final String label;
  final bool isRequired;
  final String? value;
  final String? placeholder;
  final String? hint;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (label.isNotEmpty) ...[
          _EditFieldLabel(label, isRequired: isRequired),
          const SizedBox(height: 6),
        ],
        Material(
          color: AppColors.ustpWhite,
          borderRadius: BorderRadius.circular(8),
          child: InkWell(
            onTap: onTap,
            borderRadius: BorderRadius.circular(8),
            child: Container(
              height: 41,
              padding: const EdgeInsets.symmetric(horizontal: 11),
              decoration: BoxDecoration(
                color: AppColors.ustpWhite,
                borderRadius: BorderRadius.circular(8),
                border: Border.all(color: const Color(0xFFDCE4EF)),
              ),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      value ?? placeholder ?? '',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        color: value == null || value!.isEmpty
                            ? AppColors.ustpMuted
                            : AppColors.ustpDark,
                        fontSize: 13,
                      ),
                    ),
                  ),
                  const Icon(
                    Icons.keyboard_arrow_down_rounded,
                    color: AppColors.ustpNavy,
                    size: 21,
                  ),
                ],
              ),
            ),
          ),
        ),
        if (hint != null) ...[
          const SizedBox(height: 4),
          Text(
            hint!,
            style: const TextStyle(
              color: AppColors.ustpMuted,
              fontSize: 11,
            ),
          ),
        ],
      ],
    );
  }
}

class _EditFieldLabel extends StatelessWidget {
  const _EditFieldLabel(this.label, {this.isRequired = false});

  final String label;
  final bool isRequired;

  @override
  Widget build(BuildContext context) {
    return RichText(
      text: TextSpan(
        text: label,
        style: const TextStyle(
          color: AppColors.ustpDark,
          fontSize: 12,
          fontWeight: FontWeight.w600,
        ),
        children: [
          if (isRequired)
            const TextSpan(
              text: ' *',
              style: TextStyle(
                color: AppColors.error,
                fontWeight: FontWeight.bold,
              ),
            ),
        ],
      ),
    );
  }
}

InputDecoration _editFieldDecoration() => InputDecoration(
      isDense: true,
      filled: true,
      fillColor: AppColors.ustpWhite,
      contentPadding: const EdgeInsets.symmetric(horizontal: 11, vertical: 9),
      errorStyle: const TextStyle(fontSize: 10, height: 1),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(8),
        borderSide: const BorderSide(color: Color(0xFFDCE4EF)),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(8),
        borderSide: const BorderSide(color: Color(0xFFDCE4EF)),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(8),
        borderSide: const BorderSide(color: AppColors.ustpNavy),
      ),
      errorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(8),
        borderSide: const BorderSide(color: AppColors.error),
      ),
      focusedErrorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(8),
        borderSide: const BorderSide(color: AppColors.error),
      ),
    );
