import '../../../core/services/mobile_telemetry.dart';
import 'package:flutter/material.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/models/user_model.dart';
import '../../../data/repositories/user_repository.dart';
import '../../widgets/admin_totals.dart';
import '../../widgets/anchored_picker.dart';
import '../../widgets/back_to_top.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/register_search.dart';
import '../../widgets/ustp_app_bar.dart';

class AdminUserManagementScreen extends StatefulWidget {
  const AdminUserManagementScreen({super.key, this.repository});
  final UserRepository? repository;

  @override
  State<AdminUserManagementScreen> createState() =>
      _AdminUserManagementScreenState();
}

enum _Order { az, za, newest, oldest }

typedef _Filters = ({int role, String status, _Order order});
const _defaults = (role: 0, status: '', order: _Order.az);
const _roles = {0: 'All roles', 2: 'Auditor', 3: 'Auditee'};
const _statuses = {
  '': 'All statuses',
  'active': 'Active',
  'inactive': 'Inactive'
};

class _AdminUserManagementScreenState extends State<AdminUserManagementScreen>
    with LiveScreen<AdminUserManagementScreen> {
  @override
  Future<void> refreshVisible() async {
    await refreshFuture(() => _users, _load, (next) => _users = next);
  }

  late final _repository = widget.repository ?? UserRepository();
  final _search = TextEditingController();
  final _top = BackToTopController();
  late Future<List<UserModel>> _users = _load();
  _Filters _filters = _defaults;

  @override
  void dispose() {
    _search.dispose();
    _top.dispose();
    super.dispose();
  }

  Future<List<UserModel>> _load() async {
    final users = <UserModel>[];
    for (var page = 1; mounted; page++) {
      final batch = await _repository.getUsersPage(page: page, perPage: 100);
      users.addAll(batch.users);
      if (page >= batch.lastPage || batch.users.isEmpty) break;
    }
    return users;
  }

  Future<void> _refresh() async {
    setState(() {
      _users = _load();
    });
    await _users.then<void>((_) {}, onError: (Object _) {});
  }

  List<UserModel> _matches(List<UserModel> users) {
    final query = _search.text.trim().toLowerCase();
    final result = users
        .where((u) =>
            (_filters.role == 0 || u.roleId == _filters.role) &&
            (_filters.status.isEmpty ||
                u.isActive == (_filters.status == 'active')) &&
            (query.isEmpty ||
                [u.fullName, u.email, u.userCode]
                    .any((s) => s.toLowerCase().contains(query))))
        .toList();
    result.sort((a, b) {
      final name = a.fullName.toLowerCase().compareTo(b.fullName.toLowerCase());
      final order = _filters.order;
      if (order == _Order.az || order == _Order.za)
        return order == _Order.az ? name : -name;
      final left = a.createdAt, right = b.createdAt;
      if (left == null || right == null)
        return left == right
            ? name
            : left == null
                ? 1
                : -1;
      final time = left.compareTo(right);
      return time == 0
          ? name
          : order == _Order.newest
              ? -time
              : time;
    });
    return result;
  }

  Future<void> _filter() async {
    var role = _filters.role;
    var status = _filters.status;
    var order = _filters.order;
    final result = await _sheet<_Filters>(
        context,
        'Filter users',
        (ctx) => [
              PickerField<int>(
                  value: role,
                  decoration: const InputDecoration(labelText: 'Role'),
                  options: _roles,
                  onChanged: (v) => role = v),
              PickerField<String>(
                  value: status,
                  decoration:
                      const InputDecoration(labelText: 'Account status'),
                  options: _statuses,
                  onChanged: (v) => status = v),
              PickerField<_Order>(
                  value: order,
                  decoration: const InputDecoration(labelText: 'Sort by'),
                  options: const {
                    _Order.az: 'Name A to Z',
                    _Order.za: 'Name Z to A',
                    _Order.newest: 'Newest first',
                    _Order.oldest: 'Oldest first'
                  },
                  onChanged: (v) => order = v),
              Wrap(alignment: WrapAlignment.spaceBetween, children: [
                TextButton(
                    onPressed: () => Navigator.pop(ctx, _defaults),
                    child: const Text('Reset')),
                FilledButton(
                    onPressed: () => Navigator.pop(
                        ctx, (role: role, status: status, order: order)),
                    child: const Text('Apply filters'))
              ])
            ]);
    if (mounted && result != null) setState(() => _filters = result);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: const UstpAppBar(),
      floatingActionButton: Padding(
          padding:
              EdgeInsets.only(bottom: MediaQuery.paddingOf(context).bottom),
          child: _top.button),
      body: NotificationListener<Notification>(
          onNotification: _top.trackList,
          child: RefreshIndicator.adaptive(
              onRefresh: _refresh,
              child: FutureBuilder<List<UserModel>>(
                  future: _users,
                  builder: (context, snapshot) {
                    final users = _matches(snapshot.data ?? const []);
                    final active = users.where((u) => u.isActive).length;
                    return ListView.builder(
                        controller: _top.scroll,
                        keyboardDismissBehavior:
                            ScrollViewKeyboardDismissBehavior.onDrag,
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: EdgeInsets.fromLTRB(16, 16, 16,
                            80 + MediaQuery.paddingOf(context).bottom),
                        itemCount: users.length + 1,
                        itemBuilder: (ctx, i) {
                          if (i > 0) return _UserCard(users[i - 1]);
                          return Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              children: [
                                const DashboardHeading.workspace('Users'),
                                const SizedBox(height: 16),
                                if (snapshot.connectionState ==
                                    ConnectionState.waiting)
                                  const LinearProgressIndicator(
                                      semanticsLabel: 'Loading users'),
                                if (snapshot.hasError) ...[
                                  const Text('Could not load users.'),
                                  OutlinedButton(
                                      onPressed: _refresh,
                                      child: const Text('Retry')),
                                ],
                                if (snapshot.hasData) ...[
                                  AdminTotals(children: [
                                    AdminTotal('Total Users', users.length,
                                        AppColors.ustpNavy),
                                    AdminTotal('Active', active,
                                        const Color(0xff047456)),
                                    AdminTotal(
                                        'Inactive',
                                        users.length - active,
                                        const Color(0xffac4215)),
                                  ]),
                                  const SizedBox(height: 16),
                                  RegisterSearch(
                                      label: 'Search name, email or code',
                                      controller: _search,
                                      maxLength: 255,
                                      onChanged: (_) => setState(() {}),
                                      onSearch: (_) => setState(() {}),
                                      filtered: _filters != _defaults,
                                      onFilter: _filter,
                                      filterTooltip: 'Filter users',
                                      count: users.length,
                                      item: 'user'),
                                  if (users.isEmpty) ...[
                                    const SizedBox(height: 32),
                                    Text('No users found',
                                        textAlign: TextAlign.center,
                                        style: Theme.of(ctx)
                                            .textTheme
                                            .titleMedium),
                                    if (_filters != _defaults ||
                                        _search.text.isNotEmpty)
                                      TextButton(
                                          onPressed: () => setState(() {
                                                _search.clear();
                                                _filters = _defaults;
                                              }),
                                          child: const Text(
                                              'Clear search and filters'))
                                  ],
                                ]
                              ]);
                        });
                  }))));
}

Future<T?> _sheet<T>(BuildContext context, String title,
    List<Widget> Function(BuildContext) fields) {
  FocusScope.of(context).unfocus();
  return showModalBottomSheet<T>(
      context: context,
      useRootNavigator: true,
      useSafeArea: true,
      showDragHandle: true,
      isScrollControlled: true,
      constraints: const BoxConstraints(maxWidth: 480),
      sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
          ? AnimationStyle.noAnimation
          : null,
      builder: (ctx) => SafeArea(
          top: false,
          child: SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 14,
                  children: [
                    Row(children: [
                      Expanded(
                          child: Text(title,
                              style: Theme.of(ctx)
                                  .textTheme
                                  .titleLarge
                                  ?.copyWith(
                                      fontWeight: FontWeight.w700,
                                      color: AppColors.ustpNavy))),
                      CloseButton(onPressed: () => Navigator.pop(ctx)),
                    ]),
                    ...fields(ctx)
                  ]))));
}

class _UserCard extends StatelessWidget {
  const _UserCard(this.user);
  final UserModel user;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final role = _roles[user.roleId] ?? 'User';
    final status = user.isActive ? 'Active' : 'Inactive';
    final color =
        user.isActive ? const Color(0xff047456) : const Color(0xffac4215);
    final units = {
      if (user.departmentName != null) user.departmentName!,
      user.officeName,
      ...user.organizationalUnits
    }..removeWhere((s) => s.trim().isEmpty);
    return Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Material(
            color: Colors.white,
            clipBehavior: Clip.antiAlias,
            shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(18),
                side: const BorderSide(color: Color(0xffdee5ee))),
            child: InkWell(
                onTap: () => _sheet<void>(
                    context,
                    'User details',
                    (ctx) => [
                          for (final field in {
                            'Full name': user.fullName,
                            'User code': user.userCode,
                            'Email': user.email,
                            'Role': role,
                            'Account status': status,
                            'Departments and offices': units.join(', '),
                            'College': user.organizationalColleges.join(', '),
                            'Cluster': user.clusterName ?? '',
                          }.entries)
                            if (field.value.isNotEmpty)
                              Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(field.key,
                                        style: text.labelMedium?.copyWith(
                                            color: AppColors.ustpMuted)),
                                    SelectableText(field.value,
                                        style: text.bodyLarge)
                                  ]),
                          Text('Only the Super Admin can manage accounts.',
                              style: text.bodySmall)
                        ]),
                child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        spacing: 6,
                        children: [
                          Row(children: [
                            Expanded(
                                child: Text(user.userCode,
                                    style: text.labelMedium?.copyWith(
                                        color: AppColors.ustpMuted))),
                            DecoratedBox(
                                decoration: BoxDecoration(
                                    color: color.withValues(alpha: .09),
                                    borderRadius: BorderRadius.circular(10)),
                                child: Padding(
                                    padding: const EdgeInsets.symmetric(
                                        horizontal: 9, vertical: 4),
                                    child: Text(status,
                                        style: text.labelMedium?.copyWith(
                                            color: color,
                                            fontWeight: FontWeight.w600))))
                          ]),
                          Row(children: [
                            Expanded(
                                child: Text(user.fullName,
                                    style: text.titleMedium?.copyWith(
                                        color: AppColors.ustpNavy,
                                        fontWeight: FontWeight.w700))),
                            const Icon(Icons.chevron_right_rounded,
                                color: AppColors.ustpNavy)
                          ]),
                          Text(user.email,
                              maxLines: 1, overflow: TextOverflow.ellipsis),
                          Text([role, ...units].join(' · '),
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: text.bodyMedium
                                  ?.copyWith(color: const Color(0xff516480)))
                        ])))));
  }
}
