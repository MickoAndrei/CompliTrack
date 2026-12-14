import 'package:complitrack/presentation/screens/auditee/upload_evidence_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  for (final width in [320.0, 390.0]) {
    testWidgets('Evidence dialog fits at $width and requires a file',
        (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = Size(width, width == 320 ? 568 : 720);
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final standard = width == 320
          ? 'ISO 9001:2015 Quality management systems and supporting records'
          : 'Test';
      await tester.pumpWidget(MaterialApp(
          builder: (context, child) => MediaQuery(
              data: MediaQuery.of(context).copyWith(
                  textScaler: TextScaler.linear(width == 320 ? 1.6 : 1)),
              child: child!),
          home: Scaffold(
              body: Builder(
                  builder: (context) => TextButton(
                      onPressed: () => UploadEvidenceScreen.show(context,
                          checkId: '1',
                          checkCode: 'CAR-2026-0004',
                          referenceStandard: standard),
                      child: const Text('Open'))))));
      await tester.tap(find.text('Open'));
      await tester.pumpAndSettle();
      expect(find.text('CAR-2026-0004'), findsOneWidget);
      expect(find.text(standard), findsOneWidget);
      expect(find.text('Choose a file'), findsOneWidget);
      expect(find.text('Choose a photo'), findsNothing);
      expect(find.text('Scan document'), findsOneWidget);
      expect(find.text('Up to 20 MB'), findsOneWidget);
      final submit = find.ancestor(
          of: find.text('Upload evidence'),
          matching: find.byWidgetPredicate((w) => w is FilledButton));
      expect(tester.widget<FilledButton>(submit).onPressed, isNull);
      if (width == 390) expect(submit.hitTestable(), findsOneWidget);
      await tester.ensureVisible(submit);
      await tester.pumpAndSettle();
      expect(tester.getSize(submit).height, greaterThanOrEqualTo(48));
      expect(tester.takeException(), isNull);
      await tester.ensureVisible(find.byTooltip('Cancel'));
      await tester.pumpAndSettle();
      await tester.tap(find.byTooltip('Cancel'));
      await tester.pumpAndSettle();
      expect(find.byType(UploadEvidenceScreen), findsNothing);
    });
  }
}
