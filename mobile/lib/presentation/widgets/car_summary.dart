import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';
import 'package:intl/intl.dart';

const _navy = AppColors.ustpNavy;
const _muted = Color(0xff516480);
const _red = Color(0xffb42318);
const _line = Color(0xffdee5ee);

extension CarFields on Map<String, dynamic> {
  String str(String k, [String fallback = '']) =>
      this[k] is String && (this[k] as String).trim().isNotEmpty
          ? this[k]
          : fallback;
  Map<String, dynamic> obj(String k) =>
      this[k] is Map<String, dynamic> ? this[k] : const <String, dynamic>{};
  List<Map<String, dynamic>> rows(String k) => this[k] is List
      ? (this[k] as List).whereType<Map<String, dynamic>>().toList()
      : [];
  String get reference => this['displayStatus'] == 'proposed'
      ? 'CAR Part 1'
      : str(this['formal'] == true ? 'carNo' : 'checkCode', 'Legacy check');
}

Widget carPanel(List<Widget> children, {VoidCallback? tap}) => Material(
    color: Colors.white,
    shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(18),
        side: const BorderSide(color: _line)),
    clipBehavior: Clip.antiAlias,
    child: InkWell(
        onTap: tap,
        child: Padding(
            padding: const EdgeInsets.all(15),
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: children))));
const _heading =
    TextStyle(fontWeight: FontWeight.w700, color: _navy, fontSize: 17);

Widget _field(String label, String value) => Padding(
    padding: const EdgeInsets.only(top: 10),
    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(label, style: const TextStyle(color: _muted, fontSize: 12)),
      Text(value)
    ]));
Widget carSummaryCard(Map<String, dynamic> r, {VoidCallback? tap}) {
  final log = r.obj('official');
  final late = r['overdue'] == true;
  final status = r.str('statusLabel', 'Not recorded');
  return carPanel([
    Row(children: [
      Expanded(child: Text(r.reference, style: _heading)),
      if (tap != null) const Icon(Icons.chevron_right, color: _navy)
    ]),
    const SizedBox(height: 6),
    Wrap(spacing: 6, runSpacing: 5, children: [
      for (final label in [status, if (late) 'Overdue'])
        Container(
            padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
            decoration: BoxDecoration(
                color: label == 'Overdue'
                    ? const Color(0xffffedea)
                    : const Color(0xffeef3fb),
                borderRadius: BorderRadius.circular(12)),
            child: Text(label,
                style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: label == 'Overdue' ? _red : _navy)))
    ]),
    if (r['formal'] == false && r['displayStatus'] != 'proposed')
      const Text('Legacy check · CAR not recorded',
          style: TextStyle(color: _muted)),
    const SizedBox(height: 10),
    Text(log.str('Issue', 'Not recorded'),
        maxLines: tap == null ? null : 3,
        overflow: tap == null ? null : TextOverflow.ellipsis,
        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
    const SizedBox(height: 6),
    Text(r.str('departmentName', 'Not recorded'),
        style: const TextStyle(color: _muted)),
    Text(log.str('Assigned To', 'Not recorded')),
    Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Expanded(
          child: _field('Target close-out',
              log.str('Target Closed-Out Date', 'Not recorded'))),
      Expanded(
          child: _field('Verification', r.str('verification', 'Not recorded')))
    ])
  ], tap: tap);
}

String carTargetDate(Object? raw) {
  final date = DateTime.tryParse(raw?.toString() ?? '');
  return date == null
      ? 'Not recorded'
      : DateFormat.yMMMd().format(date.toUtc().add(const Duration(hours: 8)));
}

Widget carNextAction(
        {required String message,
        String? action,
        VoidCallback? onPressed,
        Widget? controls}) =>
    carPanel([
      const Row(children: [
        Icon(Icons.assignment_outlined, size: 20, color: _navy),
        SizedBox(width: 8),
        Expanded(
            child: Text('Next action',
                style: TextStyle(
                    fontSize: 15, fontWeight: FontWeight.w700, color: _navy))),
      ]),
      if (message.isNotEmpty) ...[
        const SizedBox(height: 8),
        Text(message,
            style: const TextStyle(
                fontSize: 14, height: 1.45, color: Color(0xff354965))),
      ],
      if (action != null) ...[
        const SizedBox(height: 14),
        FilledButton.icon(
            style: FilledButton.styleFrom(
                minimumSize: const Size(0, 48),
                backgroundColor: _navy,
                foregroundColor: Colors.white),
            onPressed: onPressed,
            icon: const Icon(Icons.edit_note, size: 21),
            label: Text(action, textAlign: TextAlign.center)),
      ],
      if (controls != null) ...[const SizedBox(height: 14), controls]
    ]);
