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
  for (final action in ['accept', 'return', 'deliberation', 'conflict']) {
    testWidgets('Native review $action at 320px', (tester) async {
      dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
      tester.view.physicalSize = const Size(320, 710);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final dio = Dio();
      addTearDown(dio.close);
      final posts = <RequestOptions>[];
      final draft = action == 'deliberation';
      final row = <String, dynamic>{
        'id': 'r',
        'code': 'IQA-01',
        'title': 'Process',
        'department': 'Engineering',
        'version': 7,
        'status': draft ? 'accepted' : 'submitted',
        'attachments': [
          {
            'id': 'f',
            'name': 'DPM-ACAD-001',
            'fileName': 'guide.pdf',
            'canDownload': true
          },
          {'id': 'g', 'name': 'Restricted record', 'canDownload': false},
        ],
        'history': [
          {
            'action': 'published_assignment',
            'actor': 'Sample Auditor',
            'date': 'Dec 13, 2026 8:19:54 PM PHT (UTC+08:00)'
          },
          {
            'action': 'submit',
            'actor': 'Sample Auditor',
            'previousItems': [
              {'question': 'Earlier question'},
              {
                'question': 'Second question',
                'result': 'C',
                'remarks': 'Records checked'
              }
            ]
          },
        ],
        'snapshot': {'id': 'snap', 'number': 1},
        'progress': {'total': 1, 'evaluated': 1, 'percent': 100, 'N': 1},
        'items': [
          {
            'id': 'item',
            'question': 'Complete?',
            'result': 'N',
            'finding': 'Missing file'
          }
        ]
      };
      dio.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
        if (r.method == 'POST') {
          posts.add(r);
          if (action == 'conflict') {
            h.reject(DioException(
                requestOptions: r,
                response: Response(requestOptions: r, statusCode: 409)));
            return;
          }
        }
        h.resolve(Response(requestOptions: r, statusCode: 200, data: {
          'data': r.path.endsWith('audit-reviews')
              ? {
                  'records': [row],
                  'counts': {'submitted': 1},
                  'total': 1,
                  'page': 1,
                  'lastPage': 1
                }
              : row
        }));
      }));
      await tester.pumpWidget(ChangeNotifierProvider(
          create: (_) => AuthProvider(authRepository: _Auth()),
          child: MaterialApp(
              home: AuditReviewsScreen(
                  repository: AuditReviewRepository(dio: dio)))));
      await tester.pumpAndSettle();
      Future<void> tap(String label) async {
        await tester.ensureVisible(find.text(label).last);
        await tester.tap(find.text(label).last);
        await tester.pumpAndSettle();
      }

      await tap('Engineering');
      if (action == 'accept') {
        await tap('Evidence');
        expect(find.text('PDF document'), findsOneWidget);
        expect(find.text('Restricted'), findsOneWidget);
        expect(find.byTooltip('Preview DPM-ACAD-001'), findsOneWidget);
        await tap('History');
        expect(find.text('Assignment published'), findsOneWidget);
        expect(find.text('Audit submitted'), findsOneWidget);
        expect(find.text('Sample Auditor'), findsNWidgets(2));
        expect(find.text('Date unavailable'), findsNothing);
        await tap('Previous evaluation');
        expect(find.text('Item 1 of 2'), findsOneWidget);
        expect(find.text('Pending'), findsOneWidget);
        expect(find.text('Item 2 of 2'), findsOneWidget);
        expect(find.text('Compliant'), findsOneWidget);
        expect(find.text('Records checked'), findsOneWidget);
        expect(find.text('Earlier question'), findsOneWidget);
        await tap('Previous evaluation');
        expect(find.text('Earlier question'), findsNothing);
      }
      await tap(draft ? 'Deliberation' : 'Review decision');
      if (action == 'return') {
        await tap('Return for revision');
        expect(find.textContaining('Explain what'), findsOneWidget);
        expect(posts, isEmpty);
      }
      await tester.enterText(
          find.byType(TextFormField).first, 'Review the missing file.');
      await tester.pumpAndSettle();
      if (draft) {
        await tap('Save confidential draft');
        expect(posts.single.data['submissionId'], 'snap');
        expect(posts.single.data['decisions'][0]['itemId'], 'item');
      } else {
        await tap(
            action == 'return' ? 'Return for revision' : 'Accept results');
        expect(posts, isEmpty);
        await tap(action == 'return' ? 'Return' : 'Accept');
        expect(posts.single.data['action'],
            action == 'return' ? 'return' : 'accept');
        if (action == 'conflict')
          expect(find.text('Reload audit'), findsOneWidget);
      }
      expect(
          posts.single.path,
          draft
              ? '/api/v1/admin/audit-reviews/r/deliberation'
              : '/api/v1/admin/audit-reviews/r/decision');
      expect(posts.single.data['version'], 7);
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox.shrink());
    });
  }

  testWidgets(
      'Accepted results retain expansion and scroll offset during refresh',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.physicalSize = const Size(390, 724);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final dio = Dio();
    addTearDown(dio.close);
    var requests = 0;
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      requests++;
      handler.resolve(Response(requestOptions: options, statusCode: 200, data: {
        'data': {
          'records': [
            for (var i = 0; i < 5; i++) {'department': 'Office $i'}
          ],
          'consolidation': [
            for (var i = 0; i < 10; i++)
              {
                'unit': 'Unit $i',
                'cycle': 'Cycle $requests',
                'campus': 'Claveria',
                'process': 'Process not recorded',
                'audits': 1,
                'N': 1,
                'C': 2,
                'O': 0
              }
          ]
        }
      }));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home: AuditReviewsScreen(
                repository: AuditReviewRepository(dio: dio)))));
    await tester.pumpAndSettle();
    final scroll =
        tester.widget<ListView>(find.byType(ListView).first).controller!;
    final header = find.text('Accepted results');
    await tester.scrollUntilVisible(header, 300,
        scrollable: find.byType(Scrollable).first);
    await tester.pumpAndSettle();
    await tester.tap(header);
    await tester.pumpAndSettle();
    scroll.jumpTo(scroll.offset + 690);
    await tester.pumpAndSettle();
    final offset = scroll.offset;
    expect(find.text('Unit 3'), findsOneWidget);
    expect(find.text('Process not recorded'), findsNothing);
    final refresh = tester
        .widget<RefreshIndicator>(find.byType(RefreshIndicator))
        .onRefresh();
    await tester.pump();
    expect(scroll.offset, closeTo(offset, 1));
    await tester.pumpAndSettle();
    await refresh;
    expect(find.text('Cycle 2'), findsNWidgets(10));
    expect(scroll.offset, closeTo(offset, 1));
    scroll.jumpTo(0);
    await tester.pumpAndSettle();
    scroll.jumpTo(offset);
    await tester.pumpAndSettle();
    expect(find.text('Unit 3'), findsOneWidget);
    await tester.ensureVisible(header);
    await tester.pumpAndSettle();
    await tester.tap(header);
    await tester.pumpAndSettle();
    expect(find.text('Unit 3'), findsNothing);
  });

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
