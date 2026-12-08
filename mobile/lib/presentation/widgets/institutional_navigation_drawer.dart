import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../providers/auth_provider.dart';
import 'current_user_avatar.dart';
import 'role_badge.dart';

class InstitutionalNavigationDrawer extends StatelessWidget {
  const InstitutionalNavigationDrawer({super.key});

  @override
  Widget build(BuildContext context) {
    final authProvider = context.watch<AuthProvider>();
    final user = authProvider.currentUser;
    final roleId = authProvider.roleId >= 0 ? authProvider.roleId : (user?.roleId ?? 3);

    return Drawer(
      backgroundColor: AppColors.ustpWhite,
      child: Column(
        children: [
          // Header
          UserAccountsDrawerHeader(
            decoration: const BoxDecoration(
              color: AppColors.ustpNavy,
            ),
            currentAccountPicture: const CurrentUserAvatar(radius: 32),
            accountName: Text(
              user?.fullName ?? 'USTP User',
              style: const TextStyle(
                fontFamily: 'Poppins',
                fontSize: 16,
                fontWeight: FontWeight.bold,
                color: AppColors.ustpWhite,
              ),
            ),
            accountEmail: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const SizedBox(height: 2),
                Text(
                  user?.email ?? '',
                  style: const TextStyle(
                    fontFamily: 'Instrument Sans',
                    fontSize: 12,
                    color: AppColors.ustpGold,
                  ),
                ),
                const SizedBox(height: 6),
                RoleBadge(roleId: roleId),
              ],
            ),
          ),

          // Menu items based on role
          Expanded(
            child: ListView(
              padding: EdgeInsets.zero,
              children: [
                if (roleId == 0) ..._buildSuperAdminItems(context),
                if (roleId == 1) ..._buildAtlItems(context),
                if (roleId == 2) ..._buildAuditorItems(context),
                if (roleId >= 3) ..._buildAuditeeItems(context),
                const Divider(),
                ListTile(
                  leading: const Icon(Icons.person_outline_rounded, color: AppColors.ustpNavy),
                  title: const Text('Profile & Security', style: TextStyle(fontFamily: 'Instrument Sans')),
                  minVerticalPadding: 12,
                  onTap: () {
                    Navigator.pop(context);
                    context.go('/profile');
                  },
                ),
                ListTile(
                  leading: const Icon(Icons.logout_rounded, color: AppColors.error),
                  title: const Text('Sign Out', style: TextStyle(fontFamily: 'Instrument Sans', color: AppColors.error)),
                  minVerticalPadding: 12,
                  onTap: () async {
                    Navigator.pop(context);
                    await authProvider.logout();
                    if (context.mounted) {
                      context.go('/login');
                    }
                  },
                ),
              ],
            ),
          ),

          // Footer version info
          const Padding(
            padding: EdgeInsets.all(16.0),
            child: Text(
              'CompliTrack Mobile v1.0.12\nUSTP Claveria CET QMS',
              textAlign: TextAlign.center,
              style: TextStyle(
                fontFamily: 'Instrument Sans',
                fontSize: 10,
                color: AppColors.ustpMuted,
              ),
            ),
          ),
        ],
      ),
    );
  }

  List<Widget> _buildSuperAdminItems(BuildContext context) {
    return [
      ListTile(
        leading: const Icon(Icons.dashboard_rounded, color: AppColors.ustpNavy),
        title: const Text('Super Admin Dashboard', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/super-admin/dashboard');
        },
      ),
      ListTile(
        leading: const Icon(Icons.people_alt_rounded, color: AppColors.ustpNavy),
        title: const Text('User Management', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/super-admin/users');
        },
      ),
      ListTile(
        leading: const Icon(Icons.apartment_rounded, color: AppColors.ustpNavy),
        title: const Text('Departments & Offices', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/super-admin/departments');
        },
      ),
      ListTile(
        leading: const Icon(Icons.account_tree_rounded, color: AppColors.ustpNavy),
        title: const Text('Organization Registry', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/super-admin/organizations');
        },
      ),
      ListTile(
        leading: const Icon(Icons.security_rounded, color: AppColors.ustpNavy),
        title: const Text('Role & Permissions', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/super-admin/roles');
        },
      ),
      ListTile(
        leading: const Icon(Icons.monitor_heart_rounded, color: AppColors.ustpNavy),
        title: const Text('System Health & Logs', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/super-admin/logs');
        },
      ),
    ];
  }

  List<Widget> _buildAtlItems(BuildContext context) {
    return [
      ListTile(
        leading: const Icon(Icons.dashboard_rounded, color: AppColors.ustpNavy),
        title: const Text('ATL Workspace', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/admin/dashboard');
        },
      ),
      ListTile(
        leading: const Icon(Icons.assignment_rounded, color: AppColors.ustpNavy),
        title: const Text('Audit Plans', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/admin/audit-plans');
        },
      ),
      ListTile(
        leading: const Icon(Icons.fact_check_rounded, color: AppColors.ustpNavy),
        title: const Text('Audit Reviews', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/admin/reviews');
        },
      ),
      ListTile(
        leading: const Icon(Icons.folder_shared_rounded, color: AppColors.ustpNavy),
        title: const Text('QMS Documents', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/admin/archives');
        },
      ),
    ];
  }

  List<Widget> _buildAuditorItems(BuildContext context) {
    return [
      ListTile(
        leading: const Icon(Icons.home_rounded, color: AppColors.ustpNavy),
        title: const Text('Auditor Dashboard', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/auditor/dashboard');
        },
      ),
      ListTile(
        leading: const Icon(Icons.checklist_rounded, color: AppColors.ustpNavy),
        title: const Text('Compliance Checks', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/auditor/checks');
        },
      ),
      ListTile(
        leading: const Icon(Icons.task_alt_rounded, color: AppColors.ustpNavy),
        title: const Text('Corrective Actions', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/auditor/corrective');
        },
      ),
    ];
  }

  List<Widget> _buildAuditeeItems(BuildContext context) {
    return [
      ListTile(
        leading: const Icon(Icons.dashboard_rounded, color: AppColors.ustpNavy),
        title: const Text('Auditee Dashboard', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/auditee/dashboard');
        },
      ),
      ListTile(
        leading: const Icon(Icons.report_problem_rounded, color: AppColors.ustpNavy),
        title: const Text('My Findings & CARs', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/auditee/findings');
        },
      ),
      ListTile(
        leading: const Icon(Icons.cloud_upload_rounded, color: AppColors.ustpNavy),
        title: const Text('Upload Evidence', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/auditee/upload');
        },
      ),
      ListTile(
        leading: const Icon(Icons.folder_open_rounded, color: AppColors.ustpNavy),
        title: const Text('QMS Archives', style: TextStyle(fontFamily: 'Instrument Sans')),
        onTap: () {
          Navigator.pop(context);
          context.go('/auditee/archives');
        },
      ),
    ];
  }
}
