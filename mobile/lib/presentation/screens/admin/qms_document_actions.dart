part of 'archive_repository_screen.dart';

void _message(BuildContext context, String text) =>
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
String _failure(Object e) {
  if (e is DioException) {
    final body = e.response?.data;
    if (body is QmsRow && (e.response?.statusCode ?? 500) < 500)
      return body.str('message', 'This action is unavailable.');
  }
  return 'Could not complete this action. Try again.';
}

Widget _picker(String label, String value, Map<String, String> options,
        ValueChanged<String> changed) =>
    PickerField<String>(
        decoration: InputDecoration(labelText: label),
        value: value,
        options: options,
        onChanged: changed);

Future<T?> _sheet<T>(BuildContext context, String title,
    List<Widget> Function(BuildContext) fields) {
  FocusScope.of(context).unfocus();
  return showModalBottomSheet<T>(
      context: context,
      useRootNavigator: true,
      isScrollControlled: true,
      showDragHandle: true,
      useSafeArea: true,
      constraints: const BoxConstraints(maxWidth: 480),
      sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
          ? AnimationStyle.noAnimation
          : null,
      builder: (ctx) => SafeArea(
          top: false,
          child: SingleChildScrollView(
              padding: EdgeInsets.fromLTRB(
                  16, 0, 16, 20 + MediaQuery.viewInsetsOf(ctx).bottom),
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
                                      color: _navy,
                                      fontWeight: FontWeight.w700))),
                      const CloseButton()
                    ]),
                    ...fields(ctx)
                  ]))));
}

Future<String?> _name(BuildContext context, String title, String initial) {
  var value = initial;
  return _sheet<String>(
      context,
      title,
      (ctx) => [
            TextFormField(
                initialValue: initial,
                autofocus: true,
                maxLength: initial.isEmpty ? 100 : 255,
                decoration: const InputDecoration(labelText: 'Name'),
                onChanged: (v) => value = v.trim()),
            FilledButton(
                onPressed: () {
                  if (value.isNotEmpty) Navigator.pop(ctx, value);
                },
                child: const Text('Save'))
          ]);
}

bool _inlineFile(QmsRow doc) => const {
      'application/pdf',
      'image/jpeg',
      'image/png'
    }.contains(doc['mimeType']);
bool _canPreview(QmsRow doc) =>
    doc['canDownload'] == true &&
    doc['kind'] == null &&
    doc.str('recordType', 'file') == 'file' &&
    (_inlineFile(doc) ||
        const {'docx', 'xlsx', 'pptx', 'pdf', 'jpg', 'jpeg', 'png'}.contains(
            doc.str('originalName', doc.name).split('.').last.toLowerCase()));
void _preview(BuildContext context, ArchiveRepository repo, QmsRow doc) {
  if (!_canPreview(doc)) return;
  previewBytes(
      context,
      () => repo.downloadArchive(doc.id, preview: _inlineFile(doc)),
      doc.id,
      doc.name);
}

Widget _history(String title, IconData icon, List<Widget> entries) =>
    DashboardPanel(
        child: ExpansionTile(
            shape: const Border(),
            collapsedShape: const Border(),
            tilePadding: EdgeInsets.zero,
            minTileHeight: 44,
            leading: Icon(icon, color: _navy, size: 21),
            title: Text(title,
                style: const TextStyle(
                    fontWeight: FontWeight.w700, fontSize: 15, color: _navy)),
            children: [
          for (var i = 0; i < entries.length; i++) ...[
            const Divider(height: 1, color: Color(0xffe5ebf3)),
            Padding(
                padding: const EdgeInsets.symmetric(vertical: 12),
                child: entries[i])
          ]
        ]));
Widget _entry(String title, String subtitle, {Widget? trailing}) =>
    Row(children: [
      Expanded(
          child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 5,
              children: [
            Text(title,
                style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                    color: AppColors.ustpDark)),
            Text(subtitle, style: const TextStyle(fontSize: 12, color: _muted))
          ])),
      if (trailing != null) trailing
    ]);

class _Details extends StatefulWidget {
  const _Details(this.repo, this.row, this.details);
  final ArchiveRepository repo;
  final QmsRow row;
  final Future<QmsRow> details;
  @override
  State<_Details> createState() => _DetailsState();
}

class _DetailsState extends State<_Details> {
  bool busy = false;
  String feedback = '';
  Future<void> _run(QmsRow doc, {bool verify = false}) async {
    if (busy) return;
    setState(() {
      busy = true;
      feedback = '';
    });
    try {
      if (verify) {
        final valid = await widget.repo.verifyChecksum(doc.id);
        feedback = valid ? 'Checksum verified.' : 'Checksum mismatch.';
      } else {
        final bytes = await widget.repo.downloadArchive(doc.id);
        if (mounted)
          await FilePicker.saveFile(
              fileName: doc.str('originalName', doc.name), bytes: bytes);
      }
    } catch (e) {
      feedback = _failure(e);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<QmsRow>(
      future: widget.details,
      builder: (ctx, snapshot) {
        final doc = snapshot.data?.obj('data') ?? widget.row;
        final versions = snapshot.data?.rows('versions') ?? [];
        final activity = snapshot.data?.rows('activity') ?? [];
        return Scaffold(
            backgroundColor: AppColors.ustpLight,
            appBar: AppBar(
                backgroundColor: _navy,
                foregroundColor: Colors.white,
                title: const Text('Document details',
                    style:
                        TextStyle(fontWeight: FontWeight.w700, fontSize: 18))),
            body: SafeArea(
                child: SingleChildScrollView(
                    padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        spacing: 12,
                        children: [
                          DashboardPanel(
                              child: Column(
                                  crossAxisAlignment:
                                      CrossAxisAlignment.stretch,
                                  spacing: 12,
                                  children: [
                                Row(children: [
                                  const Icon(Icons.description_outlined,
                                      color: _navy, size: 26),
                                  const SizedBox(width: 10),
                                  Expanded(
                                      child: Text(doc.name,
                                          style: const TextStyle(
                                              color: _navy,
                                              fontSize: 17,
                                              fontWeight: FontWeight.w700)))
                                ]),
                                if (snapshot.connectionState ==
                                        ConnectionState.waiting ||
                                    busy)
                                  const LinearProgressIndicator(),
                                if (snapshot.hasError)
                                  const Text(
                                      'Unable to load the full document history.'),
                                if (doc['canDownload'] == true) ...[
                                  Wrap(spacing: 8, runSpacing: 6, children: [
                                    if (_canPreview(doc))
                                      FilledButton.icon(
                                          onPressed: busy
                                              ? null
                                              : () => _preview(
                                                  ctx, widget.repo, doc),
                                          icon: const Icon(
                                              Icons.visibility_outlined,
                                              size: 19),
                                          label: const Text('Preview')),
                                    OutlinedButton.icon(
                                        onPressed:
                                            busy ? null : () => _run(doc),
                                        icon: const Icon(Icons.download_rounded,
                                            size: 19),
                                        label: const Text('Download'))
                                  ]),
                                  Align(
                                      alignment: Alignment.centerLeft,
                                      child: TextButton.icon(
                                          onPressed: busy
                                              ? null
                                              : () => _run(doc, verify: true),
                                          icon: const Icon(
                                              Icons.verified_user_outlined,
                                              size: 18),
                                          label: const Text('Verify checksum')))
                                ],
                                if (feedback.isNotEmpty)
                                  Semantics(
                                      liveRegion: true, child: Text(feedback))
                              ])),
                          DashboardPanel(
                              title: 'File information',
                              child: Column(
                                  crossAxisAlignment:
                                      CrossAxisAlignment.stretch,
                                  spacing: 12,
                                  children: [
                                    for (final field in {
                                      'File code': doc.str('fileCode'),
                                      'Location': doc.str('location',
                                          doc.str('departmentName')),
                                      'Record type': recordTypes[
                                              doc.str('recordType', 'file')] ??
                                          '',
                                      'Document class': doc
                                          .str('documentClass')
                                          .replaceAll('_', ' '),
                                      'Revision': doc
                                          .str('revisionState',
                                              doc.str('revisionKind'))
                                          .replaceAll('_', ' '),
                                      'Document reference':
                                          doc.str('documentReference'),
                                      'Physical location':
                                          doc.str('physicalLocation'),
                                      'Description': doc.str('description'),
                                      'Reference standard':
                                          doc.str('referenceStandard'),
                                      'Uploaded by': doc.str('uploadedBy'),
                                      'Date added': _date(doc.str('createdAt')),
                                      'File size': doc['fileSize'] is num
                                          ? '${((doc["fileSize"] as num) / 1024).toStringAsFixed(1)} KB'
                                          : '',
                                      'Visibility': doc.str('visibility')
                                    }.entries)
                                      if (field.value.isNotEmpty)
                                        Column(
                                            crossAxisAlignment:
                                                CrossAxisAlignment.start,
                                            children: [
                                              Text(field.key,
                                                  style: Theme.of(context)
                                                      .textTheme
                                                      .labelMedium
                                                      ?.copyWith(
                                                          color: _muted)),
                                              SelectableText(field.value)
                                            ]),
                                    if (doc['canRename'] == true)
                                      OutlinedButton(
                                          onPressed: () async {
                                            final name = await _name(context,
                                                'Rename document', doc.name);
                                            if (ctx.mounted && name != null)
                                              Navigator.pop(ctx, name);
                                          },
                                          child: const Text('Rename document')),
                                  ])),
                          if (versions.isNotEmpty)
                            _history('Version history', Icons.history_rounded, [
                              for (final v in versions)
                                _entry(
                                    'Version ${v.str("versionNumber")} · ${v.name}',
                                    _date(v.str('createdAt')),
                                    trailing: v['canDownload'] == true
                                        ? IconButton(
                                            tooltip: 'Download version',
                                            onPressed:
                                                busy ? null : () => _run(v),
                                            icon: const Icon(
                                                Icons.download_rounded,
                                                color: _navy))
                                        : null)
                            ]),
                          if (activity.isNotEmpty)
                            _history('Activity', Icons.timeline_rounded, [
                              for (final a in activity)
                                _entry(
                                    a.str('action'),
                                    [a.str('actor'), _date(a.str('at'))]
                                        .where((v) => v.isNotEmpty)
                                        .join(' · '))
                            ])
                        ]))));
      });
}

class _Upload extends StatefulWidget {
  const _Upload(this.repo, this.folder, this.units);
  final ArchiveRepository repo;
  final QmsRow folder;
  final List<QmsRow> units;
  @override
  State<_Upload> createState() => _UploadState();
}

class _UploadState extends State<_Upload> {
  final form = GlobalKey<FormState>();
  final fields = <String, String>{};
  bool get reference => widget.units.isNotEmpty;
  bool authorized = false, attested = false, busy = false;
  String unit = '', kind = 'dpm', mode = 'working', error = '';
  PlatformFile? file;
  Future<void> _pick() async {
    try {
      final result = await FilePicker.pickFiles(
          type: FileType.custom,
          allowedExtensions: const [
            'pdf',
            'docx',
            'xlsx',
            'pptx',
            'jpg',
            'jpeg',
            'png'
          ]);
      if (result.isEmpty || !mounted) return;
      const limit = 20 * 1024 * 1024;
      final selected = result.single;
      final size = await selected.length();
      if (!mounted) return;
      setState(() {
        file = size == null || size > limit ? null : selected;
        error = file == null ? 'Choose a file up to 20 MB.' : '';
        authorized = false;
        attested = false;
      });
    } catch (e) {
      if (mounted) setState(() => error = _failure(e));
    }
  }

  Future<void> _submit() async {
    if (!form.currentState!.validate() || busy) return;
    form.currentState!.save();
    if (file == null ||
        !authorized ||
        (reference && unit.isEmpty) ||
        (mode == 'external_approved' && !attested)) {
      setState(
          () => error = 'Complete the required selections and confirmations.');
      return;
    }
    setState(() {
      busy = true;
      error = '';
    });
    try {
      await widget.repo.uploadFile(file!, {
        ...fields,
        'unitId': reference ? unit : widget.folder.unit,
        if (!reference && widget.folder.category.isNotEmpty)
          'categoryId': widget.folder.category,
        'visibility': reference ? 'department' : 'owner',
        if (reference) ...{
          'referenceKind': kind,
          'registrationMode': mode,
          'documentClass': 'controlled_reference',
          'repositoryArea': 'reference_standards',
          if (mode == 'external_approved') 'approvalAttested': '1'
        }
      });
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted)
        setState(() {
          error = _failure(e);
          busy = false;
        });
    }
  }

  Widget _field(String key, String label, {int limit = 255}) => TextFormField(
      key: ValueKey(key),
      decoration: InputDecoration(labelText: label, counterText: ''),
      maxLength: limit,
      validator: (v) => (v ?? '').trim().isEmpty ? 'Required' : null,
      onSaved: (v) => fields[key] = v!.trim());

  @override
  Widget build(BuildContext context) => AbsorbPointer(
      absorbing: busy,
      child: Form(
          key: form,
          child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                if (reference) ...[
                  _picker(
                      'Reference type',
                      kind,
                      const {'dpm': 'DPM', 'standard': 'Reference standard'},
                      (v) => kind = v),
                  _picker(
                      'Upload as',
                      mode,
                      const {
                        'working': 'Working copy',
                        'external_approved': 'Approved external copy'
                      },
                      (v) => setState(() {
                            mode = v;
                            attested = false;
                            fields.clear();
                          })),
                  _picker(
                      'Owning department or office',
                      unit,
                      {
                        '': 'Select a unit',
                        for (final u in widget.units) u.id: u.name
                      },
                      (v) => unit = v),
                  _field('documentReference', 'Document code', limit: 500),
                  if (mode == 'external_approved') ...[
                    _field('source', 'Source or issuer', limit: 1000),
                    _field('sourceRevision', 'External revision'),
                    _field('approvalAuthority', 'Approving authority'),
                    _field('approvalReference', 'Approval reference',
                        limit: 500),
                    _field('approvalDate', 'Approval date (YYYY-MM-DD)'),
                    _field('effectiveDate', 'Effective date (YYYY-MM-DD)'),
                    CheckboxListTile(
                        contentPadding: EdgeInsets.zero,
                        value: attested,
                        onChanged: (v) => setState(() => attested = v == true),
                        title: const Text(
                            'I confirm this copy is approved and currently effective, and I am authorized to register it.'))
                  ]
                ] else
                  Text('${widget.folder.name} · Owner visibility'),
                _field('title', 'Document title'),
                OutlinedButton.icon(
                    onPressed: _pick,
                    icon: const Icon(Icons.attach_file),
                    label: Text(file?.name ?? 'Choose file')),
                const Text('PDF, DOCX, XLSX, PPTX, PNG or JPEG up to 20 MB.'),
                CheckboxListTile(
                    contentPadding: EdgeInsets.zero,
                    value: authorized,
                    onChanged: (v) => setState(() => authorized = v == true),
                    title: const Text('I am authorized to upload this copy.')),
                if (error.isNotEmpty)
                  Text(error,
                      style: TextStyle(
                          color: Theme.of(context).colorScheme.error)),
                if (busy) const LinearProgressIndicator(),
                FilledButton(
                    onPressed: busy ? null : _submit,
                    child: const Text('Upload'))
              ])));
}

Future<({QmsRow assignment, String name})?> _newNotesFolder(
    BuildContext context, List<QmsRow> assignments) {
  final form = GlobalKey<FormState>();
  String? selected = assignments.length == 1 ? assignments.first.id : null;
  var name = '';
  return _sheet<({QmsRow assignment, String name})>(
      context,
      'New internal notes folder',
      (ctx) => [
            const Text(
                'Visible to the assigned auditor and authorized audit team leaders.'),
            Form(
                key: form,
                child: Column(
                    spacing: 16,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      PickerField<String>(
                          value: selected,
                          options: {for (final a in assignments) a.id: a.name},
                          decoration: const InputDecoration(
                              labelText: 'Assigned audit'),
                          onChanged: (id) => selected = id,
                          validator: (v) =>
                              v == null ? 'Choose an audit.' : null),
                      TextFormField(
                          maxLength: 100,
                          decoration:
                              const InputDecoration(labelText: 'Folder name'),
                          onChanged: (v) => name = v.trim(),
                          validator: (v) =>
                              name.isEmpty ? 'Enter a folder name.' : null),
                      FilledButton(
                          onPressed: () {
                            if (!form.currentState!.validate()) return;
                            Navigator.pop(ctx, (
                              assignment: assignments
                                  .firstWhere((a) => a.id == selected),
                              name: name
                            ));
                          },
                          child: const Text('Create folder'))
                    ]))
          ]);
}
