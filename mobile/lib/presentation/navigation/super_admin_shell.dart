import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../widgets/institutional_navigation_drawer.dart';

class SuperAdminShell extends StatelessWidget {
  final StatefulNavigationShell navigationShell;

  const SuperAdminShell({
    super.key,
    required this.navigationShell,
  });

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('CompliTrack Super Admin'),
      ),
      drawer: const InstitutionalNavigationDrawer(),
      body: navigationShell,
    );
  }
}
