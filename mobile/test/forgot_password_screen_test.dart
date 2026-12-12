import 'package:complitrack/presentation/screens/auth/forgot_password_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

void main() {
  testWidgets('reset requires an email for both tap and keyboard submission',
      (tester) async {
    await tester.pumpWidget(const MaterialApp(home: ForgotPasswordScreen()));
    final email = find.byType(TextField);
    bool enabled() =>
        tester.widget<ElevatedButton>(find.byType(ElevatedButton)).onPressed !=
        null;
    expect(enabled(), isFalse);
    await tester.enterText(email, '   ');
    await tester.pump();
    expect(enabled(), isFalse);
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
    expect(find.text('Enter your email.'), findsOneWidget);
    await tester.enterText(email, 'bad@');
    await tester.pump();
    expect(enabled(), isFalse);
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
    expect(find.text('Enter a valid email address.'), findsOneWidget);
    await tester.enterText(email, ' user@ustp.edu.ph ');
    await tester.pumpAndSettle();
    expect(enabled(), isTrue);
    expect(find.text('Enter a valid email address.'), findsNothing);
    await tester.enterText(email, '');
    await tester.pump();
    expect(enabled(), isFalse);
  });
  testWidgets('back button returns to login', (tester) async {
    final router = GoRouter(routes: [
      GoRoute(path: '/', builder: (_, state) => const ForgotPasswordScreen()),
      GoRoute(
          path: '/login',
          builder: (_, state) => const Scaffold(body: Text('Log In'))),
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Back to log in'));
    await tester.pumpAndSettle();
    expect(find.text('Log In'), findsOneWidget);
  });
}
