part of 'audit_reviews_screen.dart';

class _ReviewAction extends StatefulWidget {
  const _ReviewAction(this.detail, this.repo, this.item);
  final _ReviewData detail;
  final AuditReviewRepository repo;
  final _ReviewData? item;
  @override
  State<_ReviewAction> createState() => _ReviewActionState();
}

class _ReviewActionState extends State<_ReviewAction> {
  _ReviewData get data => widget.detail;
  bool get decision => data['status'] == 'submitted';
  bool get car => widget.item != null;
  late final draft = data.object('deliberation');
  late final findings = data
      .records('items')
      .where((i) => ['N', 'O'].contains(i['result']))
      .toList();
  late final choices = [
    for (final item in findings)
      <String, dynamic>{
        'itemId': item['id'],
        'decision': 'confirmed',
        'consensusWording': item.text('finding'),
        'rationale': '',
        ...?draft
            .records('decisions')
            .where((d) => d['itemId'] == item['id'])
            .firstOrNull,
      }
  ];
  final form = GlobalKey<FormState>();
  late String notes = decision ? '' : draft.text('summary');
  String? owner, error;
  bool busy = false, dirty = false, stale = false;

  Future<bool> confirm(String title, String action, String body,
          {bool returning = false}) async =>
      await showDialog<bool>(
          context: context,
          builder: (_) => BackdropFilter(
              filter: ImageFilter.blur(sigmaX: 7, sigmaY: 7),
              child: ReviewConfirmation(
                  title: title,
                  action: action,
                  returning: returning,
                  icon: returning
                      ? Icons.undo_rounded
                      : Icons.fact_check_outlined,
                  content: Text(body, textAlign: TextAlign.center)))) ==
      true;

  Future<void> save(String action) async {
    if (busy) return;
    FocusScope.of(context).unfocus();
    final returning = action == 'return';
    if (!form.currentState!.validate()) return;
    if (returning &&
        (notes.trim().length < 10 ||
            !RegExp(r'\p{L}.*\p{L}', unicode: true).hasMatch(notes.trim()))) {
      setState(() {
        error =
            'Explain what the auditor should revise in at least 10 characters, including two letters.';
      });
      return;
    }
    if (decision || car) {
      final ok = await confirm(
          car
              ? 'Create or link CAR'
              : returning
                  ? 'Return for revision'
                  : 'Accept results',
          car
              ? 'Create or link'
              : returning
                  ? 'Return'
                  : 'Accept',
          car
              ? 'Assign this finding to ${data.records("owners").firstWhere((p) => p["id"] == owner).text("name")} in ${data.text("department")}?'
              : returning
                  ? 'The auditor will receive your notes and can revise this submission.'
                  : 'Accept ${data.text("code")} for deliberation. Each nonconformity will have a CAR draft for review.',
          returning: returning);
      if (!mounted || !ok) return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await widget.repo.save(
          data.text('id'),
          decision
              ? 'decision'
              : car
                  ? 'cars'
                  : 'deliberation',
          {
            'version': data['version'],
            if (decision) ...{
              'action': action,
              'reviewNotes': notes.trim()
            } else ...{
              'submissionId': data.object('snapshot')['id'],
              if (car) ...{
                'itemId': widget.item!['id'],
                'auditeeId': owner
              } else ...{
                'status': 'draft',
                'summary': notes.trim(),
                'decisions': choices,
              },
            }
          });
      if (mounted)
        Navigator.pop(
            context,
            car
                ? 'CAR linked to finding.'
                : decision
                    ? (returning
                        ? 'Returned for revision.'
                        : 'Results accepted.')
                    : 'Confidential draft saved.');
    } on DioException catch (e) {
      if (!mounted) return;
      final status = e.response?.statusCode;
      final body = e.response?.data;
      setState(() {
        busy = false;
        stale = status == 409;
        error = stale
            ? 'This audit changed. Reload before making a decision.'
            : status == 403 || status == 404
                ? 'You no longer have access to this record.'
                : status == 422 && body is Map && body['message'] is String
                    ? body['message']
                    : 'Could not confirm the save. Refresh the audit to check its status.';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final owners = data.records('owners');
    return PopScope<String>(
        canPop: !busy && !dirty,
        onPopInvokedWithResult: (didPop, _) async {
          if (didPop || busy) return;
          if (await confirm('Discard changes', 'Discard',
                  'Your unsaved changes will be lost.',
                  returning: true) &&
              mounted) Navigator.pop(context);
        },
        child: Scaffold(
            backgroundColor: AppColors.ustpLight,
            appBar: AppBar(
                centerTitle: true,
                title: Text(car
                    ? 'Create or link CAR'
                    : decision
                        ? 'Review decision'
                        : 'Deliberation')),
            body: SafeArea(
                child: AbsorbPointer(
                    absorbing: busy,
                    child: Form(
                        key: form,
                        onChanged: () {
                          if (!dirty)
                            setState(() {
                              dirty = true;
                            });
                        },
                        child: SingleChildScrollView(
                            padding: const EdgeInsets.all(16),
                            child: Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                spacing: 14,
                                children: [
                                  _ReviewCard([
                                    Text(data.text('code'),
                                        style: const TextStyle(
                                            color: AppColors.ustpMuted)),
                                    _title(
                                        context,
                                        data.text(
                                            'department', data.text('title'))),
                                    Text(car
                                        ? widget.item!.text('question')
                                        : data.text('title')),
                                    if (!car)
                                      AuditCounts(
                                          data.object('progress').number('N'),
                                          data.object('progress').number('C'),
                                          data.object('progress').number('O')),
                                  ]),
                                  if (car)
                                    _ReviewCard([
                                      _title(context, 'Responsible auditee'),
                                      Text(widget.item!.text('finding')),
                                      if (owners.isEmpty)
                                        const Text(
                                            'No active auditee in this unit.')
                                      else
                                        DropdownButtonFormField<String>(
                                            isExpanded: true,
                                            decoration: const InputDecoration(
                                                labelText: 'Process owner'),
                                            items: [
                                              for (final p in owners)
                                                DropdownMenuItem(
                                                    value: p.text('id'),
                                                    child: Text(p.text('name'),
                                                        overflow: TextOverflow
                                                            .ellipsis))
                                            ],
                                            onChanged: (id) => owner = id,
                                            validator: (id) => id == null
                                                ? 'Select an auditee.'
                                                : null)
                                    ])
                                  else
                                    _ReviewCard([
                                      _title(
                                          context,
                                          decision
                                              ? 'Review notes'
                                              : 'Confidential summary'),
                                      Text(decision
                                          ? 'To return the results, explain what needs revision. Notes are optional for acceptance.'
                                          : 'Record the team’s consensus, unresolved questions and rationale. This draft stays confidential.'),
                                      TextFormField(
                                          initialValue: notes,
                                          minLines: 4,
                                          maxLines: 8,
                                          maxLength: decision ? 5000 : 10000,
                                          decoration: InputDecoration(
                                              hintText: decision
                                                  ? 'Enter review notes'
                                                  : 'Summarize the discussion',
                                              errorMaxLines: 3),
                                          onChanged: (v) => notes = v,
                                          validator: (v) => !decision &&
                                                  (v ?? '').trim().length < 10
                                              ? 'Enter at least 10 characters.'
                                              : null),
                                      if (decision &&
                                          data.object('progress').number('N') >
                                              0)
                                        const Text(
                                            'Acceptance prepares a CAR draft for each nonconformity.'),
                                    ]),
                                  if (!decision && !car) ...[
                                    for (final (index, item)
                                        in findings.indexed)
                                      _ReviewCard([
                                        auditBadge(
                                            item['result'], _result(item)),
                                        _title(context, item.text('question')),
                                        DropdownButtonFormField<String>(
                                            initialValue: choices[index]
                                                ['decision'],
                                            isExpanded: true,
                                            decoration: const InputDecoration(
                                                labelText: 'Team decision'),
                                            items: [
                                              for (final e in const {
                                                'confirmed':
                                                    'Confirmed for draft report',
                                                'clarification_required':
                                                    'Clarification required',
                                                'excluded':
                                                    'Excluded with rationale'
                                              }.entries)
                                                DropdownMenuItem(
                                                    value: e.key,
                                                    child: Text(e.value,
                                                        overflow: TextOverflow
                                                            .ellipsis))
                                            ],
                                            onChanged: (value) => choices[index]
                                                ['decision'] = value),
                                        for (final e in const {
                                          'consensusWording':
                                              'Consensus wording',
                                          'rationale': 'Rationale'
                                        }.entries)
                                          TextFormField(
                                              initialValue:
                                                  choices[index].text(e.key),
                                              minLines: 2,
                                              maxLines: 6,
                                              maxLength: 5000,
                                              decoration: InputDecoration(
                                                  labelText: e.value),
                                              onChanged: (v) =>
                                                  choices[index][e.key] = v),
                                      ]),
                                    if (findings.any((f) => f['result'] == 'N'))
                                      const Text(
                                          'After saving, open Findings to review or assign corrective actions.'),
                                  ],
                                ]))))),
            bottomNavigationBar: SafeArea(
                minimum: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 8,
                    children: [
                      if (error != null)
                        Semantics(
                            liveRegion: true,
                            child: Text(error!,
                                style: TextStyle(
                                    color:
                                        Theme.of(context).colorScheme.error))),
                      if (busy)
                        const LinearProgressIndicator()
                      else if (stale)
                        OutlinedButton(
                            onPressed: () async {
                              if (!dirty ||
                                  await confirm('Reload audit', 'Reload',
                                      'Your unsaved changes will be lost.',
                                      returning: true)) {
                                if (context.mounted)
                                  Navigator.pop(context, 'Refreshing audit.');
                              }
                            },
                            child: const Text('Reload audit'))
                      else ...[
                        if (decision)
                          OutlinedButton(
                              onPressed: () => save('return'),
                              child: const Text('Return for revision')),
                        FilledButton(
                            style: FilledButton.styleFrom(
                                minimumSize: const Size(0, 48)),
                            onPressed: car && owners.isEmpty
                                ? null
                                : () => save(decision ? 'accept' : 'save'),
                            child: Text(decision
                                ? 'Accept results'
                                : car
                                    ? 'Create or link CAR'
                                    : 'Save confidential draft')),
                      ]
                    ]))));
  }
}
