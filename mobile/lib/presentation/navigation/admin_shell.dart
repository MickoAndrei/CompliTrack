import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../widgets/institutional_navigation_drawer.dart';

class AdminShell extends StatelessWidget {
  const AdminShell({super.key, required this.navigationShell});

  final StatefulNavigationShell navigationShell;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('CompliTrack ATL Workspace'),
      ),
      drawer: const InstitutionalNavigationDrawer(),
      body: navigationShell,
    );
  }
}
