import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/constants/app_colors.dart';
import '../../../core/utils/role_helper.dart';
import '../../navigation/super_admin_shell.dart';
import '../../widgets/ustp_app_bar.dart';

class SuperAdminRolesScreen extends StatelessWidget {
  const SuperAdminRolesScreen({super.key});

  static const _roles = [
    (
      RoleHelper.roleSuperAdmin,
      'Full system access',
      'System-wide user, organization, and settings administration.',
      Color(0xFFFEF3C7),
      Color(0xFF92400E),
    ),
    (
      RoleHelper.roleAdmin,
      'CET administration',
      'CET management, users, archives, and reporting.',
      Color(0xFFE0F2FE),
      Color(0xFF0369A1),
    ),
    (
      RoleHelper.roleAuditor,
      'Audit operations',
      'Assigned-department checks and corrective actions.',
      Color(0xFFF3E8FF),
      Color(0xFF7E22CE),
    ),
    (
      RoleHelper.roleAuditee,
      'Assigned records',
      'Own compliance findings and evidence uploads.',
      Color(0xFFF1F5F9),
      Color(0xFF475569),
    ),
  ];

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: const Color(0xFFF8F9FA),
        appBar: const UstpAppBar(),
        body: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
              child: Semantics(
                header: true,
                child: const Text(
                  'Roles & Permissions',
                  style: TextStyle(
                    fontFamily: 'Poppins',
                    fontSize: 20,
                    fontWeight: FontWeight.w700,
                    color: AppColors.ustpNavy,
                  ),
                ),
              ),
            ),
            Expanded(
              child: ListView.separated(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                itemCount: _roles.length,
                separatorBuilder: (context, index) =>
                    const SizedBox(height: 10),
                itemBuilder: (context, index) {
                  final (role, scope, description, tint, accent) =
                      _roles[index];
                  return Card(
                    margin: EdgeInsets.zero,
                    color: Colors.white,
                    surfaceTintColor: Colors.transparent,
                    elevation: 3,
                    shadowColor: accent.withValues(alpha: .25),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(12),
                      side: BorderSide(color: tint),
                    ),
                    child: ListTile(
                      contentPadding: const EdgeInsets.symmetric(
                          horizontal: 12, vertical: 6),
                      leading: Container(
                        padding: const EdgeInsets.all(8),
                        decoration: BoxDecoration(
                          color: tint,
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Icon(Icons.admin_panel_settings_outlined,
                            color: accent, size: 20),
                      ),
                      title: Text(
                        RoleHelper.getRoleName(role),
                        style: const TextStyle(fontWeight: FontWeight.w700),
                      ),
                      subtitle: Text('$scope\n$description'),
                      isThreeLine: true,
                    ),
                  );
                },
              ),
            ),
          ],
        ),
      );
}

class SuperAdminHelpScreen extends StatelessWidget {
  const SuperAdminHelpScreen({super.key});

  static const _topics = [
    (
      'Manage Accounts',
      'Use Users to review account details, organizational assignments, and active status before making changes.',
      SuperAdminSection.users
    ),
    (
      'Roles & Permissions',
      'Use Roles to see each role’s scope. Audit-plan approval requires an explicit permission grant.',
      SuperAdminSection.roles
    ),
    (
      'Departments & Offices',
      'Use the organization registry to review departments and offices. Check linked responsibilities before changing an organizational record.',
      SuperAdminSection.organizations
    ),
    (
      'Document Safeguards',
      'Review authorized document metadata and use only the document actions available to your account.',
      SuperAdminSection.documents
    ),
    (
      'Activity & System Settings',
      'Use System Activity Logs to review recorded events. Use Settings to review the system configuration.',
      SuperAdminSection.logs
    ),
  ];

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: AppColors.ustpLight,
        appBar: const UstpAppBar(title: 'Help & Standards'),
        body: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            for (final (title, description, section) in _topics)
              Card(
                child: ExpansionTile(
                  leading: Icon(section.icon),
                  title: Text(title),
                  childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                  expandedCrossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(description),
                    TextButton(
                      onPressed: () => context.go(section.path),
                      child: Text('Open ${section.label}'),
                    ),
                  ],
                ),
              ),
          ],
        ),
      );
}
