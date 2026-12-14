import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import 'socket_service.dart';
import '../network/mobile_sync.dart';

/// One instance per signed-in session. No payloads, tokens or URLs are kept.
class MobileTelemetry with WidgetsBindingObserver {
  MobileTelemetry({this.interval = const Duration(seconds: 20)});
  final Duration interval;
  late final sync = MobileSync();
  final _counts = <String, int>{};
  Map<String, int> get counters => Map.unmodifiable(_counts);
  void _count(String key) =>
      _counts.update(key, (n) => n + 1, ifAbsent: () => 1);

  static MobileTelemetry? active;
  final _changes = ValueNotifier<int>(0);
  Timer? _poll, _burst;
  StreamSubscription<Object?>? _notifications, _connections;
  SocketService? _socket;
  bool _foreground = false;
  bool get foreground => _foreground;

  void start({bool realtime = true}) {
    if (active == this) return;
    active?._pause();
    active = this;
    WidgetsBinding.instance.addObserver(this);
    if (realtime) {
      _socket = SocketService.instance;
      _notifications =
          _socket!.notifications.listen((_) => schedule('notification'));
      _connections =
          _socket!.serverVersions.listen((_) => schedule('connected'));
    }
    if (WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed) {
      _resume();
    }
  }

  void _resume() {
    _foreground = true;
    _poll = Timer.periodic(interval, (_) => _pulse('poll'));
    _socket?.connect().catchError((Object _) => _count('socketError'));
  }

  void recordRequest(
      {required bool success,
      required String method,
      required int milliseconds}) {
    if (active != this) return;
    _count(success ? 'apiSuccess' : 'apiFailure');
    if (milliseconds >= 3000) _count('slowRequest');
    if (success && const {'POST', 'PUT', 'PATCH', 'DELETE'}.contains(method)) {
      schedule('write');
    }
  }

  void schedule(String reason) {
    if (!_foreground || _burst != null) return;
    _burst = Timer(const Duration(milliseconds: 350), () {
      _burst = null;
      _pulse(reason);
    });
  }

  void _pulse(String reason) {
    if (!_foreground) return;
    // A write, notification or resume already triggers the same refresh.
    if (reason == 'poll' && _burst != null) return;
    _count(reason);
    _changes.value++;
  }

  void _pause() {
    _foreground = false;
    _poll?.cancel();
    _burst?.cancel();
    _burst = null;
    _socket?.disconnect();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (active != this) return;
    if (state == AppLifecycleState.resumed) {
      if (!_foreground) {
        _resume();
        schedule('resume');
      }
    } else if (_foreground && state != AppLifecycleState.inactive) {
      _pause();
    }
  }

  void dispose() {
    sync.clear();
    WidgetsBinding.instance.removeObserver(this);
    _notifications?.cancel();
    _connections?.cancel();
    if (active == this) {
      _pause();
      active = null;
    }
    _changes.dispose();
  }
}

/// Indexed shell branches stay mounted. Only refresh the active route.
mixin LiveScreen<T extends StatefulWidget> on State<T> {
  MobileTelemetry? _telemetry;
  bool _visible = false, _running = false, _queued = false;
  Timer? _returnTimer;

  bool get liveRouteVisible => _telemetry == null || _visible;
  Future<void> refreshVisible();

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final service = Provider.of<MobileTelemetry?>(context);
    final visible = service != null &&
        TickerMode.valuesOf(context).enabled &&
        (ModalRoute.isCurrentOf(context) ?? true);
    final returning = !_visible && _telemetry != null && visible;
    if (_telemetry != service || _visible != visible) {
      _telemetry?._changes.removeListener(_refresh);
      _returnTimer?.cancel();
      _telemetry = service;
      _visible = visible;
      if (visible) service._changes.addListener(_refresh);
      if (returning) {
        _returnTimer = Timer(const Duration(milliseconds: 300), _refresh);
      }
    }
  }

  Future<void> _refresh() async {
    final service = _telemetry;
    if (!mounted || !_visible || service == null || !service.foreground) return;
    _returnTimer?.cancel();
    if (_running) {
      _queued = true;
      return;
    }
    _running = true;
    service._count('refreshAttempt');
    try {
      await refreshVisible();
    } catch (_) {
      service._count('refreshError');
    } finally {
      _running = false;
      if (_queued && mounted && _visible) {
        _returnTimer = Timer(const Duration(milliseconds: 350), _refresh);
      }
      _queued = false;
    }
  }

  // Keep the previous FutureBuilder data during fetch. A user-initiated
  // reload or filter change always wins over a late automatic response.
  Future<void> refreshFuture<R>(Future<R> Function() current,
      Future<R> Function() fetch, void Function(Future<R>) replace) async {
    final previous = current();
    try {
      await previous;
    } catch (_) {
      // A failed initial request should be retried too.
    }
    if (!mounted ||
        !_visible ||
        _telemetry?.foreground != true ||
        previous != current()) return;
    final result = await fetch();
    if (mounted &&
        _visible &&
        _telemetry?.foreground == true &&
        previous == current()) {
      setState(() {
        replace(Future.value(result));
      });
    }
  }

  @override
  void dispose() {
    _returnTimer?.cancel();
    _telemetry?._changes.removeListener(_refresh);
    super.dispose();
  }
}
