import 'package:flutter/material.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/ustp_theme.dart';
import '../../../data/models/organization_registry_model.dart';
import '../../../data/repositories/organization_repository.dart';

class OrganizationRegistryScreen extends StatefulWidget {
  const OrganizationRegistryScreen({super.key});

  @override
  State<OrganizationRegistryScreen> createState() => _OrganizationRegistryScreenState();
}

class _OrganizationRegistryScreenState extends State<OrganizationRegistryScreen> {
  final OrganizationRepository _repository = OrganizationRepository();
  late Future<OrganizationRegistryModel> _registryFuture;

  String? _selectedCampusId;
  String _searchQuery = '';

  @override
  void initState() {
    super.initState();
    _loadRegistry();
  }

  void _loadRegistry() {
    _registryFuture = _repository.getRegistry();
  }

  Future<void> _refresh() async {
    setState(() {
      _loadRegistry();
    });
    await _registryFuture;
  }

  void _showRegisterDialog(BuildContext context, OrganizationRegistryModel registry) {
    String level = 'unit';
    final nameController = TextEditingController();
    final codeController = TextEditingController();
    String? parentId;
    String campusType = 'main';
    String parentLevel = 'college';
    String kind = 'academic_department';
    bool isSubmitting = false;

    showDialog(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: const Row(
            children: [
              Icon(Icons.apartment_rounded, color: AppColors.ustpNavy),
              SizedBox(width: 8),
              Text('Register organization', style: TextStyle(fontFamily: 'Poppins', fontSize: 16, fontWeight: FontWeight.bold)),
            ],
          ),
          content: SizedBox(
            width: MediaQuery.of(context).size.width * 0.85,
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'Choose the college or Satellite Campus this department or office belongs to.',
                    style: TextStyle(fontFamily: 'Instrument Sans', height: 1.3, fontSize: 12, color: AppColors.ustpMuted),
                  ),
                  const SizedBox(height: 14),
                  const Text('Level *', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.ustpDark)),
                  const SizedBox(height: 4),
                  DropdownButtonFormField<String>(
                    initialValue: level,
                    isExpanded: true,
                    decoration: InputDecoration(
                      isDense: true,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                    ),
                    items: const [
                      DropdownMenuItem(value: 'cluster', child: Text('IQA Cluster', overflow: TextOverflow.ellipsis)),
                      DropdownMenuItem(value: 'campus', child: Text('Campus', overflow: TextOverflow.ellipsis)),
                      DropdownMenuItem(value: 'college', child: Text('College / administrative office', overflow: TextOverflow.ellipsis)),
                      DropdownMenuItem(value: 'unit', child: Text('Department / Office unit', overflow: TextOverflow.ellipsis)),
                    ],
                    onChanged: (val) {
                      if (val != null) {
                        setDialogState(() {
                          level = val;
                          parentId = null;
                          if (level == 'college') kind = 'administrative_office';
                          if (level == 'unit') kind = 'academic_department';
                        });
                      }
                    },
                  ),
                  const SizedBox(height: 12),
                  const Text('Name *', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.ustpDark)),
                  const SizedBox(height: 4),
                  TextField(
                    controller: nameController,
                    decoration: InputDecoration(
                      isDense: true,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                      hintText: 'Organization Name',
                    ),
                  ),
                  const SizedBox(height: 12),
                  const Text('Code *', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.ustpDark)),
                  const SizedBox(height: 4),
                  TextField(
                    controller: codeController,
                    decoration: InputDecoration(
                      isDense: true,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                      hintText: 'Code / Key (e.g. CET, CITO)',
                    ),
                  ),
                  if (level == 'campus') ...[
                    const SizedBox(height: 12),
                    const Text('Campus type *', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.ustpDark)),
                    const SizedBox(height: 4),
                    DropdownButtonFormField<String>(
                      initialValue: campusType,
                      isExpanded: true,
                      decoration: InputDecoration(
                        isDense: true,
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                      ),
                      items: const [
                        DropdownMenuItem(value: 'main', child: Text('Main Campus', overflow: TextOverflow.ellipsis)),
                        DropdownMenuItem(value: 'major', child: Text('Major Campus', overflow: TextOverflow.ellipsis)),
                        DropdownMenuItem(value: 'satellite', child: Text('Satellite Campus', overflow: TextOverflow.ellipsis)),
                      ],
                      onChanged: (val) => setDialogState(() => campusType = val ?? 'main'),
                    ),
                  ],
                  if (level == 'college') ...[
                    const SizedBox(height: 12),
                    const Text('Parent campus *', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.ustpDark)),
                    const SizedBox(height: 4),
                    DropdownButtonFormField<String>(
                      initialValue: parentId,
                      isExpanded: true,
                      decoration: InputDecoration(
                        isDense: true,
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                        hintText: 'Select a Main or Major Campus',
                      ),
                      items: registry.campuses.map((c) => DropdownMenuItem(
                        value: c['id']?.toString() ?? c['_id']?.toString(),
                        child: Text(c['campusName']?.toString() ?? 'Campus', overflow: TextOverflow.ellipsis),
                      )).toList(),
                      onChanged: (val) => setDialogState(() => parentId = val),
                    ),
                  ],
                  if (level == 'unit') ...[
                    const SizedBox(height: 12),
                    const Text('Parent level *', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.ustpDark)),
                    const SizedBox(height: 4),
                    DropdownButtonFormField<String>(
                      initialValue: parentLevel,
                      isExpanded: true,
                      decoration: InputDecoration(
                        isDense: true,
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                      ),
                      items: const [
                        DropdownMenuItem(value: 'college', child: Text('College / administrative office', overflow: TextOverflow.ellipsis)),
                        DropdownMenuItem(value: 'campus', child: Text('Satellite Campus', overflow: TextOverflow.ellipsis)),
                      ],
                      onChanged: (val) {
                        setDialogState(() {
                          parentLevel = val ?? 'college';
                          parentId = null;
                        });
                      },
                    ),
                    const SizedBox(height: 12),
                    const Text('Parent *', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.ustpDark)),
                    const SizedBox(height: 4),
                    DropdownButtonFormField<String>(
                      initialValue: parentId,
                      isExpanded: true,
                      decoration: InputDecoration(
                        isDense: true,
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                        hintText: parentLevel == 'college' ? 'Select a college' : 'Select a Satellite Campus',
                      ),
                      items: (parentLevel == 'campus'
                              ? registry.campuses.where((c) => c['campusType'] == 'satellite').toList()
                              : registry.colleges)
                          .map((o) => DropdownMenuItem(
                                value: o['id']?.toString() ?? o['_id']?.toString(),
                                child: Text(o['campusName']?.toString() ?? o['collegeName']?.toString() ?? 'Organization', overflow: TextOverflow.ellipsis),
                              ))
                          .toList(),
                      onChanged: (val) => setDialogState(() => parentId = val),
                    ),
                  ],
                  if (level != 'cluster' && level != 'campus') ...[
                    const SizedBox(height: 12),
                    const Text('Type *', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.ustpDark)),
                    const SizedBox(height: 4),
                    DropdownButtonFormField<String>(
                      initialValue: kind,
                      isExpanded: true,
                      decoration: InputDecoration(
                        isDense: true,
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                      ),
                      items: level == 'college'
                          ? const [
                              DropdownMenuItem(value: 'administrative_office', child: Text('Administrator Office', overflow: TextOverflow.ellipsis)),
                              DropdownMenuItem(value: 'department_office', child: Text('Department Office', overflow: TextOverflow.ellipsis)),
                            ]
                          : const [
                              DropdownMenuItem(value: 'academic_department', child: Text('Department', overflow: TextOverflow.ellipsis)),
                              DropdownMenuItem(value: 'office', child: Text('Office', overflow: TextOverflow.ellipsis)),
                            ],
                      onChanged: (val) => setDialogState(() => kind = val ?? kind),
                    ),
                  ],
                ],
              ),
            ),
          ),
          actions: [
            TextButton(
              onPressed: isSubmitting ? null : () => Navigator.pop(context),
              child: const Text('Cancel'),
            ),
            ElevatedButton(
              onPressed: isSubmitting
                  ? null
                  : () async {
                      if (nameController.text.trim().isEmpty || codeController.text.trim().isEmpty) {
                        ScaffoldMessenger.of(context).showSnackBar(
                          const SnackBar(content: Text('Please enter organization name and code.')),
                        );
                        return;
                      }
                      if ((level == 'college' || level == 'unit') && parentId == null) {
                        ScaffoldMessenger.of(context).showSnackBar(
                          const SnackBar(content: Text('Please select a parent organization.')),
                        );
                        return;
                      }
                      setDialogState(() => isSubmitting = true);
                      try {
                        await _repository.createOrganization(
                          level: level,
                          name: nameController.text.trim(),
                          code: codeController.text.trim(),
                          parentId: parentId,
                          campusType: level == 'campus' ? campusType : null,
                          kind: kind,
                          parentLevel: level == 'unit' ? parentLevel : null,
                        );
                        if (context.mounted) {
                          Navigator.pop(context);
                          ScaffoldMessenger.of(context).showSnackBar(
                            const SnackBar(content: Text('Organization registered successfully!')),
                          );
                          _refresh();
                        }
                      } catch (e) {
                        setDialogState(() => isSubmitting = false);
                        if (context.mounted) {
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(content: Text('Failed to register organization: $e')),
                          );
                        }
                      }
                    },
              style: ElevatedButton.styleFrom(backgroundColor: AppColors.ustpNavy),
              child: isSubmitting
                  ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : const Text('Register organization'),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final tokens = Theme.of(context).extension<CompliTrackTokens>() ?? CompliTrackTokens.light;

    return Scaffold(
      backgroundColor: tokens.bg,
      body: FutureBuilder<OrganizationRegistryModel>(
        future: _registryFuture,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator(color: AppColors.ustpNavy));
          }
          if (snapshot.hasError || snapshot.data == null) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24.0),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.error_outline_rounded, size: 48, color: AppColors.error),
                    const SizedBox(height: 16),
                    Text(
                      'Failed to load Organization Registry: ${snapshot.error}',
                      textAlign: TextAlign.center,
                      style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 14, color: AppColors.ustpDark),
                    ),
                    const SizedBox(height: 20),
                    ElevatedButton(onPressed: _refresh, child: const Text('Retry')),
                  ],
                ),
              ),
            );
          }

          final registry = snapshot.data!;
          final campuses = registry.campuses;
          final colleges = registry.colleges;
          final units = registry.units;

          // Filter by campus and search query
          final filteredCampuses = campuses.where((c) {
            if (_selectedCampusId != null && c['id'] != _selectedCampusId && c['_id'] != _selectedCampusId) {
              return false;
            }
            if (_searchQuery.isNotEmpty) {
              final name = (c['campusName'] ?? '').toString().toLowerCase();
              return name.contains(_searchQuery.toLowerCase());
            }
            return true;
          }).toList();

          return RefreshIndicator(
            color: AppColors.ustpNavy,
            onRefresh: _refresh,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                // Header with Zero Overflow & Register Button
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'Organization Registry',
                            style: TextStyle(
                              fontFamily: 'Poppins',
                              fontSize: 18,
                              fontWeight: FontWeight.bold,
                              color: AppColors.ustpDark,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            registry.university['name']?.toString() ?? 'USTP System',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontFamily: 'Instrument Sans',
                              fontSize: 11,
                              fontWeight: FontWeight.w600,
                              color: AppColors.ustpNavy,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    ElevatedButton.icon(
                      onPressed: () => _showRegisterDialog(context, registry),
                      icon: const Icon(Icons.add_rounded, size: 16, color: AppColors.ustpWhite),
                      label: const Text('Register', style: TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.ustpWhite)),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.ustpNavy,
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                        minimumSize: Size.zero,
                        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                Text(
                  registry.notice,
                  style: const TextStyle(
                    fontFamily: 'Instrument Sans',
                    fontSize: 12,
                    color: AppColors.ustpMuted,
                  ),
                ),
                const SizedBox(height: 16),

                // Search & Filter Bar
                TextField(
                  onChanged: (val) => setState(() => _searchQuery = val.trim()),
                  decoration: InputDecoration(
                    hintText: 'Search campuses, colleges, units...',
                    hintStyle: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 13, color: AppColors.ustpMuted),
                    prefixIcon: const Icon(Icons.search_rounded, color: AppColors.ustpMuted, size: 20),
                    filled: true,
                    fillColor: AppColors.ustpWhite,
                    isDense: true,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                    border: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(12),
                      borderSide: BorderSide(color: tokens.borderSubtle),
                    ),
                  ),
                ),
                const SizedBox(height: 12),

                // Campus Filter Chips
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: [
                      FilterChip(
                        label: const Text('All Campuses'),
                        selected: _selectedCampusId == null,
                        onSelected: (sel) => setState(() => _selectedCampusId = null),
                      ),
                      const SizedBox(width: 8),
                      ...campuses.map((c) {
                        final id = c['id']?.toString() ?? c['_id']?.toString() ?? '';
                        final name = c['campusName']?.toString() ?? 'Campus';
                        return Padding(
                          padding: const EdgeInsets.only(right: 8.0),
                          child: FilterChip(
                            label: Text(name),
                            selected: _selectedCampusId == id,
                            onSelected: (sel) => setState(() => _selectedCampusId = sel ? id : null),
                          ),
                        );
                      }),
                    ],
                  ),
                ),
                const SizedBox(height: 16),

                // Hierarchy View
                if (filteredCampuses.isEmpty)
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 32),
                    child: Center(
                      child: Text('No organizations match the selected filter.', style: TextStyle(fontFamily: 'Instrument Sans', color: AppColors.ustpMuted)),
                    ),
                  )
                else
                  ...filteredCampuses.map((campus) {
                    final campusId = campus['id']?.toString() ?? campus['_id']?.toString();
                    final campusName = campus['campusName']?.toString() ?? 'Campus';
                    final campusType = campus['campusType']?.toString() ?? 'main';
                    final cluster = campus['iqaCluster'];

                    // Colleges under this campus
                    final campusColleges = colleges.where((col) => (col['campusId']?.toString()) == campusId).toList();
                    // Units directly under this campus (e.g. satellite campus offices/departments)
                    final campusUnits = units.where((u) => (u['campusId']?.toString()) == campusId && u['collegeId'] == null).toList();

                    return Card(
                      elevation: 0,
                      margin: const EdgeInsets.only(bottom: 16),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(16),
                        side: BorderSide(color: tokens.borderSubtle),
                      ),
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Expanded(
                                  child: Text(
                                    campusName,
                                    style: const TextStyle(
                                      fontFamily: 'Poppins',
                                      fontSize: 16,
                                      fontWeight: FontWeight.bold,
                                      color: AppColors.ustpDark,
                                    ),
                                  ),
                                ),
                                Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                  decoration: BoxDecoration(
                                    color: campusType == 'satellite' ? AppColors.warning.withValues(alpha: 0.1) : AppColors.info.withValues(alpha: 0.1),
                                    borderRadius: BorderRadius.circular(8),
                                  ),
                                  child: Text(
                                    campusType.toUpperCase(),
                                    style: TextStyle(
                                      fontFamily: 'Instrument Sans',
                                      fontSize: 10,
                                      fontWeight: FontWeight.bold,
                                      color: campusType == 'satellite' ? AppColors.warning : AppColors.info,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                            if (cluster is Map && cluster['name'] != null) ...[
                              const SizedBox(height: 4),
                              Text('IQA Cluster: ${cluster['name']}', style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, color: AppColors.ustpNavy, fontWeight: FontWeight.w600)),
                            ],
                            const Divider(height: 20),

                            // Colleges group
                            if (campusColleges.isNotEmpty) ...[
                              const Text('Colleges', style: TextStyle(fontFamily: 'Poppins', fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.ustpMuted)),
                              const SizedBox(height: 8),
                              ...campusColleges.map((college) {
                                final collegeId = college['id']?.toString() ?? college['_id']?.toString();
                                final collegeName = college['collegeName']?.toString() ?? 'College';
                                final collegeCode = college['collegeCode']?.toString() ?? '';
                                final collegeUnits = units.where((u) => (u['collegeId']?.toString()) == collegeId).toList();

                                return Padding(
                                  padding: const EdgeInsets.only(bottom: 12.0),
                                  child: Container(
                                    padding: const EdgeInsets.all(12),
                                    decoration: BoxDecoration(
                                      color: tokens.bg,
                                      borderRadius: BorderRadius.circular(12),
                                      border: Border.all(color: tokens.borderSubtle),
                                    ),
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Row(
                                          children: [
                                            Expanded(
                                              child: Text(
                                                '$collegeName ($collegeCode)',
                                                style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.ustpDark),
                                              ),
                                            ),
                                          ],
                                        ),
                                        if (collegeUnits.isNotEmpty) ...[
                                          const SizedBox(height: 8),
                                          ...collegeUnits.map((unit) {
                                            final unitName = unit['departmentName']?.toString() ?? 'Unit';
                                            final unitCode = unit['departmentCode']?.toString() ?? '';
                                            return Padding(
                                              padding: const EdgeInsets.only(left: 12.0, top: 4),
                                              child: Row(
                                                children: [
                                                  const Icon(Icons.subdirectory_arrow_right_rounded, size: 14, color: AppColors.ustpMuted),
                                                  const SizedBox(width: 4),
                                                  Expanded(
                                                    child: Text(
                                                      '$unitName ($unitCode)',
                                                      style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, color: AppColors.ustpDark),
                                                    ),
                                                  ),
                                                ],
                                              ),
                                            );
                                          }),
                                        ],
                                      ],
                                    ),
                                  ),
                                );
                              }),
                            ],

                            // Direct Campus Units (Satellite campus offices/departments)
                            if (campusUnits.isNotEmpty) ...[
                              if (campusColleges.isNotEmpty) const SizedBox(height: 8),
                              const Text('Direct Campus Units & Offices', style: TextStyle(fontFamily: 'Poppins', fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.ustpMuted)),
                              const SizedBox(height: 8),
                              ...campusUnits.map((unit) {
                                final unitName = unit['departmentName']?.toString() ?? 'Unit';
                                final unitCode = unit['departmentCode']?.toString() ?? '';
                                return Padding(
                                  padding: const EdgeInsets.only(bottom: 6.0),
                                  child: Row(
                                    children: [
                                      const Icon(Icons.apartment_rounded, size: 14, color: AppColors.ustpNavy),
                                      const SizedBox(width: 6),
                                      Expanded(
                                        child: Text(
                                          '$unitName ($unitCode)',
                                          style: const TextStyle(fontFamily: 'Instrument Sans', fontSize: 12, color: AppColors.ustpDark, fontWeight: FontWeight.w500),
                                        ),
                                      ),
                                    ],
                                  ),
                                );
                              }),
                            ],
                          ],
                        ),
                      ),
                    );
                  }),
              ],
            ),
          );
        },
      ),
    );
  }
}
