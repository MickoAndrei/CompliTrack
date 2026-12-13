import 'package:complitrack/presentation/widgets/admin_totals.dart';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/audit_review_repository.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/audit_reviews_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 1, user: null);
}

void main() {
  testWidgets(
      'ATL can change review queues and open the recorded checklist and findings',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.physicalSize = const Size(390, 780);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final dio = Dio();
    addTearDown(dio.close);
    final statuses = <String>[];
    final row = {
      'id': 'review-1',
      'code': 'IQA-01',
      'department': 'Engineering',
      'title': 'Process review',
      'auditor': 'Sample Auditor',
      'submitted': 'Dec 11, 2026',
      'progress': {'evaluated': 1, 'total': 1, 'percent': 100, 'N': 1},
    };
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      final Object data;
      if (options.path == '/api/v1/admin/audit-reviews') {
        final status = options.queryParameters['status'] as String;
        statuses.add(status);
        data = {
          'counts': {'submitted': 8, 'returned': 1, 'accepted': 0},
          'records': [
            for (int i = 0; i < (status == 'submitted' ? 8 : 1); i++)
              {...row, 'status': status, 'statusLabel': status}
          ],
          'total': status == 'submitted' ? 8 : 1,
          'page': 1,
          'lastPage': 1,
        };
      } else {
        expect(options.path, '/api/v1/admin/audit-reviews/review-1');
        data = {
          ...row,
          'status': 'returned',
          'statusLabel': 'Returned',
          'items': [
            {
              'question': 'Were records retained?',
              'result': 'N',
              'finding': 'Missing record'
            },
          ],
        };
      }

      handler.resolve(Response(
          requestOptions: options, statusCode: 200, data: {'data': data}));
    }));

    await tester.pumpWidget(ChangeNotifierProvider(
      create: (_) => AuthProvider(authRepository: _Auth()),
      child: MaterialApp(
          home:
              AuditReviewsScreen(repository: AuditReviewRepository(dio: dio))),
    ));
    await tester.pumpAndSettle();
    expect(find.text('8 reviews'), findsOneWidget);
    expect(find.text('Audit Reviews'), findsOneWidget);
    tester.view.physicalSize = const Size(320, 780);
    await tester.pumpAndSettle();
    final cards = find.byType(AdminTotal);
    expect(cards, findsNWidgets(3));
    expect(tester.widgetList<AdminTotal>(cards).map((card) => card.count),
        [8, 1, 0]);
    expect(tester.widget<AdminTotal>(cards.first).selected, isTrue);
    final submitted = tester.getRect(cards.first);
    final returned = tester.getRect(cards.at(1));
    final accepted = tester.getRect(cards.last);
    expect(returned.center.dy, submitted.center.dy);
    expect(accepted.center.dy, submitted.center.dy);
    expect(accepted.right, lessThanOrEqualTo(320));
    tester.view.physicalSize = const Size(390, 780);
    await tester.pumpAndSettle();
    final top = find.byTooltip('Back to top');
    final list = find.byType(ListView).first;
    final scroll = tester.widget<ListView>(list).controller!;
    expect(top, findsNothing);
    scroll.jumpTo(150);
    await tester.pumpAndSettle();
    expect(top, findsNothing);
    scroll.jumpTo(1050);
    await tester.pumpAndSettle();
    expect(top, findsOneWidget);
    final circle = find.byKey(const ValueKey('back-to-top-circle'));
    final full = tester.getRect(circle);
    final drag = await tester.startGesture(tester.getCenter(list));
    await drag.moveBy(const Offset(0, -95));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 250));
    expect(tester.getRect(circle).width, lessThan(full.width));
    expect(tester.getCenter(circle).dx, greaterThan(full.center.dx));
    await drag.up();
    await tester.pumpAndSettle();
    expect(tester.getRect(circle), full);
    await tester.tap(top);
    await tester.pumpAndSettle();
    expect(scroll.offset, 0);
    expect(top, findsNothing);
    tester.binding.platformDispatcher.accessibilityFeaturesTestValue =
        const FakeAccessibilityFeatures(disableAnimations: true);
    addTearDown(
        tester.binding.platformDispatcher.clearAccessibilityFeaturesTestValue);
    scroll.jumpTo(1050);
    await tester.pumpAndSettle();
    await tester.tap(top);
    expect(scroll.offset, 0);
    await tester.pumpAndSettle();
    tester.binding.platformDispatcher.clearAccessibilityFeaturesTestValue();
    await tester.tap(find.text('Returned'));
    await tester.pumpAndSettle();
    expect(find.text('1 review'), findsOneWidget);
    expect(tester.widget<AdminTotal>(cards.at(1)).selected, isTrue);
    expect(statuses, ['submitted', 'returned']);
    await tester.tap(find.text('Engineering'));
    await tester.pumpAndSettle();
    expect(find.text('Audit Results Review'), findsOneWidget);
    await tester.tap(find.text('Findings'));
    await tester.pumpAndSettle();
    expect(find.text('Missing record'), findsOneWidget);
    expect(find.text('Nonconformity'), findsOneWidget);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox.shrink());
  });
}
