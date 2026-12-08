import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../widgets/institutional_navigation_drawer.dart';

class AuditeeShell extends StatelessWidget {
  final StatefulNavigationShell navigationShell;

  const AuditeeShell({
    super.key,
    required this.navigationShell,
  });

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('CompliTrack Auditee Workspace'),
      ),
      drawer: const InstitutionalNavigationDrawer(),
      body: navigationShell,
    );
  }
}
