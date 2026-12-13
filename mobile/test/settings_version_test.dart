import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/super_admin/settings_readonly_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:provider/provider.dart';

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
  for (final role in [0, 1, 2, 3]) {
    testWidgets('Settings shows the installed app build for role $role',
        (tester) async {
      dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
      PackageInfo.setMockInitialValues(
          appName: 'CompliTrack',
          packageName: 'ph.edu.ustp.complitrack',
          version: '2.4.3',
          buildNumber: '118',
          buildSignature: '');
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(320, 650);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      await tester.pumpWidget(ChangeNotifierProvider(
          create: (_) => AuthProvider(authRepository: _Auth(role)),
          child: const MaterialApp(home: SettingsReadonlyScreen())));
      await tester.pumpAndSettle();
      expect(find.text(role == 0 ? 'System Settings' : 'Settings'),
          findsOneWidget);
      if (role != 0) {
        expect(find.text('Automated Backup'), findsNothing);
        expect(find.text('Open Notifications'), findsOneWidget);
      }
      await tester.drag(find.byType(ListView).first, const Offset(0, -1000));
      await tester.pumpAndSettle();
      expect(find.text('App Version'), findsOneWidget);
      expect(find.text('2.4.3 (Build 118)').hitTestable(), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }
}
