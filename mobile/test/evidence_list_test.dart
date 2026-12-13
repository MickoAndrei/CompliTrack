import 'package:complitrack/core/services/mobile_telemetry.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/evidence_repository.dart';
import 'package:complitrack/presentation/screens/auditee/evidence_requests_screen.dart';
import 'package:complitrack/presentation/screens/auditee/evidence_request_detail.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 3, user: null);
}

void main() {
  testWidgets('Evidence requests append automatically and return to the top',
      (t) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    await t.binding.setSurfaceSize(const Size(390, 680));
    addTearDown(() => t.binding.setSurfaceSize(null));
    final client = Dio();
    addTearDown(client.close);
    var updated = false;
    final pages = <int>[];
    client.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
      final page = r.queryParameters['page'] as int;
      pages.add(page);
      h.resolve(Response(requestOptions: r, data: <String, dynamic>{
        'summary': {
          'active': 0,
          'awaiting': 0,
          'submitted': 0,
          'completed': 14
        },
        'total': 14,
        'current_page': page,
        'last_page': 2,
        'data': [
          for (int i = page == 1 ? 1 : 13; i <= (page == 1 ? 12 : 14); i++)
            <String, dynamic>{
              'id': '$i',
              'auditId': 'audit',
              'title': updated && i == 14 ? 'Updated request 14' : 'Request $i',
              'description': 'Inspect the record',
              'auditCode': 'IQA-$i',
              'status': 'reviewed',
              'statusLabel': 'Response Reviewed',
            }
        ]
      }));
    }));
    t.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    final service = MobileTelemetry()..start(realtime: false);
    await t.pumpWidget(Provider<MobileTelemetry?>.value(
        value: service,
        child: ChangeNotifierProvider(
            create: (_) => AuthProvider(authRepository: _Auth()),
            child: MaterialApp(
                home: EvidenceRequestsScreen(
                    repository: EvidenceRepository(client: client))))));
    await t.pumpAndSettle();
    expect(pages, [1]);
    for (int i = 0;
        i < 14 && find.text('Request 14').hitTestable().evaluate().isEmpty;
        i++) {
      await t.drag(find.byType(ListView), const Offset(0, -360));
      await t.pumpAndSettle();
    }
    expect(pages, [1, 2]);
    expect(find.text('Request 14').hitTestable(), findsOneWidget);
    expect(find.byTooltip('Next page'), findsNothing);
    updated = true;
    service.schedule('notification');
    await t.pump(const Duration(milliseconds: 400));
    await t.pumpAndSettle();
    expect(pages, [1, 2, 1, 2]);
    expect(find.text('Updated request 14').hitTestable(), findsOneWidget);
    service.dispose();
    await t.tap(find.byTooltip('Back to top'));
    await t.pumpAndSettle();
    expect(find.text('Evidence Requests').hitTestable(), findsOneWidget);
    expect(find.byTooltip('Back to top'), findsNothing);
  });
  testWidgets('Status timeline wraps long labels on small screens', (t) async {
    await t.binding.setSurfaceSize(const Size(320, 568));
    addTearDown(() => t.binding.setSurfaceSize(null));
    await t.pumpWidget(const MaterialApp(
        home: Scaffold(
            body: SingleChildScrollView(
                child: RequestStatusHistory(events: [
      {
        'label': 'Response Submitted — Awaiting Auditor Review',
        'date': 'Dec 10, 2026 3:48:32 PM PHT (UTC+08:00)'
      },
      {
        'label': 'Response Reviewed',
        'date': 'Dec 10, 2026 3:50:34 PM PHT (UTC+08:00)'
      }
    ])))));
    await t.tap(find.text('Request status history'));
    await t.pumpAndSettle();
    expect(find.text('Latest update'), findsOneWidget);
    expect(find.text('Dec 10, 2026 3:50:34 PM PHT'), findsOneWidget);
    expect(t.takeException(), isNull);
  });
}
