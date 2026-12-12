import 'package:flutter/material.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/models/department_model.dart';

class OrganizationDetailsDialog extends StatelessWidget {
  const OrganizationDetailsDialog({super.key, required this.department});

  final DepartmentModel department;

  @override
  Widget build(BuildContext context) {
    final fields = {
      'Code': department.departmentCode,
      'Campus': department.campusName,
      'College': department.collegeName,
      'Status': department.isActive ? 'Active' : 'Inactive',
    };

    return Dialog(
      backgroundColor: Colors.white,
      surfaceTintColor: Colors.transparent,
      insetPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 24),
      constraints: const BoxConstraints(maxWidth: 520),
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
      child: SizedBox(
        width: 520,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 6, 10),
              child: Row(
                children: [
                  Expanded(
                    child: Semantics(
                      header: true,
                      child: Text(
                        department.departmentName,
                        style: Theme.of(context).textTheme.titleLarge?.copyWith(
                              color: AppColors.ustpNavy,
                              fontWeight: FontWeight.w700,
                            ),
                      ),
                    ),
                  ),
                  IconButton(
                    tooltip: 'Close organization details',
                    onPressed: () => Navigator.pop(context),
                    icon: const Icon(Icons.close_rounded),
                  ),
                ],
              ),
            ),
            Flexible(
              child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
                child: SelectionArea(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 10,
                    children: [
                      for (final field in fields.entries)
                        if (field.value.isNotEmpty)
                          Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            spacing: 12,
                            children: [
                              SizedBox(
                                width: 72,
                                child: Text(
                                  field.key,
                                  style: const TextStyle(
                                      fontWeight: FontWeight.w700),
                                ),
                              ),
                              Expanded(child: Text(field.value)),
                            ],
                          ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
