import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../../core/constants/app_colors.dart';
import '../../../core/services/push_notifications.dart';
import '../../providers/auth_provider.dart';
import '../../widgets/ustp_app_bar.dart';
import '../admin/admin_notifications_screen.dart';

class SettingsReadonlyScreen extends StatelessWidget {
  const SettingsReadonlyScreen({super.key});

  void _showManageOnWeb(BuildContext context, String title) {
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(title),
        content: const Text(
          'Use the System Settings page in the web portal to make this change.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Close'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final push = context.watch<AuthProvider>().push;
    return Scaffold(
      backgroundColor: const Color(0xFFF8F9FA),
      appBar: UstpAppBar(
        onNotificationTap: () => AdminNotificationsScreen.showOverlay(context),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 9, 16, 16),
        children: [
          Semantics(
            header: true,
            child: const Text(
              'System Settings',
              style: TextStyle(
                fontFamily: 'Poppins',
                fontSize: 20,
                fontWeight: FontWeight.w700,
                color: AppColors.ustpNavy,
              ),
            ),
          ),
          const SizedBox(height: 10),
          _SettingsCard(
            title: 'Automated Backup',
            description: 'Schedule encrypted MongoDB backups.',
            action: OutlinedButton(
              onPressed: () => _showManageOnWeb(context, 'Automated Backup'),
              child: const Text('Manage backups'),
            ),
          ),
          _SettingsCard(
            title: 'Encryption Key Rotation',
            description: 'Rotate the key used to encrypt archive documents.',
            action: OutlinedButton(
              onPressed: () =>
                  _showManageOnWeb(context, 'Encryption Key Rotation'),
              child: const Text('Rotate encryption key'),
            ),
          ),
          _SettingsCard(
            title: 'Maintenance Mode',
            description: 'Temporarily blocks non-Super Admin logins.',
            action: OutlinedButton(
              onPressed: () => _showManageOnWeb(context, 'Maintenance Mode'),
              child: const Text('Manage maintenance mode'),
            ),
          ),
          if (push == null)
            _SettingsCard(
              title: 'FCM Push Notifications',
              description: !kIsWeb &&
                      defaultTargetPlatform == TargetPlatform.android
                  ? 'Firebase could not start. Reopen the app to try again.'
                  : 'Push notifications are available in the CompliTrack Android app.',
            )
          else
            ValueListenableBuilder<PushRegistrationStatus>(
              valueListenable: push.status,
              builder: (context, status, child) => _SettingsCard(
                title: 'FCM Push Notifications',
                description: switch (status) {
                  PushRegistrationStatus.pending =>
                    'Registering this Android device…',
                  PushRegistrationStatus.registered =>
                    'This device is registered with CompliTrack for push notifications.',
                  PushRegistrationStatus.permissionRequired =>
                    'Allow notifications for CompliTrack in Android settings to receive pushes.',
                  PushRegistrationStatus.failed =>
                    'Could not register this device for push notifications.',
                  PushRegistrationStatus.inactive =>
                    'Sign in to register this device.',
                },
                action: switch (status) {
                  PushRegistrationStatus.failed => OutlinedButton(
                      onPressed: push.retryRegistration,
                      child: const Text('Retry registration'),
                    ),
                  PushRegistrationStatus.permissionRequired => OutlinedButton(
                      onPressed: push.retryRegistration,
                      child: const Text('Check permission'),
                    ),
                  _ => null,
                },
              ),
            ),
        ],
      ),
    );
  }
}

class _SettingsCard extends StatelessWidget {
  const _SettingsCard({
    required this.title,
    required this.description,
    this.action,
  });

  final String title;
  final String description;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Container(
        margin: const EdgeInsets.only(bottom: 10),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: const Color(0xFFE2E8F0)),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 4,
          children: [
            Semantics(
              header: true,
              child: Text(
                title,
                style: const TextStyle(
                  fontSize: 15,
                  color: AppColors.ustpDark,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
            Text(
              description,
              style: const TextStyle(color: AppColors.ustpMuted, fontSize: 13),
            ),
            if (action case final Widget control)
              Align(
                alignment: Alignment.centerLeft,
                child: OutlinedButtonTheme(
                  data: OutlinedButtonThemeData(
                    style: OutlinedButton.styleFrom(
                      foregroundColor: AppColors.ustpNavy,
                      backgroundColor: const Color(0xFFF3F6FB),
                      side: const BorderSide(color: Color(0xFF829AC2)),
                      minimumSize: const Size(0, 40),
                      padding: const EdgeInsets.symmetric(horizontal: 14),
                      textStyle: const TextStyle(fontWeight: FontWeight.w600),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(8),
                      ),
                    ),
                  ),
                  child: control,
                ),
              ),
          ],
        ),
      );
}
