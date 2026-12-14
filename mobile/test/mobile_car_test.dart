import 'package:complitrack/data/models/compliance_check_model.dart';
import 'package:complitrack/data/repositories/compliance_repository.dart';
import 'package:complitrack/presentation/screens/auditee/car_action_panel.dart';
import 'package:complitrack/presentation/screens/auditor/audit_forms.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('CAR actions follow the versioned portal workflow', (t) async {
    final dio = Dio();
    final calls = <RequestOptions>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
      calls.add(r);
      h.resolve(Response(requestOptions: r, data: {'message': 'Saved'}));
    }));
    final repo = ComplianceRepository(dio: dio);
    int reloads = 0;
    Future<void> show(String stage,
        {String? decision, String status = 'in_progress'}) async {
      final c = ComplianceCheckModel.fromJson({
        '_id': 'abc',
        'departmentId': 'dept',
        'auditeeId': 'owner',
        'auditorId': 'reviewer',
        'referenceStandard': 'Test',
        'checkCode': 'CAR-1',
        'createdAt': '2026-01-01T00:00:00Z',
        'result': 'non_compliant',
        'recordVersion': 7,
        'auditeeStage': stage,
        'correctiveStatus': status,
        'dueDate': '2026-12-14T00:00:00Z',
        if (decision != null)
          'planReview': {
            'decision': decision,
            if (decision == 'returned') 'remarks': 'Fix dates'
          },
        if (decision == 'returned')
          'part2': {
            'rootCause': 'Root cause saved',
            'targetDate': '2026-12-14',
            'correction': 'Containment details',
            'correctiveAction': 'Prevent recurrence'
          },
      });
      await t.pumpWidget(MaterialApp(
          home: Scaffold(
              body: SingleChildScrollView(
                  child: CarActionPanel(
                      check: c, repo: repo, reload: () => reloads++)))));
      await t.pumpAndSettle();
      if (!c.canUploadEvidence)
        expect(find.text('Upload evidence'), findsNothing);
    }

    Future<void> tap(String label) async {
      final target = find.text(label);
      await t.ensureVisible(target);
      await t.pumpAndSettle();
      await t.tap(target);
      await t.pumpAndSettle();
    }

    await show('acknowledge', status: 'open');
    await tap('Acknowledge Part 1');
    expect(calls, isEmpty);
    expect(find.byType(BackdropFilter), findsWidgets);
    await tap('Confirm receipt');
    expect(calls.single.path,
        '/api/v1/auditee/finding-details/abc/acknowledge-part-1');
    expect(calls.single.data, {'version': 7});
    await show('plan');
    await tap('Prepare action plan');
    await tap('Submit for approval');
    expect(calls.length, 1);
    await tap('Save draft');
    expect(calls.last.data['action'], 'draft');
    await t.binding.setSurfaceSize(const Size(320, 640));
    addTearDown(() => t.binding.setSurfaceSize(null));
    await show('plan', decision: 'returned');
    expect(find.text('Revision requested'), findsOneWidget);
    expect(find.text('Dec 14, 2026'), findsOneWidget);
    expect(find.text('Containment details'), findsOneWidget);
    await tap('Plan details');
    expect(find.text('Containment details'), findsNothing);
    await tap('Plan details');
    expect(find.text('Containment details'), findsOneWidget);
    expect(t.takeException(), isNull);
    expect(find.textContaining('Fix dates'), findsOneWidget);
    await tap('Revise action plan');
    expect(find.text('Root cause saved'), findsOneWidget);
    await t.enterText(find.byType(TextFormField).at(1), 'Correct today');
    await t.enterText(find.byType(TextFormField).at(2), 'Prevent recurrence');
    await tap('Submit for approval');
    expect(calls.last.path,
        '/api/v1/auditee/finding-details/abc/corrective-action');
    expect(calls.last.data, {
      'action': 'submit_plan',
      'rootCause': 'Root cause saved',
      'correction': 'Correct today',
      'correctiveAction': 'Prevent recurrence',
      'targetDate': '2026-12-14',
      'version': 7
    });
    await show('pending', decision: 'pending');
    expect(find.text('Awaiting auditor approval'), findsOneWidget);
    await show('read_only', decision: 'approved');
    await show('approved', decision: 'pending');
    await show('approved',
        decision: 'approved', status: 'awaiting_verification');
    await show('approved', decision: 'approved');
    expect(find.text('Upload evidence'), findsOneWidget);
    await tap('Request verification');
    await t.enterText(find.byType(TextFormField), 'Completed work');
    await tap('Submit for verification');
    expect(calls.last.data,
        {'action': 'submit', 'implementation': 'Completed work', 'version': 7});
    expect(reloads, 4);
  });

  for (final decision in ['approve', 'return']) {
    testWidgets('Auditor comments for $decision', (t) async {
      Answers? result;
      await t.pumpWidget(MaterialApp(
          home: Builder(
              builder: (context) => Scaffold(
                  body: TextButton(
                      onPressed: () async {
                        result = await auditForm(context, 'Review', 'Save',
                            planReview: true,
                            initial: {
                              'decision': decision
                            },
                            fields: {
                              'decision': 'Decision',
                              'remarks': 'Review comments'
                            },
                            options: {
                              'decision': {
                                'approve': 'Approve',
                                'return': 'Return'
                              }
                            });
                      },
                      child: const Text('Open'))))));
      await t.tap(find.text('Open'));
      await t.pumpAndSettle();
      await t.tap(find.text('Save'));
      await t.pumpAndSettle();
      if (decision == 'return') {
        expect(find.text('Explain what needs revision.'), findsOneWidget);
        await t.enterText(find.byType(TextFormField), 'Revise');
        await t.tap(find.text('Save'));
        await t.pumpAndSettle();
      }
      expect(result?['decision'], decision);
    });
  }
}
