import '../../widgets/blurred_dialog.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:go_router/go_router.dart';
import '../../../core/utils/role_helper.dart';
import '../../navigation/admin_shell.dart';

import '../../../core/constants/app_colors.dart';
import '../../../core/services/push_notifications.dart';
import '../../providers/auth_provider.dart';
import '../../widgets/ustp_app_bar.dart';
import '../admin/admin_notifications_screen.dart';

class SettingsReadonlyScreen extends StatelessWidget {
  const SettingsReadonlyScreen({super.key});

  void _showManageOnWeb(BuildContext context, String title) {
    showBlurredDialog<void>(
      context,
      (context) => AlertDialog(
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
    final auth = context.watch<AuthProvider>();
    final push = auth.push;
    final system = auth.roleId == RoleHelper.roleSuperAdmin;
    final standalone = auth.roleId == RoleHelper.roleAuditor ||
        auth.roleId == RoleHelper.roleAuditee;
    final prefix = RoleHelper.getDashboardRoute(auth.roleId);
    return Scaffold(
      backgroundColor: const Color(0xFFF8F9FA),
      appBar: standalone
          ? AppBar(
              backgroundColor: AppColors.ustpNavy,
              foregroundColor: Colors.white,
              leading: BackButton(onPressed: () {
                if (context.canPop()) {
                  context.pop();
                } else {
                  context.go('$prefix/profile');
                }
              }),
              title: const Text('Settings',
                  style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700)))
          : UstpAppBar(
              onNotificationTap: () =>
                  AdminNotificationsScreen.showOverlay(context),
            ),
      body: ListView(
        padding: EdgeInsets.fromLTRB(
            16, 9, 16, 88 + MediaQuery.paddingOf(context).bottom),
        children: [
          if (!standalone)
            Semantics(
              header: true,
              child: Text(
                system ? 'System Settings' : 'Settings',
                style: const TextStyle(
                  fontFamily: 'Poppins',
                  fontSize: 20,
                  fontWeight: FontWeight.w700,
                  color: AppColors.ustpNavy,
                ),
              ),
            ),
          const SizedBox(height: 10),
          if (system) ...[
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
          ] else ...[
            _SettingsCard(
                title: 'Account & Security',
                description:
                    'Review your account information or change your password.',
                action: OutlinedButton.icon(
                    onPressed: () => context.go('$prefix/profile'),
                    icon: const Icon(Icons.account_circle_outlined),
                    label: const Text('Open Profile'))),
            _SettingsCard(
                title: 'Notifications',
                description:
                    'Review your alerts and mark notifications as read.',
                action: OutlinedButton.icon(
                    onPressed: () => context.push(switch (auth.roleId) {
                          RoleHelper.roleAuditor =>
                            '/auditor/profile/notifications',
                          RoleHelper.roleAuditee => '/auditee/notifications',
                          _ => AdminSection.notifications.path,
                        }),
                    icon: const Icon(Icons.notifications_none),
                    label: const Text('Open Notifications'))),
          ],
          if (push == null)
            _SettingsCard(
              title: system ? 'FCM Push Notifications' : 'Push Notifications',
              description: !kIsWeb &&
                      defaultTargetPlatform == TargetPlatform.android
                  ? 'Firebase could not start. Reopen the app to try again.'
                  : 'Push notifications are available in the CompliTrack Android app.',
            )
          else
            ValueListenableBuilder<PushRegistrationStatus>(
              valueListenable: push.status,
              builder: (context, status, child) => _SettingsCard(
                title: system ? 'FCM Push Notifications' : 'Push Notifications',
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
          const _AppVersionCard(),
        ],
      ),
    );
  }
}

class _AppVersionCard extends StatefulWidget {
  const _AppVersionCard();

  @override
  State<_AppVersionCard> createState() => _AppVersionCardState();
}

class _AppVersionCardState extends State<_AppVersionCard> {
  final _package = PackageInfo.fromPlatform();

  @override
  Widget build(BuildContext context) => FutureBuilder<PackageInfo>(
        future: _package,
        builder: (context, snapshot) {
          final info = snapshot.data;
          final description = switch (snapshot.connectionState) {
            ConnectionState.done when info == null || info.version.isEmpty =>
              'Version unavailable',
            ConnectionState.done => info!.buildNumber.isEmpty
                ? info.version
                : '${info.version} (Build ${info.buildNumber})',
            _ => 'Loading version...',
          };
          return _SettingsCard(title: 'App Version', description: description);
        },
      );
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
