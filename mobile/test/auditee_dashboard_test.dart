import 'package:complitrack/data/models/auditee_dashboard_model.dart';
import 'package:complitrack/presentation/screens/auditee/auditee_dashboard_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  for (final populated in [false, true]) {
    testWidgets('Auditee dashboard at 320px, populated: $populated',
        (tester) async {
      final dashboard = AuditeeDashboard.fromJson({
        'auditFilter': {
          'selected': 'all',
          'options': [
            {'value': 'all', 'label': 'All audits'}
          ]
        },
        'data': {
          'results': {
            'compliant': populated ? 7 : 0,
            'nonConforming': populated ? 2 : 0,
            'observations': populated ? 1 : 0
          },
          'openCars': 0,
          'closedCars': 0,
          'actionCount': populated ? 1 : 0,
          'pendingEvidence': populated ? 1 : 0,
          'evidence': [
            if (populated)
              {
                'code': 'IQA-12345678901234567890',
                'description':
                    'Provide supporting evidence for the document review.',
                'status': 'Awaiting Response',
                'statusCode': 'requested',
                'title': 'Evidence for ISO9001-9.2',
                'referenceStandard': 'ISO9001-9.2',
                'department': 'Information Technology',
                'auditor': 'Sample Auditor'
              }
          ],
          'activity': [
            if (populated)
              {
                'title': 'New evidence request',
                'detail': 'Response required',
                'url': '/auditee/notifications',
                'at': 'Dec 13, 2026'
              }
          ],
          'actions': [
            if (populated)
              {
                'title': 'Provide more information',
                'description': 'Please attach the supporting documents.',
                'status': 'needs_information',
                'code': 'IQA-1',
                'url': '/auditee/evidence-requests'
              }
          ],
        },
        if (populated)
          'oversight': {
            'responsibility': 'Department Head',
            'units': 1,
            'audits': 1,
            'openCars': 0,
            'records': [
              {
                'reference': 'REF-1',
                'department': 'Quality Assurance',
                'status': 'Draft'
              }
            ]
          },
      });
      expect(dashboard.total, populated ? 10 : 0);
      String? route;
      await tester.binding.setSurfaceSize(const Size(320, 640));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      await tester.pumpWidget(MaterialApp(
          home: Scaffold(
              body: SingleChildScrollView(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                      children:
                          auditeeSections(dashboard, (url) => route = url))))));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(find.text(populated ? 'Department Head' : 'No pending requests'),
          findsOneWidget);
      expect(
          find.text(
              populated ? 'Provide more information' : "You're up to date"),
          findsOneWidget);
      expect(find.text(populated ? 'New evidence request' : 'No activity yet'),
          findsOneWidget);
      if (populated) {
        expect(find.text('Awaiting Response'), findsOneWidget);
        expect(find.byIcon(Icons.schedule_rounded), findsOneWidget);
        expect(find.text('ISO9001-9.2'), findsOneWidget);
        expect(find.text('Information Technology · Sample Auditor'),
            findsOneWidget);
        expect(
            tester
                .widget<Text>(find.textContaining('Provide supporting'))
                .maxLines,
            2);
        await tester.tap(find.text('Evidence for ISO9001-9.2'));
        expect(route, '/auditee/evidence-requests');
        route = null;
      }
      await tester.tap(find.text('View all'));
      expect(route, '/auditee/evidence-requests');
      await tester.tap(find.text('All results'));
      expect(route, '/auditee/status');
      if (populated) {
        final picker = find.text('All statuses');
        await tester.ensureVisible(picker);
        await tester.pumpAndSettle();
        await tester.tap(picker);
        await tester.pumpAndSettle();
        await tester.tap(find.text('Draft').last);
        await tester.pumpAndSettle();
        expect(picker, findsNothing);
        expect(find.text('REF-1'), findsOneWidget);
        expect(tester.takeException(), isNull);
      }
    });
  }
}
