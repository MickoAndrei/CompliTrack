part of 'audit_plans_screen.dart';

enum _ReviewAction {
  evidence('Record authorization evidence', Icons.attach_file_rounded),
  publish('Verify and publish', Icons.verified_outlined),
  revise('Return for revision', Icons.undo_rounded),
  approve('Approve plan', Icons.check_circle_outline);

  const _ReviewAction(this.label, this.icon);
  final String label;
  final IconData icon;
}

class _ReviewActions extends StatelessWidget {
  const _ReviewActions(
      {required this.plan, required this.repository, required this.today});

  final AuditPlan plan;
  final AuditPlanRepository repository;
  final DateTime? today;

  Future<void> _open(BuildContext context, _ReviewAction action) async {
    final result = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      enableDrag: false,
      isDismissible: false,
      backgroundColor: AppColors.ustpWhite,
      constraints: const BoxConstraints(maxWidth: 560),
      sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
          ? AnimationStyle.noAnimation
          : null,
      builder: (_) => _ReviewSheet(
          action: action, plan: plan, repository: repository, today: today),
    );
    if (context.mounted && result != null) Navigator.pop(context, result);
  }

  @override
  Widget build(BuildContext context) {
    final row = plan.row;
    final actions = [
      if (row['canAttachEvidence'] == true) _ReviewAction.evidence,
      if (row['canPublish'] == true &&
          row.records('authorizationEvidence').any((e) =>
              e['matchesCurrentSnapshot'] == true && e.text('id').isNotEmpty))
        _ReviewAction.publish,
      if (row['canApprove'] == true) _ReviewAction.approve,
      if (row['canDecide'] == true) _ReviewAction.revise,
    ];
    return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          for (final action in actions)
            if (action == _ReviewAction.revise)
              OutlinedButton.icon(
                  onPressed: () => _open(context, action),
                  icon: Icon(action.icon),
                  label: Text(action.label))
            else
              FilledButton.icon(
                  onPressed: () => _open(context, action),
                  icon: Icon(action.icon),
                  label: Text(action.label)),
        ]);
  }
}

class _ReviewSheet extends StatefulWidget {
  const _ReviewSheet(
      {required this.action,
      required this.plan,
      required this.repository,
      required this.today});
  final _ReviewAction action;
  final AuditPlan plan;
  final AuditPlanRepository repository;
  final DateTime? today;

  @override
  State<_ReviewSheet> createState() => _ReviewSheetState();
}

class _ReviewSheetState extends State<_ReviewSheet> {
  bool _busy = false, _confirmed = false, _reload = false;
  String? _document, _issuer, _date, _error;
  String _notes = '';
  bool get _attach => widget.action == _ReviewAction.evidence;
  bool get _publish => widget.action == _ReviewAction.publish;
  bool get _ready =>
      !_busy &&
      _notes.isNotEmpty &&
      (!_attach || (_document != null && _issuer != null && _date != null)) &&
      (!_publish || (_document != null && _confirmed));

  Future<void> _chooseDate() async {
    final today = widget.today ?? DateTime.now();
    final date = await showDatePicker(
        context: context,
        initialDate: DateTime.tryParse(_date ?? '') ?? today,
        firstDate: DateTime(1900),
        lastDate: today);
    if (mounted && date != null)
      setState(() => _date = DateFormat('yyyy-MM-dd').format(date));
  }

  Future<void> _submit() async {
    if (!_ready || _reload) return;
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _error = null;
    });
    final plan = widget.plan;
    try {
      final PlanJson result;
      if (_attach) {
        final org = _issuer!.split('|');
        result = await widget.repository.recordAuthorization(plan, {
          'evidenceDocumentId': _document,
          'authorizationReference': _notes,
          'issuerOrganizationType': org.first,
          'issuerOrganizationId': org.last,
          'authorizationDate': _date,
        });
      } else if (_publish) {
        result = await widget.repository.publish(plan, _document!, _notes);
      } else {
        result = await widget.repository.save(plan.id, {
          'action':
              widget.action == _ReviewAction.revise ? 'return' : 'approve',
          'version': plan.plan['version'],
          'remarks': _notes,
        });
      }
      if (!mounted) return;
      final message = result.text('message');
      Navigator.pop(context, message.isEmpty ? 'Plan updated.' : message);
    } on DioException catch (e) {
      if (!mounted) return;
      final status = e.response?.statusCode;
      final data = e.response?.data;
      setState(() {
        _busy = false;
        _reload = status != 422;
        _error = switch (status) {
          409 =>
            'This plan has changed. Reload the register before reviewing it again.',
          401 || 403 => 'You no longer have access to this action.',
          422 => data is PlanJson && data.text('message').isNotEmpty
              ? data.text('message')
              : 'Check the details and try again.',
          _ =>
            'The result could not be confirmed. Reload the register to check the plan status.',
        };
      });
    } catch (_) {
      if (mounted)
        setState(() {
          _busy = false;
          _reload = true;
          _error = 'Check the current plan status before trying again.';
        });
    }
  }

  @override
  Widget build(BuildContext context) {
    final plan = widget.plan;
    final documents = <String, String>{
      if (_attach)
        for (final e in plan.row.records('evidenceCandidates'))
          e.text('id'):
              "${e.text('reference')} · ${e.text('title')} · Rev. ${e.text('revisionNumber')}",
      if (_publish)
        for (final e in plan.row.records('authorizationEvidence'))
          if (e['matchesCurrentSnapshot'] == true)
            e.text('id'):
                "${e.text('authorizationReference')} · ${e.text('evidenceTitle')} · ${e.text('issuerName')}",
    }..remove('');
    final issuers = {
      for (final e in plan.row.records('recordedIssuers'))
        "${e.text('type')}|${e.text('id')}":
            "${e.text('name')} · ${e.text('type')}",
    };
    final missing = _attach && (documents.isEmpty || issuers.isEmpty);
    return PopScope(
      canPop: !_busy,
      child: SafeArea(
          top: false,
          child: SingleChildScrollView(
            padding: EdgeInsets.fromLTRB(
                20, 12, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 14,
                children: [
                  Row(children: [
                    Expanded(child: _Heading(widget.action.label, large: true)),
                    IconButton(
                        tooltip: 'Close',
                        icon: const Icon(Icons.close_rounded),
                        onPressed: _busy ? null : () => Navigator.pop(context)),
                  ]),
                  Text([
                    plan.iqa,
                    plan.title,
                    "Version ${plan.plan.text('version')}"
                  ].where((s) => s.isNotEmpty).join(' · ')),
                  if (_publish)
                    const Text(
                        'Compare the signed authorization with this submitted version. Publishing activates assignments and notifies all active users.'),
                  if (_attach)
                    const Text(
                        'Select the registered approval document for this version. A Super Admin must verify it before publication.'),
                  if (missing)
                    const Text(
                        'A registered evidence revision and an issuing organization are required. Refresh after both are available.')
                  else ...[
                    AbsorbPointer(
                        absorbing: _busy || _reload,
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            spacing: 14,
                            children: [
                              if (_attach || _publish)
                                PickerField<String>(
                                    value: _document,
                                    options: documents,
                                    decoration: InputDecoration(
                                        labelText: _attach
                                            ? 'Registered evidence revision'
                                            : 'Authorization evidence'),
                                    onChanged: (value) => setState(() {
                                          _document = value;
                                          _confirmed = false;
                                        })),
                              if (_document != null)
                                Text(documents[_document]!),
                              if (_attach) ...[
                                PickerField<String>(
                                    value: _issuer,
                                    options: issuers,
                                    decoration: const InputDecoration(
                                        labelText: 'Issuing organization'),
                                    onChanged: (v) =>
                                        setState(() => _issuer = v)),
                                OutlinedButton.icon(
                                    onPressed: _chooseDate,
                                    icon: const Icon(
                                        Icons.calendar_today_outlined),
                                    label: Text(_date ?? 'Authorization date')),
                              ],
                              TextField(
                                  maxLength: _attach ? 500 : 3000,
                                  minLines: _attach ? 1 : 3,
                                  maxLines: _attach ? 2 : 6,
                                  decoration: InputDecoration(
                                      labelText: _attach
                                          ? 'Authorization reference'
                                          : _publish
                                              ? 'Verification remarks'
                                              : 'Review remarks',
                                      alignLabelWithHint: true),
                                  onChanged: (v) =>
                                      setState(() => _notes = v.trim())),
                              if (_publish)
                                CheckboxListTile(
                                    contentPadding: EdgeInsets.zero,
                                    controlAffinity:
                                        ListTileControlAffinity.leading,
                                    title: const Text(
                                        'I reviewed the evidence and confirmed that the issuing authority approved this exact version.'),
                                    value: _confirmed,
                                    onChanged: _document == null
                                        ? null
                                        : (v) => setState(
                                            () => _confirmed = v == true)),
                            ])),
                    if (_error != null)
                      Semantics(
                          liveRegion: true,
                          child: Text(_error!,
                              style: TextStyle(
                                  color: Theme.of(context).colorScheme.error))),
                    if (_busy)
                      const LinearProgressIndicator(
                          semanticsLabel: 'Saving plan review'),
                    FilledButton(
                        style: FilledButton.styleFrom(
                            minimumSize: const Size(0, 48)),
                        onPressed: _reload
                            ? () => Navigator.pop(
                                context, 'Refreshing audit plans…')
                            : _ready
                                ? _submit
                                : null,
                        child: Text(
                            _reload ? 'Reload register' : widget.action.label)),
                  ],
                ]),
          )),
    );
  }
}
