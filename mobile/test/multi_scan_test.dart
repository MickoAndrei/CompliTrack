import 'package:dio/dio.dart';
import 'package:complitrack/presentation/screens/auditee/scan_native.dart';
import 'dart:convert';
import 'dart:typed_data';

import 'package:complitrack/data/models/archive_document_model.dart';
import 'package:complitrack/data/repositories/archive_repository.dart';
import 'package:complitrack/presentation/screens/auditee/upload_evidence_screen.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Archive implements ArchiveRepository {
  final names = <String>[];
  @override
  Future<ArchiveDocumentModel> uploadEvidence(
      {required String checkId,
      required String referenceStandard,
      required PlatformFile file,
      String? uploadName,
      void Function(int, int)? onSendProgress}) async {
    expect(checkId, 'check');
    expect(referenceStandard, 'ISO9001-9.2');
    names.add(file.name);
    expect(file.xFile.mimeType, 'application/pdf');
    final bytes = await file.readAsBytes();
    final pdf = latin1.decode(bytes);
    expect(pdf, startsWith('%PDF-'));
    expect(RegExp(r'/Type\s*/Page\b').allMatches(pdf).length, 2);
    expect(uploadName, file.name);
    onSendProgress?.call(1, 2);
    if (names.length == 1) throw const FormatException('Interrupted');
    if (names.length == 2) {
      final request = RequestOptions(path: '/api/v1/documents/upload');
      throw DioException(
          requestOptions: request,
          response: Response(
              requestOptions: request,
              statusCode: 413,
              data: '<html>Request too large</html>'));
    }
    return ArchiveDocumentModel.fromJson({
      '_id': '1',
      'fileCode': 'A1',
      'originalName': file.name,
      'createdAt': '2026-01-01'
    });
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

void main() {
  testWidgets('review, remove, append and retry a single two-page PDF',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(390, 720);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final repository = _Archive();
    final png = (await tester.runAsync(() => encodeScanPng(
        base64Decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw=='))))!;
    var scans = 0;
    Stream<Uint8List> scan(BuildContext context) async* {
      yield png;
      if (scans++ == 0) yield png;
    }

    await tester.pumpWidget(MaterialApp(
        home: Scaffold(
            body: Builder(
                builder: (ctx) => TextButton(
                    onPressed: () => showDialog<void>(
                        context: ctx,
                        builder: (_) => Dialog(
                            insetPadding: const EdgeInsets.all(18),
                            child: UploadEvidenceScreen(
                                checkId: 'check',
                                checkCode: 'CAR-1',
                                referenceStandard: 'ISO9001-9.2',
                                repository: repository,
                                scanner: scan))),
                    child: const Text('Open'))))));
    Future<void> tap(String text) async {
      await tester.ensureVisible(find.text(text));
      await tester.tap(find.text(text));
      await tester.pumpAndSettle();
    }

    await tap('Open');
    await tap('Scan document');
    expect(find.text('Upload PDF'), findsOneWidget);
    final first = tester.getCenter(find.text('Page 1'));
    final second = tester.getCenter(find.text('Page 2'));
    expect(second.dy, greaterThan(first.dy));
    final thumbnail = find.bySemanticsLabel('Preview page 1');
    expect(tester.getCenter(thumbnail).dx, greaterThan(first.dx));
    await tester.tap(thumbnail);
    await tester.pumpAndSettle();
    expect(find.text('Page 1 of 2'), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();

    await tester.tap(find.byTooltip('Remove page 1'));
    await tester.pumpAndSettle();
    expect(find.text('1 PNG page'), findsOneWidget);
    await tester.enterText(find.byType(TextField), 'bad/name');
    await tester.pumpAndSettle();
    expect(find.text('Use a file name without paths or special characters.'),
        findsOneWidget);
    await tester.enterText(find.byType(TextField), 'Report.png');
    await tester.pumpAndSettle();
    expect(find.text('Saved as Report.png'), findsOneWidget);
    await tap('Add page');
    expect(find.text('Saved as Report.pdf'), findsOneWidget);
    await tap('Upload PDF');
    expect(find.text('Interrupted'), findsOneWidget);
    expect(repository.names, ['Report.pdf']);
    await tap('Upload PDF');
    expect(find.textContaining('Your scans are still here'), findsOneWidget);
    expect(find.text('Saved as Report.pdf'), findsOneWidget);
    await tap('Upload PDF');
    expect(repository.names, ['Report.pdf', 'Report.pdf', 'Report.pdf']);
    expect(find.byType(UploadEvidenceScreen), findsNothing);
  });
}
