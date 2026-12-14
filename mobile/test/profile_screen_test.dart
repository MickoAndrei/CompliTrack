import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/core/utils/role_helper.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/common/profile_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  _Auth(this.role, {this.office = 'Quality Assurance', this.department});
  final String office;
  final String? department;
  final int role;
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (
            token: 'test',
            roleId: role,
            user: UserModel(
                id: 'id',
                userCode: 'USER-1',
                fullName: 'Alex With A Particularly Long Family Name',
                email: 'averylongemailaddress@example.com',
                roleId: role,
                roleSlug: RoleHelper.getRoleSlug(role),
                officeName: '',
                departmentId: department == null ? null : 'unit',
                isActive: true)
          );
  @override
  Future<List<String>> profileAssignment(String userId) async =>
      [if (department != null) department!, office];
  @override
  Future<Uint8List?> fetchAvatar() async => null;
  @override
  Future<String> updateFullName(String fullName) async => fullName;
  @override
  Future<void> cacheUser(UserModel user) async {}
}

void main() {
  setUp(() =>
      dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost'));
  testWidgets('omit unassigned units and show a department only once',
      (tester) async {
    for (final assigned in [false, true]) {
      await tester.pumpWidget(ChangeNotifierProvider(
          key: ValueKey(assigned),
          create: (_) => AuthProvider(
              authRepository: _Auth(2,
                  office:
                      assigned ? 'Department of Information Technology' : '  ',
                  department: assigned ? 'Information Technology' : null)),
          child: const MaterialApp(home: ProfileScreen())));
      await tester.pumpAndSettle();
      expect(find.text('Department / office'),
          assigned ? findsOneWidget : findsNothing);
      if (assigned)
        expect(
            find.text('Department of Information Technology'), findsOneWidget);
    }
  });
  for (var role = 0; role <= 3; role++) {
    testWidgets('Profile for ${RoleHelper.getRoleName(role)} at 320px',
        (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(320, 700);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetViewInsets);
      await tester.pumpWidget(ChangeNotifierProvider(
          create: (_) => AuthProvider(authRepository: _Auth(role)),
          child: const MaterialApp(home: ProfileScreen())));
      await tester.pumpAndSettle();
      expect(find.text(RoleHelper.getRoleName(role)), findsOneWidget);
      expect(find.text('Quality Assurance'), findsOneWidget);
      expect(find.text('Profile'), findsNothing);
      expect(find.text('Department / office'), findsOneWidget);
      Future<void> tap(Finder f) async {
        await tester.ensureVisible(f);
        await tester.pumpAndSettle();
        await tester.tap(f);
        await tester.pumpAndSettle();
      }

      await tester.tap(find.bySemanticsLabel('Change profile photo'));
      await tester.pumpAndSettle();
      expect(find.text('Upload Picture'), findsOneWidget);
      expect(find.text('Choose Picture'), findsOneWidget);
      expect(find.text('Save Picture'), findsNothing);
      await tap(find.byTooltip('Close'));
      await tap(find.text('Edit'));
      tester.view.viewInsets = const FakeViewPadding(bottom: 310);
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextFormField), 'Alex Cruz');
      await tap(find.text('Save Profile'));
      tester.view.resetViewInsets();
      await tester.pumpAndSettle();
      expect(find.text('Alex Cruz'), findsOneWidget);
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(find.text('Change Password'), 160,
          scrollable: find.byType(Scrollable).first);
      await tap(find.text('Change Password'));
      await tap(find.text('Update Password'));
      expect(find.text('Use at least 12 characters'), findsOneWidget);
      await tap(find.byTooltip('Show Current Password'));
      expect(find.byTooltip('Hide Current Password'), findsOneWidget);
      await tap(find.byTooltip('Close'));
      await tester.ensureVisible(find.text('Log Out'));
      await tester.pumpAndSettle();
      expect(find.text('Settings'), role == 0 ? findsNothing : findsOneWidget);
      expect(find.text('System Settings'),
          role == 0 ? findsOneWidget : findsNothing);
      expect(tester.takeException(), isNull);
    });
  }
}
