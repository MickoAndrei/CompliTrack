import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../widgets/mobile_navigation_frame.dart';

enum AdminSection {
  dashboard('Dashboard', Icons.grid_view_rounded, '/admin'),
  plans('Audit Plans', Icons.assignment_outlined, '/admin/audit-plans'),
  reviews('Audit Reviews', Icons.fact_check_outlined, '/admin/audit-reviews'),
  corrective('CARs', Icons.warning_amber_rounded, '/admin/corrective',
      accessibilityLabel: 'Corrective Monitoring'),
  reports('Reports', Icons.bar_chart_outlined, '/admin/reports'),
  users('Users', Icons.people_outline, '/admin/users'),
  organizations(
      'Organizations', Icons.account_tree_outlined, '/admin/departments'),
  documents('Documents', Icons.inventory_2_outlined, '/admin/documents'),
  notifications(
      'Notifications', Icons.notifications_none, '/admin/notifications'),
  help('Help & Standards', Icons.help_outline, '/admin/help'),
  profile('Profile', Icons.account_circle_outlined, '/admin/profile'),
  settings('Settings', Icons.settings_outlined, '/admin/settings');

  const AdminSection(this.label, this.icon, this.path,
      {this.accessibilityLabel});

  final String label;
  final IconData icon;
  final String path;
  final String? accessibilityLabel;
}

class AdminShell extends StatelessWidget {
  const AdminShell({super.key, required this.navigationShell});

  final StatefulNavigationShell navigationShell;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      extendBody: true,
      body: navigationShell,
      bottomNavigationBar: MobileNavigationWithMore(
        floating: true,
        destinations: [
          for (final section in AdminSection.values)
            MobileNavigationDestination(
              switch (section) {
                AdminSection.plans => 'Audit\nPlans',
                AdminSection.reviews => 'Audit\nReviews',
                _ => section.label,
              },
              section.icon,
              fitLabel: true,
              accessibilityLabel: section.accessibilityLabel ?? section.label,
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
