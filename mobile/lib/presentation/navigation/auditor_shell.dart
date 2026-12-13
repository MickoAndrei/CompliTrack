import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../widgets/mobile_navigation_frame.dart';

enum AuditorSection {
  dashboard('Dashboard', Icons.grid_view_rounded, '/auditor'),
  audits('My Audits', Icons.assignment_outlined, '/auditor/checks',
      accessibilityLabel: 'My Assigned Audits'),
  documents('Documents', Icons.inventory_2_outlined, '/auditor/documents'),
  corrective('CARs', Icons.warning_amber_rounded, '/auditor/corrective',
      accessibilityLabel: 'Corrective Actions'),
  notifications('Notifications', Icons.notifications_none,
      '/auditor/profile/notifications'),
  help('Help & Standards', Icons.help_outline, '/auditor/help'),
  profile('Profile', Icons.account_circle_outlined, '/auditor/profile');

  const AuditorSection(this.label, this.icon, this.path,
      {this.accessibilityLabel});

  final String label;
  final IconData icon;
  final String path;
  final String? accessibilityLabel;
}

class AuditorShell extends StatelessWidget {
  const AuditorShell(
      {super.key,
      required this.navigationShell,
      this.hideNavigationBar = false});

  final bool hideNavigationBar;
  final StatefulNavigationShell navigationShell;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      extendBody: true,
      body: navigationShell,
      bottomNavigationBar: hideNavigationBar
          ? null
          : MobileNavigationWithMore(
              floating: true,
              destinations: [
                for (final section in AuditorSection.values)
                  MobileNavigationDestination(
                      section == AuditorSection.audits
                          ? "My\nAudits"
                          : section.label,
                      section.icon,
                      fitLabel: true,
                      accessibilityLabel: section.accessibilityLabel),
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
