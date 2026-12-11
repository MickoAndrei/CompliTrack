import 'dart:async';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_icons.dart';
import '../../../data/models/notification_model.dart';
import '../../../data/repositories/notification_repository.dart';
import '../../providers/auth_provider.dart';
import 'broadcast_notification_dialog.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/ustp_app_bar.dart';

class AdminNotificationsScreen extends StatefulWidget {
  const AdminNotificationsScreen({super.key, this.repository});

  final NotificationRepository? repository;

  static Future<void> showOverlay(BuildContext context) {
    final router = GoRouter.of(context);
    final role =
        context.read<AuthProvider>().roleId == 0 ? 'super-admin' : 'admin';
    return showDialog<void>(
      context: context,
      builder: (context) => AdminNotificationsOverlay(
        onOpen: (item) {
          Navigator.of(context).pop();
          router.push(
              '/$role/${item.relatedCheckId != null ? 'documents' : 'notifications'}');
        },
      ),
    );
  }

  @override
  State<AdminNotificationsScreen> createState() =>
      _AdminNotificationsScreenState();
}

class _AdminNotificationsScreenState extends State<AdminNotificationsScreen> {
  late final _repository = widget.repository ?? NotificationRepository();
  bool _isLoading = true;
  bool _isMarkingRead = false;
  String? _error;
  List<NotificationModel> _notifications = [];
  Timer? _refreshTimer;

  @override
  void initState() {
    super.initState();
    _loadNotifications();
    _refreshTimer = Timer.periodic(const Duration(seconds: 30), (_) {
      if (mounted) _loadNotifications();
    });
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    super.dispose();
  }

  Future<void> _loadNotifications() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final results = await _repository.getNotifications();
      if (!mounted) return;
      setState(() {
        _notifications = results;
        _isLoading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error =
            'Could not load notifications. Check your connection and retry.';
        _isLoading = false;
      });
    }
  }

  Future<void> _markAllAsRead() async {
    if (_isMarkingRead || !_notifications.any((item) => !item.isRead)) return;
    setState(() => _isMarkingRead = true);
    try {
      final success = await _repository.markAllAsRead();
      if (!mounted) return;
      if (!success) throw StateError('Mark all as read failed');
      setState(() {
        _notifications = _notifications.map(_asRead).toList();
        _isMarkingRead = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = 'Could not mark notifications as read. Please try again.';
        _isMarkingRead = false;
      });
    }
  }

  Future<void> _openNotification(NotificationModel item) async {
    if (!item.isRead) {
      await _repository.markAsRead(item.id);
      if (mounted) {
        setState(() {
          _notifications = _notifications
              .map((n) => n.id == item.id ? _asRead(n) : n)
              .toList();
        });
      }
    }
    if (!mounted) return;
    if (item.relatedCheckId != null) {
      context.push('/admin/documents');
    }
  }

  NotificationModel _asRead(NotificationModel item) => NotificationModel(
        id: item.id,
        recipientUserId: item.recipientUserId,
        senderUserId: item.senderUserId,
        type: item.type,
        title: item.title,
        message: item.message,
        relatedCheckId: item.relatedCheckId,
        relatedUserCode: item.relatedUserCode,
        destination: item.destination,
        isRead: true,
        createdAt: item.createdAt,
      );

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: UstpAppBar(
        showNotificationBadge: false,
        onNotificationTap: () async {},
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
            child: Row(
              children: [
                Expanded(
                  child: Semantics(
                    header: true,
                    child: const Text(
                      'Notifications',
                      style: TextStyle(
                        fontFamily: 'Poppins',
                        fontSize: 20,
                        fontWeight: FontWeight.w700,
                        color: AppColors.ustpNavy,
                      ),
                    ),
                  ),
                ),
                TextButton(
                  onPressed: _isMarkingRead ||
                          !_notifications.any((item) => !item.isRead)
                      ? null
                      : _markAllAsRead,
                  style: TextButton.styleFrom(
                    foregroundColor: AppColors.ustpNavy,
                    padding: const EdgeInsets.symmetric(horizontal: 6),
                    textStyle: const TextStyle(fontSize: 12),
                  ),
                  child: Text(_isMarkingRead ? 'Marking…' : 'Mark all as read'),
                ),
                IconButton(
                  tooltip: 'Broadcast',
                  color: AppColors.ustpNavy,
                  icon: const Icon(Icons.campaign_outlined),
                  onPressed: () async {
                    await BroadcastNotificationDialog.show(context);
                    if (mounted) _loadNotifications();
                  },
                ),
              ],
            ),
          ),
          Expanded(child: _buildInbox()),
        ],
      ),
    );
  }

  Widget _buildInbox() {
    return _isLoading
        ? const Center(
            child: CircularProgressIndicator(color: AppColors.ustpNavy))
        : _error != null && _notifications.isEmpty
            ? Center(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(mainAxisSize: MainAxisSize.min, children: [
                    Text(_error!, textAlign: TextAlign.center),
                    const SizedBox(height: 12),
                    FilledButton(
                      onPressed: _loadNotifications,
                      child: const Text('Retry'),
                    ),
                  ]),
                ),
              )
            : _notifications.isEmpty
                ? const EmptyState(
                    title: 'No notifications',
                    subtitle: 'You are all caught up!',
                    icon: AppIcons.notifications,
                  )
                : RefreshIndicator(
                    color: AppColors.ustpNavy,
                    onRefresh: _loadNotifications,
                    child: ListView(
                      padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                      children: [
                        if (_error != null)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 8),
                            child: Text(
                              _error!,
                              style: const TextStyle(
                                color: AppColors.error,
                                fontSize: 12,
                              ),
                            ),
                          ),
                        ..._notifications.map(_buildNotificationCard),
                      ],
                    ),
                  );
  }

  Widget _buildNotificationCard(NotificationModel item) {
    final timeText = _getTimeText(item.createdAt);

    return Container(
      margin: const EdgeInsets.only(bottom: 6),
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
      decoration: BoxDecoration(
        color: item.isRead ? AppColors.ustpWhite : const Color(0xFFFFF8E5),
        borderRadius: BorderRadius.circular(10),
        border: Border.all(
          color: item.isRead
              ? AppColors.ustpMuted.withValues(alpha: 0.15)
              : AppColors.ustpGold.withValues(alpha: 0.5),
        ),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            padding: const EdgeInsets.all(6),
            decoration: BoxDecoration(
              color: item.isRead
                  ? AppColors.ustpLight
                  : AppColors.ustpGold.withValues(alpha: 0.2),
              shape: BoxShape.circle,
            ),
            child: Icon(
              AppIcons.notifications,
              size: 16,
              color: item.isRead ? AppColors.ustpMuted : AppColors.ustpDark,
            ),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 2,
              children: [
                Text(
                  item.title,
                  style: const TextStyle(
                    fontFamily: 'Poppins',
                    fontSize: 13,
                    fontWeight: FontWeight.bold,
                    color: AppColors.ustpDark,
                    height: 1.2,
                  ),
                ),
                if (item.message.trim().isNotEmpty)
                  Text(
                    item.message,
                    style: const TextStyle(
                      fontFamily: 'Inter',
                      fontSize: 12,
                      color: AppColors.ustpDark,
                      height: 1.2,
                    ),
                  ),
                Text(
                  '$timeText${item.relatedUserCode == null ? '' : ' - ${item.relatedUserCode}'}',
                  style: const TextStyle(
                    fontFamily: 'Inter',
                    fontSize: 11,
                    color: AppColors.ustpMuted,
                  ),
                ),
              ],
            ),
          ),
          if (!item.isRead) ...[
            const SizedBox(width: 8),
            Container(
              width: 7,
              height: 7,
              decoration: const BoxDecoration(
                color: AppColors.ustpGold,
                shape: BoxShape.circle,
              ),
            ),
          ],
        ],
      ),
    );
  }

  String _getTimeText(DateTime createdAt) {
    final diff = DateTime.now().difference(createdAt);
    if (diff.inHours < 24) {
      return '${diff.inHours <= 0 ? 1 : diff.inHours} hrs ago';
    } else if (diff.inDays == 1) {
      return 'yesterday';
    } else {
      return '${diff.inDays} days ago';
    }
  }
}

class AdminNotificationsOverlay extends StatefulWidget {
  const AdminNotificationsOverlay({
    super.key,
    required this.onOpen,
    this.repository,
  });

  final ValueChanged<NotificationModel> onOpen;
  final NotificationRepository? repository;

  @override
  State<AdminNotificationsOverlay> createState() =>
      _AdminNotificationsOverlayState();
}

class _AdminNotificationsOverlayState extends State<AdminNotificationsOverlay> {
  late final _repository = widget.repository ?? NotificationRepository();
  bool _isLoading = false;
  bool _isMarkingRead = false;
  bool _isOpening = false;
  String? _error;
  List<NotificationModel> _notifications = [];
  Timer? _refreshTimer;

  @override
  void initState() {
    super.initState();
    _loadNotifications();
    _refreshTimer = Timer.periodic(const Duration(seconds: 30), (_) {
      if (mounted) _loadNotifications();
    });
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    super.dispose();
  }

  Future<void> _loadNotifications() async {
    if (_isLoading || _isMarkingRead || _isOpening) return;
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final results = await _repository.getNotifications();
      if (!mounted) return;
      setState(() {
        _notifications = results;
        _isLoading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = 'Could not load notifications.';
        _isLoading = false;
      });
    }
  }

  Future<void> _markAllAsRead() async {
    if (_isLoading || _isMarkingRead || _isOpening) return;
    setState(() => _isMarkingRead = true);
    try {
      final success = await _repository.markAllAsRead();
      if (!mounted) return;
      if (!success) throw StateError('Mark all as read failed');
      setState(() {
        _notifications = _notifications.map(_asRead).toList();
        _isMarkingRead = false;
        _error = null;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = 'Could not mark notifications as read. Please try again.';
        _isMarkingRead = false;
      });
    }
  }

  Future<void> _openNotification(NotificationModel item) async {
    if (_isLoading || _isMarkingRead || _isOpening) return;
    setState(() => _isOpening = true);
    try {
      if (!item.isRead && !await _repository.markAsRead(item.id)) {
        throw StateError('Mark as read failed');
      }
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = 'Could not update this notification. Try again.';
        _isOpening = false;
      });
      return;
    }
    if (!mounted) return;
    final read = item.isRead ? item : _asRead(item);
    setState(() {
      _isOpening = false;
      _error = null;
      _notifications = _notifications
          .map((notification) =>
              notification.id == read.id ? read : notification)
          .toList();
    });
    widget.onOpen(read);
  }

  NotificationModel _asRead(NotificationModel item) => NotificationModel(
        id: item.id,
        recipientUserId: item.recipientUserId,
        senderUserId: item.senderUserId,
        type: item.type,
        title: item.title,
        message: item.message,
        relatedCheckId: item.relatedCheckId,
        relatedUserCode: item.relatedUserCode,
        destination: item.destination,
        isRead: true,
        createdAt: item.createdAt,
      );

  @override
  Widget build(BuildContext context) {
    final busy = _isLoading || _isMarkingRead || _isOpening;
    final hasUnread = _notifications.any((item) => !item.isRead);

    return Dialog(
      insetPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 20),
      constraints: BoxConstraints(
        maxWidth: 420,
        maxHeight: MediaQuery.sizeOf(context).height * .72,
      ),
      backgroundColor: AppColors.ustpWhite,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                const Expanded(
                  child: Text(
                    'Notifications',
                    style: TextStyle(
                      fontFamily: 'Poppins',
                      fontSize: 18,
                      fontWeight: FontWeight.w700,
                      color: AppColors.ustpNavy,
                    ),
                  ),
                ),
                IconButton(
                  tooltip: 'Close notifications',
                  onPressed: () => Navigator.of(context).pop(),
                  icon: const Icon(Icons.close_rounded),
                ),
              ],
            ),
            const Divider(height: 1),
            Flexible(
              child: ListView(
                padding: const EdgeInsets.only(top: 8),
                shrinkWrap: true,
                children: [
                  if (_notifications.isEmpty && _isLoading)
                    const Padding(
                      padding: EdgeInsets.all(20),
                      child: Center(
                        child: CircularProgressIndicator(
                          color: AppColors.ustpNavy,
                          semanticsLabel: 'Loading notifications',
                        ),
                      ),
                    )
                  else if (_error != null)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 8),
                      child: Column(
                        children: [
                          Text(
                            _error!,
                            textAlign: TextAlign.center,
                            style: const TextStyle(
                              color: AppColors.ustpDark,
                              fontSize: 13,
                            ),
                          ),
                          if (_notifications.isEmpty)
                            TextButton(
                              onPressed: _loadNotifications,
                              child: const Text('Retry'),
                            ),
                        ],
                      ),
                    )
                  else if (_notifications.isEmpty)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 20),
                      child: Text(
                        'You’re all caught up.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: AppColors.ustpMuted),
                      ),
                    ),
                  if (hasUnread)
                    Align(
                      alignment: Alignment.centerRight,
                      child: TextButton(
                        onPressed: busy ? null : _markAllAsRead,
                        child: Text(
                          _isMarkingRead
                              ? 'Marking as read…'
                              : 'Mark all as read',
                        ),
                      ),
                    ),
                  for (final item in _notifications)
                    _notificationTile(item, enabled: !busy),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _notificationTile(NotificationModel item, {required bool enabled}) {
    final unread = !item.isRead;
    final details = [
      _timeAgo(item.createdAt),
      if (item.relatedUserCode != null) item.relatedUserCode!,
    ].join(' · ');
    return Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: Material(
        borderRadius: BorderRadius.circular(10),
        color: unread ? const Color(0xFFFFF8E5) : AppColors.ustpLight,
        child: ListTile(
          shape:
              RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
          contentPadding: const EdgeInsets.symmetric(horizontal: 10),
          onTap: enabled ? () => _openNotification(item) : null,
          leading: Icon(
            unread
                ? Icons.notifications_active_outlined
                : Icons.notifications_none,
            size: 20,
            color: AppColors.ustpNavy,
            semanticLabel: unread ? 'Unread' : null,
          ),
          title: Text(
            item.title,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              color: AppColors.ustpDark,
              fontSize: 13,
              fontWeight: unread ? FontWeight.w700 : FontWeight.w500,
            ),
          ),
          subtitle: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (item.message.trim().isNotEmpty)
                Text(
                  item.message,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style:
                      const TextStyle(color: AppColors.ustpDark, fontSize: 12),
                ),
              Text(
                details,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style:
                    const TextStyle(color: AppColors.ustpMuted, fontSize: 11),
              ),
            ],
          ),
        ),
      ),
    );
  }

  String _timeAgo(DateTime date) {
    final difference = DateTime.now().difference(date.toLocal());
    if (difference.isNegative || difference.inMinutes < 1) return 'Just now';
    if (difference.inHours < 1) return '${difference.inMinutes} min ago';
    if (difference.inHours < 24) return '${difference.inHours} hr ago';
    if (difference.inDays == 1) return 'Yesterday';
    return '${difference.inDays} days ago';
  }
}
