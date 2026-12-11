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

  static Future<void> show(BuildContext context) => showDialog<void>(
        context: context,
        barrierDismissible: false,
        builder: (context) => const BroadcastNotificationDialog(),
      );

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
  static const _locations = {
    'Physical Location': 'Physical Location',
    'Online Meeting': 'Online Meeting',
    'Hybrid': 'Hybrid',
    'CompliTrack Portal': 'CompliTrack Portal',
    'Not Applicable': 'Not Applicable',
  };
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

  Iterable<Map> _departmentUsers(Map<String, dynamic> options) =>
      (options['users'] as List).whereType<Map>().where((user) =>
          _department.isNotEmpty &&
          (_department == 'all' || user['departmentId'] == _department));

  List<Map> _recipients(Map<String, dynamic> options) =>
      _departmentUsers(options)
          .where((user) => switch (_audience) {
                'auditors' => user['role'] == 2,
                'auditees' => user['role'] == 3,
                'specific' => _selected.contains(user['id']),
                _ => true,
              })
          .toList();

  void _prepareReview(Map<String, dynamic> options) {
    if (!_form.currentState!.validate()) return;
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
            : _audiences[_audience],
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
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      final result = await _repository.broadcast(_review!);
      if (!mounted) return;
      setState(() {
        final count = result.recipientCount;
        _success =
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
    final dirty = _department.isNotEmpty ||
        _fields.values.any((controller) => controller.text.isNotEmpty);
    if (_success == null && dirty) {
      final discard = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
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
          if (!didPop) _close();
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
            return Dialog(
              insetPadding:
                  const EdgeInsets.symmetric(horizontal: 12, vertical: 16),
              backgroundColor: Colors.white,
              constraints: const BoxConstraints(maxWidth: 440),
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 12,
                  children: [
                    Text(
                        review != null && _success == null
                            ? 'Review announcement'
                            : 'Broadcast Notification',
                        style: const TextStyle(
                            color: AppColors.ustpNavy,
                            fontSize: 20,
                            fontWeight: FontWeight.w700)),
                    Flexible(
                      child: ScrollConfiguration(
                        behavior: ScrollConfiguration.of(context)
                            .copyWith(scrollbars: false),
                        child: SingleChildScrollView(
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            spacing: 10,
                            children: [
                              if (_error case final String error)
                                Semantics(
                                    liveRegion: true,
                                    child: Text(error,
                                        style: const TextStyle(
                                            color: AppColors.error))),
                              if (_success case final String message)
                                Text(message)
                              else if (snapshot.connectionState ==
                                  ConnectionState.waiting)
                                const Center(child: CircularProgressIndicator())
                              else if (snapshot.hasError)
                                TextButton(
                                  onPressed: () => setState(() => _options =
                                      _repository.getBroadcastOptions()),
                                  child: const Text(
                                      'Could not load recipients. Retry'),
                                )
                              else if (options != null && departments.isEmpty)
                                Text(options['departmentUnavailableReason'] ==
                                        'cluster_assignment_required'
                                    ? 'Your account needs an active IQA cluster assignment to broadcast.'
                                    : 'No eligible departments or offices are available for broadcasts.')
                              else if (review != null)
                                _preview(review, departments)
                              else if (options != null)
                                _composer(options, departments),
                            ],
                          ),
                        ),
                      ),
                    ),
                    Wrap(
                      alignment: WrapAlignment.end,
                      spacing: 8,
                      children: [
                        TextButton(
                          onPressed: _sending
                              ? null
                              : review != null && _success == null
                                  ? () => setState(() {
                                        _review = null;
                                        _error = null;
                                      })
                                  : _close,
                          child: Text(_success != null
                              ? 'Done'
                              : review != null
                                  ? 'Back to edit'
                                  : 'Cancel'),
                        ),
                        if (_success == null &&
                            options != null &&
                            departments.isNotEmpty)
                          FilledButton(
                            onPressed: _sending ||
                                    snapshot.connectionState ==
                                        ConnectionState.waiting
                                ? null
                                : review == null
                                    ? () => _prepareReview(options)
                                    : _send,
                            child: Text(_sending
                                ? 'Sending…'
                                : review == null
                                    ? 'Review announcement'
                                    : 'Send broadcast'),
                          ),
                      ],
                    ),
                  ],
                ),
              ),
            );
          },
        ),
      );

  Widget _composer(
      Map<String, dynamic> options, Map<String, String> departments) {
    final recipients = _recipients(options);
    return Form(
      key: _form,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        spacing: 12,
        children: [
          _field('Announcement title', 'title', 160),
          _select('Department / office', _department, departments, (value) {
            _department = value;
            _selected.clear();
          }),
          _select(
              'Priority',
              _priority,
              const {'Low': 'Low', 'Medium': 'Medium', 'High': 'High'},
              (value) => _priority = value),
          if (_department.isNotEmpty) ...[
            _select('Recipients', _audience, _audiences, (value) {
              _audience = value;
              _selected.clear();
            }),
            if (_audience == 'specific')
              OutlinedButton(
                  onPressed: () => _pickRecipients(options),
                  child: const Text('Choose recipients')),
            Text(
                '${recipients.length} ${recipients.length == 1 ? 'recipient' : 'recipients'}'),
          ],
          _field('What · Announcement', 'what', 2000, lines: 3),
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('No specific schedule'),
            value: _noSchedule,
            onChanged: (value) => setState(() => _noSchedule = value!),
          ),
          if (!_noSchedule) ...[
            _scheduleButton(
                'Start date', _date(_startDate), () => _pickDate(start: true)),
            _scheduleButton(
                'Start time', _time(_startTime), () => _pickTime(start: true)),
            _scheduleButton('End date (optional)', _date(_endDate),
                () => _pickDate(start: false),
                clear: _endDate == null
                    ? null
                    : () => setState(() => _endDate = null)),
            _scheduleButton('End time (optional)', _time(_endTime),
                () => _pickTime(start: false),
                clear: _endTime == null
                    ? null
                    : () => setState(() => _endTime = null)),
          ],
          _select('Where · Location type', _location, _locations,
              (value) => _location = value),
          if (_location != 'Not Applicable')
            _field('Location details', 'where', 500, required: false),
          _field('How · Instructions', 'how', 2000, lines: 3),
        ],
      ),
    );
  }

  Widget _field(String label, String key, int limit,
          {int lines = 1, bool required = true}) =>
      TextFormField(
        controller: _fields[key],
        maxLength: limit,
        maxLines: lines,
        decoration: InputDecoration(
            labelText: label,
            border: const OutlineInputBorder(),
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
    final selected = await showDialog<Set<String>>(
      context: context,
      builder: (context) => StatefulBuilder(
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
                            subtitle:
                                Text(user['role'] == 2 ? 'Auditor' : 'Auditee'),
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
