import 'dart:async';

import 'package:complitrack/core/services/mobile_telemetry.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Probe extends StatefulWidget {
  const _Probe(this.load);
  final Future<void> Function() load;
  @override
  State<_Probe> createState() => _ProbeState();
}

class _ProbeState extends State<_Probe> with LiveScreen<_Probe> {
  @override
  Future<void> refreshVisible() => widget.load();
  @override
  Widget build(BuildContext context) => const SizedBox();
}

void main() {
  testWidgets(
      'only active tabs refresh, writes coalesce, polling pauses and resumes',
      (tester) async {
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    final service = MobileTelemetry()..start(realtime: false);
    final calls = [0, 0, 0, 0];
    final tab = ValueNotifier(0);
    await tester.pumpWidget(Provider<MobileTelemetry?>.value(
        value: service,
        child: MaterialApp(
            home: ValueListenableBuilder<int>(
                valueListenable: tab,
                builder: (_, selected, child) => Stack(children: [
                      for (var i = 0; i < 4; i++)
                        TickerMode(
                            enabled: i == selected,
                            child: _Probe(() async {
                              calls[i]++;
                            }))
                    ])))));
    await tester.pump(const Duration(seconds: 20));
    expect(calls, [1, 0, 0, 0]);
    for (var i = 1; i < 4; i++) {
      tab.value = i;
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 400));
    }
    expect(calls, [1, 1, 1, 1]);
    for (var i = 0; i < 3; i++) {
      service.recordRequest(success: true, method: 'PATCH', milliseconds: 10);
    }
    service.recordRequest(success: false, method: 'GET', milliseconds: 4100);
    await tester.pump(const Duration(milliseconds: 400));
    expect(calls, [1, 1, 1, 2]);
    expect(service.counters['apiFailure'], 1);
    expect(service.counters['slowRequest'], 1);
    service.didChangeAppLifecycleState(AppLifecycleState.paused);
    await tester.pump(const Duration(minutes: 1));
    expect(calls.last, 2);
    service.didChangeAppLifecycleState(AppLifecycleState.resumed);
    await tester.pump(const Duration(milliseconds: 400));
    expect(calls.last, 3);
    await tester.pumpWidget(const SizedBox());
    service.dispose();
    tab.dispose();
    expect(MobileTelemetry.active, isNull);
  });

  testWidgets('a burst during a pending load schedules one follow-up',
      (tester) async {
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    final service = MobileTelemetry()..start(realtime: false);
    final pending = Completer<void>();
    var calls = 0;
    await tester.pumpWidget(Provider<MobileTelemetry?>.value(
        value: service,
        child: MaterialApp(home: _Probe(() async {
          calls++;
          await pending.future;
        }))));
    for (var i = 0; i < 4; i++) {
      service.schedule('notification');
      await tester.pump(const Duration(milliseconds: 400));
    }
    expect(calls, 1);
    pending.complete();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(calls, 2);
    await tester.pumpWidget(const SizedBox());
    service.dispose();
  });
}
