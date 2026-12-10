import 'package:flutter/material.dart';
import 'package:dio/dio.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/models/department_model.dart';
import '../../../data/repositories/department_repository.dart';

class DepartmentEditForm extends StatefulWidget {
  const DepartmentEditForm({
    super.key,
    this.department,
    required this.onCancel,
    required this.onSaved,
    this.repository,
  });

  final DepartmentModel? department;
  final VoidCallback onCancel;
  final VoidCallback onSaved;
  final DepartmentRepository? repository;

  @override
  State<DepartmentEditForm> createState() => _DepartmentEditFormState();
}

class _DepartmentEditFormState extends State<DepartmentEditForm> {
  final _formKey = GlobalKey<FormState>();

  late final TextEditingController _codeController;
  late final TextEditingController _nameController;

  late String _selectedCampus;
  late String _selectedCollege;
  late final String _initialCampus;
  late final String _initialCollege;

  bool _isSaving = false;
  String? _formError;

  Map<String, Map<String, String>> _campusColleges = {};
  List<String> get _campuses => _campusColleges.keys.toList();

  Future<void> _loadCatalog() async {
    try {
      final catalog = await (widget.repository ?? DepartmentRepository()).getOrganizationCatalog();
      if (!mounted) return;
      setState(() {
        _campusColleges = catalog;
        if (_selectedCampus.isEmpty && catalog.isNotEmpty) {
          _selectedCampus = catalog.keys.first;
          _selectedCollege = catalog[_selectedCampus]!.keys.first;
        }
      });
    } catch (_) {
      if (mounted) setState(() => _formError = 'Could not load the organizational registry. Reopen this form to retry.');
    }
  }

  @override
  void initState() {
    super.initState();
    _codeController =
        TextEditingController(text: widget.department?.departmentCode);
    _nameController =
        TextEditingController(text: widget.department?.departmentName);
    _selectedCampus = (widget.department?.campusName ?? '')
        .replaceFirst(RegExp(r'^USTP\s+', caseSensitive: false), '')
        .replaceFirst(RegExp(r'\s+Campus$', caseSensitive: false), '');
    _selectedCollege = widget.department?.collegeName ?? '';
    _initialCampus = _selectedCampus;
    _initialCollege = _selectedCollege;
    _loadCatalog();
  }

  @override
  void dispose() {
    _codeController.dispose();
    _nameController.dispose();
    super.dispose();
  }

  List<_EditOption> get _campusOptions => [
        for (final campus in _campuses)
          _EditOption(value: campus, label: 'USTP $campus'),
      ];

  List<_EditOption> get _collegeOptions {
    final map = _campusColleges[_selectedCampus];
    if (map == null || map.isEmpty) {
      return [
        const _EditOption(value: '', label: 'No configured college or office'),
      ];
    }
    return [
      const _EditOption(value: '', label: 'Select a college'),
      for (final entry in map.entries)
        _EditOption(value: entry.key, label: entry.value),
    ];
  }

  bool get _hasCollegeOptions {
    final map = _campusColleges[_selectedCampus];
    return map != null && map.isNotEmpty;
  }

  String? get _selectedCollegeDisplayLabel {
    if (_selectedCollege.isNotEmpty && !_hasCollegeOptions) return _selectedCollege;
    if (!_hasCollegeOptions) return 'No configured college or office';
    if (_selectedCollege.isEmpty) return 'Select a college';
    final map = _campusColleges[_selectedCampus];
    if (map != null && map.containsKey(_selectedCollege)) {
      return map[_selectedCollege];
    }
    return _selectedCollege;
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

  Future<void> _save() async {
    if (_isSaving) return;
    if (widget.department == null && (!_hasCollegeOptions || _selectedCollege.isEmpty)) {
      setState(() => _formError = 'Select a configured campus and organization.');
      return;
    }
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (_hasCollegeOptions && _selectedCollege.isEmpty) {
      setState(() => _formError = 'Select a college for this campus.');
      return;
    }

    setState(() {
      _isSaving = true;
      _formError = null;
    });

    try {
      final repo = widget.repository ?? DepartmentRepository();
      if (widget.department == null) {
        await repo.createDepartment(
          departmentCode: _codeController.text.trim(),
          departmentName: _nameController.text.trim(),
          collegeName: _selectedCollege,
          campusName: _selectedCampus,
        );
      } else {
        final assignmentChanged = _selectedCampus != _initialCampus ||
            _selectedCollege != _initialCollege;
        await repo.updateDepartment(
          widget.department!.id,
          departmentName: _nameController.text.trim(),
          collegeName: assignmentChanged ? _selectedCollege : null,
          campusName: assignmentChanged ? _selectedCampus : null,
        );
      }
      if (mounted) widget.onSaved();
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _isSaving = false;
        final data = error is DioException ? error.response?.data : null;
        _formError = data is Map && data['message'] is String
            ? data['message'] as String
            : 'Could not save department. Please try again.';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, result) {
        if (didPop || _isSaving) return;
        widget.onCancel();
      },
      child: Column(
      children: [
        // Header
        Container(
          height: 56,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          color: AppColors.ustpWhite,
          child: Row(
            children: [
              Expanded(
                child: Text(
                  widget.department == null
                      ? 'Add Department'
                      : 'Edit Department',
                  style: const TextStyle(
                    color: AppColors.ustpDark,
                    fontFamily: 'Poppins',
                    fontWeight: FontWeight.bold,
                    fontSize: 16,
                  ),
                ),
              ),
              IconButton(
                onPressed: _isSaving ? null : widget.onCancel,
                padding: EdgeInsets.zero,
                visualDensity: VisualDensity.compact,
                constraints: const BoxConstraints.tightFor(
                    width: 32, height: 32),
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
        // Body
        Expanded(
          child: Container(
            color: AppColors.ustpLight,
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(16),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    // Department Details
                    const Text(
                      'Department Details',
                      style: TextStyle(
                        color: AppColors.ustpNavy,
                        fontSize: 14,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                    const SizedBox(height: 10),
                    _EditTextField(
                      controller: _codeController,
                      label: 'Department Code',
                      readOnly: widget.department != null,
                      validator: _requiredValidator,
                    ),
                    if (widget.department != null) ...[
                      const SizedBox(height: 4),
                      const Text(
                        'Department code cannot be changed once created.',
                        style: TextStyle(
                          color: AppColors.ustpMuted,
                          fontSize: 11.5,
                        ),
                      ),
                    ],
                    const SizedBox(height: 14),
                    _EditTextField(
                      controller: _nameController,
                      label: 'Department Name',
                      validator: _requiredValidator,
                    ),
                    const SizedBox(height: 20),

                    // Campus & College Assignment
                    const Text(
                      'Campus & College Assignment',
                      style: TextStyle(
                        color: AppColors.ustpNavy,
                        fontSize: 14,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                    const SizedBox(height: 10),
                    _EditSelectionField(
                      label: 'Campus',
                      value: 'USTP $_selectedCampus',
                      onTap: () => _showSearchablePicker(
                        title: 'Select Campus',
                        options: _campusOptions,
                        selectedValue: _selectedCampus,
                        onSelected: (option) {
                          setState(() {
                            if (_selectedCampus != option.value) {
                              _selectedCollege = '';
                            }
                            _selectedCampus = option.value.toString();
                            _formError = null;
                          });
                        },
                      ),
                    ),
                    const SizedBox(height: 14),
                    _EditSelectionField(
                      label: 'College',
                      value: _selectedCollegeDisplayLabel,
                      placeholder: 'Select a college',
                      onTap: () {
                        if (!_hasCollegeOptions) return;
                        _showSearchablePicker(
                          title: 'Select College',
                          options: _collegeOptions,
                          selectedValue: _selectedCollege,
                          placeholder: 'Search colleges...',
                          onSelected: (option) {
                            setState(() {
                              _selectedCollege = option.value.toString();
                              _formError = null;
                            });
                          },
                        );
                      },
                    ),
                    if (!_hasCollegeOptions) ...[
                      const SizedBox(height: 6),
                      const Text(
                        'No college or administrative office is configured for this campus. Ask an authorized administrator to update the registry.',
                        style: TextStyle(
                          color: AppColors.ustpMuted,
                          fontSize: 11.5,
                          height: 1.35,
                        ),
                      ),
                    ],
                    if (_formError != null)
                      Padding(
                        padding: const EdgeInsets.only(top: 14),
                        child: Text(
                          _formError!,
                          style: const TextStyle(
                            color: AppColors.error,
                            fontSize: 12,
                          ),
                        ),
                      ),
                  ],
                ),
              ),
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
                onPressed: _isSaving ? null : widget.onCancel,
                style: TextButton.styleFrom(
                  backgroundColor: AppColors.ustpLight,
                  foregroundColor: AppColors.ustpDark,
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(8),
                  ),
                ),
                child: const Text('Cancel'),
              ),
              const SizedBox(width: 10),
              ElevatedButton(
                onPressed: _isSaving ? null : _save,
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.ustpGold,
                  foregroundColor: AppColors.ustpDark,
                  elevation: 0,
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(8),
                  ),
                ),
                child: Text(
                  _isSaving
                      ? 'Saving…'
                      : (widget.department == null
                          ? 'Add Department'
                          : 'Save Changes'),
                ),
              ),
            ],
          ),
        ),
      ]),
    );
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
    this.validator,
    this.readOnly = false,
  });

  final TextEditingController controller;
  final String label;
  final FormFieldValidator<String>? validator;
  final bool readOnly;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _EditFieldLabel(label),
        const SizedBox(height: 6),
        TextFormField(
          controller: controller,
          validator: validator,
          readOnly: readOnly,
          style: TextStyle(
            color: readOnly ? AppColors.ustpMuted : AppColors.ustpDark,
            fontSize: 13,
          ),
          decoration: _editFieldDecoration(),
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
    this.placeholder,
  });

  final String label;
  final String? value;
  final String? placeholder;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (label.isNotEmpty) ...[
          _EditFieldLabel(label),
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
      ],
    );
  }
}

class _EditFieldLabel extends StatelessWidget {
  const _EditFieldLabel(this.label);

  final String label;

  @override
  Widget build(BuildContext context) {
    return Text(
      label,
      style: const TextStyle(
        color: AppColors.ustpDark,
        fontSize: 12,
        fontWeight: FontWeight.w600,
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
