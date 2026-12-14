import 'package:complitrack/presentation/screens/auditor/audit_forms.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('CAR verification covers the tab header and restores it on close',
      (tester) async {
    await tester.pumpWidget(MaterialApp(
        home: Scaffold(
            appBar: AppBar(title: const Text('CompliTrack')),
            body: Navigator(
                onGenerateRoute: (_) => MaterialPageRoute<void>(
                    builder: (ctx) => Scaffold(
                        body: TextButton(
                            onPressed: () => auditForm(ctx, 'Verify correction',
                                    'Record verification',
                                    verification: true,
                                    fields: const {
                                      'method': 'Verification method',
                                      'result': 'Outcome',
                                      'remarks': 'Verification notes'
                                    },
                                    options: const {
                                      'method': {'documentary': 'Documentary'},
                                      'result': {'pass': 'Pass'}
                                    }),
                            child: const Text('Verify CAR'))))),
            bottomNavigationBar: const Text('CAR tab bar'))));
    await tester.tap(find.text('Verify CAR'));
    await tester.pumpAndSettle();
    expect(find.text('CompliTrack'), findsNothing);
    expect(find.text('CAR tab bar'), findsNothing);
    expect(find.text('Verify correction'), findsOneWidget);
    await tester.tap(find.byType(CloseButton));
    await tester.pumpAndSettle();
    expect(find.text('CompliTrack'), findsOneWidget);
    expect(find.text('Verify CAR'), findsOneWidget);
  });

  for (final fail in [true, false]) {
    testWidgets('Verification corrections and submission at 320px, fail $fail',
        (t) async {
      await t.binding.setSurfaceSize(const Size(320, 640));
      addTearDown(() => t.binding.setSurfaceSize(null));
      Answers? result;
      await t.pumpWidget(MaterialApp(
          home: Builder(
              builder: (context) => Scaffold(
                  body: TextButton(
                      onPressed: () async {
                        result = await auditForm(
                            context, 'Verify correction', 'Record verification',
                            verification: true,
                            fields: const {
                              'method': 'Verification method',
                              'result': 'Outcome',
                              'remarks': 'Verification notes'
                            },
                            options: const {
                              'method': {
                                'documentary': 'Documentary',
                                'interview-process':
                                    'Interview or process observation'
                              },
                              'result': {
                                'pass': 'Pass · Recommend closure',
                                'fail': 'Fail · Request more action'
                              }
                            });
                      },
                      child: const Text('Open'))))));
      Future<void> tap(String label) async {
        final f = find.text(label);
        await t.ensureVisible(f);
        await t.pumpAndSettle();
        await t.tap(f);
        await t.pumpAndSettle();
      }

      await tap('Open');
      expect(find.text('At least 10 characters'), findsOneWidget);
      await t.enterText(find.byType(TextFormField), 'tests');
      await tap('Record verification');
      expect(result, isNull);
      expect(
          find.text('Choose how you verified the correction.'), findsOneWidget);
      expect(find.text('Choose pass or fail.'), findsOneWidget);
      expect(find.text('Enter at least 10 characters.'), findsOneWidget);
      await tap('Select a method');
      await tap('Interview or process observation');
      expect(
          find.text('Choose how you verified the correction.'), findsNothing);
      await tap('Select an outcome');
      await tap(
          fail ? 'Fail · Request more action' : 'Pass · Recommend closure');
      expect(find.text('Choose pass or fail.'), findsNothing);
      await t.enterText(find.byType(TextFormField), 'Verified records');
      await t.pumpAndSettle();
      expect(find.text('Enter at least 10 characters.'), findsNothing);
      await tap('Record verification');
      expect(result, {
        'method': 'interview-process',
        'result': fail ? 'fail' : 'pass',
        'remarks': 'Verified records'
      });
      expect(t.takeException(), isNull);
    });
  }
}
