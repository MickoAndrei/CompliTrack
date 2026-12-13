import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/auditor/auditor_help_screen.dart';
import 'package:complitrack/presentation/navigation/auditor_shell.dart';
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
  testWidgets(
      'auditor help searches five topics and opens the correct mobile screens',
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
      GoRoute(path: '/', builder: (_, __) => const AuditorHelpScreen()),
      for (final target in [
        AuditorSection.audits,
        AuditorSection.corrective,
        AuditorSection.documents
      ])
        GoRoute(path: target.path, builder: (_, __) => Text(target.path))
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _StubAuthRepository()),
        child: MaterialApp.router(routerConfig: router)));
    await tester.pumpAndSettle();
    expect(find.byType(ExpansionTile), findsNWidgets(5));
    expect(find.text('Prepare Assigned Audits'), findsOneWidget);
    expect(find.text('Prepare Audit Plans'), findsNothing);
    await tester.tap(find.byTooltip('Search help topics'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'no matching topic');
    await tester.pumpAndSettle();
    expect(
        find.text('No matching topics. Try another keyword.'), findsOneWidget);
    await tester.tap(find.byTooltip('Close search'));
    await tester.pumpAndSettle();
    expect(find.byType(ExpansionTile), findsNWidgets(5));
    for (final (query, title, action, target) in [
      (
        'DPM',
        'Prepare Assigned Audits',
        'Open My Assigned Audits',
        AuditorSection.audits
      ),
      (
        'physical original',
        'Request & Review Evidence',
        'Open My Assigned Audits',
        AuditorSection.audits
      ),
      (
        'Draft CAR',
        'Evaluate & Submit N/C/O',
        'Open My Assigned Audits',
        AuditorSection.audits
      ),
      (
        'root cause',
        'Review Corrective Actions',
        'Open Corrective Actions',
        AuditorSection.corrective
      ),
      (
        'controlled forms',
        'Standards & Document Control',
        'Open Documents',
        AuditorSection.documents
      )
    ]) {
      await tester.tap(find.byTooltip('Search help topics'));
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextField), query);
      await tester.pumpAndSettle();
      expect(find.byType(ExpansionTile), findsOneWidget);
      await tester.tap(find.text(title));
      await tester.pumpAndSettle();
      await tester.ensureVisible(find.text(action));
      await tester.pumpAndSettle();
      await tester.tap(find.text(action));
      await tester.pumpAndSettle();
      expect(find.text(target.path), findsOneWidget);
      expect(tester.takeException(), isNull);
      router.go('/');
      await tester.pumpAndSettle();
    }
  });
}
