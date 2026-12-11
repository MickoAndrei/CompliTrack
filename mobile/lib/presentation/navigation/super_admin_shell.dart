import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../core/constants/app_colors.dart';

enum SuperAdminSection {
  dashboard('Dashboard', Icons.grid_view_rounded, '/super-admin'),
  users('Users', Icons.people_outline, '/super-admin/users'),
  organizations(
      'Organizations', Icons.account_tree_outlined, '/super-admin/departments'),
  documents('Documents', Icons.inventory_2_outlined, '/super-admin/documents'),
  roles('Roles', Icons.admin_panel_settings_outlined, '/super-admin/roles'),
  notifications(
      'Notifications', Icons.notifications_none, '/super-admin/notifications'),
  logs(
      'System Activity Logs', Icons.receipt_long_outlined, '/super-admin/logs'),
  settings('Settings', Icons.settings_outlined, '/super-admin/settings'),
  help('Help & Standards', Icons.help_outline, '/super-admin/help');

  const SuperAdminSection(this.label, this.icon, this.path);

  static const primary = [dashboard, users, organizations, documents];
  static const secondary = [roles, notifications, logs, settings, help];

  final String label;
  final IconData icon;
  final String path;
}

class SuperAdminShell extends StatelessWidget {
  const SuperAdminShell({super.key, required this.navigationShell});

  final StatefulNavigationShell navigationShell;

  void _select(SuperAdminSection section) {
    navigationShell.goBranch(
      section.index,
      initialLocation: section.index == navigationShell.currentIndex,
    );
  }

  Future<void> _showMore(
      BuildContext context, SuperAdminSection current) async {
    final section = await showModalBottomSheet<SuperAdminSection>(
      context: context,
      useSafeArea: true,
      isScrollControlled: true,
      showDragHandle: true,
      constraints: const BoxConstraints(maxWidth: 440),
      builder: (context) => SafeArea(
        top: false,
        child: ConstrainedBox(
          constraints: BoxConstraints(
            maxHeight: MediaQuery.sizeOf(context).height * .65,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 8, 8),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        'More',
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                    ),
                    IconButton(
                      tooltip: 'Close More',
                      onPressed: () => Navigator.pop(context),
                      icon: const Icon(Icons.close),
                    ),
                  ],
                ),
              ),
              Flexible(
                child: GridView.count(
                  shrinkWrap: true,
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                  crossAxisCount: 3,
                  mainAxisExtent: 92,
                  mainAxisSpacing: 8,
                  crossAxisSpacing: 8,
                  children: [
                    for (final section in SuperAdminSection.secondary)
                      Semantics(
                        selected: current == section,
                        child: OutlinedButton(
                          onPressed: () => Navigator.pop(context, section),
                          style: OutlinedButton.styleFrom(
                            padding: const EdgeInsets.symmetric(horizontal: 4),
                            foregroundColor: AppColors.ustpNavy,
                            backgroundColor: current == section
                                ? const Color(0xFFFFF3CB)
                                : AppColors.ustpLight,
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(14),
                            ),
                          ),
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Icon(section.icon, size: 21),
                              const SizedBox(height: 5),
                              Text(
                                section.label,
                                textAlign: TextAlign.center,
                                maxLines: 3,
                                overflow: TextOverflow.ellipsis,
                                style:
                                    const TextStyle(fontSize: 11, height: 1.2),
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
    if (context.mounted && section != null) _select(section);
  }

  @override
  Widget build(BuildContext context) {
    final current = SuperAdminSection.values[navigationShell.currentIndex];

    return Scaffold(
      body: navigationShell,
      bottomNavigationBar: SafeArea(
        minimum: const EdgeInsets.fromLTRB(12, 6, 12, 10),
        child: Material(
          color: AppColors.ustpNavy,
          elevation: 4,
          shape: const StadiumBorder(),
          clipBehavior: Clip.antiAlias,
          child: Padding(
            padding: const EdgeInsets.all(5),
            child: Row(
              children: [
                for (final section in SuperAdminSection.primary)
                  Expanded(
                    child: _PillDestination(
                      label: section == SuperAdminSection.organizations
                          ? 'Org'
                          : section.label,
                      tooltip: section.label,
                      icon: section.icon,
                      selected: current == section,
                      onTap: () => _select(section),
                    ),
                  ),
                Expanded(
                  child: _PillDestination(
                    label: 'More',
                    tooltip: 'More sections',
                    icon: Icons.more_horiz,
                    selected: SuperAdminSection.secondary.contains(current),
                    onTap: () => _showMore(context, current),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _PillDestination extends StatelessWidget {
  const _PillDestination({
    required this.label,
    required this.tooltip,
    required this.icon,
    required this.selected,
    required this.onTap,
  });

  final String label, tooltip;
  final IconData icon;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final color = selected ? AppColors.ustpGold : const Color(0xFFD0DDF3);
    return Tooltip(
      message: tooltip,
      excludeFromSemantics: true,
      child: Semantics(
        label: tooltip,
        selected: selected,
        button: true,
        excludeSemantics: true,
        onTap: onTap,
        child: Material(
          color: selected ? const Color(0xFF203C70) : Colors.transparent,
          shape: const StadiumBorder(),
          child: InkWell(
            onTap: onTap,
            customBorder: const StadiumBorder(),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 3, vertical: 6),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(icon, color: color, size: 20),
                  const SizedBox(height: 3),
                  FittedBox(
                    fit: BoxFit.scaleDown,
                    child: Text(
                      label,
                      style: TextStyle(
                        color: color,
                        fontSize: 10,
                        fontWeight:
                            selected ? FontWeight.w700 : FontWeight.w500,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
