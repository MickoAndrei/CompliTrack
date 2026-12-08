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

    String currentPath = '/';
    try {
      currentPath = GoRouterState.of(context).uri.path;
    } catch (_) {
      try {
        currentPath = GoRouter.of(context).routerDelegate.currentConfiguration.uri.toString();
      } catch (_) {}
    }

    return Drawer(
      backgroundColor: AppColors.ustpWhite,
      child: SafeArea(
        child: Column(
          children: [
            // Header with dynamic height, safe area, and flexible text wrapping
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(20),
              decoration: const BoxDecoration(
                color: AppColors.ustpNavy,
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const CurrentUserAvatar(radius: 28),
                  const SizedBox(height: 12),
                  Text(
                    user?.fullName ?? 'USTP User',
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontFamily: 'Poppins',
                      fontSize: 16,
                      fontWeight: FontWeight.bold,
                      color: AppColors.ustpWhite,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    user?.email ?? '',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontFamily: 'Instrument Sans',
                      fontSize: 12,
                      color: AppColors.ustpGold,
                    ),
                  ),
                  const SizedBox(height: 8),
                  RoleBadge(roleId: roleId),
                ],
              ),
            ),

            // Menu items grouped into categorized sections
            Expanded(
              child: ListView(
                padding: const EdgeInsets.symmetric(vertical: 8),
                children: [
                  if (roleId == 0) ..._buildSuperAdminSections(context, currentPath),
                  if (roleId == 1) ..._buildAtlSections(context, currentPath),
                  if (roleId == 2) ..._buildAuditorSections(context, currentPath),
                  if (roleId >= 3) ..._buildAuditeeSections(context, currentPath),
                  const Divider(height: 24, thickness: 1),
                  _buildSectionHeader('Account & Support'),
                  _buildNavItem(
                    context: context,
                    icon: Icons.person_outline_rounded,
                    title: 'Profile & Security',
                    route: '/profile',
                    currentPath: currentPath,
                  ),
                  _buildNavItem(
                    context: context,
                    icon: Icons.logout_rounded,
                    title: 'Sign Out',
                    route: '/login',
                    currentPath: currentPath,
                    isDestructive: true,
                    onTapOverride: () async {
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
      ),
    );
  }

  Widget _buildSectionHeader(String title) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
      child: Text(
        title.toUpperCase(),
        style: const TextStyle(
          fontFamily: 'Poppins',
          fontSize: 11,
          fontWeight: FontWeight.bold,
          color: AppColors.ustpMuted,
          letterSpacing: 0.8,
        ),
      ),
    );
  }

  Widget _buildNavItem({
    required BuildContext context,
    required IconData icon,
    required String title,
    required String route,
    required String currentPath,
    bool isDestructive = false,
    Future<void> Function()? onTapOverride,
  }) {
    final isSelected = currentPath == route || (route != '/' && currentPath.startsWith(route) && route != '/super-admin');
    if (route == '/super-admin' && currentPath != '/super-admin') {
      // Avoid false positive for root dashboard when on subroutes unless exact
    }

    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
      decoration: BoxDecoration(
        color: isSelected ? AppColors.ustpNavy.withValues(alpha: 0.08) : Colors.transparent,
        borderRadius: BorderRadius.circular(10),
      ),
      child: ListTile(
        leading: Icon(
          icon,
          color: isDestructive ? AppColors.error : (isSelected ? AppColors.ustpNavy : AppColors.ustpMuted),
          size: 22,
        ),
        title: Text(
          title,
          style: TextStyle(
            fontFamily: 'Instrument Sans',
            fontSize: 14,
            fontWeight: isSelected ? FontWeight.bold : FontWeight.w500,
            color: isDestructive ? AppColors.error : (isSelected ? AppColors.ustpNavy : AppColors.ustpDark),
          ),
        ),
        minVerticalPadding: 12,
        dense: false,
        onTap: onTapOverride ?? () {
          Navigator.pop(context);
          context.go(route);
        },
      ),
    );
  }

  List<Widget> _buildSuperAdminSections(BuildContext context, String currentPath) {
    return [
      _buildSectionHeader('Overview'),
      _buildNavItem(context: context, icon: Icons.dashboard_rounded, title: 'Super Admin Dashboard', route: '/super-admin', currentPath: currentPath),

      const SizedBox(height: 8),
      _buildSectionHeader('Administration'),
      _buildNavItem(context: context, icon: Icons.people_alt_rounded, title: 'User Management', route: '/super-admin/users', currentPath: currentPath),
      _buildNavItem(context: context, icon: Icons.account_tree_rounded, title: 'Organization Registry', route: '/super-admin/organizations', currentPath: currentPath),
      _buildNavItem(context: context, icon: Icons.security_rounded, title: 'Role & Permissions', route: '/super-admin/roles', currentPath: currentPath),

      const SizedBox(height: 8),
      _buildSectionHeader('System Operations'),
      _buildNavItem(context: context, icon: Icons.monitor_heart_rounded, title: 'System Health', route: '/super-admin/dashboard', currentPath: currentPath),
      _buildNavItem(context: context, icon: Icons.receipt_long_rounded, title: 'System Activity Logs', route: '/super-admin/logs', currentPath: currentPath),
    ];
  }

  List<Widget> _buildAtlSections(BuildContext context, String currentPath) {
    return [
      _buildSectionHeader('Overview'),
      _buildNavItem(context: context, icon: Icons.dashboard_rounded, title: 'ATL Workspace', route: '/admin/dashboard', currentPath: currentPath),

      const SizedBox(height: 8),
      _buildSectionHeader('Audit Operations'),
      _buildNavItem(context: context, icon: Icons.assignment_rounded, title: 'Audit Plans', route: '/admin/audit-plans', currentPath: currentPath),
      _buildNavItem(context: context, icon: Icons.fact_check_rounded, title: 'Audit Reviews', route: '/admin/reviews', currentPath: currentPath),
      _buildNavItem(context: context, icon: Icons.folder_shared_rounded, title: 'QMS Documents', route: '/admin/archives', currentPath: currentPath),
    ];
  }

  List<Widget> _buildAuditorSections(BuildContext context, String currentPath) {
    return [
      _buildSectionHeader('Overview'),
      _buildNavItem(context: context, icon: Icons.home_rounded, title: 'Auditor Dashboard', route: '/auditor/dashboard', currentPath: currentPath),

      const SizedBox(height: 8),
      _buildSectionHeader('Evaluation'),
      _buildNavItem(context: context, icon: Icons.checklist_rounded, title: 'Compliance Checks', route: '/auditor/checks', currentPath: currentPath),
      _buildNavItem(context: context, icon: Icons.task_alt_rounded, title: 'Corrective Actions', route: '/auditor/corrective', currentPath: currentPath),
    ];
  }

  List<Widget> _buildAuditeeSections(BuildContext context, String currentPath) {
    return [
      _buildSectionHeader('Overview'),
      _buildNavItem(context: context, icon: Icons.dashboard_rounded, title: 'Auditee Dashboard', route: '/auditee/dashboard', currentPath: currentPath),

      const SizedBox(height: 8),
      _buildSectionHeader('Evidence & Compliance'),
      _buildNavItem(context: context, icon: Icons.report_problem_rounded, title: 'My Findings & CARs', route: '/auditee/findings', currentPath: currentPath),
      _buildNavItem(context: context, icon: Icons.cloud_upload_rounded, title: 'Upload Evidence', route: '/auditee/upload', currentPath: currentPath),
      _buildNavItem(context: context, icon: Icons.folder_open_rounded, title: 'QMS Archives', route: '/auditee/archives', currentPath: currentPath),
    ];
  }
}
