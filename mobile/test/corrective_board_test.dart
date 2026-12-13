import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/repositories/compliance_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/auditor/corrective_board_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 2, user: null);
  @override
  Future<Uint8List?> fetchAvatar() async => null;
}

Future<void> tab(WidgetTester tester, String name) async {
  final label =
      find.descendant(of: find.byType(TabBar), matching: find.text(name));
  await tester.ensureVisible(label);
  await tester.pumpAndSettle();
  await tester.tap(label);
  await tester.pumpAndSettle();
}

void main() {
  setUp(() =>
      dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost'));

  testWidgets(
      'failed department refresh retains selection and retries the same filter',
      (tester) async {
    final dio = Dio();
    addTearDown(dio.close);
    final requests = <Map<String, dynamic>>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (request, handler) {
      requests.add(Map<String, dynamic>.from(request.queryParameters));
      if (requests.length == 2) {
        handler.reject(DioException(
            requestOptions: request, type: DioExceptionType.connectionError));
        return;
      }
      handler.resolve(Response(requestOptions: request, statusCode: 200, data: {
        'data': [],
        'summary': {},
        'meta': {'total': 0, 'currentPage': 1, 'lastPage': 1},
        'departments': [
          {'id': 'dept1', 'name': 'Engineering'}
        ],
      }));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
      create: (_) => AuthProvider(authRepository: _Auth()),
      child: MaterialApp(
          home: CorrectiveBoardScreen(
              repository: ComplianceRepository(dio: dio))),
    ));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Filter CARs'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('All departments'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Engineering').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Apply filters'));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    expect(find.text('Engineering'), findsOneWidget);
    expect(requests.last['departmentId'], 'dept1');
    await tester.scrollUntilVisible(find.text('Retry'), 200,
        scrollable: find.byType(Scrollable).first);
    await tester.tap(find.text('Retry'));
    await tester.pumpAndSettle();
    expect(requests.last['departmentId'], 'dept1');
    expect(requests.length, 3);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets(
      'web-style records filter and scroll continuously on a narrow phone',
      (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final dio = Dio();
    addTearDown(dio.close);
    final requests = <Map<String, dynamic>>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (request, handler) {
      requests.add(Map<String, dynamic>.from(request.queryParameters));
      if (request.queryParameters['page'] == null) {
        expect(request.queryParameters['correctiveActions'], 1);
        handler
            .resolve(Response(requestOptions: request, statusCode: 200, data: {
          'data': {
            'checkCode': 'CHK-2',
            'displayStatus': 'open',
            'auditItem': 'Check records',
            'finding': 'Missing signature',
            'nextAction': 'Review evidence.',
            'carSummary': {
              'checkCode': 'CHK-2',
              'departmentName': 'Engineering',
              'statusLabel': 'Issued / Open',
              'verification': 'Pass',
              'official': {
                'Issue': 'Missing signature',
                'Assigned To': 'Test User',
                'Target Closed-Out Date': 'Dec 14, 2026'
              }
            },
            'part2': {'rootCause': 'Unclear process'},
            'verificationHistory': [
              {'remarks': 'Checked records'}
            ],
            'timeline': [
              for (var i = 0; i < 20; i++)
                {'label': 'Issued to owner', 'actor': 'Ana'}
            ],
            'carPart1': {'criterion': 'Approval control'},
            'evidence': [
              {'fileName': 'report.pdf', 'canDownload': true}
            ]
          }
        }));
        return;
      }
      final page = request.queryParameters['page'] as int;
      handler.resolve(Response(requestOptions: request, statusCode: 200, data: {
        'data': [
          {
            '_id': 'check$page',
            'checkCode': 'CHK-$page',
            'auditItem': 'Review the documented laboratory procedures',
            'finding': 'Updated procedures require supporting evidence.',
            'departmentName': 'College of Engineering and Technology',
            'auditeeName': 'Alex Auditee',
            'displayStatus': 'in_progress',
            'statusLabel': 'In Progress',
            'dueDate': null,
          }
        ],
        'summary': {
          'total': 12,
          'inProgress': 9,
          'awaitingVerification': 2,
          'closed': 1
        },
        'departments': [
          {'id': 'dept1', 'name': 'Engineering'}
        ],
        'meta': {'total': 12, 'currentPage': page, 'lastPage': 2},
      }));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
      create: (_) => AuthProvider(authRepository: _Auth()),
      child: MaterialApp(
          home: CorrectiveBoardScreen(
              repository: ComplianceRepository(dio: dio))),
    ));
    await tester.pumpAndSettle();
    expect(find.text('Total Actions'), findsOneWidget);
    expect(find.text('12'), findsOneWidget);
    expect(requests.first['correctiveActions'], 1);
    expect(tester.takeException(), isNull);

    await tester.enterText(find.byType(TextField), 'laboratory');
    await tester.pump(const Duration(milliseconds: 400));
    await tester.pumpAndSettle();
    expect(requests.last['search'], 'laboratory');
    expect(requests.firstWhere((r) => r['search'] == 'laboratory')['page'], 1);
    await tester.tap(find.byTooltip('Filter CARs'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('All statuses'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Open'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Apply filters'));
    await tester.pumpAndSettle();
    expect(requests.last['status'], 'open');

    await tester.scrollUntilVisible(find.text('CHK-2'), 200,
        scrollable: find.byType(Scrollable).first);
    await tester.pumpAndSettle();
    expect(requests.last['page'], 2);
    expect(requests.last['search'], 'laboratory');
    expect(find.text('CHK-2'), findsOneWidget);
    expect(find.text('View Details'), findsWidgets);
    expect(find.byTooltip('View History'), findsWidgets);
    expect(find.text('Due date not recorded'), findsWidgets);
    expect(find.text('Next'), findsNothing);
    await tester.ensureVisible(find.text('View Details').last);
    await tester.tap(find.text('View Details').last);
    await tester.pumpAndSettle();
    expect(find.text('Missing signature'), findsNWidgets(2));
    expect(find.text('Next action'), findsOneWidget);
    expect(find.text('Review evidence.'), findsOneWidget);
    expect(find.text('Target close-out'), findsOneWidget);
    expect(find.text('Approval control'), findsOneWidget);
    await tab(tester, 'Plan');
    expect(find.text('Unclear process'), findsOneWidget);
    await tab(tester, 'Verification');
    expect(find.text('Checked records'), findsOneWidget);
    await tab(tester, 'Evidence');
    expect(find.text('report.pdf'), findsOneWidget);
    await tab(tester, 'History');
    expect(find.text('Status history'), findsOneWidget);
    await tester.fling(find.byKey(const PageStorageKey('History')),
        const Offset(0, -500), 1600);
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Back to top'));
    await tester.pumpAndSettle();
    expect(find.byTooltip('Back to top'), findsNothing);
    expect(find.text('Status history').hitTestable(), findsOneWidget);
    expect(find.text('Verify correction'), findsNothing);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox());
  });
}
