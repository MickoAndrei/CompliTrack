import 'package:complitrack/presentation/widgets/ustp_app_bar.dart';
import 'package:complitrack/presentation/widgets/current_user_avatar.dart';
import 'package:complitrack/presentation/navigation/sliding_branches.dart';
import 'package:complitrack/presentation/screens/admin/admin_notifications_screen.dart';
import 'package:complitrack/data/repositories/notification_repository.dart';
import 'package:complitrack/presentation/widgets/admin_totals.dart';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/atl_workspace_repository.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/navigation/admin_shell.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/admin_dashboard_screen.dart';
import 'package:complitrack/presentation/widgets/mobile_navigation_frame.dart';
import 'package:complitrack/presentation/widgets/ustp_logo.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 1, user: null);
}

void main() {
  testWidgets(
      'header stays fixed and mounted while tab bodies slide under the safe area',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    final router = GoRouter(initialLocation: '/admin', routes: [
      StatefulShellRoute(
          navigatorContainerBuilder: pinnedBranchContainer,
          builder: (_, __, shell) => AdminShell(navigationShell: shell),
          branches: [
            for (final section in AdminSection.values)
              StatefulShellBranch(routes: [
                GoRoute(
                    path: section.path,
                    builder: (_, __) => Scaffold(
                        appBar: const UstpAppBar(),
                        body: SizedBox.expand(key: ValueKey(section.path))))
              ])
          ])
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp.router(
            routerConfig: router,
            builder: (context, child) => MediaQuery(
                data: MediaQuery.of(context)
                    .copyWith(padding: const EdgeInsets.only(top: 24)),
                child: child!))));
    await tester.pumpAndSettle();
    final header = [
      find.byType(UstpLogo),
      find.byType(UstpNotificationButton),
      find.byType(CurrentUserAvatar)
    ];
    final positions = header.map(tester.getRect).toList();
    for (final rect in positions) {
      expect(rect.height, greaterThan(24));
      expect(rect.top, greaterThanOrEqualTo(24));
    }
    final bell = tester.element(header[1]);
    final dashboard = find.byKey(const ValueKey('/admin'));
    expect(tester.getTopLeft(dashboard).dy, 88);
    router.go(AdminSection.corrective.path);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 130));
    final incoming = find.byKey(ValueKey(AdminSection.corrective.path));
    expect(tester.getTopLeft(dashboard).dx, lessThan(0));
    expect(tester.getTopLeft(incoming).dx, greaterThan(0));
    expect(tester.getTopLeft(incoming).dy, 88);
    expect(header.map(tester.getRect).toList(), positions);
    expect(tester.element(header[1]), same(bell));
    await tester.pumpAndSettle();
    expect(header.map(tester.getRect).toList(), positions);
    expect(tester.element(header[1]), same(bell));
    expect(find.byTooltip('Notifications').hitTestable(), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets(
      'ATL reloads for the chosen IQA and keeps confirmed results on failure',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(390, 730);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);

    final dio = Dio();
    addTearDown(dio.close);
    final requestedCycles = <String>[];
    var unavailable = false;
    const cycle = '28d91bee64310fe1e7df2bf4ec457dcf05d7cacc';
    dio.interceptors.add(InterceptorsWrapper(onRequest: (request, handler) {
      expect(request.path, '/api/v1/admin/workspace');
      final selection = request.queryParameters['cycle'] as String;
      requestedCycles.add(selection);
      if (unavailable) {
        handler.reject(DioException(requestOptions: request));
        return;
      }
      final all = selection == 'all';
      handler.resolve(Response(
        requestOptions: request,
        data: {
          'data': {
            'stats': {
              'activeAudits': all ? 14 : 7,
              'pendingReviews': 3,
              'openCars': 5,
              'overdueCars': 2,
            },
            'people': {'auditors': 15, 'auditees': 22},
            'assignmentTotal': 19,
            'departmentCompliance': [
              {
                'name': 'Agricultural and Biosystem Engineering Department',
                'percentage': null,
                'completedAudits': 0,
                'counts': {'C': 0, 'N': 0, 'O': 0},
              },
              {
                'name': 'Civil Engineering',
                'percentage': 83.5,
                'completedAudits': 1,
                'counts': {'C': 167, 'N': 33, 'O': 5},
              },
              for (var i = 0; i < 7; i++)
                {
                  'name': 'Quality Office $i',
                  'percentage': 50,
                  'completedAudits': 1,
                  'counts': {'C': 1, 'N': 1, 'O': 0}
                },
            ],
            'auditFilter': {
              'selected': all ? 'all' : cycle,
              'options': [
                {'value': cycle, 'label': 'IQA · First Cycle'},
                {'value': 'all', 'label': 'All audits'},
              ],
            },
          },
        },
      ));
    }));

    await tester.pumpWidget(ChangeNotifierProvider(
      create: (_) => AuthProvider(authRepository: _Auth()),
      child: MaterialApp(
        home:
            AdminDashboardScreen(repository: AtlWorkspaceRepository(dio: dio)),
      ),
    ));
    await tester.pumpAndSettle();
    expect(find.text('Audit Team Leader Dashboard'), findsOneWidget);
    expect(find.byType(UstpLogo), findsOneWidget);
    expect(find.text('Compliance Overview'), findsNothing);
    final totals = find.byType(AdminTotals);
    expect(totals, findsOneWidget);
    expect(
        find.descendant(of: totals, matching: find.byType(Icon)), findsNothing);
    final metrics = find.byType(AdminTotal);
    expect(metrics, findsNWidgets(4));
    for (final width in [320.0, 390.0]) {
      tester.view.physicalSize = Size(width, 730);
      await tester.pumpAndSettle();
      final rects = [for (var i = 0; i < 4; i++) tester.getRect(metrics.at(i))];
      expect(rects.map((rect) => rect.top).toSet(), hasLength(1));
      expect(rects.last.right, lessThanOrEqualTo(width));
      expect(
          find
              .descendant(of: totals, matching: find.byType(InkWell))
              .hitTestable(),
          findsNWidgets(4));
    }
    final title = find.text('Organizational Compliance');
    expect(tester.getCenter(title).dy,
        closeTo(tester.getCenter(find.text('Reports').first).dy, 1));
    final name = find.text('Agricultural and Biosystem Engineering Department');
    expect(tester.widget<Text>(name).overflow, TextOverflow.ellipsis);
    expect(tester.widget<Text>(name).maxLines, 1);
    expect(tester.getCenter(name).dy,
        closeTo(tester.getCenter(find.text('Not Yet Assessed')).dy, 1));
    final list = find.byKey(const ValueKey('organization-compliance-list'));
    await tester.drag(list, const Offset(0, -250));
    await tester.pumpAndSettle();
    expect(find.text('Quality Office 6').hitTestable(), findsOneWidget);
    await tester.drag(list, const Offset(0, 250));
    await tester.pumpAndSettle();
    expect(find.text('Not Yet Assessed'), findsOneWidget);
    expect(find.text('83.5%'), findsOneWidget);
    expect(find.text('7'), findsOneWidget);

    await tester.tap(find.text('IQA · First Cycle'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('All audits').last);
    await tester.pumpAndSettle();
    expect(requestedCycles, ['latest', 'all']);
    expect(find.text('14'), findsOneWidget);

    unavailable = true;
    await tester.tap(find.text('All audits'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('IQA · First Cycle').last);
    await tester.pumpAndSettle();
    expect(find.text('Could not update. Showing the last loaded results.'),
        findsOneWidget);
    expect(find.text('All audits'), findsOneWidget);
    expect(find.text('14'), findsOneWidget);

    unavailable = false;
    await tester.tap(find.text('Retry'));
    await tester.pumpAndSettle();
    expect(requestedCycles, ['latest', 'all', cycle, cycle]);
    expect(find.text('7'), findsOneWidget);

    // Start outside the nested list to scroll the dashboard itself.
    await tester.dragFrom(const Offset(8, 650), const Offset(0, -550));
    await tester.pumpAndSettle();
    await tester.dragFrom(const Offset(8, 650), const Offset(0, -350));
    await tester.pumpAndSettle();
    expect(find.text('Requires Attention'), findsOneWidget);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets(
      'Bell updates the active ATL branch and content extends under the bar',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    final dio = Dio();
    addTearDown(dio.close);
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, h) {
      h.resolve(Response(requestOptions: req, statusCode: 200, data: {
        'data': [
          {
            '_id': 'alert',
            'title': 'CAR approval',
            'type': 'car_closure_recommended',
            'isRead': true,
            'createdAt': '2026-11-01T00:00:00Z'
          }
        ]
      }));
    }));
    final router = GoRouter(initialLocation: '/admin', routes: [
      StatefulShellRoute(
          navigatorContainerBuilder: slidingBranchContainer,
          builder: (ctx, state, shell) => AdminShell(navigationShell: shell),
          branches: [
            for (final section in AdminSection.values)
              StatefulShellBranch(routes: [
                GoRoute(
                    path: section.path,
                    builder: (ctx, state) => section == AdminSection.dashboard
                        ? Center(
                            child: TextButton(
                                onPressed: () =>
                                    AdminNotificationsScreen.showOverlay(ctx,
                                        repository:
                                            NotificationRepository(dio: dio)),
                                child: const Text('Bell')))
                        : Builder(
                            builder: (ctx) =>
                                ListView(
                                    key: const ValueKey('branch'),
                                    padding: EdgeInsets.only(
                                        bottom:
                                            MediaQuery.paddingOf(ctx).bottom),
                                    children: [
                                      Text(section.path),
                                      const SizedBox(height: 1400),
                                      const Text('Last item')
                                    ])))
              ])
          ])
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp.router(routerConfig: router)));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Bell'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('CAR approval'));
    await tester.pumpAndSettle();
    final frame = find.byType(MobileNavigationFrame);
    expect(tester.widget<MobileNavigationFrame>(frame).selectedIndex,
        AdminSection.corrective.index);
    expect(tester.widget<MobileNavigationFrame>(frame).floating, isTrue);
    expect(find.text('/admin/corrective'), findsOneWidget);
    final list = find.byKey(const ValueKey('branch'));
    expect(tester.getBottomLeft(list).dy,
        greaterThan(tester.getTopLeft(frame).dy));
    await tester.drag(list, const Offset(0, -1600));
    await tester.pumpAndSettle();
    expect(tester.getBottomLeft(find.text('Last item')).dy,
        lessThanOrEqualTo(tester.getTopLeft(frame).dy + 1));
  });

  testWidgets(
      'ATL keeps four audit tabs and highlights More for other sections',
      (tester) async {
    final router = GoRouter(
      initialLocation: AdminSection.dashboard.path,
      routes: [
        StatefulShellRoute(
          navigatorContainerBuilder: slidingBranchContainer,
          builder: (context, state, navigationShell) =>
              AdminShell(navigationShell: navigationShell),
          branches: [
            for (final section in AdminSection.values)
              StatefulShellBranch(routes: [
                GoRoute(
                  path: section.path,
                  builder: (context, state) =>
                      Center(child: Text(section.path)),
                ),
              ]),
          ],
        ),
      ],
    );
    addTearDown(router.dispose);
    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();

    final frame = tester
        .widget<MobileNavigationFrame>(find.byType(MobileNavigationFrame));
    expect(frame.destinations.map((d) => d.label), [
      'Dashboard',
      'Audit\nPlans',
      'Audit\nReviews',
      'CARs',
      'More',
    ]);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    for (final width in [320.0, 390.0, 520.0]) {
      tester.view.physicalSize = Size(width, 740);
      await tester.pumpAndSettle();
      for (final label in ['Audit Plans', 'Audit Reviews']) {
        final caption = find.text(label.replaceFirst(' ', '\n'));
        final button = find.byTooltip(label);
        expect(
            tester.getRect(button).contains(tester.getCenter(caption)), isTrue);
        expect(tester.getBottomLeft(caption).dy,
            lessThan(tester.getBottomLeft(button).dy));
      }
      expect(tester.takeException(), isNull);
    }
    await tester.tap(find.byTooltip('Audit Reviews'));
    await tester.pumpAndSettle();
    expect(find.text(AdminSection.reviews.path), findsOneWidget);

    await tester.tap(find.byTooltip('More sections'));
    await tester.pumpAndSettle();
    expect(tester.getCenter(find.text('Settings')).dy,
        tester.getCenter(find.text('Profile')).dy);
    await tester.tap(find.text('Settings'));
    await tester.pumpAndSettle();
    expect(find.text(AdminSection.settings.path), findsOneWidget);
    await tester.tap(find.byTooltip('More sections'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Reports'));
    await tester.pumpAndSettle();
    expect(find.text(AdminSection.reports.path), findsOneWidget);
    expect(
        tester
            .widget<MobileNavigationFrame>(find.byType(MobileNavigationFrame))
            .selectedIndex,
        4);
  });
}
