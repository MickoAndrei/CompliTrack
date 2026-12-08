import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../widgets/institutional_navigation_drawer.dart';

class AuditorShell extends StatelessWidget {
  const AuditorShell({
    super.key,
    required this.navigationShell,
    this.hideNavigationBar = false,
  });

  final StatefulNavigationShell navigationShell;
  final bool hideNavigationBar;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('CompliTrack Auditor Workspace'),
      ),
      drawer: const InstitutionalNavigationDrawer(),
      body: navigationShell,
    );
  }
}
