import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../widgets/mobile_navigation_frame.dart';

enum SuperAdminSection {
  dashboard('Dashboard', Icons.grid_view_rounded, '/super-admin'),
  users('Users', Icons.people_outline, '/super-admin/users'),
  organizations(
      'Organizations', Icons.account_tree_outlined, '/super-admin/departments'),
  documents('Documents', Icons.inventory_2_outlined, '/super-admin/documents'),
  plans('Audit Plans', Icons.assignment_outlined, '/super-admin/audit-plans'),
  roles('Roles', Icons.admin_panel_settings_outlined, '/super-admin/roles'),
  notifications(
      'Notifications', Icons.notifications_none, '/super-admin/notifications'),
  logs(
      'System Activity Logs', Icons.receipt_long_outlined, '/super-admin/logs'),
  settings('Settings', Icons.settings_outlined, '/super-admin/settings'),
  help('Help & Standards', Icons.help_outline, '/super-admin/help'),
  profile('Profile', Icons.account_circle_outlined, '/super-admin/profile');

  const SuperAdminSection(this.label, this.icon, this.path);

  final String label;
  final IconData icon;
  final String path;
}

class SuperAdminShell extends StatelessWidget {
  const SuperAdminShell({super.key, required this.navigationShell});

  final StatefulNavigationShell navigationShell;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      extendBody:
          navigationShell.currentIndex == SuperAdminSection.dashboard.index,
      body: navigationShell,
      bottomNavigationBar: MobileNavigationWithMore(
        floating: true,
        destinations: [
          for (final section in SuperAdminSection.values)
            MobileNavigationDestination(
              section == SuperAdminSection.organizations
                  ? 'Org'
                  : section.label,
              section.icon,
              fitLabel: true,
              accessibilityLabel: section.label,
            ),
        ],
        selectedIndex: navigationShell.currentIndex,
        onDestinationSelected: (index) => navigationShell.goBranch(
          index,
          initialLocation: index == navigationShell.currentIndex,
        ),
      ),
    );
  }
}
