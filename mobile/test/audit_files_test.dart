import 'package:complitrack/core/services/mobile_telemetry.dart';
import 'package:provider/provider.dart';
import 'dart:convert';
import 'dart:typed_data';
import 'package:archive/archive.dart';
import 'package:complitrack/presentation/screens/auditor/audit_file_preview.dart';
import 'package:complitrack/presentation/screens/auditor/evidence_review.dart';
import 'package:complitrack/data/repositories/compliance_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

Uint8List sample(Map<String, String> parts) {
  final a = Archive();
  parts.forEach((k, v) => a.addFile(ArchiveFile.bytes(k, utf8.encode(v))));
  return Uint8List.fromList(ZipEncoder().encode(a));
}

void main() {
  for (final notify in [true, false]) {
    testWidgets(
        'Auditee submission refreshes open evidence via ${notify ? 'notification' : 'poll'}',
        (tester) async {
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      final session = MobileTelemetry()..start(realtime: false);
      final dio = Dio();
      var submitted = false;
      int requests = 0, checks = 0;
      Map<String, dynamic> workspace() => {
            'assignment': {'id': 'a'},
            'version': submitted ? 4 : 3,
            'state': 'draft',
            'items': [
              {
                'id': 'b',
                'question': 'Check files',
                'requests': [
                  {
                    'id': 'request',
                    'title': 'Evidence request',
                    'status': submitted ? 'response_submitted' : 'requested',
                    if (submitted)
                      'response': {'method': 'file', 'archiveId': 'file'}
                  }
                ],
                'evidence': [],
                'reviewed': false
              }
            ],
            'documents': []
          };
      dio.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
        expectSync(r.method, 'GET');
        final isFiles = r.path.endsWith('/auditee-evidence');
        if (!isFiles) requests++;
        if (r.queryParameters['knownVersion'] == 3) checks++;
        final version = submitted ? 4 : 3;
        h.resolve(Response(requestOptions: r, data: {
          'data': !isFiles
              ? workspace()
              : r.queryParameters['knownVersion'] == version
                  ? {'unchanged': true, 'version': version}
                  : {
                      'version': version,
                      'files': [
                        if (submitted)
                          {
                            'id': 'file',
                            'filename': 'evidence.pdf',
                            'requestId': 'request',
                            'reviewed': false
                          }
                      ]
                    }
        }));
      }));
      await tester.pumpWidget(Provider<MobileTelemetry?>.value(
          value: session,
          child: MaterialApp(
              home: EvidenceReview(
                  ComplianceRepository(dio: dio), 'a', 'b', workspace()))));
      await tester.pumpAndSettle();
      expect(find.text('requested'), findsOneWidget);
      await tester.enterText(find.byType(TextField), 'proof');
      await tester.pumpAndSettle();
      await tester.pump(const Duration(seconds: 20));
      await tester.pumpAndSettle();
      expect(checks, 1, reason: session.counters.toString());
      expect(requests, 0);
      submitted = true;
      if (notify) session.schedule('notification');
      await tester.pump(notify
          ? const Duration(milliseconds: 400)
          : const Duration(seconds: 20));
      await tester.pumpAndSettle();
      expect(find.text('evidence.pdf'), findsOneWidget);
      expect(find.text('1 file'), findsOneWidget);
      expect(find.text('response submitted'), findsOneWidget);
      expect(find.text('Review response'), findsOneWidget);
      expect(find.text('proof'), findsOneWidget);
      expect(requests, 1);
      await tester.pumpWidget(const SizedBox.shrink());
      session.dispose();
      dio.close();
    });
  }
  test('Word and PowerPoint preserve run and numeric slide order', () {
    expect(
        officeRows(
            sample({'word/document.xml': '<p><t>Audit </t><t>file</t></p>'})),
        ['Audit file']);
    expect(
        officeRows(sample({
          'ppt/slides/slide10.xml': '<p><t>Last</t></p>',
          'ppt/slides/slide2.xml': '<p><t>First</t></p>'
        })),
        ['Slide 2', 'First', 'Slide 10', 'Last']);
  });
  test('Excel resolves shared strings and keeps sparse cell addresses', () {
    expect(
        officeRows(sample({
          'xl/sharedStrings.xml': '<sst><si><t>Score</t></si></sst>',
          'xl/worksheets/sheet1.xml':
              '<row><c r="A1" t="s"><v>0</v></c><c r="D1"><v>100</v></c></row>'
        })),
        ['Sheet 1', 'A1  Score   ·   D1  100']);
  });
  testWidgets('Other files uses the shared rows and filters previews at 320px',
      (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 680));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final dio = Dio();
    addTearDown(dio.close);
    final downloads = <String>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
      if (r.path.endsWith('/download')) {
        downloads.add(r.path);
        h.resolve(Response<List<int>>(
            requestOptions: r,
            data: sample({'word/document.xml': '<p><t>Review copy</t></p>'})));
        return;
      }
      h.resolve(Response(requestOptions: r, data: {
        'data': {'files': []}
      }));
    }));
    await tester.pumpWidget(MaterialApp(
        home: EvidenceReview(ComplianceRepository(dio: dio), 'a', 'b', {
      'state': 'submitted',
      'items': [
        {
          'id': 'b',
          'question': 'Check',
          'requests': [],
          'evidence': [
            {'archiveId': 'a1'}
          ]
        }
      ],
      'documents': [
        {'id': 'a1', 'filename': 'proof.pdf'},
        {'id': 'a2', 'filename': 'page.png', 'available': false},
        {
          'id': 'a3',
          'filename': 'supporting-copy.docx',
          'title': 'Report',
          'revision': 1
        },
      ]
    })));
    await tester.pumpAndSettle();
    expect(find.text('3 files'), findsOneWidget);
    expect(find.byIcon(Icons.picture_as_pdf_outlined), findsOneWidget);
    expect(find.text('Reviewed'), findsOneWidget);
    expect(find.byIcon(Icons.lock_outline), findsOneWidget);
    await tester.tap(find.text('page.png'));
    expect(downloads, isEmpty);
    await tester.enterText(find.byType(TextField), 'report');
    await tester.pumpAndSettle();
    expect(find.text('1 file'), findsOneWidget);
    expect(find.text('Word document · Report · R1'), findsOneWidget);
    expect(find.text('proof.pdf'), findsNothing);
    await tester.tap(find.byTooltip('Preview supporting-copy.docx'));
    await tester.pumpAndSettle();
    expect(find.text('Review copy'), findsOneWidget);
    expect(find.text('I reviewed this evidence'), findsNothing);
    expect(tester.takeException(), isNull);
  });
  testWidgets(
      'review requires explicit confirmation and refreshes server eligibility',
      (tester) async {
    final dio = Dio();
    bool saved = false;
    var attempts = 0;
    Map<String, dynamic> workspace() => {
          'version': saved ? 4 : 3,
          'assignment': {'id': 'a'},
          'state': 'draft',
          'documents': [],
          'items': [
            {
              'id': 'b',
              'question': 'Check files',
              'requests': [],
              'evidence': [],
              'reviewed': saved
            }
          ]
        };
    dio.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
      if (r.path.endsWith('/download')) {
        expect(r.receiveTimeout, const Duration(minutes: 2));
        if (++attempts == 1) {
          h.reject(DioException(
              requestOptions: r, type: DioExceptionType.receiveTimeout));
          return;
        }
        h.resolve(Response<List<int>>(
            requestOptions: r,
            data:
                sample({'word/document.xml': '<p><t>Proof of audit</t></p>'})));
        return;
      }
      if (r.method == 'POST') {
        expect(
            r.path, '/api/v1/auditor/audits/a/items/b/auditee-evidence/review');
        expect(r.data,
            {'version': 3, 'attachmentId': 'file', 'requestId': 'request'});
        saved = true;
        h.resolve(Response(requestOptions: r, data: {'message': 'Recorded'}));
        return;
      }
      h.resolve(Response(requestOptions: r, data: {
        'data': r.path.endsWith('/auditee-evidence')
            ? {
                'files': [
                  {
                    'filename': 'proof.docx',
                    'id': 'file',
                    'requestId': 'request',
                    'reviewed': saved
                  }
                ]
              }
            : workspace()
      }));
    }));
    await tester.pumpWidget(MaterialApp(
        home: EvidenceReview(
            ComplianceRepository(dio: dio), 'a', 'b', workspace())));
    await tester.pumpAndSettle();
    final next = find.widgetWithText(FilledButton, 'Continue to evaluation');
    expect(tester.widget<FilledButton>(next).onPressed, isNull);
    await tester.tap(find.text('proof.docx'));
    await tester.pumpAndSettle();
    expect(find.textContaining('download timed out'), findsOneWidget);
    final confirm =
        find.widgetWithText(FilledButton, 'I reviewed this evidence');
    expect(tester.widget<FilledButton>(confirm).onPressed, isNull);
    expect(saved, isFalse);
    await tester.tap(find.text('Try again'));
    await tester.pumpAndSettle();
    expect(attempts, 2);
    expect(tester.widget<FilledButton>(confirm).onPressed, isNotNull);
    expect(find.text('Proof of audit'), findsOneWidget);
    expect(saved, isFalse);
    await tester.tap(find.text('I reviewed this evidence'));
    await tester.pumpAndSettle();
    expect(saved, isTrue);
    expect(tester.widget<FilledButton>(next).onPressed, isNotNull);
  });
}
