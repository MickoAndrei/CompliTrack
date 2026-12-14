import '../../widgets/blurred_dialog.dart';
import 'dart:math';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/repositories/notification_repository.dart';
import '../../widgets/directory_filter_select.dart';

class BroadcastNotificationDialog extends StatefulWidget {
  const BroadcastNotificationDialog({super.key, this.repository});

  final NotificationRepository? repository;

  static Future<void> show(BuildContext context,
          {NotificationRepository? repository}) =>
      showModalBottomSheet<void>(
          context: context,
          useRootNavigator: true,
          isScrollControlled: true,
          useSafeArea: true,
          enableDrag: false,
          isDismissible: false,
          showDragHandle: false,
          sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
              ? AnimationStyle.noAnimation
              : null,
          constraints: const BoxConstraints(maxWidth: 520),
          backgroundColor: AppColors.ustpLight,
          clipBehavior: Clip.antiAlias,
          shape: const RoundedRectangleBorder(
              borderRadius: BorderRadius.vertical(top: Radius.circular(26))),
          builder: (_) => FractionallySizedBox(
              heightFactor: .96,
              child: BroadcastNotificationDialog(repository: repository)));

  @override
  State<BroadcastNotificationDialog> createState() =>
      _BroadcastNotificationDialogState();
}

class _BroadcastNotificationDialogState
    extends State<BroadcastNotificationDialog> {
  static const _audiences = {
    'all': 'All Auditors and Auditees',
    'auditors': 'All Auditors',
    'auditees': 'All Auditees',
    'specific': 'Specific recipients',
  };
  static const _organizationAudiences = {
    'atl': 'All ATL Admins',
    'everyone': 'All Users',
  };
  static const _locations = {
    'Physical Location': 'Physical Location',
    'Online Meeting': 'Online Meeting',
    'Hybrid': 'Hybrid',
    'CompliTrack Portal': 'CompliTrack Portal',
    'Not Applicable': 'Not Applicable',
  };
  final _scroll = ScrollController();
  final _form = GlobalKey<FormState>();
  final _fields = {
    for (final key in ['title', 'what', 'where', 'how'])
      key: TextEditingController(),
  };
  late final _repository = widget.repository ?? NotificationRepository();
  late var _options = _repository.getBroadcastOptions();
  final _selected = <String>{};
  final _submissionId = _newSubmissionId();
  var _department = '';
  var _priority = 'Medium';
  var _audience = 'all';
  var _location = 'Not Applicable';
  var _noSchedule = true;
  DateTime? _startDate, _endDate;
  TimeOfDay? _startTime, _endTime;
  Map<String, dynamic>? _review;
  String? _error, _success;
  bool _sending = false;

  @override
  void dispose() {
    _scroll.dispose();
    for (final field in _fields.values) {
      field.dispose();
    }
    super.dispose();
  }

  static String _newSubmissionId() {
    final random = Random.secure();
    final bytes = List.generate(16, (_) => random.nextInt(256));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    final hex =
        bytes.map((byte) => byte.toRadixString(16).padLeft(2, '0')).join();
    return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-'
        '${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
  }

  String _text(String key) => _fields[key]!.text.trim();
  String? _date(DateTime? value) =>
      value == null ? null : DateFormat('yyyy-MM-dd').format(value);
  String? _time(TimeOfDay? value) => value == null
      ? null
      : '${value.hour.toString().padLeft(2, '0')}:${value.minute.toString().padLeft(2, '0')}';

  Iterable<Map> _departmentUsers(Map<String, dynamic> options) => [
        ...options['users'] as List,
        if (_department == 'all') ...?options['atlAdmins'] as List?
      ].whereType<Map>().where((user) =>
          _department.isNotEmpty &&
          (_department == 'all' || user['departmentId'] == _department));

  List<Map> _recipients(Map<String, dynamic> options) =>
      _audience == 'everyone' && _department == 'all'
          ? (options['allUserIds'] as List? ?? const [])
              .whereType<String>()
              .map<Map>((id) => {'id': id})
              .toList()
          : _departmentUsers(options)
              .where((user) => switch (_audience) {
                    'all' => user['role'] != 1,
                    'atl' => user['role'] == 1,
                    'auditors' => user['role'] == 2,
                    'auditees' => user['role'] == 3,
                    'specific' => _selected.contains(user['id']),
                    _ => true,
                  })
              .toList();

  void _prepareReview(Map<String, dynamic> options) {
    _resetScroll();
    setState(() {
      _error = null;
    });
    final invalid = _form.currentState!.validateGranularly();
    if (invalid.isNotEmpty) {
      final field = invalid.first;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (field.mounted)
          Scrollable.ensureVisible(field.context,
              alignment: 0.15,
              duration: MediaQuery.disableAnimationsOf(field.context)
                  ? Duration.zero
                  : const Duration(milliseconds: 200));
      });
      return;
    }
    final recipients = _recipients(options);
    final startDate = _date(_startDate);
    final startTime = _time(_startTime);
    if (_department.isEmpty || recipients.isEmpty) {
      setState(() =>
          _error = 'Choose a department or office and at least one recipient.');
      return;
    }
    if (!_noSchedule) {
      if (startDate == null || startTime == null) {
        setState(() => _error = 'Select a start date and time.');
        return;
      }
      final end =
          '${_date(_endDate) ?? startDate}${_time(_endTime) ?? '23:59'}';
      if (end.compareTo('$startDate$startTime') < 0) {
        setState(() => _error = 'The end must be on or after the start.');
        return;
      }
    }
    final ids = recipients.map((user) => user['id'] as String).toList();
    final names =
        recipients.map((user) => user['name'] ?? user['id']).join('; ');
    setState(() {
      _error = null;
      _review = {
        'submissionId': _submissionId,
        'title': _text('title'),
        'departmentId': _department,
        'priority': _priority,
        'audience': _audience,
        'recipientIds': ids,
        'who': _audience == 'specific'
            ? (names.length <= 2000 ? names : '${ids.length} recipients')
            : _audiences[_audience] ?? _organizationAudiences[_audience],
        'what': _text('what'),
        'noSchedule': _noSchedule,
        if (!_noSchedule) ...{
          'startDate': startDate,
          'startTime': startTime,
          'endDate': _date(_endDate),
          'endTime': _time(_endTime),
        },
        'locationType': _location,
        if (_location != 'Not Applicable') 'location': _text('where'),
        'how': _text('how'),
      };
    });
  }

  Future<void> _send() async {
    if (_sending || _review == null) return;
    _resetScroll();
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      final result = await _repository.broadcast(_review!);
      if (!mounted) return;
      setState(() {
        final count = result.recipientCount;
        _success = result.receipt ??
            'Broadcast sent to $count ${count == 1 ? 'recipient' : 'recipients'} in ${result.departmentName}.';
        _sending = false;
      });
    } catch (error) {
      if (!mounted) return;
      final data = error is DioException ? error.response?.data : null;
      final errors = data is Map ? data['errors'] : null;
      setState(() {
        _sending = false;
        _error = data is Map && data['message'] is String
            ? data['message'] as String
            : 'Could not send the announcement. Try again.';
        if (errors is Map && errors.containsKey('recipientIds')) {
          _review = null;
          _options = _repository.getBroadcastOptions();
        }
      });
    }
  }

  Future<void> _close() async {
    if (_sending) return;
    final dirty = _priority != 'Medium' ||
        _location != 'Not Applicable' ||
        !_noSchedule ||
        _department.isNotEmpty ||
        _fields.values.any((controller) => controller.text.isNotEmpty);
    if (_success == null && dirty) {
      final discard = await showBlurredDialog<bool>(
        context,
        (context) => AlertDialog(
          title: const Text('Discard announcement?'),
          actions: [
            TextButton(
                onPressed: () => Navigator.pop(context, false),
                child: const Text('Keep editing')),
            TextButton(
                onPressed: () => Navigator.pop(context, true),
                child: const Text('Discard')),
          ],
        ),
      );
      if (discard != true || !mounted) return;
    }
    Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) => PopScope<void>(
        canPop: false,
        onPopInvokedWithResult: (didPop, _) {
          if (!didPop && !_sending) {
            if (_review != null && _success == null) {
              _edit();
            } else {
              _close();
            }
          }
        },
        child: FutureBuilder<Map<String, dynamic>>(
          future: _options,
          builder: (context, snapshot) {
            final options = snapshot.data;
            final departments = {
              if (options?['allDepartments'] == true)
                'all': 'All Departments/Offices',
              if (options != null)
                for (final unit
                    in (options['departments'] as List).whereType<Map>())
                  unit['id'] as String: unit['name'] as String,
            };
            final review = _review;
            final ready = snapshot.connectionState == ConnectionState.done &&
                !snapshot.hasError &&
                options != null &&
                departments.isNotEmpty;
            final editing = review == null && _success == null;

            return Padding(
                padding: EdgeInsets.only(
                    bottom: MediaQuery.viewInsetsOf(context).bottom),
                child: SafeArea(
                    top: false,
                    child: LayoutBuilder(builder: (context, box) {
                      final compact = box.maxHeight < 340;
                      return Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Material(
                                color: Colors.white,
                                child: Padding(
                                    padding: EdgeInsets.fromLTRB(16,
                                        compact ? 2 : 10, 8, compact ? 2 : 10),
                                    child: Row(children: [
                                      if (!editing && _success == null)
                                        IconButton(
                                            tooltip: 'Back to edit',
                                            onPressed: _sending ? null : _edit,
                                            icon: const Icon(
                                                Icons
                                                    .arrow_back_ios_new_rounded,
                                                size: 19)),
                                      Expanded(
                                          child: Text(
                                              _success != null
                                                  ? 'Announcement sent'
                                                  : editing
                                                      ? 'Broadcast Notification'
                                                      : 'Review announcement',
                                              maxLines: compact ? 1 : 2,
                                              overflow: TextOverflow.ellipsis,
                                              style: TextStyle(
                                                  color: AppColors.ustpNavy,
                                                  fontSize: compact ? 17 : 20,
                                                  letterSpacing: -.4,
                                                  fontWeight:
                                                      FontWeight.w700))),
                                      IconButton.filledTonal(
                                          tooltip: 'Close',
                                          onPressed: _sending ? null : _close,
                                          style: IconButton.styleFrom(
                                              backgroundColor:
                                                  AppColors.ustpLight,
                                              foregroundColor:
                                                  AppColors.ustpNavy),
                                          icon: const Icon(Icons.close_rounded,
                                              size: 20))
                                    ]))),
                            const Divider(height: 1, color: Color(0xffdee5ee)),
                            Expanded(
                                child: Scrollbar(
                                    controller: _scroll,
                                    child: SingleChildScrollView(
                                        controller: _scroll,
                                        keyboardDismissBehavior:
                                            ScrollViewKeyboardDismissBehavior
                                                .onDrag,
                                        padding: const EdgeInsets.fromLTRB(
                                            16, 16, 16, 24),
                                        child: Column(
                                            crossAxisAlignment:
                                                CrossAxisAlignment.stretch,
                                            spacing: 12,
                                            children: [
                                              if (_error
                                                  case final String error)
                                                Semantics(
                                                    liveRegion: true,
                                                    child: Text(error,
                                                        style: const TextStyle(
                                                            color: AppColors
                                                                .error))),
                                              if (_success
                                                  case final String message)
                                                _card([
                                                  const Icon(
                                                      Icons
                                                          .check_circle_outline_rounded,
                                                      color: Color(0xff047456),
                                                      size: 44),
                                                  Text(message,
                                                      textAlign:
                                                          TextAlign.center)
                                                ])
                                              else if (snapshot
                                                      .connectionState ==
                                                  ConnectionState.waiting)
                                                const Center(
                                                    child:
                                                        CircularProgressIndicator())
                                              else if (snapshot.hasError)
                                                TextButton(
                                                    onPressed: () =>
                                                        setState(() {
                                                          _options = _repository
                                                              .getBroadcastOptions();
                                                        }),
                                                    child: const Text(
                                                        'Could not load recipients. Retry'))
                                              else if (options != null &&
                                                  departments.isEmpty)
                                                Text(options[
                                                            'departmentUnavailableReason'] ==
                                                        'cluster_assignment_required'
                                                    ? 'Your account needs an active IQA cluster assignment to broadcast.'
                                                    : 'No eligible departments or offices are available for broadcasts.')
                                              else if (review != null)
                                                _card([
                                                  _preview(review, departments)
                                                ])
                                              else if (options != null)
                                                _composer(options, departments)
                                            ])))),
                            if (ready || _success != null) ...[
                              const Divider(
                                  height: 1, color: Color(0xffdee5ee)),
                              Material(
                                  color: Colors.white,
                                  child: Padding(
                                      padding: EdgeInsets.symmetric(
                                          horizontal: 16,
                                          vertical: compact ? 4 : 12),
                                      child: FilledButton(
                                          style: FilledButton.styleFrom(
                                              backgroundColor:
                                                  AppColors.ustpNavy,
                                              minimumSize:
                                                  const Size.fromHeight(48)),
                                          onPressed: _sending
                                              ? null
                                              : _success != null
                                                  ? _close
                                                  : review == null
                                                      ? () => _prepareReview(
                                                          options!)
                                                      : _send,
                                          child: Text(_sending
                                              ? 'Sending…'
                                              : _success != null
                                                  ? 'Done'
                                                  : editing
                                                      ? 'Review announcement'
                                                      : 'Send broadcast'))))
                            ]
                          ]);
                    })));
          },
        ),
      );

  void _edit() {
    _resetScroll();
    setState(() {
      _review = null;
      _error = null;
    });
  }

  void _resetScroll() {
    FocusManager.instance.primaryFocus?.unfocus();
    if (_scroll.hasClients) _scroll.jumpTo(0);
  }

  Widget _card(List<Widget> children) => Material(
      color: Colors.white,
      shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(18),
          side: const BorderSide(color: Color(0xffdee5ee))),
      child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 14,
              children: children)));

  Widget _section(String title, List<Widget> children) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            Semantics(
                header: true,
                child: Text(title,
                    style: const TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w600,
                        color: AppColors.ustpNavy))),
            _card(children)
          ]);

  Widget _composer(
      Map<String, dynamic> options, Map<String, String> departments) {
    final recipients = _recipients(options);
    return Form(
        key: _form,
        child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 18,
            children: [
              _section('Audience', [
                _select('Department / office', _department, departments,
                    (value) {
                  _department = value;
                  if (_organizationAudiences.containsKey(_audience))
                    _audience = 'all';
                  _selected.clear();
                }),
                if (_department.isNotEmpty) ...[
                  _select('Recipients', _audience, {
                    if (_department == 'all' &&
                        (options['allUserIds'] as List?)?.isNotEmpty == true)
                      'everyone': _organizationAudiences['everyone']!,
                    ..._audiences,
                    if (_department == 'all' &&
                        (options['atlAdmins'] as List?)?.isNotEmpty == true)
                      'atl': _organizationAudiences['atl']!,
                  }, (value) {
                    _audience = value;
                    _selected.clear();
                  }),
                  if (_audience == 'everyone')
                    const Text(
                        'All active accounts across all roles, except your own.'),
                  if (_audience == 'specific')
                    OutlinedButton(
                        onPressed: () => _pickRecipients(options),
                        child: const Text('Choose recipients')),
                  Semantics(
                      liveRegion: true,
                      child: Text(
                          '${recipients.length} ${recipients.length == 1 ? "recipient" : "recipients"}',
                          style: const TextStyle(
                              color: Color(0xff516480),
                              fontWeight: FontWeight.w600)))
                ],
                Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 6,
                    children: [
                      const Text('Priority',
                          style: TextStyle(
                              color: Color(0xff516480),
                              fontWeight: FontWeight.w500)),
                      DecoratedBox(
                          decoration: BoxDecoration(
                              color: const Color(0xffe9eef5),
                              borderRadius: BorderRadius.circular(14)),
                          child: Padding(
                              padding: const EdgeInsets.all(3),
                              child: Row(children: [
                                for (final value in ['Low', 'Medium', 'High'])
                                  Expanded(
                                      child: Semantics(
                                          selected: _priority == value,
                                          child: AnimatedContainer(
                                              duration:
                                                  MediaQuery.disableAnimationsOf(context)
                                                      ? Duration.zero
                                                      : const Duration(
                                                          milliseconds: 160),
                                              curve: Curves.easeOut,
                                              decoration: BoxDecoration(
                                                  color: _priority == value
                                                      ? Colors.white
                                                      : Colors.transparent,
                                                  borderRadius:
                                                      BorderRadius.circular(11),
                                                  boxShadow: _priority == value
                                                      ? const [
                                                          BoxShadow(
                                                              color: Color(
                                                                  0x1200205b),
                                                              blurRadius: 5,
                                                              offset:
                                                                  Offset(0, 2))
                                                        ]
                                                      : []),
                                              child: TextButton(
                                                  style: TextButton.styleFrom(
                                                      padding: EdgeInsets.zero,
                                                      minimumSize:
                                                          const Size(0, 44),
                                                      tapTargetSize:
                                                          MaterialTapTargetSize
                                                              .shrinkWrap),
                                                  onPressed: () =>
                                                      setState(() => _priority = value),
                                                  child: FittedBox(fit: BoxFit.scaleDown, child: Text(value, style: TextStyle(color: AppColors.ustpNavy, fontWeight: _priority == value ? FontWeight.w700 : FontWeight.w400)))))))
                              ])))
                    ])
              ]),
              _section('Message', [
                _field('Announcement title', 'title', 160),
                _field('Announcement', 'what', 2000, lines: 3),
                _field('Instructions', 'how', 2000, lines: 2)
              ]),
              _section('Schedule and location', [
                SwitchListTile.adaptive(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Set a schedule'),
                    value: !_noSchedule,
                    onChanged: (v) => setState(() => _noSchedule = !v)),
                if (!_noSchedule) ...[
                  _scheduleButton('Start date', _date(_startDate),
                      () => _pickDate(start: true)),
                  _scheduleButton('Start time', _time(_startTime),
                      () => _pickTime(start: true)),
                  _scheduleButton('End date (optional)', _date(_endDate),
                      () => _pickDate(start: false),
                      clear: _endDate == null
                          ? null
                          : () => setState(() => _endDate = null)),
                  _scheduleButton('End time (optional)', _time(_endTime),
                      () => _pickTime(start: false),
                      clear: _endTime == null
                          ? null
                          : () => setState(() => _endTime = null))
                ],
                _select('Location type', _location, _locations,
                    (v) => _location = v),
                if (_location != 'Not Applicable')
                  _field('Location details (optional)', 'where', 500,
                      required: false)
              ])
            ]));
  }

  Widget _field(String label, String key, int limit,
          {int lines = 1, bool required = true}) =>
      TextFormField(
        key: ValueKey(key),
        controller: _fields[key],
        textCapitalization: TextCapitalization.sentences,
        buildCounter: (context,
                {required currentLength,
                required isFocused,
                required maxLength}) =>
            isFocused || currentLength >= limit * 0.9
                ? Text('$currentLength/$limit',
                    style: Theme.of(context).textTheme.bodySmall)
                : null,
        maxLength: limit,
        maxLines: lines,
        decoration: InputDecoration(
            labelText: label,
            filled: true,
            fillColor: AppColors.ustpLight,
            alignLabelWithHint: lines > 1),
        validator: required
            ? (value) => value?.trim().isNotEmpty == true ? null : 'Required'
            : null,
      );

  Widget _select(String label, String value, Map<String, String> options,
          ValueChanged<String> change) =>
      DirectoryFilterSelect(
        label: label,
        value: value,
        options: options,
        onChanged: (value) => setState(() => change(value)),
      );

  Future<void> _pickRecipients(Map<String, dynamic> options) async {
    final users = _departmentUsers(options).toList();
    final draft = {..._selected};
    var search = '';
    final selected = await showBlurredDialog<Set<String>>(
      context,
      (context) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          title: const Text('Choose recipients'),
          content: SizedBox(
            width: 360,
            height: 320,
            child: Column(
              children: [
                TextField(
                  decoration:
                      const InputDecoration(labelText: 'Search recipients'),
                  onChanged: (value) =>
                      update(() => search = value.trim().toLowerCase()),
                ),
                Expanded(
                  child: ListView(
                    children: [
                      for (final user in users)
                        if ('${user['name']}'.toLowerCase().contains(search))
                          CheckboxListTile(
                            title: Text('${user['name']}'),
                            subtitle: Text(user['role'] == 1
                                ? 'ATL Admin'
                                : user['role'] == 2
                                    ? 'Auditor'
                                    : 'Auditee'),
                            value: draft.contains(user['id']),
                            onChanged: (checked) => update(() {
                              final id = user['id'] as String;
                              if (checked == true) {
                                draft.add(id);
                              } else {
                                draft.remove(id);
                              }
                            }),
                          ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
                onPressed: () => Navigator.pop(context),
                child: const Text('Cancel')),
            FilledButton(
                onPressed: () => Navigator.pop(context, draft),
                child: const Text('Apply recipients')),
          ],
        ),
      ),
    );
    if (mounted && selected != null)
      setState(() => _selected
        ..clear()
        ..addAll(selected));
  }

  Widget _scheduleButton(String label, String? value, VoidCallback pick,
          {VoidCallback? clear}) =>
      Row(children: [
        Expanded(
            child: OutlinedButton(
                onPressed: pick,
                child: Text(value == null ? label : '$label · $value'))),
        if (clear != null)
          IconButton(
              tooltip: 'Clear $label',
              onPressed: clear,
              icon: const Icon(Icons.clear)),
      ]);

  Future<void> _pickDate({required bool start}) async {
    final date = await showDatePicker(
      context: context,
      initialDate:
          (start ? _startDate : _endDate ?? _startDate) ?? DateTime.now(),
      firstDate: DateTime(1900),
      lastDate: DateTime(2200),
    );
    if (mounted && date != null)
      setState(() {
        if (start) {
          _startDate = date;
        } else {
          _endDate = date;
        }
      });
  }

  Future<void> _pickTime({required bool start}) async {
    final time = await showTimePicker(
        context: context,
        initialTime: (start ? _startTime : _endTime) ?? TimeOfDay.now());
    if (mounted && time != null)
      setState(() {
        if (start) {
          _startTime = time;
        } else {
          _endTime = time;
        }
      });
  }

  Widget _preview(
      Map<String, dynamic> review, Map<String, String> departments) {
    final location = review['location'] as String?;
    final end = [review['endDate'], review['endTime']].nonNulls.join(' ');
    final schedule = review['noSchedule'] == true
        ? 'No specific schedule'
        : "${review['startDate']} ${review['startTime']}${end.isEmpty ? '' : ' – $end'}";
    final rows = {
      'Department / office': departments[review['departmentId']],
      'Recipients (${(review['recipientIds'] as List).length})': review['who'],
      'Priority': review['priority'],
      'Announcement': review['what'],
      'Schedule': schedule,
      'Location':
          "${review['locationType']}${location == null || location.isEmpty ? '' : ' · $location'}",
      'Instructions': review['how'],
    };
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 10,
      children: [
        Text('${review['title']}',
            style: const TextStyle(fontSize: 17, fontWeight: FontWeight.bold)),
        for (final row in rows.entries)
          Text.rich(TextSpan(children: [
            TextSpan(
                text: '${row.key}\n',
                style: const TextStyle(fontWeight: FontWeight.w600)),
            TextSpan(text: '${row.value ?? ''}'),
          ])),
      ],
    );
  }
}
