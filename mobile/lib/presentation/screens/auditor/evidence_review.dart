import '../../../core/services/mobile_telemetry.dart';
import 'car_evidence.dart';
import 'package:flutter/material.dart';
import 'package:dio/dio.dart';
import '../../../data/repositories/compliance_repository.dart';
import '../../../core/constants/app_colors.dart';
import '../../widgets/audit_dashboard.dart';
import 'audit_forms.dart';
import 'audit_file_preview.dart';

class EvidenceReview extends StatefulWidget {
  const EvidenceReview(this.repo, this.id, this.itemId, this.workspace,
      {super.key});
  final ComplianceRepository repo;
  final String id, itemId;
  final Answers workspace;
  @override
  State<EvidenceReview> createState() => _EvidenceReviewState();
}

class _EvidenceReviewState extends State<EvidenceReview>
    with LiveScreen<EvidenceReview> {
  late Answers data = widget.workspace;
  late Future<Answers> result = load();
  Future<Answers>? _background;
  bool busy = false;
  String query = '';
  String get base => 'auditor/audits/${widget.id}';
  int get index =>
      (data['items'] as List).indexWhere((i) => i['id'] == widget.itemId);
  Map get item => data['items'][index];
  Future<({Answers workspace, Answers files})> _read(
      {int? knownVersion, bool force = false}) async {
    var workspace = data;
    var files = await widget.repo
        .evidenceFiles(widget.id, widget.itemId, knownVersion: knownVersion);
    if (files['unchanged'] != true &&
        (force ||
            (files['version'] != null &&
                files['version'] != workspace['version']))) {
      workspace = await widget.repo.workspace(widget.id);
      // A second response may have landed between the two reads.
      if (files['version'] != null &&
          files['version'] != workspace['version']) {
        files = await widget.repo.evidenceFiles(widget.id, widget.itemId);
        if (files['version'] != workspace['version'])
          throw const FormatException();
      }
    }
    if (!(workspace['items'] as List).any((i) => i['id'] == widget.itemId))
      throw const FormatException();
    return (workspace: workspace, files: files);
  }

  Future<Answers> load({bool reload = false}) async {
    final next = await _read(force: reload);
    data = next.workspace;
    return next.files;
  }

  @override
  Future<void> refreshVisible() => _refresh();

  Future<void> _refresh({bool manual = false}) async {
    if (busy) return;
    final previous = result;
    bool current() =>
        mounted && liveRouteVisible && !busy && identical(previous, result);
    try {
      final old = await previous.catchError((Object _) => <String, dynamic>{});
      if (!current()) return;
      final version = old['version'];
      final next = await _read(
          knownVersion:
              !manual && version is int && version > 0 ? version : null,
          force: manual || version == null);
      if (!current() || next.files['unchanged'] == true) return;
      setState(() {
        data = next.workspace;
        result = _background = Future.value(next.files);
      });
    } catch (error) {
      if (!current()) return;
      if (error is DioException &&
          const {401, 403, 404}.contains(error.response?.statusCode)) {
        setState(() {
          result = Future.value({'denied': true});
        });
      } else if (manual) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('Could not refresh evidence. Try again.')));
      }
    }
  }

  Future<void> save(Future<void> Function() action) async {
    if (busy) return;
    setState(() => busy = true);
    String message = 'Saved';
    try {
      await action();
    } on DioException catch (e) {
      final body = e.response?.data;
      message = e.response?.statusCode == 404
          ? 'This evidence is no longer available. Check the refreshed list.'
          : body is Map
              ? body['message'] ?? 'Reload and try again.'
              : 'Could not confirm the change.';
    } catch (_) {
      message = 'Could not confirm the change.';
    }
    if (!mounted) return;
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(message)));
    setState(() {
      busy = false;
      result = load(reload: true);
    });
  }

  Future<void> open(Map f, bool editable) async {
    final review = editable && f['reviewed'] != true;
    final confirmed = await previewFile(
        context, widget.repo, f['id'], f['filename'] ?? 'Evidence',
        review: review);
    if (!mounted || confirmed != true || !review) return;
    if (f['requestId'] != null) {
      await save(() async {
        await widget.repo.auditPost(
            '$base/items/${widget.itemId}/auditee-evidence/review',
            data['version'],
            {'attachmentId': f['id'], 'requestId': f['requestId']});
      });
    } else {
      final notes = await auditForm(context, 'Record review', 'Save review',
          fields: const {'notes': 'Review notes'}, summary: f['filename']);
      if (notes != null && mounted)
        await save(
            () => widget.repo.updateWorkspace(widget.id, data['version'], {
                  'action': 'evidence',
                  'item': index,
                  'method': 'digital',
                  'documentRevisionId': f['id'],
                  'reference': f['filename'],
                  ...notes
                }));
    }
  }

  Future<void> request() async {
    final owners = ownersOf(item);
    final answer = await auditForm(context, 'Request evidence', 'Send request',
        fields: const {
          'auditeeId': 'Auditee',
          'description': 'Evidence needed'
        },
        summary: item['question'],
        options: {'auditeeId': owners},
        initial: {
          if (owners.length == 1) 'auditeeId': owners.keys.first,
          'description': item['expectedEvidence']
        });
    if (answer != null && mounted)
      await save(() async {
        await widget.repo.auditPost('$base/requests', data['version'],
            {'itemId': widget.itemId, 'allowUpload': true, ...answer});
      });
  }

  Future<void> respond(Map r, bool reviewed) async {
    final res = r['response'];
    final physical = res is Map && res['method'] == 'physical-original';
    final answer = await auditForm(context, 'Review response', 'Save feedback',
        fields: {
          'decision': 'Decision',
          if (physical) 'signature': 'Signature',
          'feedback': 'Feedback for auditee'
        },
        options: {
          'decision': {
            if (reviewed) 'reviewed': 'Reviewed',
            'needs_information': 'Request more information'
          },
          'signature': {
            'verified': 'Verified',
            'missing-incomplete': 'Missing or incomplete',
            'not-verified': 'Not verified',
            'not-required': 'Not required'
          }
        },
        summary: reviewed
            ? r['title']
            : 'Review the attached file first, or request more information.');
    if (answer != null && mounted)
      await save(() async {
        await widget.repo.auditPost(
            "$base/requests/${r['id']}/review", data['version'], answer);
      });
  }

  Widget file(Map f, bool editable) {
    final name = f['filename'] as String? ?? 'File';
    final isReviewed = f['reviewed'] == true;
    final metadata = <String>{
      for (final value in [
        f['folder'],
        f['requestTitle'] ?? f['title'],
        f['uploader'],
        f['status']
      ].whereType<String>().map((v) => v.trim()))
        if (value.isNotEmpty &&
            value != name &&
            !(isReviewed && value.toLowerCase() == 'reviewed'))
          value,
      if (f['revision'] != null) "R${f['revision']}"
    }.join(' · ');
    return EvidenceFileRow(
        name: name,
        metadata: metadata,
        reviewed: isReviewed,
        open: f['available'] == false ? null : () => open(f, editable));
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: AppBar(title: const Text('Review evidence'), actions: [
        IconButton(
            tooltip: 'Refresh evidence',
            onPressed: busy ? null : () => _refresh(manual: true),
            icon: const Icon(Icons.refresh_rounded))
      ]),
      body: SafeArea(
          child: FutureBuilder<Answers>(
              future: result,
              builder: (_, snap) {
                if (snap.connectionState != ConnectionState.done &&
                    (!snap.hasData || !identical(result, _background)))
                  return const Center(child: CircularProgressIndicator());
                if (snap.hasError || snap.data?['denied'] == true)
                  return Center(
                      child: TextButton(
                          onPressed: () => setState(() {
                                result = load(reload: true);
                              }),
                          child: const Text('Evidence unavailable · Retry')));
                final files = snap.data!['files'] as List;
                final requests = item['requests'] as List;
                final editable =
                    ['draft', 'ready', 'returned'].contains(data['state']);
                final used = {for (final e in item['evidence']) e['archiveId']};
                final docs = (data['documents'] as List)
                    .where((d) => "${d['title']} ${d['filename']}"
                        .toLowerCase()
                        .contains(query))
                    .toList(growable: false);
                bool reviewed(r) =>
                    r['response'] is! Map ||
                    r['response']['archiveId'] == null ||
                    files.any((f) =>
                        f['id'] == r['response']['archiveId'] &&
                        f['reviewed'] == true);
                return AbsorbPointer(
                    absorbing: busy,
                    child:
                        ListView(padding: const EdgeInsets.all(16), children: [
                      Text(item['question'],
                          style: Theme.of(context).textTheme.titleMedium),
                      const SizedBox(height: 12),
                      if (busy) const LinearProgressIndicator(),
                      DashboardPanel(
                          title: 'QMS Documents · Auditee evidence',
                          action: EvidenceCount(files.length),
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              children: [
                                if (files.isEmpty)
                                  const Text(
                                      'No submitted files for this question.'),
                                if ((snap.data!['unavailableCount'] ?? 0) > 0)
                                  const Text(
                                      'Some files are unavailable. Ask for a replacement.'),
                                for (final (i, f) in files.indexed) ...[
                                  if (i > 0) EvidenceFileRow.divider,
                                  file(f, editable)
                                ],
                                for (final r in requests) ...[
                                  const Divider(),
                                  Text(r['title'],
                                      style: const TextStyle(
                                          fontWeight: FontWeight.w600)),
                                  Text(r['status'].replaceAll('_', ' ')),
                                  if (r['response'] is Map)
                                    Text([
                                      r['response']['method'],
                                      r['response']['reference'],
                                      r['response']['notes']
                                    ].whereType<String>().join(' · ')),
                                  if (editable &&
                                      r['status'] == 'response_submitted')
                                    OutlinedButton(
                                        onPressed: () =>
                                            respond(r, reviewed(r)),
                                        child: const Text('Review response'))
                                ],
                                if (editable && ownersOf(item).isNotEmpty)
                                  TextButton.icon(
                                      onPressed: request,
                                      icon: const Icon(Icons.add),
                                      label: const Text('Request evidence'))
                              ])),
                      const SizedBox(height: 12),
                      DashboardPanel(
                          title: 'QMS Documents · Other files',
                          action: EvidenceCount(docs.length),
                          child: Column(children: [
                            TextField(
                                decoration: const InputDecoration(
                                    prefixIcon: Icon(Icons.search),
                                    hintText: 'Search files'),
                                onChanged: (v) => setState(
                                    () => query = v.trim().toLowerCase())),
                            if (docs.isEmpty)
                              const Padding(
                                  padding: EdgeInsets.all(16),
                                  child: Text('No matching files.')),
                            if (docs.isNotEmpty) const SizedBox(height: 10),
                            ConstrainedBox(
                                constraints:
                                    const BoxConstraints(maxHeight: 300),
                                child: ListView.separated(
                                    key: ValueKey(query),
                                    padding: EdgeInsets.zero,
                                    separatorBuilder: (_, __) =>
                                        EvidenceFileRow.divider,
                                    shrinkWrap: true,
                                    primary: false,
                                    itemCount: docs.length,
                                    itemBuilder: (_, i) {
                                      final d = docs[i];
                                      return file({
                                        ...d,
                                        'reviewed': used.contains(d['id'])
                                      }, editable);
                                    }))
                          ])),
                      const SizedBox(height: 16),
                      if (editable)
                        FilledButton(
                            onPressed: item['reviewed'] == true
                                ? () => Navigator.pop(context, true)
                                : null,
                            child: const Text('Continue to evaluation'))
                    ]));
              })));
}
