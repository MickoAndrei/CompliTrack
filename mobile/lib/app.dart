import 'package:pdfrx/pdfrx.dart';
import 'presentation/widgets/blurred_dialog.dart';
import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

import 'core/services/mobile_telemetry.dart';
import 'core/services/push_notifications.dart';
import 'core/theme/ustp_theme.dart';
import 'core/utils/role_helper.dart';
import 'data/repositories/notification_repository.dart';
import 'presentation/navigation/app_router.dart';
import 'presentation/widgets/notification_detail.dart';
import 'presentation/providers/auth_provider.dart';

class CompliTrackApp extends StatelessWidget {
  const CompliTrackApp({super.key, this.push});

  final PushNotifications? push;

  @override
  Widget build(BuildContext context) {
    final (initializing, loggedIn, role, id) =
        context.select<AuthProvider, (bool, bool, int, String?)>((auth) => (
              auth.isInitializing,
              auth.isLoggedIn,
              auth.roleId,
              auth.currentUser?.id
            ));
    if (initializing) {
      return MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: UstpTheme.lightTheme,
        home: const Scaffold(
          body: Center(child: CircularProgressIndicator()),
        ),
      );
    }

    return _SessionApp(
      key: ValueKey((loggedIn, role, id)),
      roleId: role,
      isLoggedIn: loggedIn,
      push: push,
    );
  }
}

class _SessionApp extends StatefulWidget {
  const _SessionApp({
    super.key,
    required this.roleId,
    required this.isLoggedIn,
    required this.push,
  });

  final int roleId;
  final bool isLoggedIn;
  final PushNotifications? push;

  @override
  State<_SessionApp> createState() => _SessionAppState();
}

class _SessionAppState extends State<_SessionApp> {
  MobileTelemetry? _telemetry;
  late final GoRouter _router = AppRouter.buildRouter(
    currentRoleId: widget.roleId,
    isLoggedIn: widget.isLoggedIn,
  );

  @override
  void initState() {
    super.initState();
    if (widget.isLoggedIn) {
      _telemetry = MobileTelemetry()..start();
      widget.push?.openedNotification.addListener(_openPush);
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        _openPush();
        // Load PDFium after the dashboard's first frame, without opening any files.
        unawaited(pdfrxFlutterInitialize().catchError((Object _) {
          // The viewer retries initialization when a PDF is opened.
        }));
      });
    }
  }

  void _openPush() {
    final pending = widget.push?.openedNotification;
    final id = pending?.value;
    if (id == null) return;
    pending!.value = null;
    unawaited(_showNotification(id));
  }

  Future<void> _showNotification(String id) async {
    final inbox = switch (widget.roleId) {
      RoleHelper.roleSuperAdmin => '/super-admin/notifications',
      RoleHelper.roleAdmin => '/admin/notifications',
      RoleHelper.roleAuditor => '/auditor/profile/notifications',
      _ => '/auditee/notifications',
    };
    final repository = NotificationRepository();
    try {
      final notification = await repository.getNotification(id);
      if (!mounted) return;
      _router.go(inbox);
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        final context = _router.routerDelegate.navigatorKey.currentContext;
        if (context == null) return;
        if (widget.roleId == RoleHelper.roleAuditor) {
          showNotificationDetail(context, notification);
          return;
        }
        showBlurredDialog<void>(
          context,
          (context) => AlertDialog(
            title: Text(notification.title),
            content: SingleChildScrollView(child: Text(notification.message)),
            actions: [
              TextButton(
                onPressed: () => Navigator.of(context).pop(),
                child: const Text('Close'),
              ),
            ],
          ),
        );
      });
    } catch (_) {
      if (mounted) _router.go(inbox);
    }
  }

  @override
  void dispose() {
    widget.push?.openedNotification.removeListener(_openPush);
    _telemetry?.dispose();
    _router.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Provider<MobileTelemetry?>.value(
      value: _telemetry,
      child: MaterialApp.router(
        title: 'CompliTrack V8',
        debugShowCheckedModeBanner: false,
        theme: UstpTheme.lightTheme,
        routerConfig: _router,
      ));
}
