import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/audit_plan_repository.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/audit_plans_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 0, user: null);
}

void main() {
  for (final mode in [
    'publish',
    'conflict',
    'awaiting',
    'return',
    'evidence'
  ]) {
    testWidgets('Audit plan mobile review - $mode', (tester) async {
      dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
      tester.view.physicalSize = const Size(360, 780);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final dio = Dio();
      addTearDown(dio.close);
      final posts = <RequestOptions>[];
      var reads = 0;
      dio.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
        if (r.method == 'POST') {
          posts.add(r);
          if (mode == 'conflict') {
            h.reject(DioException(
                requestOptions: r,
                response: Response(requestOptions: r, statusCode: 409)));
          } else {
            h.resolve(Response<Map<String, dynamic>>(
                requestOptions: r,
                statusCode: 200,
                data: {'message': 'Saved'}));
          }
          return;
        }
        reads++;
        h.resolve(Response<Map<String, dynamic>>(
            requestOptions: r,
            statusCode: 200,
            data: {
              'today': '2026-12-13',
              'canPrepare': mode == 'evidence',
              'plans': [
                {
                  'id': 'test',
                  'title': 'IT control',
                  'stateLabel': 'Submitted',
                  'canPublish': mode == 'publish' || mode == 'conflict',
                  'canDecide': mode == 'return',
                  'canAttachEvidence': mode == 'evidence',
                  'preparationSnapshotHash': 'sha256:test',
                  'plan': {
                    'status': 'submitted',
                    'version': 4,
                    'header': {'iqaNumber': 'SIM-01'}
                  },
                  'authorizationEvidence': [
                    {
                      'id': 'old',
                      'authorizationReference': 'Obsolete',
                      'matchesCurrentSnapshot': false
                    },
                    if (mode == 'publish' || mode == 'conflict')
                      {
                        'id': 'new',
                        'authorizationReference': 'Signed',
                        'matchesCurrentSnapshot': true,
                        'issuerName': 'Unit',
                        'evidenceTitle': 'Letter'
                      }
                  ],
                  'evidenceCandidates': [
                    {
                      'id': 'doc',
                      'title': 'Approval',
                      'reference': 'DOC',
                      'revisionNumber': 1
                    }
                  ],
                  'recordedIssuers': [
                    {'id': 'it', 'name': 'IT', 'type': 'unit'}
                  ]
                }
              ]
            }));
      }));
      await tester.pumpWidget(ChangeNotifierProvider(
          create: (_) => AuthProvider(authRepository: _Auth()),
          child: MaterialApp(
              home: AuditPlansScreen(
                  repository: AuditPlanRepository(dio: dio),
                  initialPlanId: 'test'))));
      await tester.pumpAndSettle();
      expect(find.text('Plan details'), findsOneWidget);
      final list = find.byType(ListView).first;
      for (var i = 0; i < 5; i++) {
        await tester.drag(list, const Offset(0, -430));
        await tester.pumpAndSettle();
      }
      if (mode == 'awaiting') {
        expect(find.text('Verify and publish'), findsNothing);
        expect(find.text('Record authorization evidence'), findsNothing);
        expect(find.text('Return for revision'), findsNothing);
        expect(posts, isEmpty);
        return;
      }
      final label = mode == 'return'
          ? 'Return for revision'
          : mode == 'evidence'
              ? 'Record authorization evidence'
              : 'Verify and publish';
      await tester.tap(find.text(label));
      await tester.pumpAndSettle();
      Future<void> tap(Finder target) async {
        await tester.ensureVisible(target);
        await tester.pumpAndSettle();
        await tester.tap(target);
        await tester.pumpAndSettle();
      }

      if (mode == 'evidence') {
        await tap(find.text('Select an option').first);
        await tap(find.textContaining('DOC · Approval').last);
        await tap(find.text('Select an option').last);
        await tap(find.text('IT · unit').last);
        await tap(find.text('Authorization date').last);
        await tap(find.text('OK'));
      } else if (mode != 'return') {
        await tap(find.text('Select an option').last);
        expect(find.textContaining('Obsolete ·'), findsNothing);
        await tap(find.textContaining('Signed · Letter').last);
      }
      await tester.enterText(find.byType(TextField).last, 'Checked version 4');
      await tester.pumpAndSettle();
      if (mode == 'publish' || mode == 'conflict') {
        expect(
            tester
                .widget<FilledButton>(find.byType(FilledButton).last)
                .onPressed,
            isNull);
        await tap(find.byType(Checkbox));
      }
      await tap(find.text(label).last);
      expect(posts, hasLength(1));
      final request = posts.single;
      if (mode == 'return') {
        expect(request.data['action'], 'return');
        expect(request.data['version'], 4);
      } else {
        expect(request.data['snapshotHash'], 'sha256:test');
        expect(request.data['planVersion'], 4);
        if (mode == 'evidence') {
          expect(request.path, endsWith('/authorization-evidence'));
          expect(request.data['issuerOrganizationId'], 'it');
          expect(request.data['evidenceDocumentId'], 'doc');
        } else {
          expect(request.path, endsWith('/publish'));
          expect(request.data['evidenceId'], 'new');
          expect(request.data['confirmed'], isTrue);
        }
      }
      if (mode == 'conflict') await tap(find.text('Reload register'));
      expect(reads, 2);
      expect(tester.takeException(), isNull);
    });
  }
}
