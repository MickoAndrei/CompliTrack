import 'dart:async';

import 'package:dio/dio.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';

import '../../data/repositories/notification_repository.dart';
import '../network/api_client.dart';

enum PushRegistrationStatus {
  inactive,
  pending,
  permissionRequired,
  registered,
  failed,
}

class PushNotifications with WidgetsBindingObserver {
  PushNotifications(this._messaging, {Dio? dio})
      : _dio = dio ?? Dio(ApiClient().dio.options) {
    WidgetsBinding.instance.addObserver(this);
    _registrations = _messaging.onRegistered.listen(
      (fid) => unawaited(_save(fid)),
      onError: (Object _) {
        if (_session != null && _allowed) {
          _status.value = PushRegistrationStatus.failed;
        }
        debugPrint('Could not register for CompliTrack push.');
      },
    );
    _foreground = FirebaseMessaging.onMessage.listen((message) {
      if (_session != null && _notificationId(message) != null) {
        NotificationRepository.refresh();
      }
    });
    _opened = FirebaseMessaging.onMessageOpenedApp.listen(_handleOpen);
    unawaited(_readInitialMessage());
  }

  static const _platform = MethodChannel('complitrack/push');
  static const _path = '/api/v1/push-installations';
  final FirebaseMessaging _messaging;
  final Dio _dio;
  final openedNotification = ValueNotifier<String?>(null);
  final _status = ValueNotifier(PushRegistrationStatus.inactive);
  ValueListenable<PushRegistrationStatus> get status => _status;
  late final StreamSubscription<String> _registrations;
  late final StreamSubscription<RemoteMessage> _foreground;
  late final StreamSubscription<RemoteMessage> _opened;
  CancelToken? _requests;
  String? _session;
  bool _allowed = false;

  void startSession(String token) {
    final previous = _session;
    if (previous == token) return;
    if (previous != null) {
      openedNotification.value = null;
      unawaited(_clearAlerts());
      unawaited(_revoke(previous));
    }
    _requests?.cancel();
    _requests = CancelToken();
    _session = token;
    _allowed = false;
    retryRegistration();
  }

  void retryRegistration() {
    final session = _session;
    if (session != null) {
      _status.value = PushRegistrationStatus.pending;
      unawaited(_register(session, askPermission: true));
    }
  }

  Future<void> stopSession() async {
    final session = _session;
    _session = null;
    _allowed = false;
    _requests?.cancel();
    openedNotification.value = null;
    _status.value = PushRegistrationStatus.inactive;
    if (session == null) return;

    await Future.wait([
      _clearAlerts(),
      _revoke(session),
      _messaging.unregister().timeout(const Duration(seconds: 4)).onError(
            (error, stack) =>
                debugPrint('Could not unregister this device from FCM.'),
          ),
    ]);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final session = _session;
    if (state == AppLifecycleState.resumed && session != null) {
      unawaited(_register(session));
    }
  }

  Future<void> _clearAlerts() async {
    try {
      await _platform.invokeMethod<void>('clearAlerts');
    } on PlatformException {
      debugPrint('Could not dismiss previous account alerts.');
    }
  }

  Future<void> _register(String session, {bool askPermission = false}) async {
    try {
      final settings = askPermission
          ? await _messaging.requestPermission()
          : await _messaging.getNotificationSettings();
      if (_session != session) return;
      final allowed =
          settings.authorizationStatus == AuthorizationStatus.authorized ||
              settings.authorizationStatus == AuthorizationStatus.provisional;
      if (allowed) {
        _allowed = true;
        final requests = _requests;
        final revision = _registrationRevision;
        await _messaging.register();
        // An already registered installation may not emit another event.
        if (requests != _requests ||
            !_allowed ||
            revision != _registrationRevision) return;
        final fid = await _platform.invokeMethod<String>('installationId');
        if (requests != _requests ||
            !_allowed ||
            revision != _registrationRevision) return;
        if (fid == null || fid.isEmpty)
          throw StateError('Missing installation ID');
        await _save(fid);
      } else {
        final shouldRevoke = _allowed || askPermission;
        _allowed = false;
        _status.value = PushRegistrationStatus.permissionRequired;
        if (shouldRevoke) await _revoke(session);
      }
    } catch (_) {
      if (_session == session) _status.value = PushRegistrationStatus.failed;
      debugPrint('CompliTrack push setup could not complete.');
    }
  }

  int _registrationRevision = 0;

  Future<void> _save(String fid) async {
    final session = _session;
    if (session == null || !_allowed) return;
    final revision = ++_registrationRevision;

    try {
      await _dio.put<void>(
        _path,
        data: {'fid': fid},
        options: _options(session),
        cancelToken: _requests,
      );
      if (_session == session &&
          _allowed &&
          revision == _registrationRevision) {
        _status.value = PushRegistrationStatus.registered;
      }
    } on DioException catch (error) {
      if (!CancelToken.isCancel(error)) {
        if (_session == session &&
            _allowed &&
            revision == _registrationRevision) {
          _status.value = PushRegistrationStatus.failed;
        }
        debugPrint('Could not save the CompliTrack push registration.');
      }
    }
  }

  Future<void> _revoke(String session) async {
    final cancel = CancelToken();
    final timer = Timer(const Duration(seconds: 4), cancel.cancel);
    try {
      await _dio.delete<void>(
        _path,
        options: _options(session),
        cancelToken: cancel,
      );
    } on DioException {
      debugPrint('Could not remove the CompliTrack push registration.');
    } finally {
      timer.cancel();
    }
  }

  Options _options(String token) =>
      Options(headers: {'Authorization': 'Bearer $token'});

  Future<void> _readInitialMessage() async {
    try {
      final message = await _messaging.getInitialMessage();
      if (message != null) _handleOpen(message);
    } catch (_) {
      debugPrint('Could not read the initial CompliTrack push.');
    }
  }

  void _handleOpen(RemoteMessage message) {
    final id = _notificationId(message);
    if (id != null) openedNotification.value = id;
  }

  String? _notificationId(RemoteMessage message) {
    final id = message.data['notificationId'];
    return id is String && RegExp(r'^[a-fA-F0-9]{24}$').hasMatch(id)
        ? id
        : null;
  }

  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    unawaited(_registrations.cancel());
    unawaited(_foreground.cancel());
    unawaited(_opened.cancel());
    _session = null;
    _allowed = false;
    _requests?.cancel();
    openedNotification.dispose();
    _status.dispose();
    _dio.close();
  }
}
