import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/repositories/department_repository.dart';
import 'package:complitrack/data/repositories/user_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/admin_user_management_screen.dart';
import 'package:complitrack/presentation/screens/admin/department_management_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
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
  setUp(() =>
      dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost'));

  Future<void> mount(WidgetTester tester, Widget screen, int role) async {
    await tester.pumpWidget(ChangeNotifierProvider(
      create: (_) => AuthProvider(authRepository: _Auth(role)),
      child: MaterialApp(home: screen),
    ));
    await tester.pumpAndSettle();
  }

  Dio directoryDio(List<Map<String, Object?>> rows) {
    final dio = Dio();
    addTearDown(dio.close);
    dio.interceptors.add(InterceptorsWrapper(onRequest: (request, handler) {
      expect(request.method, 'GET');
      handler.resolve(Response(
          requestOptions: request, statusCode: 200, data: {'data': rows}));
    }));
    return dio;
  }

  testWidgets('ATL users are searchable with no account write actions',
      (tester) async {
    final dio = directoryDio([
      {
        '_id': 'user1',
        'userCode': 'AUD-1',
        'fullName': 'Alex Auditor',
        'email': 'alex@example.com',
        'roleId': 2,
        'isActive': true,
      }
    ]);
    await mount(tester,
        AdminUserManagementScreen(repository: UserRepository(dio: dio)), 1);
    expect(find.text('Alex Auditor'), findsOneWidget);
    for (final label in [
      'Create User',
      'Edit',
      'Deactivate',
      'Reset',
      'Save User'
    ]) {
      expect(find.text(label), findsNothing);
    }
    await tester.enterText(find.byType(TextField), 'missing');
    await tester.pumpAndSettle();
    expect(find.text('No users found'), findsOneWidget);
    await tester.enterText(find.byType(TextField), 'Alex');
    await tester.pumpAndSettle();
    expect(find.text('Alex Auditor'), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets('ATL directory combines pages, sorts and filters at 320px',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 780);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final dio = Dio();
    addTearDown(dio.close);
    const longName = 'Zoe With A Particularly Long Family Name';
    dio.interceptors.add(InterceptorsWrapper(onRequest: (request, handler) {
      expect(request.method, 'GET');
      final first = request.queryParameters['page'] == 1;
      handler.resolve(Response(requestOptions: request, statusCode: 200, data: {
        'data': [
          {
            '_id': first ? 'a' : 'z',
            'userCode': first ? 'AUD-1' : 'OFF-2',
            'fullName': first ? 'Alex' : longName,
            'email': 'example@example.com',
            'officeName': 'Quality Assurance',
            'roleId': first ? 2 : 3,
            'isActive': first
          }
        ],
        'meta': {'lastPage': 2, 'total': 2}
      }));
    }));
    await mount(tester,
        AdminUserManagementScreen(repository: UserRepository(dio: dio)), 1);
    expect(find.text('2 users'), findsOneWidget);
    expect(find.text('Total Users'), findsOneWidget);
    Future<void> tap(Finder finder) async {
      await tester.tap(finder);
      await tester.pumpAndSettle();
    }

    await tap(find.byTooltip('Filter users'));
    await tap(find.text('Name A to Z'));
    await tap(find.text('Name Z to A'));
    await tap(find.text('Apply filters'));
    expect(tester.getTopLeft(find.text(longName)).dy,
        lessThan(tester.getTopLeft(find.text('Alex')).dy));
    await tap(find.byTooltip('Filter users'));
    await tap(find.text('All roles'));
    await tap(find.text('Auditee'));
    await tap(find.text('Apply filters'));
    expect(find.text('1 user'), findsOneWidget);
    expect(find.text('Alex'), findsNothing);
    await tap(find.text(longName));
    expect(find.text('User details'), findsOneWidget);
    expect(find.text('Departments and offices'), findsOneWidget);
    await tap(find.byType(CloseButton));
    expect(find.text('User details'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  for (final role in [1, 0]) {
    testWidgets(
        'office write controls are ${role == 0 ? 'available to super admin' : 'hidden from ATL'}',
        (tester) async {
      final dio = directoryDio([
        {
          '_id': 'dept1',
          'departmentCode': 'CET-IT',
          'departmentName': 'Information Technology',
          'collegeName': 'CET',
          'campusName': 'Claveria',
        }
      ]);
      await mount(
          tester,
          DepartmentManagementScreen(
              repository: DepartmentRepository(dio: dio)),
          role);
      expect(find.text('Information Technology'), findsOneWidget);
      expect(
        find.text('Register organization'),
        role == 0 ? findsOneWidget : findsNothing,
      );
      await tester.tap(find.byTooltip('Actions for Information Technology'));
      await tester.pumpAndSettle();
      for (final label in ['Edit', 'Delete']) {
        expect(find.text(label), role == 0 ? findsOneWidget : findsNothing);
      }
      if (role == 0) {
        await tester.tap(find.text('Edit'));
        await tester.pumpAndSettle();
        expect(find.text('Save Changes'), findsOneWidget);
      }
      await tester.pumpWidget(const SizedBox());
    });
  }

  testWidgets(
      'registry registers a satellite campus office using its parent ID',
      (tester) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final dio = Dio();
    addTearDown(dio.close);
    Object? submitted;
    const campusId = '123456789012345678901234';
    dio.interceptors.add(InterceptorsWrapper(onRequest: (request, handler) {
      final Object data;
      if (request.method == 'POST') {
        expect(request.path, '/api/v1/organizations');
        submitted = request.data;
        data = {'data': {}};
      } else if (request.path.endsWith('/organizations')) {
        data = {
          'campuses': [
            {
              '_id': campusId,
              'campusName': 'Balubal',
              'campusType': 'satellite',
              'isActive': true,
            },
          ],
          'colleges': [],
        };
      } else {
        data = {'data': []};
      }
      handler.resolve(Response(requestOptions: request, data: data));
    }));
    await mount(
      tester,
      DepartmentManagementScreen(repository: DepartmentRepository(dio: dio)),
      0,
    );
    Future<void> tap(Finder finder) async {
      await tester.ensureVisible(finder);
      await tester.tap(finder);
      await tester.pumpAndSettle();
    }

    await tap(find.text('Register organization'));
    expect(find.text('Add Department'), findsNothing);
    await tester.enterText(find.byType(TextFormField).at(0), 'Services Office');
    await tester.enterText(find.byType(TextFormField).at(1), 'SERV');
    await tap(find.text('College / administrative office'));
    await tap(find.widgetWithText(MenuItemButton, 'Satellite Campus'));
    await tap(find.text('Select an option'));
    await tap(find.widgetWithText(MenuItemButton, 'Balubal'));
    await tap(find.text('Department'));
    await tap(find.widgetWithText(MenuItemButton, 'Office'));
    await tap(find.widgetWithText(FilledButton, 'Register organization'));
    expect(submitted, {
      'level': 'unit',
      'name': 'Services Office',
      'code': 'SERV',
      'parentLevel': 'campus',
      'parentId': campusId,
      'kind': 'office',
    });
    expect(find.text('Organizational Registry'), findsOneWidget);
    expect(find.text('Organization registered.'), findsOneWidget);
  });

  testWidgets('Organization Registry pages preserve search, campus and sort',
      (tester) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final dio = Dio();
    addTearDown(dio.close);
    final requests = <Map<String, dynamic>>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (request, handler) {
      if (request.path.endsWith('/organizations')) {
        handler.resolve(Response(requestOptions: request, data: {
          'campuses': [
            {'campusName': 'Claveria'}
          ],
        }));
        return;
      }
      final query = request.queryParameters;
      requests.add(query);
      final page = query['page'] as int;
      handler.resolve(Response(requestOptions: request, data: {
        'data': [
          {
            '_id': 'org$page',
            'departmentName': 'Engineering $page',
            'departmentCode': 'ORG-$page',
            'campusName': 'Claveria',
          },
        ],
        'meta': {'currentPage': page, 'lastPage': 2, 'total': 22},
      }));
    }));

    await mount(
        tester,
        DepartmentManagementScreen(repository: DepartmentRepository(dio: dio)),
        0);
    expect(find.text('Organizational Registry'), findsOneWidget);
    expect(find.text('22 records · Page 1 of 2'), findsOneWidget);
    Future<void> tap(Finder finder) async {
      await tester.tap(finder);
      await tester.pumpAndSettle();
    }

    await tap(find.text('Next'));
    expect(find.text('Engineering 2'), findsOneWidget);
    await tester.enterText(find.byType(TextField), 'Engineering');
    await tester.pumpAndSettle();
    expect(requests.last['page'], 1);
    await tap(find.text('Next'));
    await tap(find.text('Filters & sort'));
    await tap(find.text('All campuses'));
    await tap(find.widgetWithText(MenuItemButton, 'Claveria'));
    await tap(find.text('All statuses'));
    await tap(find.widgetWithText(MenuItemButton, 'Active'));
    await tap(find.text('Name: A to Z'));
    await tap(find.widgetWithText(MenuItemButton, 'Code: Z to A'));
    await tap(find.text('Apply'));
    expect(requests.last['page'], 1);
    await tap(find.text('Next'));
    expect(requests.last, {
      'page': 2,
      'perPage': 20,
      'campusName': 'Claveria',
      'search': 'Engineering',
      'status': 'active',
      'sortBy': 'departmentCode',
      'sortDirection': 'desc',
    });
    expect(find.text('22 records · Page 2 of 2'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
