import '../../core/services/mobile_telemetry.dart';
import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

import '../../core/constants/app_colors.dart';
import '../../data/repositories/notification_repository.dart';
import '../providers/auth_provider.dart';
import '../screens/admin/admin_notifications_screen.dart';
import 'current_user_avatar.dart';
import 'ustp_logo.dart';

/// Keeps one live notification badge above the role's sliding tab navigators.
class PinnedAppBarScope extends InheritedWidget {
  const PinnedAppBarScope(
      {super.key, required this.enabled, required super.child});
  final bool enabled;

  @override
  bool updateShouldNotify(PinnedAppBarScope oldWidget) =>
      enabled != oldWidget.enabled;
}

class UstpAppBar extends StatefulWidget implements PreferredSizeWidget {
  final String title;
  final bool showNotificationBadge;
  final FutureOr<void> Function()? onNotificationTap;
  final VoidCallback? onProfileTap;

  const UstpAppBar({
    super.key,
    this.title = 'CompliTrack',
    this.showNotificationBadge = true,
    this.onNotificationTap,
    this.onProfileTap,
  });

  @override
  Size get preferredSize => Size.fromHeight(title == 'CompliTrack' ? 64 : 82);

  @override
  State<UstpAppBar> createState() => _UstpAppBarState();
}

class _UstpAppBarState extends State<UstpAppBar> {
  @override
  Widget build(BuildContext context) {
    if (widget.title == 'CompliTrack' &&
        context
                .dependOnInheritedWidgetOfExactType<PinnedAppBarScope>()
                ?.enabled ==
            true) {
      return const SizedBox.shrink();
    }
    final auth = context.watch<AuthProvider>();

    return Container(
      color: AppColors.ustpNavy,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      child: SafeArea(
        // The shell body can include space reserved for the floating bottom bar.
        bottom: false,
        child: Row(
          children: [
            Expanded(
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Flexible(
                    child: FittedBox(
                      fit: BoxFit.scaleDown,
                      child: UstpLogo(),
                    ),
                  ),
                  if (widget.title != 'CompliTrack') ...[
                    const SizedBox(height: 4),
                    Text(
                      widget.title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: AppColors.ustpWhite,
                      ),
                    ),
                  ],
                ],
              ),
            ),
            const SizedBox(width: 8),
            UstpNotificationButton(
              key: ValueKey(auth.currentUser?.id),
              showBadge: widget.showNotificationBadge,
              onPressed: () async {
                if (widget.onNotificationTap != null) {
                  await widget.onNotificationTap!.call();
                  return;
                }
                await AdminNotificationsScreen.showOverlay(context);
              },
            ),
            const SizedBox(width: 8),
            GestureDetector(
              onTap: widget.onProfileTap ??
                  () {
                    final route = switch (auth.roleId) {
                      2 => '/auditor/profile',
                      3 => '/auditee/profile',
                      _ => '/common/profile',
                    };
                    context.go(route);
                  },
              child: CurrentUserAvatar(
                key: ValueKey(auth.currentUser?.id),
                radius: 16,
                avatarVersion: auth.avatarVersion,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class UstpNotificationButton extends StatefulWidget {
  const UstpNotificationButton({
    super.key,
    required this.onPressed,
    this.showBadge = true,
    this.repository,
  });

  final FutureOr<void> Function() onPressed;
  final bool showBadge;
  final NotificationRepository? repository;

  @override
  State<UstpNotificationButton> createState() => _UstpNotificationButtonState();
}

class _UstpNotificationButtonState extends State<UstpNotificationButton>
    with LiveScreen<UstpNotificationButton> {
  @override
  Future<void> refreshVisible() async {
    await _refreshUnread();
  }

  late final NotificationRepository _repository =
      widget.repository ?? NotificationRepository();

  int _unreadCount = 0;
  bool _loading = false;
  bool _refreshQueued = false;

  @override
  void initState() {
    super.initState();

    NotificationRepository.changes.addListener(_refreshUnread);
    _refreshUnread();
  }

  @override
  void didUpdateWidget(covariant UstpNotificationButton oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.showBadge != widget.showBadge) _refreshUnread();
  }

  @override
  void dispose() {
    NotificationRepository.changes.removeListener(_refreshUnread);
    super.dispose();
  }

  Future<void> _refreshUnread() async {
    if (!widget.showBadge || !mounted || !liveRouteVisible) return;
    if (_loading) {
      _refreshQueued = true;
      return;
    }
    _loading = true;
    try {
      final count = await _repository.getUnreadCount();
      if (mounted && count != _unreadCount) {
        setState(() => _unreadCount = count);
      }
    } catch (_) {
      // Keep the last count until the server can confirm an updated one.
    } finally {
      _loading = false;
      if (mounted && _refreshQueued) {
        _refreshQueued = false;
        unawaited(_refreshUnread());
      }
    }
  }

  @override
  Widget build(BuildContext context) => Tooltip(
        message: widget.showBadge && _unreadCount > 0
            ? 'Notifications, $_unreadCount unread'
            : 'Notifications',
        child: Material(
          color: AppColors.ustpWhite.withValues(alpha: 0.12),
          shape: const CircleBorder(),
          child: InkWell(
            customBorder: const CircleBorder(),
            onTap: () async {
              await widget.onPressed();
              if (mounted) await _refreshUnread();
            },
            child: SizedBox(
              width: 34,
              height: 34,
              child: Stack(
                clipBehavior: Clip.none,
                alignment: Alignment.center,
                children: [
                  const Icon(
                    Icons.notifications_none_rounded,
                    color: AppColors.ustpWhite,
                    size: 19,
                  ),
                  if (widget.showBadge && _unreadCount > 0)
                    Positioned(
                      right: -3,
                      top: -3,
                      child: ExcludeSemantics(
                        child: Badge(
                          backgroundColor: AppColors.error,
                          textColor: AppColors.ustpWhite,
                          label:
                              Text(_unreadCount > 99 ? '99+' : '$_unreadCount'),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      );
}
