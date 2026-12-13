import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/admin_notifications_screen.dart';
import 'package:complitrack/data/repositories/notification_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 1, user: null);
  @override
  Future<Uint8List?> fetchAvatar() async => null;
}

void main() {
  testWidgets('Notifications button follows scroll depth and activity',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    final dio = Dio();
    addTearDown(dio.close);
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, h) {
      h.resolve(Response(requestOptions: req, statusCode: 200, data: {
        'data': List.generate(
            20,
            (i) => {
                  '_id': 'n$i',
                  'title': 'Audit $i',
                  'message': 'Ready for review',
                  'type': 'audit_submitted',
                  'isRead': true,
                  'createdAt': '2026-12-01T12:00:00Z'
                })
      }));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home: AdminNotificationsScreen(
                repository: NotificationRepository(dio: dio)))));
    await tester.pumpAndSettle();
    final list = find.byType(ListView).first;
    final scroll = tester.widget<ListView>(list).controller!;
    final button = find.byTooltip('Back to top');
    scroll.jumpTo(100);
    await tester.pumpAndSettle();
    expect(button, findsNothing);
    scroll.jumpTo(scroll.position.viewportDimension + 50);
    await tester.pumpAndSettle();
    expect(button, findsOneWidget);
    final circle = find.byKey(const ValueKey('back-to-top-circle'));
    final full = tester.getRect(circle);
    final drag = await tester.startGesture(tester.getCenter(list));
    await drag.moveBy(const Offset(0, -90));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 250));
    expect(tester.getRect(circle).width, lessThan(full.width));
    await drag.up();
    await tester.pumpAndSettle();
    expect(tester.getRect(circle), full);
    await tester.tap(button);
    await tester.pumpAndSettle();
    expect(scroll.offset, 0);
    expect(button, findsNothing);
    await tester.pumpWidget(const SizedBox());
  });
}
