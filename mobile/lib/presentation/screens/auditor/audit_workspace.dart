import '../../widgets/blurred_dialog.dart';
import '../../widgets/review_confirmation.dart';
import '../../../core/services/mobile_telemetry.dart';
import '../../widgets/audit_badge.dart';
import 'audit_file_preview.dart';
import 'evidence_review.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/models/assigned_audit_model.dart';
import '../../../data/repositories/compliance_repository.dart';

import '../../widgets/audit_dashboard.dart';
import '../../widgets/back_to_top.dart';
import 'audit_item_editor.dart';

Future<void> openAudit(
        BuildContext context, ComplianceRepository repository, String id) =>
    Navigator.of(context, rootNavigator: true).push<void>(MaterialPageRoute(
        builder: (_) => AuditWorkspace(repository: repository, id: id)));

class AuditWorkspace extends StatefulWidget {
  const AuditWorkspace({super.key, required this.repository, required this.id});
  final ComplianceRepository repository;
  final String id;
  @override
  State<AuditWorkspace> createState() => _AuditWorkspaceState();
}

class _AuditWorkspaceState extends State<AuditWorkspace>
    with LiveScreen<AuditWorkspace> {
  @override
  Future<void> refreshVisible() async {
    if (_busy) return;
    final previous = _data;
    final next = await widget.repository.workspace(widget.id);
    if (!mounted ||
        _busy ||
        !identical(previous, _data) ||
        ModalRoute.of(context)?.isCurrent != true) return;
    setState(() {
      _data = next;
      _error = null;
    });
  }

  Map<String, dynamic>? _data;
  bool _busy = false;
  String? _error;
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final next = await widget.repository.workspace(widget.id);
      if (mounted) setState(() => _data = next);
    } catch (_) {
      if (mounted)
        setState(() {
          _data = null;
          _error =
              'Could not load this assignment. Check your connection and access.';
        });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _save(Map<String, dynamic> changes) async {
    if (_busy || _data == null) return;
    setState(() => _busy = true);
    String? error;
    try {
      await widget.repository
          .updateWorkspace(widget.id, _data!['version'], changes);
    } on DioException catch (e) {
      final status = e.response?.statusCode;
      final body = e.response?.data;
      error = switch (status) {
        409 => 'This audit changed. Reload it before saving again.',
        403 || 404 => 'This action is no longer available.',
        422 => body is Map && body['message'] is String
            ? body['message']
            : 'Check the required fields.',
        _ =>
          'Could not confirm this change. Reload the audit before trying again.'
      };
      if (status != 422) _data = null;
    } catch (_) {
      _data = null;
      error = 'Could not confirm this change. Reload the audit.';
    }
    if (!mounted) return;
    setState(() {
      _busy = false;
      _error = error;
    });
    if (error == null) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(changes['action'] == 'submit'
              ? 'Submitted for review.'
              : changes['carPart1'] != null
                  ? 'CAR sent to ATL for review.'
                  : 'Audit saved.')));
      await _load();
    } else if (_data != null) {
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(error)));
    }
  }

  Future<void> _confirm() async {
    const label = 'Submit for review';
    final yes = await showBlurredDialog<bool>(
        context,
        (_) => const ReviewConfirmation(
            title: label,
            action: label,
            icon: Icons.send_rounded,
            content: Column(children: [
              Text('Your checklist results will go to the Audit Team Leader.',
                  textAlign: TextAlign.center,
                  style: TextStyle(
                      color: Color(0xff516480), fontSize: 15, height: 1.4)),
              SizedBox(height: 16),
              DecoratedBox(
                  decoration: BoxDecoration(
                      color: Color(0xffeff4fd),
                      borderRadius: BorderRadius.all(Radius.circular(14))),
                  child: Padding(
                      padding: EdgeInsets.all(14),
                      child: Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Icon(Icons.lock_outline_rounded,
                                size: 20, color: AppColors.ustpNavy),
                            SizedBox(width: 10),
                            Expanded(
                                child: Text(
                                    'Editing will be locked until the audit is returned.',
                                    style: TextStyle(
                                        fontSize: 14,
                                        height: 1.4,
                                        color: AppColors.ustpNavy,
                                        fontWeight: FontWeight.w500)))
                          ])))
            ])));

    if (yes == true && mounted) await _save({'action': 'submit'});
  }

  Future<void> _edit(String action, [int? index]) async {
    final data = _data!;
    final result = await Navigator.of(context).push<Map<String, dynamic>>(
        MaterialPageRoute(
            fullscreenDialog: action == 'evaluate',
            builder: (_) => AuditItemEditor(
                action: action,
                item: index == null ? {} : data['items'][index],
                references: (data['references'] as List)
                    .cast<Map<String, dynamic>>())));
    if (result != null && mounted && identical(data, _data))
      await _save(
          {'action': action, if (index != null) 'item': index, ...result});
  }

  @override
  Widget build(BuildContext context) {
    final data = _data;
    final state = data?['state'];
    final editable = const ['draft', 'ready', 'returned'].contains(state);
    final title = switch (state) {
      'accepted' => 'Final Results',
      'submitted' => 'Audit Submission',
      _ => 'Audit Checklist'
    };
    return PopScope(
        canPop: !_busy || data == null,
        child: Scaffold(
            backgroundColor: AppColors.ustpLight,
            appBar: AppBar(title: Text(title), actions: [
              IconButton(
                  tooltip: 'Reload audit',
                  onPressed: _busy ? null : _load,
                  icon: const Icon(Icons.refresh_rounded))
            ]),
            body: SafeArea(
                child: Column(children: [
              if (_busy) const LinearProgressIndicator(),
              Expanded(
                  child: AbsorbPointer(
                      absorbing: _busy,
                      child: BackToTopList(
                          builder: (scroll) => ListView(
                                  controller: scroll,
                                  padding: const EdgeInsets.all(16),
                                  children: [
                                    if (_error != null)
                                      DashboardPanel(
                                          title: _error,
                                          child: TextButton(
                                              onPressed: _load,
                                              child: const Text('Reload'))),
                                    if (data != null)
                                      ..._content(data, editable),
                                  ])))),
            ]))));
  }

  List<Widget> _content(Map<String, dynamic> data, bool editable) {
    final a = AssignedAuditModel.fromJson(data['assignment']);
    final progress = AuditProgressModel.fromJson(data['progress']);
    final items = data['items'] as List;

    final pendingCar = data['hasPendingCar'] == true ||
        items.any((item) {
          final car = item['car'];
          return car != null &&
              car['resolved'] != true &&
              !const {'closed', 'officially_closed', 'cancelled', 'voided'}
                  .contains(car['status']);
        });
    final submitted = DateTime.tryParse(data['submittedAt']?.toString() ?? '');
    const gap = SizedBox(height: 12);
    return [
      DashboardPanel(
          title: a.dpms.isEmpty ? a.title : 'Assigned DPM',
          subtitle: '${a.code} · ${a.label}',
          child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: [
                if (a.dpms.isNotEmpty) ...[
                  DpmHeading(a.dpms, widget.repository),
                  Text(a.title, style: Theme.of(context).textTheme.bodySmall)
                ],
                Text(a.department),
                Text(a.scheduled),
                if (a.feedback != null) ...[
                  const Text('ATL review feedback',
                      style: TextStyle(fontWeight: FontWeight.w700)),
                  Text(a.feedback!.notes)
                ],
                if (!editable)
                  Text(submitted == null
                      ? 'Read-only results'
                      : 'Submitted ${DateFormat.yMMMd().add_jm().format(submitted.toLocal())} · Read-only'),
                Text(
                    '${progress.evaluated} of ${progress.total} evaluated · ${progress.percent}%'),
                LinearProgressIndicator(
                    value: progress.percent.clamp(0, 100) / 100,
                    borderRadius: BorderRadius.circular(6)),
                if (items.isNotEmpty)
                  AuditCounts(progress.n, progress.c, progress.o),
              ])),
      gap,
      if (items.isEmpty) ...[
        const Text('No checklist items yet.',
            textAlign: TextAlign.center,
            style: TextStyle(color: AppColors.ustpMuted)),
        gap
      ],
      for (int i = 0; i < items.length; i++) ...[
        _item(i, items[i], editable),
        gap
      ],
      if (editable) ...[
        _actions(),
        gap,
        DashboardPanel(
            title: 'Submission readiness',
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 10,
                children: [
                  if (data['hasReviewer'] != true)
                    const Text('No reviewer assigned.'),
                  if (pendingCar)
                    const Text(
                        'Close all pending CARs for this audit before submitting for review.'),
                  ..._readiness(items, data['pendingRequests']),
                  FilledButton(
                      onPressed: !pendingCar && data['canSubmit'] == true
                          ? () => _confirm()
                          : null,
                      child: const Text('Submit for review')),
                ]))
      ]
    ];
  }

  Iterable<Widget> _readiness(List items, int pending) sync* {
    if (items.isEmpty) {
      yield const Text('Add a checklist item to get started.');
    }
    for (final (index, item) in items.indexed) {
      final label = 'Item ${index + 1}';
      final requests = (item['requests'] as List? ?? const []).whereType<Map>();
      final waiting = requests
          .where((r) =>
              r['status'] == 'requested' || r['status'] == 'needs_information')
          .length;
      final submitted =
          requests.where((r) => r['status'] == 'response_submitted').length;
      pending -= waiting + submitted;
      if (waiting > 0) {
        yield Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Icon(Icons.schedule_rounded,
              size: 20, color: AppColors.ustpMuted),
          const SizedBox(width: 8),
          Expanded(
              child: Text(
                  '$label · Waiting for $waiting auditee ${waiting == 1 ? "response" : "responses"}')),
        ]);
      }
      final missing = [
        if (!decisions.containsKey(item['result'])) 'decision',
        if ((item['remarks'] ?? '').toString().trim().isEmpty) 'remarks',
        if (item['result'] == 'N' &&
            (item['finding'] ?? '').toString().trim().isEmpty)
          'finding',
      ];
      if (submitted > 0 || item['reviewed'] != true) {
        final title = submitted > 0
            ? '$label · Review $submitted ${submitted == 1 ? "response" : "responses"}'
            : '$label · Review evidence';
        final id = item['id'];
        yield id is String && id.isNotEmpty
            ? OutlinedButton(onPressed: () => _review(id), child: Text(title))
            : Text(title);
      }
      if (missing.isNotEmpty)
        yield Text('$label · Missing ${missing.join(", ")}');
    }
    if (pending > 0)
      yield const Text(
          'Some evidence requests are unresolved. Refresh the checklist to check their status.');
  }

  Widget _actions() {
    final add = OutlinedButton.icon(
        style: OutlinedButton.styleFrom(
            minimumSize: const Size(0, 48),
            padding: const EdgeInsets.symmetric(horizontal: 10)),
        onPressed: () => _edit('add'),
        icon: const Icon(Icons.add, size: 18),
        label: const Text('Add checklist', textAlign: TextAlign.center));
    return Center(child: SizedBox(width: 180, child: add));
  }

  Future<void> _review(String id) async {
    final proceed = await Navigator.of(context).push<bool>(MaterialPageRoute(
        builder: (_) =>
            EvidenceReview(widget.repository, widget.id, id, _data!)));
    if (!mounted) return;
    await _load();
    if (!mounted ||
        _data == null ||
        proceed != true ||
        !['draft', 'returned', 'ready'].contains(_data!['state'])) return;
    final i = (_data!['items'] as List)
        .indexWhere((e) => e['id'] == id && e['reviewed'] == true);
    if (i >= 0) await _edit('evaluate', i);
  }

  Widget _item(int i, Map<String, dynamic> item, bool editable) {
    final evidence =
        List<Map<String, dynamic>>.from(item['evidence'] ?? const []);
    // A submitted attachment can be previewed before its formal review.
    for (final request in item['requests'] ?? const []) {
      final response = request['response'];
      if (response is Map &&
          response['archiveId'] != null &&
          !evidence
              .any((entry) => entry['archiveId'] == response['archiveId'])) {
        evidence.add({
          'method': 'Auditee attachment',
          'archiveId': response['archiveId'],
          'reference': response['reference'],
          'requestId': request['id']
        });
      }
    }
    final car = item['car'];
    final result = decisions[item['result']];
    return DashboardPanel(
        title: '${i + 1}. ${item['question'] ?? ''}',
        child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              for (final entry in {
                'Criterion': item['criteria'] ?? item['reference'],
                'Expected evidence': item['expectedEvidence'],
                'Remarks': item['remarks'],
                'Finding': item['finding']
              }.entries)
                if (entry.value?.toString().trim().isNotEmpty == true)
                  Text.rich(TextSpan(children: [
                    TextSpan(
                        text: '${entry.key}  ',
                        style: const TextStyle(fontWeight: FontWeight.w600)),
                    TextSpan(text: entry.value.toString())
                  ])),
              Wrap(
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 8,
                  runSpacing: 4,
                  children: [
                    Text(
                        car?['resolved'] == true
                            ? 'Original decision'
                            : 'Decision',
                        style: const TextStyle(fontWeight: FontWeight.w600)),
                    auditBadge(
                        item['result'],
                        result == null
                            ? 'Pending'
                            : "${item['result']} · $result")
                  ]),
              if (evidence.isNotEmpty)
                _EvidenceSection(evidence, widget.repository),
              if (car?["resolved"] == true)
                auditBadge("C",
                    "C · Compliant now · ${car['code']} closed (original N)")
              else if (car != null)
                Text(
                    "${car['code']} · ${car['approved'] == true && car['status'] == 'proposed' ? 'Approved · Send from CARs' : car['status'].replaceAll('_', ' ')}",
                    style: const TextStyle(
                        fontWeight: FontWeight.w700,
                        color: AppColors.ustpNavy)),
              if (item['id'] != null)
                OutlinedButton.icon(
                    style: OutlinedButton.styleFrom(
                        minimumSize: const Size(0, 48)),
                    onPressed: () => _review(item['id']),
                    icon: const Icon(Icons.folder_open_outlined),
                    label:
                        Text(editable ? 'Review evidence' : 'View evidence')),
              if (editable && car?['approved'] != true) ...[
                if (item['canEdit'] == true)
                  TextButton(
                      onPressed: () => _edit('edit', i),
                      child: const Text('Edit question')),
                if (item['reviewed'] != true)
                  const Text('Evidence review required before evaluation.'),
                Wrap(alignment: WrapAlignment.spaceBetween, children: [
                  TextButton(
                      onPressed: () => _edit('evidence', i),
                      child: const Text('Record evidence')),
                  FilledButton.tonal(
                      onPressed: item['reviewed'] == true
                          ? () => _edit('evaluate', i)
                          : null,
                      child: Text(
                          result == null ? 'Evaluate' : 'Revise evaluation'))
                ])
              ]
            ]));
  }
}

class _EvidenceSection extends StatelessWidget {
  const _EvidenceSection(this.entries, this.repository);
  final ComplianceRepository repository;

  final List<Map<String, dynamic>> entries;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Container(
        decoration: BoxDecoration(
            color: AppColors.ustpLight,
            borderRadius: BorderRadius.circular(12)),
        padding: const EdgeInsets.all(12),
        child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              Semantics(
                  header: true,
                  child: Row(children: [
                    const Icon(Icons.folder_open_rounded,
                        size: 18, color: AppColors.ustpNavy),
                    const SizedBox(width: 6),
                    Expanded(
                        child: Text('Evidence (${entries.length})',
                            style: text.titleSmall?.copyWith(
                                color: AppColors.ustpNavy,
                                fontWeight: FontWeight.w700))),
                  ])),
              for (final (index, entry) in entries.indexed) ...[
                if (index > 0)
                  const Divider(height: 1, color: Color(0xffd8e0ea)),
                Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 3,
                    children: [
                      Text(
                          evidenceMethods[entry['method']] ??
                              entry['method'] ??
                              'Evidence',
                          style: text.bodyMedium
                              ?.copyWith(fontWeight: FontWeight.w600)),
                      if (entry['reference']?.toString().trim().isNotEmpty ==
                          true)
                        Text('Reference · ${entry['reference']}',
                            style: text.bodySmall
                                ?.copyWith(color: const Color(0xff516480))),
                      if (entry['signature']?.toString().isNotEmpty == true)
                        Text(
                            'Signature · ${entry['signature'].toString().replaceAll('-', ' ')}',
                            style: text.bodySmall
                                ?.copyWith(color: const Color(0xff516480))),
                      if (entry['notes']?.toString().trim().isNotEmpty == true)
                        Text(entry['notes']),
                      if (entry['archiveId']?.toString().trim().isNotEmpty ==
                          true)
                        TextButton.icon(
                            onPressed: () => previewFile(
                                context,
                                repository,
                                entry['archiveId'].toString(),
                                entry['reference']
                                            ?.toString()
                                            .trim()
                                            .isNotEmpty ==
                                        true
                                    ? entry['reference'].toString()
                                    : 'Attached evidence'),
                            icon:
                                const Icon(Icons.visibility_outlined, size: 18),
                            label: Text(entry['requestId'] != null
                                ? 'Preview auditee file'
                                : 'Preview attached file')),
                    ]),
              ]
            ]));
  }
}
