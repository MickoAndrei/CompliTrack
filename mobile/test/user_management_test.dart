import 'package:complitrack/data/repositories/user_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('UserRepository sends management=1 for Super Admin and management=0 for ATL', () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    final queries = <Map<String, dynamic>>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      queries.add(options.queryParameters);
      handler.resolve(Response(requestOptions: options, statusCode: 200, data: {
        'data': [
          {
            '_id': '66aabbccddeeff0011223344',
            'userCode': 'USR-01',
            'fullName': 'Admin User',
            'email': 'admin@ustp.edu.ph',
            'roleId': 0,
            'roleSlug': 'super_admin',
            'officeName': 'ICT',
            'isActive': true,
          }
        ],
        'meta': {'currentPage': 1, 'perPage': 20, 'total': 1, 'lastPage': 1},
        'summary': {'total': 1, 'active': 1, 'inactive': 0},
      }));
    }));

    final repo = UserRepository(dio: dio);

    // Super Admin request
    await repo.getUsersPaged(management: true);
    expect(queries[0]['management'], 1);

    // ATL request
    await repo.getUsersPaged(management: false);
    expect(queries[1]['management'], 0);
  });

  test('UserRepository fetches individual user detail via API v2', () async {
    final dio = Dio();
    addTearDown(() => dio.close());
    final paths = <String>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      paths.add(options.path);
      handler.resolve(Response(requestOptions: options, statusCode: 200, data: {
        'data': {
          '_id': '66aabbccddeeff0011223344',
          'userCode': 'USR-01',
          'fullName': 'Admin User',
          'email': 'admin@ustp.edu.ph',
          'roleId': 0,
          'roleSlug': 'super_admin',
          'officeName': 'ICT',
          'isActive': true,
        },
      }));
    }));

    final repo = UserRepository(dio: dio);
    final user = await repo.getUser('66aabbccddeeff0011223344');
    expect(paths.single, '/api/v2/users/66aabbccddeeff0011223344');
    expect(user.fullName, 'Admin User');
  });
}
