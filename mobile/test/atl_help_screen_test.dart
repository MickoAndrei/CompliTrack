import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/admin_help_screen.dart';
import 'package:complitrack/presentation/screens/super_admin/super_admin_reference_screens.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 1, user: null);
  @override
  Future<Uint8List?> fetchAvatar() async => null;
}

void main() {
  testWidgets('ATL topics search and open native screens at 320px',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 680);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final router = GoRouter(routes: [
      GoRoute(path: '/', builder: (_, __) => const AdminHelpScreen()),
      GoRoute(
          path: '/admin/documents',
          builder: (_, __) => const Text('QMS Documents')),
      GoRoute(
          path: '/super-admin/help',
          builder: (_, __) => const SuperAdminHelpScreen())
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp.router(routerConfig: router)));
    await tester.pumpAndSettle();
    expect(find.byType(ExpansionTile), findsNWidgets(5));
    expect(find.text('Open in web portal'), findsNothing);
    await tester.tap(find.byTooltip('Search help topics'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'iso 9001');
    await tester.pumpAndSettle();
    expect(find.byType(ExpansionTile), findsOneWidget);
    await tester.tap(find.text('Standards & Document Control'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Non-Conformance'), findsOneWidget);
    await tester.ensureVisible(find.text('Open Documents'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Open Documents'));
    await tester.pumpAndSettle();
    expect(find.text('QMS Documents'), findsOneWidget);
    router.go('/super-admin/help');
    await tester.pumpAndSettle();
    expect(find.text('Manage Accounts'), findsOneWidget);
    expect(find.text('Prepare Audit Plans'), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
