import 'dart:typed_data';
import 'dart:convert';
import 'package:complitrack/presentation/screens/auditee/scan_native.dart';
import 'package:complitrack/data/repositories/evidence_repository.dart';
import 'package:complitrack/presentation/screens/auditee/evidence_requests_screen.dart';
import 'package:complitrack/presentation/screens/auditee/evidence_request_detail.dart';
import 'package:complitrack/presentation/screens/auditee/evidence_response_form.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  EvidenceData fixture(bool writable) => {
        'record': {
          'auditId': 'audit',
          'id': 'request',
          'auditCode': 'IQA-1234567890',
          'title': 'Verification of departmental procedures',
          'description': 'Provide the current reference.',
          'status': writable ? 'requested' : 'reviewed',
          'statusLabel': writable ? 'Awaiting Response' : 'Response Reviewed',
          'canRespond': writable,
          'allowUpload': false,
          'hasDraft': true
        },
        'entry': {
          'draft': {
            'method': 'interview-process',
            'notes': 'Demonstrate the review procedure.'
          },
          'history': [],
          'responses': [
            if (!writable)
              {
                'date': 'Dec 11',
                'method': 'interview-process',
                'notes': 'Reviewed the process',
                'review': {'date': 'Dec 12', 'feedback': 'Verified'}
              }
          ]
        },
        'version': 3,
        'submissionKey': 'test-key',
        'eligibleDocuments': [],
        'downloadIds': [],
      };
  late EvidenceRepository repo;
  late List<RequestOptions> calls;
  setUp(() {
    calls = [];
    final dio = Dio()
      ..interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
        calls.add(r);
        h.resolve(Response(
            requestOptions: r,
            statusCode: 200,
            data: r.method == 'GET'
                ? fixture(false)
                : <String, dynamic>{'message': 'Saved'}));
      }));
    repo = EvidenceRepository(client: dio);
  });
  for (final available in [false, true]) {
    testWidgets('Required revision, documents available: $available',
        (t) async {
      final data = fixture(true);
      data['requiresDocumentRevision'] = true;
      data['record']['allowUpload'] = true;
      data['entry']['draft']['method'] = 'digital-reference';
      if (available)
        data['eligibleDocuments'] = [
          {
            'revisionId': 'r1',
            'title': 'Manual',
            'reference': 'QMS',
            'revisionNumber': 1
          }
        ];
      await t.binding.setSurfaceSize(const Size(320, 560));
      addTearDown(() => t.binding.setSurfaceSize(null));
      await t.pumpWidget(MaterialApp(
          home: Scaffold(
              body: SingleChildScrollView(
                  child:
                      EvidenceResponseForm(detail: data, repository: repo)))));
      Future<void> tap(String label) async {
        final f = find.text(label).last;
        await t.ensureVisible(f);
        await t.pumpAndSettle();
        await t.tap(f);
        await t.pumpAndSettle();
      }

      final warning = available
          ? 'Select the document revision you will present.'
          : 'Choose an available evidence method.';
      for (final action in ['Save draft', 'Submit evidence']) {
        await tap(action);
        expect(calls, isEmpty);
        expect(find.text(warning).hitTestable(), findsOneWidget);
      }
      if (available) {
        await tap('Select a revision');
        await tap('Manual · QMS · Rev 1');
      } else {
        await tap('Select evidence method');
        expect(find.text('Digital document reference'), findsNothing);
        await tap('Authorized digital file');
        expect(find.text('Scan document'), findsOneWidget);
      }
      expect(find.text(warning), findsNothing);
      expect(find.text('Demonstrate the review procedure.'), findsOneWidget);
      expect(calls, isEmpty);
    });
  }

  test('Search and both status filters reach the API together', () async {
    await repo.list(
        page: 2,
        search: 'document',
        requestStatus: 'reviewed',
        auditStatus: 'accepted');
    expect(calls.single.queryParameters,
        containsPair('requestStatus', 'reviewed'));
    expect(
        calls.single.queryParameters, containsPair('auditStatus', 'accepted'));
    expect(calls.single.queryParameters, containsPair('search', 'document'));
    expect(calls.single.queryParameters, containsPair('page', 2));
  });
  testWidgets(
      'Reviewed detail shows feedback and no response controls at 320px',
      (t) async {
    await t.binding.setSurfaceSize(const Size(320, 568));
    addTearDown(() => t.binding.setSurfaceSize(null));
    final r = fixture(false)['record'];
    await t.pumpWidget(MaterialApp(
        home: Builder(
            builder: (c) => Scaffold(
                    body: ListView(children: [
                  EvidenceRequestCard(
                      record: r,
                      compact: false,
                      onTap: () => Navigator.push(
                          c,
                          MaterialPageRoute(
                              builder: (_) => EvidenceRequestDetail(
                                  record: r, repository: repo))))
                ])))));
    await t.tap(find.text('Response Reviewed'));
    await t.pumpAndSettle();
    expect(find.text('Verified'), findsOneWidget);
    expect(find.byType(EvidenceResponseForm), findsNothing);
    expect(t.takeException(), isNull);
    expect(calls.single.method, 'GET');
  });
  for (final allowed in [false, true]) {
    testWidgets('Submission details at 320px with file access $allowed',
        (t) async {
      await t.binding.setSurfaceSize(const Size(320, 568));
      addTearDown(() => t.binding.setSurfaceSize(null));
      final data = fixture(false);
      data['downloadIds'] = [if (allowed) 'archive'];
      data['entry']['responses'] = [
        {
          'method': 'file',
          'archiveId': 'archive',
          'date': 'Dec 13, 2026 8:23:33 PM PHT (UTC+08:00)',
          'documentRevisionId': '6b1e8e45c44386962202daec',
          'reference': 'Procedure',
          'notes': 'File notes',
          'review': {'feedback': 'Checked', 'date': 'Dec 14'}
        },
        {
          'method': 'physical-original',
          'date': 'Dec 14',
          'review': {'signature': 'missing-incomplete', 'date': 'Dec 15'}
        },
      ];
      final dio = Dio()
        ..interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
          h.resolve(Response(requestOptions: r, data: data, statusCode: 200));
        }));
      await t.pumpWidget(MaterialApp(
          home: EvidenceRequestDetail(
              record: data['record'],
              repository: EvidenceRepository(client: dio))));
      await t.pumpAndSettle();
      expect(find.text('View evidence file'),
          allowed ? findsOneWidget : findsNothing);
      expect(find.text('Submission notes'), findsOneWidget);
      expect(find.text('Auditor feedback'), findsNWidgets(2));
      expect(find.text('Missing or incomplete'), findsOneWidget);
      expect(find.textContaining('Rev —'), findsNothing);
      final details = find.text('Document details');
      await t.ensureVisible(details);
      await t.pumpAndSettle();
      await t.tap(details);
      await t.pumpAndSettle();
      expect(find.text('6b1e8e45c44386962202daec'), findsOneWidget);
      expect(t.takeException(), isNull);
    });
  }

  testWidgets('Scan shortcut respects upload permission and cancellation',
      (t) async {
    for (final enabled in [false, true]) {
      final detail = fixture(true);
      detail['record']['allowUpload'] = enabled;
      detail['entry']['draft']['method'] = 'interview-process';
      await t.pumpWidget(MaterialApp(
          home: Scaffold(
              body: SingleChildScrollView(
                  child: EvidenceResponseForm(
                      key: ValueKey(enabled),
                      detail: detail,
                      repository: repo,
                      scanner: (_) => const Stream<Uint8List>.empty())))));
      expect(
          find.text('Scan document'), enabled ? findsOneWidget : findsNothing);
      if (enabled) {
        await t.tap(find.text('Scan document'));
        await t.pumpAndSettle();
        expect(find.text('Interview / process demonstration'), findsOneWidget);
        expect(find.text('Preview file'), findsNothing);
      }
      expect(calls, isEmpty);
    }
  });

  testWidgets(
      'Scanned evidence needs permission and submits a multi-page PDF only after confirmation',
      (t) async {
    final detail = fixture(true);
    detail['record']['allowUpload'] = true;
    detail['entry']['draft']['method'] = 'interview-process';
    final png = (await t.runAsync(() => encodeScanPng(
        base64Decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw=='))))!;
    t.view.physicalSize = const Size(320, 720);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.resetPhysicalSize);
    addTearDown(t.view.resetDevicePixelRatio);
    await t.pumpWidget(MaterialApp(
        home: Scaffold(
            body: SingleChildScrollView(
                child: EvidenceResponseForm(
                    detail: detail,
                    repository: repo,
                    scanner: (_) async* {
                      yield png;
                      yield png;
                    })))));
    Future<void> tap(Finder f) async {
      await t.ensureVisible(f);
      await t.pumpAndSettle();
      await t.tap(f);
      await t.pumpAndSettle();
    }

    await tap(find.text('Scan document'));
    expect(find.text('Authorized digital file'), findsOneWidget);
    expect(find.text('Preview file'), findsOneWidget);
    await tap(find.text('Submit evidence'));
    expect(calls, isEmpty);
    await tap(find.byType(Checkbox));
    await tap(find.text('Submit evidence'));
    expect(calls, isEmpty);
    await tap(find.text('Submit'));
    final form = calls.single.data as FormData;
    expect(form.files.single.value.filename, endsWith('.pdf'));
    expect(Map.fromEntries(form.fields)['copyAuthorized'], '1');
  });
  for (final draft in [true, false]) {
    testWidgets(
        draft
            ? 'Save draft without submitting'
            : 'Submission requires confirmation', (t) async {
      await t.pumpWidget(MaterialApp(
          home: Builder(
              builder: (c) => Scaffold(
                  body: TextButton(
                      onPressed: () => Navigator.push<String>(
                          c,
                          MaterialPageRoute(
                              builder: (_) => Scaffold(
                                  body: SingleChildScrollView(
                                      child: EvidenceResponseForm(
                                          detail: fixture(true),
                                          repository: repo))))),
                      child: const Text('Open'))))));
      await t.tap(find.text('Open'));
      await t.pumpAndSettle();
      expect(find.text('Demonstrate the review procedure.'), findsOneWidget);
      final button = find.text(draft ? 'Save draft' : 'Submit evidence');
      await t.ensureVisible(button);
      await t.pumpAndSettle();
      await t.tap(button);
      await t.pumpAndSettle();
      if (!draft) {
        expect(calls, isEmpty);
        await t.tap(find.text('Submit'));
        await t.pumpAndSettle();
      }
      final payload = Map.fromEntries((calls.single.data as FormData).fields);
      expect(payload['action'], draft ? 'draft' : 'submit');
      expect(payload['version'], '3');
      expect(payload['submissionKey'], 'test-key');
      expect(payload['method'], 'interview-process');
      expect(t.takeException(), isNull);
    });
  }
}
