import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/repositories/system_health_repository.dart';
import 'package:complitrack/presentation/navigation/super_admin_shell.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/super_admin/documents_restricted_screen.dart';
import 'package:complitrack/presentation/screens/super_admin/super_admin_reference_screens.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

class FakeSystemHealthRepository implements SystemHealthRepository {
  @override
  Future<SystemHealthStatus> check() async {
    return SystemHealthStatus(
      components: {
        'Document storage': 'Operational',
        'Laravel web application': 'Operational',
        'MongoDB': 'Operational',
        'Node.js realtime service': 'Operational',
        'ONLYOFFICE': 'Unavailable',
        'Mobile API': 'Not monitored',
        'Laravel': 'Unknown',
        'Node.js Service': 'Unknown',
        'MongoDB Cluster': 'Unknown',
        'FCM Push Service': 'Unknown',
      },
      checkedAt: DateTime(2025, 1, 1, 12, 0, 0),
    );
  }
}

class _Auth extends AuthRepository {
  _Auth(this.role);
  final int role;
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: role, user: null);
  @override
  Future<Uint8List?> fetchAvatar() async => null;
}

void main() {
  setUp(() {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
  });

  testWidgets(
      'Super Admin sees technical document storage dashboard matching web version',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(390, 600);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final fakeRepo = FakeSystemHealthRepository();

    await tester.pumpWidget(
      ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth(0)),
        child: MaterialApp(
          home: DocumentsRestrictedScreen(healthRepository: fakeRepo),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Document Storage'), findsOneWidget);
    expect(find.textContaining('Technical administration ·'), findsNothing);
    final heading = tester.widget<Text>(find.text('Document Storage'));
    expect(heading.style?.fontSize, 20);
    expect(heading.style?.fontWeight, FontWeight.w700);
    expect(
      find.text(
          'Super Admin access: technical metadata and storage operations only.'),
      findsOneWidget,
    );
    expect(find.text('Storage service'), findsOneWidget);
    expect(find.text('Integrity checks'), findsOneWidget);
    expect(find.text('Backup / restore drill').hitTestable(), findsOneWidget);
    final headingPosition = tester.getTopLeft(find.text('Document Storage'));
    final scrollable = tester.state<ScrollableState>(find.byType(Scrollable));

    // Scroll down to expose diagnostics & restricted content sections
    await tester.drag(find.byType(ListView), const Offset(0, -400));
    await tester.pumpAndSettle();

    expect(scrollable.position.pixels, greaterThan(0));
    expect(tester.getTopLeft(find.text('Document Storage')), headingPosition);
    expect(find.text('Storage diagnostics'), findsOneWidget);
    expect(find.text('Restricted document content'), findsOneWidget);
    expect(
      find.textContaining(
          'Super Admins cannot browse, edit, share, or upload institutional audit documents.'),
      findsOneWidget,
    );
    expect(find.text('Storage status'), findsOneWidget);
    expect(find.text('Integrity metadata'), findsOneWidget);
    expect(find.text('Service health'), findsOneWidget);
    expect(find.text('Help'), findsOneWidget);
    final storage =
        tester.getRect(find.widgetWithText(OutlinedButton, 'Storage status'));
    final integrity = tester
        .getRect(find.widgetWithText(OutlinedButton, 'Integrity metadata'));
    final health =
        tester.getRect(find.widgetWithText(OutlinedButton, 'Service health'));
    final help = tester.getRect(find.widgetWithText(OutlinedButton, 'Help'));
    expect(storage.top, integrity.top);
    expect(health.top, help.top);
    expect(storage.left, health.left);
    expect(integrity.left, help.left);
    expect(storage.width, closeTo(integrity.width, 0.01));

    // Super Admins must not have text fields for document searching/editing
    expect(find.byType(TextField), findsNothing);
  });

  testWidgets(
      'Super Admin can open diagnostics modals for storage status and integrity metadata',
      (tester) async {
    final fakeRepo = FakeSystemHealthRepository();

    await tester.pumpWidget(
      ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth(0)),
        child: MaterialApp(
          home: DocumentsRestrictedScreen(healthRepository: fakeRepo),
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Scroll down to expose action chips
    await tester.drag(find.byType(ListView), const Offset(0, -400));
    await tester.pumpAndSettle();

    // Tap Integrity metadata chip
    await tester.tap(find.text('Integrity metadata'));
    await tester.pumpAndSettle();

    expect(find.text('Run integrity check'), findsOneWidget);
    expect(find.textContaining('writes a temporary file'), findsOneWidget);

    // Close modal
    await tester.tap(find.byIcon(Icons.close_rounded));
    await tester.pumpAndSettle();

    await tester.tap(find.widgetWithText(OutlinedButton, 'Service health'));
    await tester.pumpAndSettle();
    for (final service in SystemHealthStatus.dashboardServiceNames) {
      expect(find.text(service), findsOneWidget);
    }
    for (final label in [
      'Laravel',
      'Node.js Service',
      'MongoDB Cluster',
      'FCM Push Service',
      'Go to Technical Dashboard',
    ]) {
      expect(find.text(label), findsNothing);
    }
    await tester.tap(find.byIcon(Icons.close_rounded));
    await tester.pumpAndSettle();
  });

  testWidgets('Document Storage Help opens Help & Standards directly',
      (tester) async {
    final router = GoRouter(
      initialLocation: SuperAdminSection.documents.path,
      routes: [
        GoRoute(
          path: SuperAdminSection.documents.path,
          builder: (context, state) => DocumentsRestrictedScreen(
            healthRepository: FakeSystemHealthRepository(),
          ),
        ),
        GoRoute(
          path: SuperAdminSection.help.path,
          builder: (context, state) => const SuperAdminHelpScreen(),
        ),
      ],
    );
    addTearDown(router.dispose);
    await tester.pumpWidget(
      ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth(0)),
        child: MaterialApp.router(routerConfig: router),
      ),
    );
    await tester.pumpAndSettle();

    final help = find.widgetWithText(OutlinedButton, 'Help');
    await tester.ensureVisible(help);
    await tester.tap(help);
    await tester.pumpAndSettle();

    expect(find.text('Help & Standards'), findsOneWidget);
    expect(find.text('Document Safeguards'), findsOneWidget);
    expect(find.byType(AlertDialog), findsNothing);
  });
}
