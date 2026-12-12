import 'package:complitrack/presentation/navigation/super_admin_shell.dart';
import 'package:complitrack/presentation/widgets/mobile_navigation_frame.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

void main() {
  testWidgets('compact tabs fit with enlarged text and expose selection',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 640);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    var selected = 0;
    await tester.pumpWidget(
      MaterialApp(
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(
            padding: const EdgeInsets.only(bottom: 28),
            textScaler: const TextScaler.linear(1.8),
          ),
          child: child!,
        ),
        home: StatefulBuilder(
          builder: (context, update) => Scaffold(
            body: const SizedBox.expand(),
            bottomNavigationBar: MobileNavigationFrame(
              destinations: const [
                MobileNavigationDestination('Dashboard', Icons.dashboard),
                MobileNavigationDestination('Users', Icons.people),
                MobileNavigationDestination(
                  'Org',
                  Icons.account_tree,
                  accessibilityLabel: 'Organizations',
                ),
                MobileNavigationDestination('Documents', Icons.inventory_2),
                MobileNavigationDestination('More', Icons.more_horiz),
              ],
              selectedIndex: selected,
              onDestinationSelected: (index) => update(() => selected = index),
            ),
          ),
        ),
      ),
    );

    final tab = find.ancestor(
      of: find.text('Org'),
      matching: find.byType(InkWell),
    );
    final bounds = tester.getRect(tab);
    expect(bounds.width, greaterThanOrEqualTo(48));
    expect(bounds.height, greaterThanOrEqualTo(48));
    expect(bounds.bottom, lessThanOrEqualTo(640 - 28));
    expect(tester.takeException(), isNull);

    final organizationSemantics = find.byWidgetPredicate(
      (widget) =>
          widget is Semantics && widget.properties.label == 'Organizations',
    );
    expect(
      tester.widget<Semantics>(organizationSemantics).properties.selected,
      isFalse,
    );

    await tester.tap(tab);
    await tester.pump();
    expect(selected, 2);
    expect(
      tester.widget<Semantics>(organizationSemantics).properties.selected,
      isTrue,
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets('Super Admin More opens Profile and keeps the correct tab active',
      (tester) async {
    final router = GoRouter(
      initialLocation: SuperAdminSection.dashboard.path,
      routes: [
        StatefulShellRoute.indexedStack(
          builder: (_, __, navigationShell) =>
              SuperAdminShell(navigationShell: navigationShell),
          branches: [
            for (final section in SuperAdminSection.values)
              StatefulShellBranch(routes: [
                GoRoute(
                  path: section.path,
                  builder: (_, __) =>
                      Center(child: Text('Page: ${section.label}')),
                ),
              ]),
          ],
        ),
      ],
    );
    addTearDown(router.dispose);
    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();
    expect(find.text('Page: Dashboard'), findsOneWidget);

    await tester.tap(find.byTooltip('More sections'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Profile'));
    await tester.pumpAndSettle();
    expect(find.text('Page: Profile'), findsOneWidget);
    final moreTab = find.byWidgetPredicate(
      (widget) =>
          widget is Semantics && widget.properties.label == 'More sections',
    );
    expect(tester.widget<Semantics>(moreTab).properties.selected, isTrue);

    await tester.tap(find.text('Users'));
    await tester.pumpAndSettle();
    expect(find.text('Page: Users'), findsOneWidget);
    expect(tester.widget<Semantics>(moreTab).properties.selected, isFalse);
  });
}
