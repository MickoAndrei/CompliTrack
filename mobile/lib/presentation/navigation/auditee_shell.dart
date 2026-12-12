import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../widgets/mobile_navigation_frame.dart';

class AuditeeShell extends StatelessWidget {
  const AuditeeShell({super.key, required this.navigationShell});

  final StatefulNavigationShell navigationShell;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: navigationShell,
      bottomNavigationBar: MobileNavigationFrame(
        selectedIndex: navigationShell.currentIndex,
        onDestinationSelected: (index) => navigationShell.goBranch(
          index,
          initialLocation: index == navigationShell.currentIndex,
        ),
        destinations: const [
          MobileNavigationDestination(
            'Home',
            Icons.grid_view_outlined,
            selectedIcon: Icons.grid_view_rounded,
          ),
          MobileNavigationDestination(
            'Status',
            Icons.fact_check_outlined,
            selectedIcon: Icons.fact_check_rounded,
          ),
          MobileNavigationDestination(
            'Archive',
            Icons.inventory_2_outlined,
            selectedIcon: Icons.inventory_2_rounded,
          ),
          MobileNavigationDestination(
            'Standards',
            Icons.help_outline_rounded,
            selectedIcon: Icons.help_rounded,
          ),
          MobileNavigationDestination(
            'Profile',
            Icons.account_circle_outlined,
            selectedIcon: Icons.account_circle,
          ),
        ],
      ),
    );
  }
}
