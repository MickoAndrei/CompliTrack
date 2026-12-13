import '../../../core/services/mobile_telemetry.dart';
import '../auditee/notifications_screen.dart' as auditee;
import '../auditor/auditor_notifications_screen.dart';
import '../../navigation/auditor_shell.dart';
import '../../widgets/dashboard_heading.dart';
import '../../navigation/admin_shell.dart';
import '../../navigation/super_admin_shell.dart';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../widgets/back_to_top.dart';
import '../../../core/constants/app_icons.dart';
import '../../../data/models/notification_model.dart';
import '../../../data/repositories/notification_repository.dart';
import '../../providers/auth_provider.dart';
import 'broadcast_notification_dialog.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/notification_detail.dart';
import '../../widgets/ustp_app_bar.dart';

class AdminNotificationsScreen extends StatefulWidget {
  const AdminNotificationsScreen({super.key, this.repository});

  final NotificationRepository? repository;

  static String _destination(NotificationModel item, bool superAdmin) {
    final type = item.type;
    if (type.contains('audit_plan')) {
      final path =
          superAdmin ? SuperAdminSection.plans.path : AdminSection.plans.path;
      final id = item.auditPlanId ??
          Uri.tryParse(item.destination ?? '')?.queryParameters['plan'];
      return id != null && RegExp(r'^[a-fA-F0-9]{24}$').hasMatch(id)
          ? '$path?plan=$id'
          : path;
    }
    if (superAdmin) {
      return item.relatedCheckId != null
          ? SuperAdminSection.documents.path
          : SuperAdminSection.notifications.path;
    }
    if (type == 'audit_assigned') return AdminSection.plans.path;
    if (type.startsWith('car_') ||
        type.contains('corrective') ||
        type.contains('evidence') ||
        type == 'status_changed' ||
        type == 'compliant_confirmed') return AdminSection.corrective.path;
    if (type.startsWith('audit_')) return AdminSection.reviews.path;
    return item.relatedCheckId != null
        ? AdminSection.documents.path
        : AdminSection.notifications.path;
  }

  static Future<void> showOverlay(BuildContext context,
      {NotificationRepository? repository}) {
    final router = GoRouter.of(context);
    final role = context.read<AuthProvider>().roleId;
    final inbox = switch (role) {
      0 => SuperAdminSection.notifications.path,
      1 => AdminSection.notifications.path,
      2 => AuditorSection.notifications.path,
      3 => '/auditee/notifications',
      _ => null,
    };
    final caller = context;
    return showModalBottomSheet<void>(
      useRootNavigator: true,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      constraints: const BoxConstraints(maxWidth: 520),
      backgroundColor: Colors.white,
      sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
          ? AnimationStyle.noAnimation
          : null,
      context: context,
      builder: (context) => AdminNotificationsOverlay(
        repository: repository,
        onViewAll: inbox == null ||
                router.routeInformationProvider.value.uri.path == inbox
            ? null
            : () {
                Navigator.of(context).pop();
                if (role == 3) {
                  router.push(inbox);
                } else {
                  router.go(inbox);
                }
              },
        onOpen: (item) {
          Navigator.of(context).pop();
          if (role == 3) {
            if (caller.mounted) auditee.NotificationsScreen.open(caller, item);
          } else if (item.type == 'admin_broadcast') {
            if (caller.mounted) showNotificationDetail(caller, item);
          } else if (role == 2) {
            if (caller.mounted) AuditorNotificationsScreen.open(caller, item);
          } else {
            router.go(_destination(item, role == 0));
          }
        },
      ),
    );
  }

  @override
  State<AdminNotificationsScreen> createState() =>
      _AdminNotificationsScreenState();
}

class _AdminNotificationsScreenState extends State<AdminNotificationsScreen>
    with LiveScreen<AdminNotificationsScreen> {
  @override
  Future<void> refreshVisible() async {
    if (!_isLoading && !_isMarkingRead) await _loadNotifications();
  }

  late final _repository = widget.repository ?? NotificationRepository();
  bool _isLoading = true;
  bool _isMarkingRead = false;
  String? _error;
  List<NotificationModel> _notifications = [];

  @override
  void initState() {
    super.initState();
    _loadNotifications();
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

  Future<void> _openItem(NotificationModel item) async {
    if (_isMarkingRead) return;
    final path = AdminNotificationsScreen._destination(
        item, context.read<AuthProvider>().roleId == 0);
    if (!item.isRead) {
      setState(() => _isMarkingRead = true);
      try {
        final success = await _repository.markAsRead(item.id);
        if (!mounted) return;
        if (!success) throw StateError('Mark as read failed');
        setState(() {
          _notifications = _notifications
              .map((n) => n.id == item.id ? _asRead(n) : n)
              .toList();
          _error = null;
        });
      } catch (_) {
        if (mounted)
          setState(() =>
              _error = 'Could not mark this notification as read. Try again.');
        return;
      } finally {
        if (mounted) setState(() => _isMarkingRead = false);
      }
    }
    if (!mounted) return;
    if (item.type == 'admin_broadcast') {
      showNotificationDetail(context, item);
    } else {
      context.go(path);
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
        auditPlanId: item.auditPlanId,
        announcement: item.announcement,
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
    return _isLoading && _notifications.isEmpty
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
                    child: BackToTopList(
                        builder: (controller) => ListView(
                              controller: controller,
                              padding: EdgeInsets.fromLTRB(16, 0, 16,
                                  84 + MediaQuery.paddingOf(context).bottom),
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
                                for (final item in _notifications)
                                  InkWell(
                                      onTap: () => _openItem(item),
                                      child: _buildNotificationCard(item)),
                              ],
                            )),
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
    this.fullScreen = false,
    this.showHeading = true,
    this.onViewAll,
    this.repository,
  });

  final bool fullScreen;
  final bool showHeading;
  final VoidCallback? onViewAll;
  final ValueChanged<NotificationModel> onOpen;
  final NotificationRepository? repository;

  @override
  State<AdminNotificationsOverlay> createState() =>
      _AdminNotificationsOverlayState();
}

class _AdminNotificationsOverlayState extends State<AdminNotificationsOverlay>
    with LiveScreen<AdminNotificationsOverlay> {
  @override
  Future<void> refreshVisible() async {
    if (_page == 1) await _loadNotifications();
  }

  late final _repository = widget.repository ?? NotificationRepository();
  bool _isLoading = false;
  bool _isMarkingRead = false;
  bool _isOpening = false;
  int _page = 1, _lastPage = 1, _unread = 0;
  String? _error;
  List<NotificationModel> _notifications = [];

  @override
  void initState() {
    super.initState();
    if (widget.fullScreen)
      NotificationRepository.changes.addListener(_loadNotifications);
    _loadNotifications();
  }

  @override
  void dispose() {
    if (widget.fullScreen)
      NotificationRepository.changes.removeListener(_loadNotifications);

    super.dispose();
  }

  Future<void> _loadNotifications() async {
    if (_isLoading || _isMarkingRead || _isOpening) return;
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final results = await _repository.notificationPage(1);
      if (!mounted) return;
      setState(() {
        _notifications = results.items;
        _page = 1;
        _lastPage = results.last;
        _unread = results.unread;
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
        _unread = 0;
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
      if (!item.isRead && _unread > 0) _unread--;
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
        auditPlanId: item.auditPlanId,
        announcement: item.announcement,
        isRead: true,
        createdAt: item.createdAt,
      );

  Future<void> _older() async {
    if (_isLoading || _isMarkingRead || _isOpening || _page >= _lastPage)
      return;
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final next = await _repository.notificationPage(_page + 1);
      if (!mounted) return;
      final seen = _notifications.map((n) => n.id).toSet();
      setState(() {
        _notifications.addAll(next.items.where((item) => seen.add(item.id)));
        _unread = next.unread;
        _page++;
        _lastPage = next.last;
      });
    } catch (_) {
      if (mounted)
        setState(() => _error = 'Could not load older notifications.');
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final busy = _isLoading || _isMarkingRead || _isOpening;
    final text = Theme.of(context).textTheme;
    final empty = _notifications.isEmpty;
    return SafeArea(
        top: false,
        child: FractionallySizedBox(
            heightFactor: widget.fullScreen ? 1 : .86,
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (widget.showHeading)
                    Padding(
                        padding: widget.fullScreen
                            ? EdgeInsets.fromLTRB(16, 16, 16, empty ? 16 : 4)
                            : const EdgeInsets.fromLTRB(16, 0, 16, 0),
                        child: Row(children: [
                          const Expanded(
                              child:
                                  DashboardHeading.workspace('Notifications')),
                          if (!widget.fullScreen)
                            IconButton.filledTonal(
                                tooltip: 'Close notifications',
                                onPressed: () => Navigator.pop(context),
                                style: IconButton.styleFrom(
                                    backgroundColor: const Color(0xffedf1f6),
                                    foregroundColor: AppColors.ustpNavy),
                                icon: const Icon(Icons.close_rounded, size: 20))
                        ])),
                  if (!empty)
                    Padding(
                        padding: widget.fullScreen
                            ? EdgeInsets.fromLTRB(
                                16, widget.showHeading ? 0 : 6, 16, 6)
                            : const EdgeInsets.symmetric(horizontal: 16),
                        child: ConstrainedBox(
                            constraints: const BoxConstraints(minHeight: 48),
                            child: Wrap(
                                runAlignment: WrapAlignment.center,
                                spacing: 8,
                                alignment: WrapAlignment.spaceBetween,
                                crossAxisAlignment: WrapCrossAlignment.center,
                                children: [
                                  Semantics(
                                      liveRegion: true,
                                      child: DecoratedBox(
                                        decoration: BoxDecoration(
                                          color: _unread > 0
                                              ? const Color(0xffeaf2ff)
                                              : const Color(0xffedf7f2),
                                          borderRadius:
                                              BorderRadius.circular(20),
                                        ),
                                        child: Padding(
                                          padding: const EdgeInsets.symmetric(
                                              horizontal: 10, vertical: 5),
                                          child: Text(
                                            _unread == 0
                                                ? 'All caught up'
                                                : '$_unread unread',
                                            style: text.labelMedium?.copyWith(
                                              fontWeight: FontWeight.w600,
                                              color: _unread > 0
                                                  ? const Color(0xff1556aa)
                                                  : const Color(0xff11664b),
                                            ),
                                          ),
                                        ),
                                      )),
                                  if (_unread > 0)
                                    TextButton.icon(
                                        icon: const Icon(Icons.done_all_rounded,
                                            size: 18),
                                        onPressed: busy ? null : _markAllAsRead,
                                        style: TextButton.styleFrom(
                                            padding: const EdgeInsets.symmetric(
                                                horizontal: 0),
                                            foregroundColor:
                                                AppColors.ustpNavy),
                                        label: Text(_isMarkingRead
                                            ? 'Marking…'
                                            : 'Mark all as read'))
                                ]))),
                  const Divider(height: 1, color: Color(0xffdee5ee)),
                  Expanded(
                      child: RefreshIndicator.adaptive(
                          onRefresh: _loadNotifications,
                          child: BackToTopList(
                              footer: widget.onViewAll == null
                                  ? null
                                  : TextButton.icon(
                                      onPressed: widget.onViewAll,
                                      style: TextButton.styleFrom(
                                          minimumSize: const Size(0, 48)),
                                      icon: const Icon(Icons.inbox_outlined),
                                      label: const Text(
                                          'View all notifications',
                                          textAlign: TextAlign.center)),
                              builder: (controller) => Scrollbar(
                                  controller: controller,
                                  child: ListView.separated(
                                      controller: controller,
                                      physics:
                                          const AlwaysScrollableScrollPhysics(),
                                      padding:
                                          const EdgeInsets.only(bottom: 18),
                                      itemCount: empty
                                          ? 1
                                          : _notifications.length +
                                              (_error != null ? 1 : 0) +
                                              (_page < _lastPage ? 1 : 0),
                                      separatorBuilder: (_, __) =>
                                          const Divider(
                                              height: 1,
                                              indent: 66,
                                              endIndent: 16,
                                              color: Color(0xffe5eaf1)),
                                      itemBuilder: (context, index) {
                                        if (index == 0 && _error != null)
                                          return Padding(
                                              padding: const EdgeInsets.all(16),
                                              child: Column(children: [
                                                Semantics(
                                                    liveRegion: true,
                                                    child: Text(_error!,
                                                        textAlign:
                                                            TextAlign.center)),
                                                TextButton(
                                                    onPressed: busy
                                                        ? null
                                                        : _loadNotifications,
                                                    child: const Text('Retry'))
                                              ]));
                                        if (empty)
                                          return Padding(
                                              padding:
                                                  const EdgeInsets.symmetric(
                                                      vertical: 48,
                                                      horizontal: 20),
                                              child: Center(
                                                  child: _isLoading
                                                      ? const CircularProgressIndicator
                                                          .adaptive(
                                                          semanticsLabel:
                                                              'Loading notifications')
                                                      : const Column(children: [
                                                          Icon(
                                                              Icons
                                                                  .notifications_none_rounded,
                                                              size: 40,
                                                              color: AppColors
                                                                  .ustpMuted),
                                                          SizedBox(height: 12),
                                                          Text(
                                                              'You’re all caught up.')
                                                        ])));
                                        final itemIndex =
                                            index - (_error != null ? 1 : 0);
                                        if (itemIndex == _notifications.length)
                                          return TextButton(
                                              onPressed: busy ? null : _older,
                                              child: Text(_isLoading
                                                  ? 'Loading…'
                                                  : 'Load older notifications'));
                                        return _notificationTile(
                                            _notifications[itemIndex],
                                            enabled: !busy);
                                      }))))),
                ])));
  }

  Widget _notificationTile(NotificationModel item, {required bool enabled}) {
    final unread = !item.isRead;
    final text = Theme.of(context).textTheme;
    final (icon, color) = switch (item.type) {
      final t when t.startsWith('car_') || t.startsWith('corrective_') => (
          Icons.warning_amber_rounded,
          const Color(0xffad490d)
        ),
      final t when t.startsWith('audit_') => (
          Icons.fact_check_outlined,
          const Color(0xff205bbc)
        ),
      'admin_broadcast' => (Icons.campaign_outlined, const Color(0xff6941ac)),
      _ => (Icons.notifications_none_rounded, AppColors.ustpNavy)
    };
    final fields = item.announcement?['details'];
    final summary = fields is Map ? fields['what']?.toString().trim() : null;
    final broadcast =
        item.type == 'admin_broadcast' || item.announcement != null;
    final message =
        summary?.isNotEmpty == true ? summary! : item.message.trim();
    final details = [
      _timeAgo(item.createdAt),
      if (item.relatedUserCode?.isNotEmpty == true &&
          !RegExp(r'^[a-fA-F0-9]{24}$').hasMatch(item.relatedUserCode!))
        item.relatedUserCode!
    ].join(' · ');
    return InkWell(
        key: ValueKey(item.id),
        onTap: enabled ? () => _openNotification(item) : null,
        child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 15, 18, 15),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              CircleAvatar(
                  radius: 19,
                  backgroundColor: color.withValues(alpha: .09),
                  child: Icon(icon, size: 21, color: color)),
              const SizedBox(width: 12),
              Expanded(
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: 5,
                      children: [
                    Row(children: [
                      Expanded(
                          child: Text(details,
                              style: text.bodySmall
                                  ?.copyWith(color: const Color(0xff516480)))),
                      AnimatedOpacity(
                          duration: MediaQuery.disableAnimationsOf(context)
                              ? Duration.zero
                              : const Duration(milliseconds: 160),
                          opacity: unread ? 1 : 0,
                          child: const Icon(Icons.circle,
                              size: 9,
                              color: Color(0xff1261d0),
                              semanticLabel: 'Unread'))
                    ]),
                    Text(item.title,
                        style: text.titleSmall?.copyWith(
                            fontSize: 15,
                            height: 1.3,
                            color: AppColors.ustpNavy,
                            fontWeight:
                                unread ? FontWeight.w700 : FontWeight.w500)),
                    if (message.isNotEmpty && message != item.title.trim())
                      Text(message,
                          maxLines: broadcast
                              ? 2
                              : widget.fullScreen
                                  ? null
                                  : 3,
                          overflow: widget.fullScreen && !broadcast
                              ? TextOverflow.visible
                              : TextOverflow.ellipsis,
                          style: text.bodyMedium?.copyWith(
                              height: 1.4, color: const Color(0xff47566d)))
                  ]))
            ])));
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
