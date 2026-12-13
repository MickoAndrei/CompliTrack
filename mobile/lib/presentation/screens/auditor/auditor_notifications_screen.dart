import '../../widgets/notification_detail.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../data/models/notification_model.dart';
import '../../../data/repositories/notification_repository.dart';
import '../../navigation/auditor_shell.dart';
import '../../widgets/ustp_app_bar.dart';
import '../admin/admin_notifications_screen.dart';

class AuditorNotificationsScreen extends StatelessWidget {
  const AuditorNotificationsScreen({super.key, this.repository});
  final NotificationRepository? repository;

  static void open(BuildContext context, NotificationModel item) {
    final type = item.type;
    final id = item.relatedCheckId;
    final linked = id != null && RegExp(r'^[a-fA-F0-9]{24}$').hasMatch(id);
    if (type.startsWith('car_') ||
        type.contains('corrective') ||
        type == 'status_changed' ||
        type == 'compliant_confirmed' ||
        (type == 'evidence_uploaded' && linked)) {
      context.go(Uri(
              path: AuditorSection.corrective.path,
              queryParameters: linked ? {'car': id} : null)
          .toString());
    } else if (type.startsWith('audit_') || type.contains('evidence')) {
      context.go(type == 'audit_returned'
          ? '/auditor/checks?status=returned'
          : AuditorSection.audits.path);
    } else if (type.contains('document') || type.contains('archive')) {
      context.go(AuditorSection.documents.path);
    } else if (linked && type != 'admin_broadcast') {
      context.go('${AuditorSection.audits.path}/$id');
    } else {
      showNotificationDetail(context, item);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      backgroundColor: Colors.white,
      appBar: const UstpAppBar(),
      body: AdminNotificationsOverlay(
          fullScreen: true,
          repository: repository,
          onOpen: (item) => open(context, item)));
}
