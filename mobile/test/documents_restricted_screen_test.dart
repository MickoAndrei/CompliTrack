import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/repositories/system_health_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/super_admin/documents_restricted_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class FakeSystemHealthRepository implements SystemHealthRepository {
  @override
  Future<SystemHealthStatus> check() async {
    return SystemHealthStatus(
      components: {
        'Document storage': 'Operational',
        'Laravel web application': 'Operational',
        'MongoDB': 'Operational',
      },
      checkedAt: DateTime(2025, 1, 1, 12, 0, 0),
    );
  }
}

class _Auth extends AuthRepository {
  _Auth(this.role);
  final int role;
  @override
  Future<({String? token, int? roleId, UserModel? user})> getSavedSession() async =>
      (token: 'test', roleId: role, user: null);
  @override
  Future<Uint8List?> fetchAvatar() async => null;
}

void main() {
  setUp(() {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
  });

  testWidgets('Super Admin sees technical document storage dashboard matching web version',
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

    expect(find.text('Document Storage'), findsWidgets);
    expect(
      find.textContaining('Super Admin access is limited to technical metadata'),
      findsOneWidget,
    );
    expect(find.text('Storage service'), findsOneWidget);
    expect(find.text('Integrity checks'), findsOneWidget);
    expect(find.text('Backup / restore drill'), findsOneWidget);

    // Scroll down to expose diagnostics & restricted content sections
    await tester.drag(find.byType(ListView), const Offset(0, -400));
    await tester.pumpAndSettle();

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

    // Super Admins must not have text fields for document searching/editing
    expect(find.byType(TextField), findsNothing);
  });

  testWidgets('Super Admin can open diagnostics modals for storage status and integrity metadata',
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

    // Tap Help chip
    await tester.tap(find.text('Help'));
    await tester.pumpAndSettle();

    expect(find.text('Technical Administration'), findsOneWidget);
    expect(find.text('Got it'), findsOneWidget);
  });
}
