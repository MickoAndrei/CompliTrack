import 'package:complitrack/presentation/screens/super_admin/documents_restricted_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('Super Admin sees web-only restriction without archive controls',
      (tester) async {
    await tester.pumpWidget(const MaterialApp(home: DocumentsRestrictedScreen()));
    expect(find.text('Documents unavailable'), findsOneWidget);
    expect(find.text('Document content is restricted'), findsOneWidget);
    expect(find.textContaining('web workspace'), findsOneWidget);
    expect(find.byType(TextField), findsNothing);
  });
}
