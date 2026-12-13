import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/models/notification_model.dart';
import '../../../data/repositories/notification_repository.dart';
import '../../widgets/notification_detail.dart';
import '../admin/admin_notifications_screen.dart';

class NotificationsScreen extends StatelessWidget {
  const NotificationsScreen({super.key, this.repository});
  final NotificationRepository? repository;

  static void open(BuildContext context, NotificationModel item) {
    if (item.type == 'admin_broadcast' || item.announcement != null) {
      showNotificationDetail(context, item);
      return;
    }
    final path = Uri.tryParse(item.destination ?? '')?.path ?? '';
    final destination = switch (path) {
      '/auditee/dashboard' => '/auditee',
      '/auditee/help' => '/auditee/standards',
      '/auditee/documents' ||
      '/auditee/profile' ||
      '/auditee/evidence-requests' =>
        path,
      '/auditee/my-findings' => '/auditee/status',
      _ when path.startsWith('/auditee/finding-details/') => '/auditee/status',
      _ when item.type.startsWith('evidence_request') =>
        '/auditee/evidence-requests',
      _ when item.relatedCheckId?.isNotEmpty == true => '/auditee/status',
      _ => null,
    };
    if (destination == null) {
      showNotificationDetail(context, item);
    } else {
      context.go(destination);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: Colors.white,
        appBar: AppBar(
          backgroundColor: AppColors.ustpNavy,
          foregroundColor: Colors.white,
          leading: BackButton(onPressed: () {
            if (context.canPop()) {
              context.pop();
            } else {
              context.go('/auditee');
            }
          }),
          title: const Text('Notifications',
              style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
        ),
        body: AdminNotificationsOverlay(
          repository: repository,
          fullScreen: true,
          showHeading: false,
          onOpen: (item) => open(context, item),
        ),
      );
}
