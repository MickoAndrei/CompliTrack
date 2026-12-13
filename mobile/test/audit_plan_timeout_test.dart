import 'package:complitrack/data/repositories/audit_plan_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('only register reads extend the connection and receive timeouts', () async {
    const normal = Duration(seconds: 15);
    final dio = Dio(BaseOptions(connectTimeout: normal, receiveTimeout: normal));
    addTearDown(dio.close);
    final requests = <RequestOptions>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      requests.add(options);
      handler.resolve(Response<Map<String, dynamic>>(
        requestOptions: options,
        statusCode: 200,
        data: {'plans': <Map<String, dynamic>>[]},
      ));
    }));
    final repository = AuditPlanRepository(dio: dio);
    expect((await repository.getPlans()).plans, isEmpty);
    await repository.save(null, {});
    expect(requests.first.connectTimeout, const Duration(seconds: 45));
    expect(requests.first.receiveTimeout, const Duration(seconds: 45));
    expect(requests.last.connectTimeout, normal);
    expect(requests.last.receiveTimeout, normal);
  });
}
