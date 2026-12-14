import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';
import '../../core/utils/date_formatter.dart';
import 'audit_dashboard.dart';

const _muted = Color(0xff516480);

class CarHistorySummary extends StatelessWidget {
  const CarHistorySummary(
      {super.key,
      required this.checkCode,
      required this.status,
      required this.referenceStandard,
      required this.auditor});
  final String checkCode, status, referenceStandard, auditor;
  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return DashboardPanel(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Wrap(
          spacing: 10,
          runSpacing: 6,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text(checkCode,
                style: text.titleMedium?.copyWith(
                    fontWeight: FontWeight.w700, color: AppColors.ustpNavy)),
            if (status.trim().isNotEmpty)
              Container(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                      color: const Color(0xffeaf1ff),
                      borderRadius: BorderRadius.circular(16)),
                  child: Text(status,
                      style: text.labelMedium?.copyWith(
                          color: AppColors.ustpNavy,
                          fontWeight: FontWeight.w700))),
          ]),
      if (referenceStandard.trim().isNotEmpty) ...[
        const SizedBox(height: 8),
        Text(referenceStandard)
      ],
      const SizedBox(height: 6),
      Row(children: [
        const Icon(Icons.person_outline_rounded, size: 18, color: _muted),
        const SizedBox(width: 6),
        Expanded(
            child: Text(
                'Auditor: ${auditor.trim().isEmpty ? 'Not recorded' : auditor}',
                style: text.bodyMedium?.copyWith(color: _muted))),
      ]),
    ]));
  }
}

String assignmentActionLabel(String action) {
  final label = action.trim().replaceAll('_', ' ');
  return switch (action) {
    'published_assignment' => 'Assignment published',
    'add' => 'Checklist item added',
    'edit' => 'Checklist item edited',
    'remove' => 'Checklist item removed',
    'move' => 'Checklist item reordered',
    'ready' => 'Checklist marked ready',
    'evaluate' => 'Checklist item evaluated',
    'evidence' => 'Evidence recorded',
    'interview' => 'Interview recorded',
    'submit' => 'Audit submitted',
    'accept' => 'Audit accepted',
    'return' => 'Audit returned',
    _ => label.isEmpty
        ? 'Recorded event'
        : label[0].toUpperCase() + label.substring(1),
  };
}

class CarHistoryEvent {
  const CarHistoryEvent(
      {required this.title,
      required this.date,
      required this.current,
      this.dateLabel,
      this.details,
      this.completed = false,
      this.actor = '',
      this.remarks = '',
      this.upcoming = false});
  final String title, actor, remarks;
  final String? dateLabel;
  final Widget? details;
  final Object? date;
  final bool current, upcoming, completed;

  factory CarHistoryEvent.fromPortal(Map event, {Object? carStatus}) {
    final upcoming =
        event['kind'] == 'upcoming' || event['state'] == 'upcoming';
    final current = !upcoming && event['state'] == 'current';
    final closed = const {'closed', 'officially_closed'}.contains(carStatus);
    final actor = event['actor']?.toString().trim() ?? '';
    return CarHistoryEvent(
        title: event['label'] ?? 'Update',
        date: event['at'],
        actor: actor.isEmpty ? event['role']?.toString().trim() ?? '' : actor,
        remarks: event['remarks']?.toString().trim() ?? '',
        current: current && !closed,
        completed:
            !upcoming && (event['state'] == 'completed' || (current && closed)),
        upcoming: upcoming);
  }
}

class CarTimeline extends StatelessWidget {
  const CarTimeline({super.key, required this.events, this.title = 'Timeline'});
  final List<CarHistoryEvent> events;
  final String title;
  @override
  Widget build(BuildContext context) => DashboardPanel(
      title: title,
      child: events.isEmpty
          ? const Text('No status changes recorded.')
          : HistoryTimeline(events: events));
}

/// Shared timeline for histories that already have a heading or disclosure.
class HistoryTimeline extends StatelessWidget {
  const HistoryTimeline({super.key, required this.events});
  final List<CarHistoryEvent> events;
  @override
  Widget build(BuildContext context) =>
      Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        for (final (i, event) in events.indexed)
          _TimelineStep(
              event: event, first: i == 0, last: i == events.length - 1),
      ]);
}

class CarTimelineMarker extends StatelessWidget {
  const CarTimelineMarker(this.event, {super.key});
  final CarHistoryEvent event;

  @override
  Widget build(BuildContext context) {
    if (event.completed) {
      return const DecoratedBox(
          decoration:
              BoxDecoration(shape: BoxShape.circle, color: Color(0xff137657)),
          child: SizedBox.square(
              dimension: 18,
              child: Icon(Icons.check_rounded,
                  size: 15,
                  color: Colors.white,
                  semanticLabel: 'Completed step')));
    }
    return Semantics(
        label: event.current
            ? 'Current step'
            : event.upcoming
                ? 'Upcoming step'
                : null,
        child: SizedBox.square(
            dimension: 18,
            child: Center(
                child: Container(
                    width: 14,
                    height: 14,
                    decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color:
                            event.current ? AppColors.ustpGold : Colors.white,
                        border: Border.all(
                            color: event.current
                                ? AppColors.ustpNavy
                                : const Color(0xff93a7c2),
                            width: 2))))));
  }
}

class _TimelineStep extends StatelessWidget {
  const _TimelineStep(
      {required this.event, required this.first, required this.last});
  final CarHistoryEvent event;
  final bool first, last;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Stack(children: [
      if (!last)
        const Positioned(
            left: 8,
            top: 10,
            bottom: 0,
            width: 2,
            child: ColoredBox(color: Color(0xffd9e3f2))),
      if (!first)
        const Positioned(
            left: 8,
            top: 0,
            height: 10,
            width: 2,
            child: ColoredBox(color: Color(0xffd9e3f2))),
      Positioned(
          top: 1,
          left: 0,
          child: Semantics(container: true, child: CarTimelineMarker(event))),
      Padding(
          padding: EdgeInsets.fromLTRB(30, 0, 0, last ? 0 : 18),
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(event.title,
                style: text.titleSmall?.copyWith(
                    fontWeight: FontWeight.w600, color: AppColors.ustpNavy)),
            if (event.date != null || event.dateLabel != null) ...[
              const SizedBox(height: 3),
              Text(event.dateLabel ?? formatPortalDate(event.date),
                  style: text.bodySmall?.copyWith(color: _muted)),
            ],
            if (event.upcoming || event.actor.isNotEmpty) ...[
              const SizedBox(height: 5),
              Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Icon(
                    event.upcoming
                        ? Icons.schedule_rounded
                        : Icons.person_outline_rounded,
                    size: 16,
                    color: _muted),
                const SizedBox(width: 5),
                Expanded(
                    child: Text(
                        [
                          if (event.upcoming) 'Upcoming',
                          if (event.actor.isNotEmpty) event.actor
                        ].join(' · '),
                        style: text.bodySmall?.copyWith(
                            fontWeight: FontWeight.w600, color: _muted))),
              ]),
            ],
            if (event.remarks.isNotEmpty) ...[
              const SizedBox(height: 4),
              Text(event.remarks,
                  style: text.bodyMedium
                      ?.copyWith(color: AppColors.ustpDark, height: 1.4)),
            ],
            if (event.details != null) event.details!,
          ])),
    ]);
  }
}
