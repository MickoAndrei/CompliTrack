import 'package:complitrack/presentation/screens/auth/login_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  for (final size in [
    const Size(320, 568),
    const Size(390, 686),
    const Size(390, 844)
  ]) {
    testWidgets('Login stays fixed at $size', (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(const MaterialApp(home: LoginScreen()));
      final heading = find.text('USTP Claveria Campus');
      final start = tester.getTopLeft(heading);
      await tester.drag(heading, const Offset(0, -120));
      await tester.pumpAndSettle();
      expect(tester.getTopLeft(heading), start);
      expect(find.text('Log In').hitTestable(), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('login requires both fields for button and keyboard submission',
      (tester) async {
    await tester.pumpWidget(const MaterialApp(home: LoginScreen()));
    final button = find.widgetWithText(ElevatedButton, 'Log In');
    final email = find.byType(TextField).first;
    final password = find.byType(TextField).last;
    bool enabled() => tester.widget<ElevatedButton>(button).onPressed != null;
    expect(enabled(), isFalse);
    await tester.enterText(email, '   ');
    await tester.enterText(password, 'secret');
    await tester.pump();
    expect(enabled(), isFalse);
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
    expect(find.text('Enter your email.'), findsOneWidget);
    await tester.enterText(email, 'test@example.com');
    await tester.pump();
    expect(enabled(), isTrue);
    expect(find.text('Enter your email.'), findsNothing);
    await tester.enterText(password, '   ');
    await tester.pump();
    expect(enabled(), isFalse);
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
    expect(find.text('Enter your password.'), findsOneWidget);
    await tester.enterText(password, 'example');
    await tester.pump();
    expect(enabled(), isTrue);
    await tester.enterText(email, '');
    await tester.pump();
    expect(enabled(), isFalse);
    expect(tester.takeException(), isNull);
  });
}
