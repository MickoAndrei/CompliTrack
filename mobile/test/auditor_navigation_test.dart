import 'package:complitrack/presentation/navigation/sliding_branches.dart';
import 'package:complitrack/presentation/navigation/auditor_shell.dart';
import 'package:complitrack/presentation/navigation/admin_shell.dart';
import 'package:complitrack/presentation/navigation/app_router.dart';
import 'package:complitrack/presentation/widgets/mobile_navigation_frame.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

void main() {
  test('auditor links resolve to the correct branch', () {
    final router = AppRouter.buildRouter(currentRoleId: 2, isLoggedIn: true);
    addTearDown(router.dispose);
    for (final section in AuditorSection.values) {
      final match = router.configuration.findMatch(Uri.parse(section.path));
      expect(match.error, isNull);
      expect(match.last.route.path, section.path);
    }
    for (final leaf in ['create', 'abc']) {
      final match =
          router.configuration.findMatch(Uri.parse('/auditor/checks/$leaf'));
      expect(match.error, isNull);
      expect(match.last.route.path, leaf == 'create' ? 'create' : ':id');
    }
  });
  testWidgets(
      'auditor floating bar uses ATL icons and highlights More for secondary destinations',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 680);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final router = GoRouter(initialLocation: '/auditor', routes: [
      StatefulShellRoute(
          navigatorContainerBuilder: slidingBranchContainer,
          builder: (context, state, shell) =>
              AuditorShell(navigationShell: shell),
          branches: [
            for (final section in AuditorSection.values)
              StatefulShellBranch(routes: [
                GoRoute(
                    path: section.path,
                    builder: (_, state) => Center(child: Text(section.path)))
              ])
          ])
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();
    MobileNavigationFrame bar() => tester
        .widget<MobileNavigationFrame>(find.byType(MobileNavigationFrame));
    expect(bar().floating, isTrue);
    expect(bar().destinations.map((d) => d.label),
        ['Dashboard', 'My\nAudits', 'Documents', 'CARs', 'More']);
    expect(bar().destinations.take(4).map((d) => d.icon), [
      AdminSection.dashboard.icon,
      AdminSection.plans.icon,
      AdminSection.documents.icon,
      AdminSection.corrective.icon
    ]);
    for (final section in AuditorSection.values) {
      if (section.index >= 4) {
        await tester.tap(find.byTooltip('More sections'));
        await tester.pumpAndSettle();
      }
      await tester.tap(find.text(section.index < 4
          ? bar().destinations[section.index].label
          : section.label));
      await tester.pumpAndSettle();
      expect(find.text(section.path), findsOneWidget);
      expect(bar().selectedIndex, section.index.clamp(0, 4));
      expect(tester.takeException(), isNull);
    }
    router.go('/auditor/profile/notifications');
    await tester.pumpAndSettle();
    expect(bar().selectedIndex, 4);
    expect(find.text('/auditor/profile/notifications'), findsOneWidget);
    await tester.tap(find.text('Dashboard'));
    await tester.pumpAndSettle();
    expect(bar().selectedIndex, 0);
  });
}
