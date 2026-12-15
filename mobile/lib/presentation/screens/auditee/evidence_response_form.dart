import 'dart:typed_data';
import '../../../core/constants/app_colors.dart';
import '../scanned_document.dart';
import '../auditor/audit_file_preview.dart' show previewBytes;
import '../../widgets/blurred_dialog.dart';
import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import '../../../data/repositories/evidence_repository.dart';
import '../../widgets/anchored_picker.dart';
import '../../widgets/audit_dashboard.dart';

const evidenceMethods = {
  'digital-reference': 'Digital document reference',
  'physical-original': 'Physical original',
  'interview-process': 'Interview / process demonstration',
  'file': 'Authorized digital file',
};

class EvidenceResponseForm extends StatefulWidget {
  const EvidenceResponseForm(
      {super.key,
      required this.detail,
      required this.repository,
      this.scanner});
  final Stream<Uint8List> Function(BuildContext)? scanner;
  final EvidenceData detail;
  final EvidenceRepository repository;
  @override
  State<EvidenceResponseForm> createState() => _EvidenceResponseFormState();
}

class _EvidenceResponseFormState extends State<EvidenceResponseForm> {
  late final EvidenceData draft = widget.detail['entry']['draft'] is Map
      ? widget.detail['entry']['draft']
      : {};
  late final EvidenceData record = widget.detail['record'];
  late final reference = TextEditingController(text: draft['reference']);
  late final notes = TextEditingController(text: draft['notes']);
  late String method = draft['method'] ?? 'digital-reference',
      availability = draft['availability'] ?? 'available';
  late String? revision = draft['documentRevisionId'];
  PlatformFile? file;
  bool allowed = false, busy = false;
  final _anchors = <String, GlobalKey>{};
  final _issues = <String, String>{};
  bool get requiresRevision =>
      widget.detail['requiresDocumentRevision'] != false;
  Map<String, String> get revisions => {
        for (final d in widget.detail['eligibleDocuments'])
          if (d['revisionId'] is String &&
              (d['revisionId'] as String).trim().isNotEmpty)
            d['revisionId']:
                '${d['title']} · ${d['reference'] ?? 'No reference'} · Rev ${d['revisionNumber'] ?? '—'}'
      };
  Map<String, String> get methods => {...evidenceMethods}..removeWhere((key,
          _) =>
      (key == 'file' && record['allowUpload'] != true) ||
      (key == 'digital-reference' && requiresRevision && revisions.isEmpty));

  void clear(String field) {
    if (_issues.containsKey(field)) setState(() => _issues.remove(field));
  }

  void showIssues(Map<String, String> issues) {
    setState(() {
      _issues
        ..clear()
        ..addAll(issues);
    });
    if (issues.isEmpty) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final target = _anchors[issues.keys.first]?.currentContext;
      if (target != null)
        Scrollable.ensureVisible(target,
            alignment: .2,
            curve: Curves.easeOutCubic,
            duration: MediaQuery.disableAnimationsOf(context)
                ? Duration.zero
                : const Duration(milliseconds: 260));
    });
  }

  Widget checked(String name, Widget child) {
    final message = _issues[name];
    const red = Color(0xffb42318);
    return Column(
        key: _anchors.putIfAbsent(name, () => GlobalKey()),
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          child,
          if (message != null)
            Padding(
                padding: const EdgeInsets.only(top: 5),
                child: Semantics(
                    liveRegion: true,
                    child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Icon(Icons.error_outline_rounded,
                              size: 17, color: red),
                          const SizedBox(width: 6),
                          Expanded(
                              child: Text(message,
                                  style: const TextStyle(
                                      color: red,
                                      fontSize: 13,
                                      height: 1.35,
                                      fontWeight: FontWeight.w500)))
                        ])))
        ]);
  }

  @override
  void dispose() {
    reference.dispose();
    notes.dispose();
    super.dispose();
  }

  static const maxBytes = 20 * 1024 * 1024;
  bool get savedFile => draft['method'] == 'file' && draft['archiveId'] != null;
  Future<void> pick({bool scan = false}) async {
    if (busy || record['allowUpload'] != true) return;
    FocusScope.of(context).unfocus();
    setState(() {
      busy = true;
      _issues.remove('file');
    });
    try {
      final PlatformFile selected;
      if (scan) {
        final pages = <Uint8List>[];
        var total = 0;
        await for (final bytes in (widget.scanner ?? scanPages)(context)) {
          if (!mounted) return;
          total += bytes.length;
          if (total > maxBytes)
            throw const FormatException('Scan exceeds 20 MB. Try fewer pages.');
          pages.add(bytes);
        }
        if (!mounted || pages.isEmpty) return;
        final ext = pages.length == 1 ? 'png' : 'pdf';
        selected = await buildScannedDocument(
            pages, 'Evidence-${DateTime.now().millisecondsSinceEpoch}.$ext');
      } else {
        final files = await FilePicker.pickFiles(
            type: FileType.custom,
            allowedExtensions: ['pdf', 'docx', 'png', 'jpg', 'jpeg']);
        if (files.isEmpty) return;
        selected = files.single;
      }
      final size = await selected.length();
      if (!mounted) return;
      if (size == null || size <= 0 || size > maxBytes)
        throw const FormatException('Choose a nonempty file up to 20 MB.');
      // Preserve the existing method if the user cancels the camera.
      method = 'file';
      _issues.removeWhere((key, _) => key != 'notes' && key != 'reference');
      file = selected;
      allowed = false;
    } on FormatException catch (e) {
      if (mounted) showIssues({..._issues, 'file': e.message});
    } catch (_) {
      if (mounted)
        showIssues({
          ..._issues,
          'file': scan
              ? 'Could not scan the document. Try again or choose a file.'
              : 'Could not open this file.'
        });
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Widget attachment() {
    final pending = file;
    return Material(
        color: AppColors.ustpLight,
        borderRadius: BorderRadius.circular(14),
        clipBehavior: Clip.antiAlias,
        child:
            Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          if (pending != null)
            ListTile(
                contentPadding: const EdgeInsets.only(left: 12, right: 4),
                leading: const Icon(Icons.description_outlined,
                    color: AppColors.ustpNavy),
                title: Text(pending.name,
                    style: const TextStyle(
                        fontSize: 14, fontWeight: FontWeight.w600)),
                subtitle: const Text('Preview file',
                    style: TextStyle(color: AppColors.ustpNavy)),
                onTap: () => previewBytes(
                    context, pending.readAsBytes, pending.name, pending.name),
                trailing: IconButton(
                    tooltip: 'Remove selected file',
                    icon: const Icon(Icons.close_rounded),
                    onPressed: () => setState(() {
                          file = null;
                          allowed = false;
                          _issues
                            ..remove('file')
                            ..remove('copyAuthorized');
                        })))
          else if (savedFile)
            const ListTile(
                leading: Icon(Icons.description_outlined),
                title: Text('Saved file attached')),
          for (final scan in [true, false]) ...[
            if (!scan || pending != null || savedFile)
              const Divider(height: 1, indent: 12, endIndent: 12),
            ListTile(
                contentPadding: const EdgeInsets.symmetric(horizontal: 14),
                minTileHeight: 50,
                leading: Icon(
                    scan
                        ? Icons.document_scanner_outlined
                        : Icons.folder_open_rounded,
                    size: 22,
                    color: AppColors.ustpNavy),
                title: Text(
                    scan
                        ? 'Scan document'
                        : pending != null
                            ? 'Replace file'
                            : savedFile
                                ? 'Replace saved file'
                                : 'Choose file',
                    style: const TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w600,
                        color: AppColors.ustpNavy)),
                trailing: const Icon(Icons.chevron_right_rounded,
                    color: AppColors.ustpMuted, size: 20),
                onTap: () => pick(scan: scan))
          ]
        ]));
  }

  Future<void> save(bool asDraft) async {
    if (busy) return;
    FocusScope.of(context).unfocus();
    final issues = <String, String>{
      if (!methods.containsKey(method))
        'method': 'Choose an available evidence method.',
      if (method == 'digital-reference' &&
          requiresRevision &&
          revisions.isNotEmpty &&
          !revisions.containsKey(revision))
        'documentRevisionId': 'Select the document revision you will present.',
      if (notes.text.trim().isEmpty) 'notes': 'Describe what can be inspected.',
      if (method == 'file' && record['allowUpload'] == true) ...{
        if (file == null && !savedFile)
          'file': 'Scan a document or choose a file.',
        if (!allowed)
          'copyAuthorized': 'Confirm the document owner’s permission.'
      }
    };
    showIssues(issues);
    if (issues.isNotEmpty) return;
    if (!asDraft) {
      final confirmed = await showBlurredDialog<bool>(
          context,
          (ctx) => AlertDialog(
                  title: const Text('Submit evidence?'),
                  content: Text(
                      'Send this response to the auditor for ${record['auditCode']}?'),
                  actions: [
                    TextButton(
                        onPressed: () => Navigator.pop(ctx, false),
                        child: const Text('Cancel')),
                    FilledButton(
                        onPressed: () => Navigator.pop(ctx, true),
                        child: const Text('Submit'))
                  ]));
      if (!mounted || confirmed != true) return;
    }
    setState(() {
      busy = true;
    });
    try {
      final message = await widget.repository.respond(
          widget.detail,
          {
            'method': method,
            'notes': notes.text.trim(),
            'reference': reference.text.trim(),
            if (method == 'physical-original') 'availability': availability,
            if (method == 'digital-reference' &&
                revisions.containsKey(revision))
              'documentRevisionId': revision!,
            if (method == 'file') 'copyAuthorized': '1',
          },
          draft: asDraft,
          file: method == 'file' ? file : null);
      if (mounted) Navigator.pop(context, message);
    } catch (e) {
      if (!mounted) return;
      final response = e is DioException ? e.response : null;
      final body = response?.data;
      setState(() => busy = false);
      final errors = body is Map ? body['errors'] : null;
      if (response?.statusCode == 422 && errors is Map) {
        final fields = <String, String>{};
        for (final key in [
          'method',
          'documentRevisionId',
          'availability',
          'reference',
          'notes',
          'file',
          'copyAuthorized'
        ]) {
          final messages = errors[key];
          if (messages is List &&
              messages.isNotEmpty &&
              _anchors[key]?.currentContext != null)
            fields[key] = messages.first.toString();
        }
        if (fields.isNotEmpty) {
          showIssues(fields);
          return;
        }
      }
      if (response?.statusCode == 404 &&
          method == 'digital-reference' &&
          revisions.isNotEmpty) {
        showIssues({
          'documentRevisionId':
              'This revision is no longer available. Select another revision or change the evidence method.'
        });
        return;
      }
      final message = switch (response?.statusCode) {
        409 =>
          'This audit changed. Reopen the request to review the latest version.',
        403 => 'This response is no longer permitted.',
        422 when body is Map =>
          body['message']?.toString() ?? 'Review the response fields.',
        _ => 'Could not save your response. Please try again.',
      };
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final options = methods;
    final selected = options.containsKey(method) ? method : null;
    return DashboardPanel(
        title:
            record['hasDraft'] == true ? 'Continue draft' : 'Provide evidence',
        child: AbsorbPointer(
            absorbing: busy,
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 14,
                children: [
                  if (record['status'] == 'needs_information')
                    const Text(
                        'Review the auditor’s feedback before responding.'),
                  checked(
                      'method',
                      PickerField<String>(
                          key: ValueKey(('method', selected)),
                          options: options,
                          value: selected,
                          placeholder: 'Select evidence method',
                          onChanged: (v) => setState(() {
                                method = v;
                                _issues.removeWhere((key, _) =>
                                    key != 'notes' && key != 'reference');
                              }),
                          decoration: const InputDecoration(
                              labelText: 'Evidence method'))),
                  if (record['allowUpload'] == true)
                    checked(
                        'file',
                        method == 'file'
                            ? attachment()
                            : FilledButton.tonalIcon(
                                style: FilledButton.styleFrom(
                                    minimumSize: const Size.fromHeight(48),
                                    backgroundColor: const Color(0xffedf3fc),
                                    foregroundColor: AppColors.ustpNavy),
                                onPressed: () => pick(scan: true),
                                icon:
                                    const Icon(Icons.document_scanner_outlined),
                                label: const Text('Scan document'))),
                  if (selected == null &&
                      method == 'digital-reference' &&
                      requiresRevision &&
                      revisions.isEmpty)
                    const Text(
                        'No registered document revisions are available for this request.',
                        style: TextStyle(
                            fontSize: 13,
                            height: 1.4,
                            color: Color(0xff52647e))),
                  if (selected == 'digital-reference' &&
                      revisions.isNotEmpty) ...[
                    checked(
                        'documentRevisionId',
                        PickerField<String>(
                            key: const ValueKey('revision'),
                            options: revisions,
                            value: revisions.containsKey(revision)
                                ? revision
                                : null,
                            placeholder: 'Select a revision',
                            onChanged: (v) => setState(() {
                                  revision = v;
                                  _issues.remove('documentRevisionId');
                                }),
                            decoration: const InputDecoration(
                                labelText: 'Document revision'))),
                    if (revisions.containsKey(revision))
                      Text(revisions[revision]!),
                  ],
                  if (method == 'physical-original')
                    checked(
                        'availability',
                        PickerField<String>(
                            key: const ValueKey('availability'),
                            options: const {
                              'available': 'Available',
                              'to-arrange': 'To arrange'
                            },
                            value: availability,
                            onChanged: (v) {
                              availability = v;
                              clear('availability');
                            },
                            decoration: const InputDecoration(
                                labelText:
                                    'Original available for inspection?'))),
                  checked(
                      'reference',
                      TextFormField(
                          controller: reference,
                          onChanged: (_) => clear('reference'),
                          maxLength: 500,
                          decoration: const InputDecoration(
                              labelText: 'Reference or location (optional)'))),
                  checked(
                      'notes',
                      TextFormField(
                          controller: notes,
                          onChanged: (v) {
                            if (v.trim().isNotEmpty) clear('notes');
                          },
                          minLines: 3,
                          maxLines: 8,
                          maxLength: 5000,
                          decoration: const InputDecoration(
                              labelText: 'What can be inspected?',
                              alignLabelWithHint: true))),
                  if (method == 'file' && record['allowUpload'] == true) ...[
                    const Text('PDF, DOCX, PNG or JPG · Up to 20 MB',
                        style:
                            TextStyle(fontSize: 13, color: Color(0xff52647e))),
                    checked(
                        'copyAuthorized',
                        CheckboxListTile(
                            controlAffinity: ListTileControlAffinity.leading,
                            contentPadding: EdgeInsets.zero,
                            value: allowed,
                            onChanged: (v) => setState(() {
                                  allowed = v == true;
                                  if (allowed) _issues.remove('copyAuthorized');
                                }),
                            title: const Text(
                                'The document owner has authorized this copy.',
                                style: TextStyle(
                                    fontSize: 14,
                                    height: 1.4,
                                    color: AppColors.ustpDark)))),
                  ],
                  if (busy)
                    const LinearProgressIndicator()
                  else ...[
                    OutlinedButton(
                        onPressed: () => save(true),
                        child: const Text('Save draft')),
                    FilledButton(
                        onPressed: () => save(false),
                        child: const Text('Submit evidence')),
                  ],
                ])));
  }
}
