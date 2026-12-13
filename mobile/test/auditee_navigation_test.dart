import 'package:complitrack/presentation/navigation/sliding_branches.dart';
import 'package:complitrack/presentation/navigation/auditee_shell.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

void main() {
  for (final width in [320.0, 390.0, 798.0]) {
    testWidgets('Auditee web sections and More at width $width',
        (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = Size(width, 640);
      tester.view.padding = const FakeViewPadding(bottom: 24);
      addTearDown(tester.view.reset);
      const tabs = {
        'Dashboard': '/auditee',
        'My Audit\nResults': '/auditee/status',
        'Evidence\nRequests': '/auditee/evidence-requests',
        'Documents': '/auditee/documents',
        'Help & Standards': '/auditee/standards',
        'Profile': '/auditee/profile'
      };
      final router = GoRouter(initialLocation: '/auditee', routes: [
        StatefulShellRoute(
          navigatorContainerBuilder: slidingBranchContainer,
          builder: (_, state, shell) => AuditeeShell(navigationShell: shell),
          branches: [
            for (final tab in tabs.entries)
              StatefulShellBranch(routes: [
                GoRoute(
                    path: tab.value,
                    builder: (context, state) => Align(
                        alignment: Alignment.bottomCenter,
                        child: Padding(
                            padding: EdgeInsets.only(
                                bottom: MediaQuery.paddingOf(context).bottom),
                            child: Text(tab.value)))),
              ]),
          ],
        ),
        GoRoute(
            path: '/auditee/notifications',
            builder: (_, state) =>
                const Scaffold(body: Text('Notifications page'))),
      ]);
      addTearDown(router.dispose);
      await tester.pumpWidget(MaterialApp.router(routerConfig: router));
      await tester.pumpAndSettle();
      for (final tab in tabs.entries.take(4)) {
        final label = find.text(tab.key);
        await tester.tap(label);
        await tester.pumpAndSettle();
        expect(tester.renderObject<RenderParagraph>(label).didExceedMaxLines,
            isFalse);
        if (tab.value == '/auditee' ||
            tab.value == '/auditee/status' ||
            tab.value == '/auditee/evidence-requests') {
          final page = find.ancestor(
              of: find.text(tab.value), matching: find.byType(Align));
          expect(tester.getBottomLeft(page.first).dy, 640);
        }
        expect(tester.getBottomLeft(find.text(tab.value)).dy,
            lessThan(tester.getTopLeft(find.byIcon(Icons.more_horiz)).dy));
        expect(tester.getBottomLeft(label).dy, lessThanOrEqualTo(616));
      }
      for (final item in ['Notifications', 'Help & Standards']) {
        await tester.tap(find.byIcon(Icons.more_horiz));
        await tester.pumpAndSettle();
        expect(find.text('Profile'), findsNothing);
        expect(find.text('Upload'), findsNothing);
        await tester.tap(find.text(item));
        await tester.pumpAndSettle();
        if (item == 'Notifications') {
          expect(find.text('Notifications page'), findsOneWidget);
          router.pop();
          await tester.pumpAndSettle();
        } else {
          expect(find.text('/auditee/standards'), findsOneWidget);
        }
      }
      expect(tester.takeException(), isNull);
    });
  }
}
