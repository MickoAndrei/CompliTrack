import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/constants/app_colors.dart';
import '../../../core/utils/role_helper.dart';
import '../../../data/models/user_model.dart';
import '../../../data/repositories/user_repository.dart';
import '../../widgets/role_badge.dart';

class UserDetailsDialog extends StatefulWidget {
  const UserDetailsDialog({
    super.key,
    required this.user,
    required this.repository,
    this.organizationOptions,
  });

  final UserModel user;
  final UserRepository repository;
  final Map<String, dynamic>? organizationOptions;

  @override
  State<UserDetailsDialog> createState() => _UserDetailsDialogState();
}

class _UserDetailsDialogState extends State<UserDetailsDialog> {
  late var _details = widget.repository.getUserDetails(widget.user.id);
  var _activityCategory = '';

  @override
  Widget build(BuildContext context) {
    return Dialog(
      insetPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 24),
      constraints: const BoxConstraints(maxWidth: 440),
      backgroundColor: Colors.white,
      surfaceTintColor: Colors.transparent,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          ColoredBox(
            color: AppColors.ustpNavy,
            child: Padding(
              padding: const EdgeInsets.only(left: 16, right: 4),
              child: Row(
                children: [
                  Expanded(
                    child: Semantics(
                      header: true,
                      child: const Text(
                        'User Details',
                        style: TextStyle(
                          color: Colors.white,
                          fontWeight: FontWeight.w700,
                          fontSize: 17,
                        ),
                      ),
                    ),
                  ),
                  IconButton(
                    tooltip: 'Close user details',
                    color: Colors.white,
                    icon: const Icon(Icons.close_rounded),
                    onPressed: () => Navigator.pop(context),
                  ),
                ],
              ),
            ),
          ),
          Flexible(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(16),
              child: FutureBuilder<Map<String, dynamic>>(
                future: _details,
                builder: (context, snapshot) {
                  final data = snapshot.data;
                  final user = data == null
                      ? widget.user
                      : UserModel.fromJson({...widget.user.toJson(), ...data});
                  final scope = data?['scope'];
                  final preparation = data?['auditPlanPreparation'];
                  return SelectionArea(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: 12,
                      children: [
                        _account(user, data, scope),
                        if (snapshot.connectionState == ConnectionState.waiting)
                          const LinearProgressIndicator(
                            semanticsLabel: 'Loading account details',
                          )
                        else if (snapshot.hasError)
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text(
                                  'Could not load the full account details.'),
                              TextButton(
                                onPressed: () => setState(() {
                                  _details = widget.repository
                                      .getUserDetails(widget.user.id);
                                }),
                                child: const Text('Retry'),
                              ),
                            ],
                          ),
                        _organization(user),
                        if (scope is Map) _access(user, scope),
                        if (user.roleId == RoleHelper.roleAdmin &&
                            preparation is Map)
                          _preparation(preparation),
                        if (data?['iqaDesignations'] case final List records
                            when records.isNotEmpty)
                          _designations(records),
                        if (data?['activity'] case final List entries)
                          _activity(entries),
                      ],
                    ),
                  );
                },
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _account(UserModel user, Map<String, dynamic>? data, Object? scope) {
    final statusColor =
        user.isActive ? const Color(0xFF087647) : AppColors.ustpMuted;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 8,
      children: [
        Text(
          user.fullName.isEmpty ? 'Name not recorded' : user.fullName,
          style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700),
        ),
        Wrap(
          spacing: 6,
          runSpacing: 6,
          children: [
            RoleBadge(roleId: user.roleId),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
              decoration: BoxDecoration(
                color: user.isActive
                    ? const Color(0xFFE6F4ED)
                    : AppColors.ustpLight,
                borderRadius: BorderRadius.circular(8),
              ),
              child: Text(
                user.isActive ? 'Active' : 'Inactive',
                style: TextStyle(
                    color: statusColor,
                    fontSize: 12,
                    fontWeight: FontWeight.w700),
              ),
            ),
          ],
        ),
        _field('User code', user.userCode),
        _field('Email address', user.email),
        if (scope is Map) _field('Primary role', scope['primaryRole']),
        if (data != null) ...[
          _field('Created',
              _date(data['createdAt'] ?? data['created_at'] ?? user.createdAt)),
          _field('Last login', _date(data['lastLoginAt'])),
          _field(
              'Last updated', _date(data['updatedAt'] ?? data['updated_at'])),
        ],
      ],
    );
  }

  Widget _organization(UserModel user) {
    final organization = [
      if (user.clusterName case final String name when name.isNotEmpty) name,
      ...user.organizationalColleges,
      ...user.organizationalUnits,
      if (user.departmentName case final String name when name.isNotEmpty) name,
    ].toSet().join(', ');
    return _section('Organizational affiliation', [
      _field('Position', _position(user.archiveResponsibility)),
      _field('Assigned organization',
          organization.isEmpty ? 'Not assigned' : organization),
      if (user.officeName.isNotEmpty) _field('Office', user.officeName),
    ]);
  }

  Widget _access(UserModel user, Map scope) {
    final permissions = scope['rolePermissions'];
    return _section('Access scope', [
      if (scope['policy'] case final String policy) Text(policy),
      if (permissions is List && permissions.isNotEmpty)
        _field('Role permissions', permissions.join(', ')),
      if (user.roleId == RoleHelper.roleAdmin)
        _field(
          'Administrative scope',
          user.archiveResponsibility == 'cluster_administrator'
              ? 'Follows the assigned IQA cluster'
              : user.administrativeScopes.isEmpty
                  ? 'No scope assignments recorded'
                  : user.administrativeScopes.map(_scopeName).join(', '),
        ),
    ]);
  }

  Widget _preparation(Map preparation) => _section('Audit plan preparation', [
        _field(
            'Current policy',
            preparation['currentPolicyAllows'] == true
                ? 'Allowed'
                : 'Not allowed'),
        _field(
            'Resolved organizational units', preparation['resolvedUnitCount']),
        if (preparation['scopeStatus'] case final String scopeStatus)
          Text(scopeStatus),
      ]);

  Widget _activity(List entries) {
    const categories = {
      '': 'All Activity',
      'authentication': 'Authentication',
      'accounts': 'Accounts',
      'permissions': 'Permissions',
    };
    final visible = entries.whereType<Map>().where(
          (entry) =>
              _activityCategory.isEmpty ||
              entry['category'] == _activityCategory,
        );

    return ExpansionTile(
      maintainState: true,
      title: const Text(
        'Account activity',
        style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
      ),
      tilePadding: const EdgeInsets.symmetric(horizontal: 8),
      childrenPadding: const EdgeInsets.fromLTRB(8, 0, 8, 8),
      expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Semantics(
          label: 'Account activity category',
          child: DefaultTabController(
            length: categories.length,
            child: TabBar(
              isScrollable: true,
              tabAlignment: TabAlignment.start,
              labelPadding: const EdgeInsets.symmetric(horizontal: 12),
              labelColor: AppColors.ustpNavy,
              unselectedLabelColor: const Color(0xFF526580),
              dividerHeight: 0,
              indicatorSize: TabBarIndicatorSize.tab,
              indicatorPadding: const EdgeInsets.symmetric(vertical: 3),
              indicator: const ShapeDecoration(
                color: Color(0xFFEAF0F7),
                shape: StadiumBorder(),
              ),
              tabs: [
                for (final label in categories.values)
                  Tab(height: 40, text: label),
              ],
              onTap: (index) => setState(
                  () => _activityCategory = categories.keys.elementAt(index)),
            ),
          ),
        ),
        const SizedBox(height: 12),
        if (visible.isEmpty)
          Text(
            _activityCategory.isEmpty
                ? 'No account activity recorded.'
                : 'No recent activity in this category.',
          )
        else
          for (final entry in visible)
            _historyItem(
              entry['action'],
              [
                if (entry['actor'] case final String actor
                    when actor.isNotEmpty)
                  actor,
                if (_date(entry['at']) case final String date) date,
              ],
            ),
      ],
    );
  }

  Widget _designations(List records) => _history(
        'IQA designations',
        'No designation records.',
        [
          for (final record in records.whereType<Map>())
            _historyItem(
              record['title'],
              [
                if (record['referenceNumber'] != null)
                  '${record['referenceNumber']}',
                if (record['clusterName'] != null) '${record['clusterName']}',
                if (record['verificationStatus'] != null)
                  '${record['verificationStatus']}',
                if (_date(record['effectiveDate'], includeTime: false)
                    case final String date)
                  'Effective $date',
                if (_date(record['expirationDate'], includeTime: false)
                    case final String date)
                  'Expires $date',
              ],
            ),
        ],
      );

  Widget _section(String title, List<Widget> children) => Container(
        width: double.infinity,
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: AppColors.ustpLight,
          borderRadius: BorderRadius.circular(10),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 8,
          children: [
            Text(title,
                style:
                    const TextStyle(fontSize: 14, fontWeight: FontWeight.w700)),
            ...children,
          ],
        ),
      );

  Widget _field(String label, Object? value) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label,
              style: const TextStyle(color: AppColors.ustpMuted, fontSize: 11)),
          Text(value == null || '$value'.trim().isEmpty
              ? 'Not recorded'
              : '$value'),
        ],
      );

  Widget _history(String title, String emptyLabel, List<Widget> entries) =>
      ExpansionTile(
        title: Text(title,
            style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
        tilePadding: const EdgeInsets.symmetric(horizontal: 8),
        childrenPadding: const EdgeInsets.fromLTRB(8, 0, 8, 8),
        expandedCrossAxisAlignment: CrossAxisAlignment.start,
        children: entries.isEmpty ? [Text(emptyLabel)] : entries,
      );

  Widget _historyItem(Object? title, List<String> details) => Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              title?.toString() ?? 'Not recorded',
              style: const TextStyle(fontWeight: FontWeight.w600),
            ),
            if (details.isNotEmpty)
              Text(
                details.join(' · '),
                style:
                    const TextStyle(color: AppColors.ustpMuted, fontSize: 11),
              ),
          ],
        ),
      );

  String _scopeName(Map<String, String> scope) {
    final level = scope['level'];
    final id = scope['organizationId'];
    final options = widget.organizationOptions?[switch (level) {
      'unit' => 'departments',
      'college' => 'colleges',
      'campus' => 'campuses',
      _ => '',
    }];
    if (options is List) {
      for (final entry in options.whereType<Map>()) {
        if (entry['_id'] == id && entry['name'] is String) {
          return entry['name'] as String;
        }
      }
    }
    return [if (level != null) level, if (id != null) id].join(' · ');
  }

  String _position(String? value) => switch (value) {
        'department_head' => 'Department Head',
        'college_dean' => 'College Dean',
        'college_secretary' => 'College Secretary',
        'cluster_administrator' => 'Cluster Administrator',
        'faculty_staff' => 'Faculty / Staff',
        _ => 'Not assigned',
      };

  String? _date(Object? raw, {bool includeTime = true}) {
    final date = raw is DateTime ? raw : DateTime.tryParse('$raw');
    if (date == null) return null;
    if (!includeTime) return DateFormat.yMMMd().format(date);
    return DateFormat.yMMMd().add_jm().format(date.toLocal());
  }
}
