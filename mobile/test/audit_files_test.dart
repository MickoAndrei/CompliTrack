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
    expect(find.text('Proof of audit'), findsOneWidget);
    expect(saved, isFalse);
    await tester.tap(find.text('I reviewed this evidence'));
    await tester.pumpAndSettle();
    expect(saved, isTrue);
    expect(tester.widget<FilledButton>(next).onPressed, isNotNull);
  });
}
