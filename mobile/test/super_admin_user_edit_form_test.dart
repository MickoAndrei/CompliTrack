import 'package:complitrack/data/models/department_model.dart';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/user_repository.dart';
import 'package:complitrack/presentation/screens/super_admin/super_admin_user_edit_form.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeUserRepository extends UserRepository {
  _FakeUserRepository();

  @override
  Future<Map<String, dynamic>> checkEmail(String email) async {
    if (email == 'taken@example.com') {
      throw DioException(
        requestOptions: RequestOptions(path: ''),
        response: Response(
          requestOptions: RequestOptions(path: ''),
          statusCode: 409,
          data: {'message': 'Email already registered'},
        ),
      );
    }
    return {'message': 'Email is available for registration.'};
  }

  @override
  Future<UserModel> createUser({
    required String fullName,
    required String email,
    required int roleId,
    String? departmentId,
    String? officeName,
    List<String>? assignedDepartmentIds,
    String? archiveResponsibility,
    List<String>? archiveUnitIds,
    List<String>? archiveCollegeIds,
    String? archiveCluster,
    List<Map<String, String>>? administrativeScopes,
  }) async {
    return UserModel(
      id: 'user_created',
      userCode: 'AUD-99',
      fullName: fullName,
      email: email,
      roleId: roleId,
      roleSlug: 'auditee',
      officeName: officeName ?? '',
      isActive: true,
      administrativeScopes: administrativeScopes ?? const [],
    );
  }
}

void main() {
  setUp(() => dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost'));

  testWidgets('renders Create User form matching web inputs and activation email note', (tester) async {
    bool saved = false;
    bool cancelled = false;

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SuperAdminUserEditForm(
            user: null,
            departments: const [
              DepartmentModel(
                id: 'dept1',
                departmentCode: 'IT',
                departmentName: 'Information Technology',
                collegeName: 'CET',
                campusName: 'Claveria',
              ),
            ],
            options: const {
              'clusters': [
                {'id': 'cluster1', 'name': 'Cluster Alpha'},
              ],
              'colleges': [
                {'_id': 'college1', 'name': 'College of Engineering'},
              ],
              'campuses': [
                {'_id': 'campus1', 'name': 'Claveria'},
              ],
              'departments': [
                {
                  '_id': 'dept1',
                  'name': 'Information Technology',
                  'active': true,
                  'campusId': 'campus1',
                  'collegeId': 'college1',
                },
              ],
              'responsibilities': [
                'department_head',
                'college_dean',
                'college_secretary',
                'cluster_administrator',
                'faculty_staff',
              ],
            },
            onCancel: () => cancelled = true,
            onSaved: () => saved = true,
            repository: _FakeUserRepository(),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('USER ACCOUNT'), findsOneWidget);
    expect(find.text('Create User'), findsOneWidget);
    expect(find.text('* Required field'), findsOneWidget);
    expect(
      find.text('An account activation link valid for 24 hours will be emailed to the user.'),
      findsOneWidget,
    );

    // Enter name & email into TextFormFields
    final textFields = find.byType(TextFormField);
    await tester.enterText(textFields.at(0), 'Jane Doe');
    await tester.enterText(textFields.at(1), 'jane@example.com');
    await tester.pumpAndSettle();

    // Tap Review Account button
    await tester.tap(find.text('Review Account'));
    await tester.pumpAndSettle();

    // Review step displays summary details
    expect(find.text('Jane Doe'), findsOneWidget);
    expect(find.text('jane@example.com'), findsOneWidget);

    // Tap Create User button in review view
    await tester.tap(find.widgetWithText(ElevatedButton, 'Create User'));
    await tester.pumpAndSettle();

    expect(saved, isTrue);
    expect(cancelled, isFalse);
  });
}
