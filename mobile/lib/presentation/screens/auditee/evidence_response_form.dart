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
      {super.key, required this.detail, required this.repository});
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
  String? error;
  final form = GlobalKey<FormState>();

  @override
  void dispose() {
    reference.dispose();
    notes.dispose();
    super.dispose();
  }

  Future<void> pick() async {
    try {
      final files = await FilePicker.pickFiles(
          type: FileType.custom,
          allowedExtensions: ['pdf', 'docx', 'png', 'jpg', 'jpeg']);
      if (files.isEmpty) return;
      final length = await files.single.length();
      if (!mounted) return;
      setState(() {
        if (length == null || length > 20 * 1024 * 1024) {
          error = 'Choose a file up to 20 MB.';
          file = null;
        } else {
          file = files.single;
          error = null;
        }
        allowed = false;
      });
    } catch (_) {
      if (mounted) setState(() => error = 'Could not open this file.');
    }
  }

  Future<void> save(bool asDraft) async {
    if (busy || !form.currentState!.validate()) return;
    if (method == 'file' &&
        (!allowed ||
            (file == null &&
                !(draft['method'] == 'file' && draft['archiveId'] != null)))) {
      setState(() => error =
          'Select an authorized file and confirm the owner’s permission.');
      return;
    }
    FocusScope.of(context).unfocus();
    if (!asDraft) {
      final confirmed = await showDialog<bool>(
          context: context,
          builder: (ctx) => AlertDialog(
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
      error = null;
    });
    try {
      final message = await widget.repository.respond(
          widget.detail,
          {
            'method': method,
            'notes': notes.text.trim(),
            'reference': reference.text.trim(),
            if (method == 'physical-original') 'availability': availability,
            if (method == 'digital-reference' && revision != null)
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
      setState(() {
        busy = false;
        error = switch (response?.statusCode) {
          409 =>
            'This audit changed. Reopen the request to review the latest version.',
          403 => 'This response is no longer permitted.',
          422 when body is Map =>
            body['message'] ?? 'Review the response fields.',
          _ => 'Could not save your response. Please try again.',
        };
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final revisions = <String, String>{
      for (final d in widget.detail['eligibleDocuments'])
        d['revisionId']:
            '${d['title']} · ${d['reference'] ?? 'No reference'} · Rev ${d['revisionNumber'] ?? '—'}'
    };
    return DashboardPanel(
        title:
            record['hasDraft'] == true ? 'Continue draft' : 'Provide evidence',
        child: AbsorbPointer(
            absorbing: busy,
            child: Form(
                key: form,
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 14,
                    children: [
                      if (record['status'] == 'needs_information')
                        const Text(
                            'Review the auditor’s feedback before responding.'),
                      PickerField<String>(
                          options: {...evidenceMethods}..removeWhere((k, v) =>
                              k == 'file' && record['allowUpload'] != true),
                          value: method,
                          onChanged: (v) => setState(() {
                                method = v;
                                error = null;
                              }),
                          decoration: const InputDecoration(
                              labelText: 'Evidence method')),
                      if (method == 'digital-reference') ...[
                        if (revisions.isEmpty)
                          const Text(
                              'No registered revisions available. You can present an original or demonstrate the process.')
                        else
                          PickerField<String>(
                              key: const ValueKey('revision'),
                              options: revisions,
                              value: revision,
                              validator: (v) => revisions.containsKey(v)
                                  ? null
                                  : 'Select a permitted revision.',
                              onChanged: (v) => setState(() => revision = v),
                              decoration: const InputDecoration(
                                  labelText: 'Document revision')),
                        if (revisions.containsKey(revision))
                          Text(revisions[revision]!),
                      ],
                      if (method == 'physical-original')
                        PickerField<String>(
                            key: const ValueKey('availability'),
                            options: const {
                              'available': 'Available',
                              'to-arrange': 'To arrange'
                            },
                            value: availability,
                            onChanged: (v) => availability = v,
                            decoration: const InputDecoration(
                                labelText:
                                    'Original available for inspection?')),
                      TextFormField(
                          controller: reference,
                          maxLength: 500,
                          decoration: const InputDecoration(
                              labelText: 'Reference or location (optional)')),
                      TextFormField(
                          controller: notes,
                          minLines: 3,
                          maxLines: 8,
                          maxLength: 5000,
                          validator: (v) => v == null || v.trim().isEmpty
                              ? 'Describe what can be inspected.'
                              : null,
                          decoration: const InputDecoration(
                              labelText: 'What can be inspected?',
                              alignLabelWithHint: true)),
                      if (method == 'file' &&
                          record['allowUpload'] == true) ...[
                        const Text('PDF, DOCX, PNG or JPG up to 20 MB.'),
                        OutlinedButton(
                            onPressed: pick,
                            child: Text(file?.name ??
                                (draft['method'] == 'file' &&
                                        draft['archiveId'] != null
                                    ? 'Replace saved file'
                                    : 'Choose file'))),
                        CheckboxListTile(
                            contentPadding: EdgeInsets.zero,
                            value: allowed,
                            onChanged: (v) =>
                                setState(() => allowed = v == true),
                            title: const Text(
                                'The document owner has authorized this copy.')),
                      ],
                      if (error != null)
                        Text(error!,
                            style: TextStyle(
                                color: Theme.of(context).colorScheme.error)),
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
                    ]))));
  }
}
