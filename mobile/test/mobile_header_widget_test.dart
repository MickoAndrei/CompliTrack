import 'package:provider/provider.dart';
import 'package:complitrack/core/services/mobile_telemetry.dart';
import 'package:complitrack/data/repositories/notification_repository.dart';
import 'package:complitrack/presentation/widgets/ustp_app_bar.dart';
import 'package:complitrack/presentation/widgets/ustp_logo.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('the shared mobile logo displays the supplied white artwork', (
    tester,
  ) async {
    await tester.pumpWidget(const MaterialApp(home: Center(child: UstpLogo())));
    final image = tester.widget<Image>(find.descendant(
      of: find.byType(UstpLogo),
      matching: find.byType(Image),
    ));
    final asset = image.image as AssetImage;
    expect(asset.assetName, 'assets/images/complitrack_logo_white.png');
    expect(image.semanticLabel, 'CompliTrack, USTP Quality Assurance');
    await tester.runAsync(() => precacheImage(
          asset,
          tester.element(find.byType(UstpLogo)),
        ));

    await tester.pumpAndSettle();
    expect(tester.widget<RawImage>(find.byType(RawImage)).image, isNotNull);
    expect(tester.takeException(), isNull);
  });

  testWidgets('the bell updates its number when notifications are read', (
    tester,
  ) async {
    final dio = Dio();
    addTearDown(dio.close);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    var unread = 121;
    var failCount = false;
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      if (options.method == 'PATCH') {
        unread = 0;
      } else if (failCount) {
        handler.reject(DioException(requestOptions: options));
        return;
      }
      handler.resolve(Response(
        requestOptions: options,
        statusCode: 200,
        data: {
          'meta': {'total': unread}
        },
      ));
    }));
    final repository = NotificationRepository(dio: dio);
    final telemetry = MobileTelemetry()..start(realtime: false);

    await tester.pumpWidget(Provider<MobileTelemetry?>.value(
        value: telemetry,
        child: MaterialApp(
          home: Center(
              child: UstpNotificationButton(
            repository: repository,
            onPressed: () {},
          )),
        )));
    await tester.pumpAndSettle();
    expect(find.text('99+'), findsOneWidget);
    expect(find.byTooltip('Notifications, 121 unread'), findsOneWidget);

    unread = 5;
    await tester.pump(const Duration(seconds: 20));
    await tester.pumpAndSettle();
    expect(find.text('5'), findsOneWidget);

    failCount = true;
    await tester.pump(const Duration(seconds: 20));
    await tester.pumpAndSettle();
    expect(find.text('5'), findsOneWidget);

    failCount = false;
    final markedRead = repository.markAllAsRead();
    await tester.pumpAndSettle();
    expect(await markedRead, isTrue);
    expect(find.byType(Badge), findsNothing);
    telemetry.dispose();
    await tester.pumpWidget(const SizedBox.shrink());
  });
}
