import 'package:complitrack/presentation/navigation/sliding_branches.dart';
import 'package:complitrack/presentation/navigation/super_admin_shell.dart';
import 'package:complitrack/presentation/widgets/mobile_navigation_frame.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

void main() {
  testWidgets(
      'branch pages slide together, reverse, and retain their list position',
      (tester) async {
    final router = GoRouter(initialLocation: '/page0', routes: [
      StatefulShellRoute(
          navigatorContainerBuilder: slidingBranchContainer,
          builder: (_, __, shell) => Scaffold(body: shell),
          branches: [
            for (var i = 0; i < 4; i++)
              StatefulShellBranch(routes: [
                GoRoute(
                    path: '/page$i',
                    builder: (_, __) => ListView(
                            key: ValueKey('page$i'),
                            itemExtent: 60,
                            children: [
                              for (var n = 0; n < 60; n++)
                                Text('Page $i row $n')
                            ]))
              ])
          ])
    ]);
    addTearDown(router.dispose);
    Future<void> show(bool reduced) => tester.pumpWidget(MaterialApp.router(
        routerConfig: router,
        builder: (context, child) => MediaQuery(
            data: MediaQuery.of(context).copyWith(disableAnimations: reduced),
            child: child!)));
    Finder page(int i) => find.byKey(ValueKey('page$i'));
    double left(int i) => tester.getTopLeft(page(i)).dx;
    await show(false);
    await tester.pumpAndSettle();
    await tester.drag(page(0), const Offset(0, -420));
    await tester.pumpAndSettle();
    final offset = tester.getTopLeft(find.text('Page 0 row 8')).dy;
    router.go('/page3');
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 130));
    final width = tester.getSize(page(0)).width;
    expect(left(0), inExclusiveRange(-width, 0));
    expect(left(3) - left(0), closeTo(width, .1));
    expect(page(1), findsNothing);
    final before = left(0);
    router.go('/page0');
    await tester.pump();
    expect(left(0), closeTo(before, .1));
    await tester.pumpAndSettle();
    expect(page(3), findsNothing);
    expect(left(0), 0);
    expect(
        tester.getTopLeft(find.text('Page 0 row 8')).dy, closeTo(offset, .1));
    router.go('/page3');
    await tester.pumpAndSettle();
    router.go('/page1');
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 130));
    expect(left(3), greaterThan(0));
    expect(left(1), lessThan(0));
    await tester.pumpAndSettle();
    await show(true);
    router.go('/page0');
    await tester.pump();
    await tester.pump();
    expect(left(0), 0);
    expect(page(1), findsNothing);
    expect(
        tester.getTopLeft(find.text('Page 0 row 8')).dy, closeTo(offset, .1));
  });

  testWidgets(
      'selection glides, retargets from its current position and respects reduced motion',
      (tester) async {
    Future<void> show(int index,
        {bool reduced = false,
        TextDirection direction = TextDirection.ltr}) async {
      await tester.pumpWidget(MaterialApp(
          home: Scaffold(
              bottomNavigationBar: MediaQuery(
                  data: MediaQueryData(disableAnimations: reduced),
                  child: Directionality(
                      textDirection: direction,
                      child: MobileNavigationFrame(
                          floating: true,
                          selectedIndex: index,
                          onDestinationSelected: (_) {},
                          destinations: const [
                            MobileNavigationDestination('Home', Icons.home),
                            MobileNavigationDestination(
                                'Audits', Icons.assignment),
                            MobileNavigationDestination('Docs', Icons.folder),
                            MobileNavigationDestination('CARs', Icons.warning),
                            MobileNavigationDestination(
                                'More', Icons.more_horiz),
                          ]))))));
    }

    double center() => tester
        .getCenter(find.byKey(const ValueKey('mobile-navigation-indicator')))
        .dx;
    double tab(int i) => tester.getCenter(find.byType(InkWell).at(i)).dx;
    await show(0);
    expect(center(), closeTo(tab(0), .1));
    await show(4);
    await tester.pump(const Duration(milliseconds: 130));
    expect(
        center(),
        closeTo(
            tab(0) + (tab(4) - tab(0)) * Curves.easeInOutCubic.transform(.5),
            .1));
    final midway = center();
    await show(1);
    expect(center(), closeTo(midway, .1));
    await tester.pumpAndSettle();
    expect(center(), closeTo(tab(1), .1));
    await show(3, reduced: true);
    await tester.pump();
    expect(center(), closeTo(tab(3), .1));
    await show(0, direction: TextDirection.rtl);
    await tester.pumpAndSettle();
    expect(center(), closeTo(tab(0), .1));
  });

  testWidgets('bar follows system navigation and respects reduced motion',
      (tester) async {
    Future<void> showInset(double bottom, {bool reduced = false}) async {
      await tester.pumpWidget(MaterialApp(
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(
            padding: EdgeInsets.only(bottom: bottom),
            disableAnimations: reduced,
          ),
          child: child!,
        ),
        home: Scaffold(
          extendBody: true,
          bottomNavigationBar: MobileNavigationFrame(
            floating: true,
            destinations: const [
              MobileNavigationDestination('Dashboard', Icons.dashboard),
            ],
            selectedIndex: 0,
            onDestinationSelected: (_) {},
          ),
        ),
      ));
    }

    double gap() =>
        tester.getRect(find.byType(Scaffold)).bottom -
        tester.getRect(find.byType(InkWell)).bottom;
    await showInset(0);
    // Includes the 4 logical pixels inside the pill.
    expect(gap(), 22);
    await showInset(48);
    await tester.pump(const Duration(milliseconds: 90));
    expect(gap(), inExclusiveRange(22, 70));
    await tester.pumpAndSettle();
    expect(gap(), 70);
    await showInset(0);
    await tester.pump(const Duration(milliseconds: 90));
    expect(gap(), inExclusiveRange(22, 70));
    await tester.pumpAndSettle();
    expect(gap(), 22);
    await showInset(24, reduced: true);
    await tester.pump();
    expect(gap(), 46);
  });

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
        StatefulShellRoute(
          navigatorContainerBuilder: slidingBranchContainer,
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
