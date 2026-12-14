import 'package:complitrack/presentation/screens/auth/landing_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  for (final size in [
    const Size(320, 568),
    const Size(390, 686),
    const Size(390, 844)
  ]) {
    testWidgets('Welcome screen fits without scrolling at $size',
        (tester) async {
      await tester.binding.setSurfaceSize(size);
      addTearDown(() => tester.binding.setSurfaceSize(null));
      await tester.pumpWidget(const MaterialApp(home: LandingScreen()));
      expect(tester.takeException(), isNull);
      expect(find.byType(Scrollable), findsNothing);
      for (final label in ['Log In to Portal', 'Join Waitlist']) {
        expect(find.text(label).hitTestable(), findsOneWidget);
      }
      final feature = tester.getRect(find.text('End-to-End Encryption'));
      expect(feature.bottom,
          lessThan(tester.getTopLeft(find.byType(ElevatedButton)).dy));
    });
  }
}
