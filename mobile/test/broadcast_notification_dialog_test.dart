import 'package:complitrack/data/repositories/notification_repository.dart';
import 'package:complitrack/presentation/screens/admin/broadcast_notification_dialog.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets(
      'narrow broadcast sheet keeps actions visible and preserves edits',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 640);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetViewInsets);
    final dio = Dio();
    addTearDown(dio.close);
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, handler) {
      expect(req.method, 'GET');
      handler.resolve(Response(requestOptions: req, statusCode: 200, data: {
        'data': {
          'allDepartments': true,
          'allUserIds': ['u', 'atl', 'other-admin', 'auditee'],
          'atlAdmins': [
            {'id': 'atl', 'role': 1, 'name': 'Leader'}
          ],
          'departments': [
            {'id': 'qa', 'name': 'Quality Assurance'}
          ],
          'users': [
            {'departmentId': 'qa', 'name': 'Alex', 'id': 'u', 'role': 2}
          ]
        }
      }));
    }));
    await tester.pumpWidget(MaterialApp(
        home: Scaffold(
            body: Builder(
                builder: (ctx) => TextButton(
                    onPressed: () => BroadcastNotificationDialog.show(ctx,
                        repository: NotificationRepository(dio: dio)),
                    child: const Text('Compose'))))));
    Future<void> tap(Finder f) async {
      await tester.tap(f);
      await tester.pumpAndSettle();
    }

    await tap(find.text('Compose'));
    await tap(find.text('Select an option'));
    await tap(find.text('All Departments/Offices'));
    await tap(find.text('All Auditors and Auditees'));
    await tap(find.text('All Users'));
    expect(find.text('4 recipients'), findsOneWidget);
    await tap(find.text('All Departments/Offices'));
    await tap(find.text('Quality Assurance'));
    expect(find.text('All Users'), findsNothing);
    expect(find.text('1 recipient'), findsOneWidget);
    await tap(find.text('High'));
    for (final key in ['title', 'what', 'how']) {
      final field = find.byKey(ValueKey(key));
      await tester.ensureVisible(field);
      await tester.pumpAndSettle();
      await tester.enterText(field, 'Sample $key');
      await tester.pumpAndSettle();
    }
    tester.view.viewInsets = const FakeViewPadding(bottom: 310);
    await tester.pumpAndSettle();
    expect(tester.getBottomLeft(find.text('Review announcement')).dy,
        lessThan(330));
    expect(tester.takeException(), isNull);
    tester.view.resetViewInsets();
    await tester.pumpAndSettle();
    await tap(find.text('Review announcement'));
    expect(find.text('Send broadcast'), findsOneWidget);
    await tap(find.byTooltip('Back to edit'));
    expect(find.text('Sample title'), findsOneWidget);
    await tap(find.byTooltip('Close'));
    await tap(find.text('Keep editing'));
    expect(find.text('Sample how'), findsOneWidget);
    await tap(find.byTooltip('Close'));
    await tap(find.text('Discard'));
    expect(find.text('Broadcast Notification'), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
