import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/auditee/help_reference_screen.dart';
import 'package:complitrack/presentation/screens/auditee/finding_detail_screen.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

class _StubAuthRepository extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async {
    return (token: null, roleId: null, user: null);
  }
}

void main() {
  testWidgets('Auditee help searches standards and links to results',
      (tester) async {
    dotenv.loadFromString(
      envString:
          'COMPLITRACK_API_URL=http://10.0.2.2:8000\nCOMPLITRACK_REALTIME_URL=http://10.0.2.2:4000',
    );
    tester.view.physicalSize = const Size(320, 740);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final router = GoRouter(routes: [
      GoRoute(path: '/', builder: (_, __) => const HelpReferenceScreen()),
      GoRoute(
          path: '/auditee/status', builder: (_, __) => const Text('Results'))
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _StubAuthRepository()),
        child: MaterialApp.router(routerConfig: router)));
    await tester.pumpAndSettle();
    expect(find.byType(ExpansionTile), findsNWidgets(6));
    await tester.tap(find.byTooltip('Search help topics'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'ARTA 7');
    await tester.pumpAndSettle();
    expect(find.byType(ExpansionTile), findsOneWidget);
    await tester.tap(find.text('Check Audit Standards'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Zero contact'), findsOneWidget);
    final action = find.text('Open My Audit Results');
    await tester.ensureVisible(action);
    await tester.pumpAndSettle();
    await tester.tap(action);
    await tester.pumpAndSettle();
    expect(find.text('Results'), findsOneWidget);
  });

  for (final count in [0, 24]) {
    testWidgets('History with $count updates fits a narrow sheet',
        (tester) async {
      tester.view.physicalSize = const Size(320, 568);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(MaterialApp(
          home: Scaffold(
              body: Builder(
                  builder: (context) => TextButton(
                      onPressed: () => FindingDetailScreen.show(context,
                          checkCode: 'CAR-2026-0004',
                          referenceStandard: 'Procedure',
                          auditor: 'Auditor',
                          status: 'open',
                          statusHistory: List.generate(
                              count,
                              (i) => {
                                    'status': 'returned_for_revision',
                                    'timestamp': '2026-12-13T12:20:30Z'
                                  }),
                          linkedEvidence: count == 0 ? [] : ['QMS-123']),
                      child: const Text('Show'))))));
      await tester.tap(find.text('Show'));
      await tester.pumpAndSettle();
      expect(find.text('Open'), findsOneWidget);
      if (count == 0) {
        expect(find.text('No status changes recorded.'), findsOneWidget);
        expect(find.text('No evidence linked.'), findsOneWidget);
      } else {
        expect(find.byIcon(Icons.check_rounded), findsNWidgets(count - 1));
        expect(find.text('Returned for revision'), findsNWidgets(count));
        await tester.ensureVisible(find.text('Archive QMS-123'));
        await tester.pumpAndSettle();
        expect(find.text('Archive QMS-123').hitTestable(), findsOneWidget);
      }
      await tester.tap(find.byTooltip('Close history'));
      await tester.pumpAndSettle();
      expect(find.byType(FindingDetailScreen), findsNothing);
      expect(tester.takeException(), isNull);
    });
  }
}
