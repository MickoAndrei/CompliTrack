import 'dart:ui' show ImageFilter;
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../core/constants/app_colors.dart';
import '../../data/models/notification_model.dart';

Future<void> showNotificationDetail(
    BuildContext context, NotificationModel item) {
  final reduced = MediaQuery.disableAnimationsOf(context);
  return showGeneralDialog<void>(
      context: context,
      barrierDismissible: true,
      barrierLabel: MaterialLocalizations.of(context).modalBarrierDismissLabel,
      barrierColor: const Color(0x6607132c),
      transitionDuration:
          reduced ? Duration.zero : const Duration(milliseconds: 210),
      transitionBuilder: (_, animation, __, child) {
        final t = Curves.easeOutCubic.transform(animation.value);
        return BackdropFilter(
            filter: ImageFilter.blur(sigmaX: 5 * t, sigmaY: 5 * t),
            child: Opacity(
                opacity: t,
                child: Transform.scale(scale: .96 + .04 * t, child: child)));
      },
      pageBuilder: (_, __, ___) => SafeArea(child: _Detail(item)));
}

class _Detail extends StatelessWidget {
  const _Detail(this.item);
  final NotificationModel item;
  @override
  Widget build(BuildContext context) {
    final announcement = item.announcement;
    final data = announcement?['details'];
    final broadcast = item.type == 'admin_broadcast' || announcement != null;
    final details =
        data is Map && data['what'] is String && data['what'].trim().isNotEmpty
            ? data
            : const {};
    final sender = announcement?['sender']?.toString().trim() ?? '';
    final priority = announcement?['priority'];
    final date =
        DateFormat('MMM d, y · h:mm a').format(item.createdAt.toLocal());
    final fields = [
      ('who', 'Recipients', Icons.people_outline_rounded),
      ('when', 'Schedule', Icons.calendar_today_outlined),
      ('where', 'Location', Icons.place_outlined),
      ('how', 'Instructions', Icons.list_alt_rounded),
    ]
        .where(
            (field) => details[field.$1]?.toString().trim().isNotEmpty == true)
        .toList();
    final text = Theme.of(context).textTheme;
    void close() => Navigator.of(context).pop();
    return Dialog(
        insetPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 20),
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(26)),
        clipBehavior: Clip.antiAlias,
        child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 410),
            child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Flexible(
                      child: SingleChildScrollView(
                          padding: const EdgeInsets.fromLTRB(20, 20, 20, 4),
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(children: [
                                  CircleAvatar(
                                      radius: 20,
                                      backgroundColor: const Color(0xffeeedff),
                                      child: Icon(
                                          broadcast
                                              ? Icons.campaign_outlined
                                              : Icons
                                                  .notifications_none_rounded,
                                          color: const Color(0xff6047a7))),
                                  const SizedBox(width: 10),
                                  Expanded(
                                      child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          children: [
                                        Text(
                                            broadcast
                                                ? 'Announcement'
                                                : 'Notification',
                                            style: text.labelLarge?.copyWith(
                                                color: AppColors.ustpNavy,
                                                fontWeight: FontWeight.w700)),
                                        Text(date,
                                            style: text.bodySmall?.copyWith(
                                                color: const Color(0xff516480)))
                                      ])),
                                  IconButton(
                                      tooltip: 'Close notification',
                                      onPressed: close,
                                      icon: const Icon(Icons.close_rounded,
                                          size: 20),
                                      style: IconButton.styleFrom(
                                          backgroundColor: AppColors.ustpLight,
                                          foregroundColor: AppColors.ustpNavy))
                                ]),
                                const SizedBox(height: 18),
                                Semantics(
                                    header: true,
                                    child: Text(item.title,
                                        style: text.titleLarge?.copyWith(
                                            color: AppColors.ustpNavy,
                                            fontWeight: FontWeight.w700,
                                            height: 1.25))),
                                if (sender.isNotEmpty || priority != null)
                                  Padding(
                                      padding: const EdgeInsets.only(top: 6),
                                      child: Text(
                                          [
                                            if (sender.isNotEmpty)
                                              'From $sender',
                                            if (priority != null)
                                              '$priority priority'
                                          ].join(' · '),
                                          style: text.bodySmall?.copyWith(
                                              color: const Color(0xff516480)))),
                                const SizedBox(height: 10),
                                SelectableText(details['what'] ?? item.message,
                                    style: text.bodyLarge?.copyWith(
                                        height: 1.45,
                                        color: AppColors.ustpDark)),
                                if (fields.isNotEmpty) ...[
                                  const SizedBox(height: 16),
                                  Container(
                                      decoration: BoxDecoration(
                                          color: AppColors.ustpLight,
                                          borderRadius:
                                              BorderRadius.circular(16)),
                                      padding: const EdgeInsets.symmetric(
                                          horizontal: 14),
                                      child: Column(children: [
                                        for (final (i, field)
                                            in fields.indexed) ...[
                                          if (i > 0)
                                            const Divider(
                                                height: 1,
                                                indent: 30,
                                                color: Color(0xffdfe5ee)),
                                          Padding(
                                              padding:
                                                  const EdgeInsets.symmetric(
                                                      vertical: 12),
                                              child: Row(
                                                  crossAxisAlignment:
                                                      CrossAxisAlignment.start,
                                                  children: [
                                                    Icon(field.$3,
                                                        size: 19,
                                                        color:
                                                            AppColors.ustpNavy),
                                                    const SizedBox(width: 11),
                                                    Expanded(
                                                        child: Column(
                                                            crossAxisAlignment:
                                                                CrossAxisAlignment
                                                                    .start,
                                                            children: [
                                                          Text(field.$2,
                                                              style: text.labelMedium?.copyWith(
                                                                  color: const Color(
                                                                      0xff516480),
                                                                  fontWeight:
                                                                      FontWeight
                                                                          .w600)),
                                                          const SizedBox(
                                                              height: 3),
                                                          Text(
                                                              details[field.$1]
                                                                  .toString(),
                                                              style: text
                                                                  .bodyMedium
                                                                  ?.copyWith(
                                                                      color: AppColors
                                                                          .ustpDark,
                                                                      height:
                                                                          1.35)),
                                                        ]))
                                                  ]))
                                        ]
                                      ]))
                                ]
                              ]))),
                  Padding(
                      padding: const EdgeInsets.fromLTRB(20, 14, 20, 18),
                      child: FilledButton(
                          style: FilledButton.styleFrom(
                              minimumSize: const Size(0, 48),
                              backgroundColor: AppColors.ustpNavy,
                              foregroundColor: Colors.white),
                          onPressed: close,
                          child: const Text('Done')))
                ])));
  }
}
