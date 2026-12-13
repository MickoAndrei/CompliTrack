import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../widgets/mobile_navigation_frame.dart';

class AuditeeShell extends StatelessWidget {
  const AuditeeShell({super.key, required this.navigationShell});

  final StatefulNavigationShell navigationShell;

  @override
  Widget build(BuildContext context) {
    // Notifications opens over the current branch. Profile uses the header avatar.
    const notifications = 4;
    const helpBranch = 4;
    final branch = navigationShell.currentIndex;
    return Scaffold(
      extendBody: branch <= 2 || branch == helpBranch,
      body: navigationShell,
      bottomNavigationBar: MobileNavigationWithMore(
        floating: true,
        destinations: const [
          MobileNavigationDestination('Dashboard', Icons.grid_view_rounded,
              fitLabel: true),
          MobileNavigationDestination(
              'My Audit\nResults', Icons.fact_check_outlined,
              fitLabel: true, accessibilityLabel: 'My Audit Results'),
          MobileNavigationDestination(
              'Evidence\nRequests', Icons.assignment_outlined,
              fitLabel: true, accessibilityLabel: 'Evidence Requests'),
          MobileNavigationDestination('Documents', Icons.inventory_2_outlined,
              fitLabel: true),
          MobileNavigationDestination(
              'Notifications', Icons.notifications_none),
          MobileNavigationDestination('Help & Standards', Icons.help_outline),
        ],
        selectedIndex: branch < notifications ? branch : branch + 1,
        onDestinationSelected: (index) {
          if (index == notifications) {
            context.push('/auditee/notifications');
            return;
          }
          final target = index < notifications ? index : index - 1;
          navigationShell.goBranch(target, initialLocation: target == branch);
        },
      ),
    );
  }
}
