import 'package:complitrack/presentation/widgets/car_history.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('Only recorded completions and final closure get a check', () {
    expect(
        CarHistoryEvent.fromPortal({'state': 'current'},
                carStatus: 'officially_closed')
            .completed,
        isTrue);
    expect(
        CarHistoryEvent.fromPortal({'state': 'completed', 'kind': 'evidence'})
            .completed,
        isTrue);
    expect(CarHistoryEvent.fromPortal({'state': 'current'}).completed, isFalse);
    expect(CarHistoryEvent.fromPortal({'kind': 'upcoming'}).completed, isFalse);
    expect(CarHistoryEvent.fromPortal({}).completed, isFalse);
  });
  testWidgets(
      'Auditor history fits a narrow phone and keeps actor, notes and upcoming steps',
      (t) async {
    await t.binding.setSurfaceSize(const Size(320, 650));
    addTearDown(() => t.binding.setSurfaceSize(null));
    final events = [
      CarHistoryEvent.fromPortal({
        'label': 'Issued / Open',
        'at': '2026-12-13T12:28:12Z',
        'actor': 'Alex Rivera',
        'remarks':
            'Part 1 approved and issued. Awaiting auditee acknowledgment.',
        'state': 'completed'
      }),
      CarHistoryEvent.fromPortal({
        'label': 'Corrective Action In Progress',
        'at': '2026-12-14T01:30:00Z',
        'actor': 'Sam Lee',
        'remarks': 'Action plan submitted for approval.',
        'state': 'current'
      }),
      CarHistoryEvent.fromPortal({
        'label': 'Awaiting independent verification',
        'role': 'Auditor',
        'kind': 'upcoming',
        'state': 'upcoming'
      }),
    ];
    await t.pumpWidget(MaterialApp(
        home: Scaffold(
            body: SingleChildScrollView(
                padding: const EdgeInsets.all(16),
                child: Column(spacing: 12, children: [
                  const CarHistorySummary(
                      checkCode: 'CAR-2026-0004',
                      status: 'In progress',
                      referenceStandard: 'Internal audit',
                      auditor: 'Alex Rivera'),
                  CarTimeline(events: events)
                ])))));
    expect(t.takeException(), isNull);
    expect(find.text('Alex Rivera'), findsOneWidget);
    expect(find.text('Action plan submitted for approval.'), findsOneWidget);
    expect(find.textContaining('Dec 13, 2026'), findsOneWidget);
    expect(find.text('Upcoming · Auditor'), findsOneWidget);
    expect(find.text('Not recorded'), findsNothing);
    expect(find.byIcon(Icons.check_rounded), findsOneWidget);
    expect(find.bySemanticsLabel('Completed step'), findsOneWidget);
    expect(find.bySemanticsLabel('Current step'), findsOneWidget);
    expect(find.bySemanticsLabel('Upcoming step'), findsOneWidget);
    expect(events.map((e) => e.current), [false, true, false]);
  });
}
