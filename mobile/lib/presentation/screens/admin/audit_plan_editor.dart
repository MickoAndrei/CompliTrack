part of 'audit_plans_screen.dart';

String _planUuid() {
  final random = math.Random.secure();
  final bytes = List.generate(16, (_) => random.nextInt(256));
  bytes[6] = (bytes[6] & 15) | 64;
  bytes[8] = (bytes[8] & 63) | 128;
  final hex = bytes.map((v) => v.toRadixString(16).padLeft(2, '0')).join();
  return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
}

class _PlanEditor extends StatefulWidget {
  const _PlanEditor(this.register, this.repo, this.plan);
  final AuditPlanRegister register;
  final AuditPlanRepository repo;
  final AuditPlan? plan;
  @override
  State<_PlanEditor> createState() => _PlanEditorState();
}

class _PlanEditorState extends State<_PlanEditor> {
  late final r = widget.register;
  late final PlanJson original = widget.plan?.header ?? {};
  late final PlanJson draft = {
    ...original,
    if (original.strings('objectiveItems').isNotEmpty)
      'objectives': original.strings('objectiveItems').join('\n'),
    if (original.strings('scopeItems').isNotEmpty)
      'scope': original.strings('scopeItems').join('\n')
  };
  late String? id = widget.plan?.id;
  late int version = widget.plan?.plan['version'] ?? 0;
  final requestId = _planUuid();
  late final campuses = <String>{
    ...original.strings('campusIds'),
    if (original.text('campusId').isNotEmpty) original.text('campusId')
  };
  late final units = original.strings('unitIds').toSet();
  late final refs = original.strings('referenceRevisionIds').toSet();
  late final sessions = [...original.records('scheduleEntries')];
  late final members = {
    for (final m in original.records('teamMembers')) m.text('auditorId'): m
  };
  late String attachment =
      original.object('supportingAttachment').text('filename');
  PlatformFile? file;
  String uploadId = '';
  bool busy = false, saved = false;
  String? error;
  String get start => draft.text('scheduleStart');
  String get end => draft.text('scheduleEnd');
  String get preparer => r.preparer.text('id');
  PlanJson get coverage => {
        'campusId': campuses.first,
        'campusIds': campuses.toList(),
        'unitIds': units.toList(),
        'scheduleStart': start,
        'scheduleEnd': end
      };
  Map<String, String> get available => {
        for (final e in r.units.entries)
          if (campuses.contains(r.unitCampuses[e.key])) e.key: e.value
      };
  String get result => saved ? 'Draft saved.' : '';
  void fail(String message) => setState(() {
        error = message;
      });
  String describe(Object e) {
    if (e is DioException) {
      final body = e.response?.data;
      if (body is PlanJson &&
          body.text('message').isNotEmpty &&
          [403, 409, 422].contains(e.response?.statusCode))
        return body.text('message');
    }
    return 'Could not complete the request. Check your connection and try again.';
  }

  Future<void> chooseDate(String key) async {
    final first = DateTime.tryParse(key == 'scheduleEnd' && start.isNotEmpty
            ? start
            : r.earliestStart) ??
        DateUtils.dateOnly(DateTime.now()).add(const Duration(days: 1));
    final current = DateTime.tryParse(draft.text(key));
    final day = await showDatePicker(
        context: context,
        initialDate:
            current == null || current.isBefore(first) ? first : current,
        firstDate: first,
        lastDate: DateTime(9999, 12, 31));
    if (!mounted || day == null) return;
    setState(() {
      draft[key] = DateFormat('yyyy-MM-dd').format(day);
      if (key == 'scheduleStart' && end.compareTo(start) < 0)
        draft['scheduleEnd'] = start;
    });
  }

  Future<void> pickFile() async {
    final extensions = r.attachmentPolicy.strings('extensions');
    try {
      final picked = await FilePicker.pickFiles(
        type: extensions.isEmpty ? FileType.any : FileType.custom,
        allowedExtensions: extensions.isEmpty ? null : extensions,
      );
      if (!mounted || picked.isEmpty) return;
      final f = picked.single;
      if ((f.lengthSync() ?? 0) == 0 ||
          (f.lengthSync() ?? 0) >
              (r.attachmentPolicy['maxKilobytes'] ?? 20480) * 1024) {
        fail('Choose a nonempty file within the size limit.');
        return;
      }
      setState(() {
        file = f;
        uploadId = _planUuid();
        error = null;
      });
    } catch (_) {
      if (mounted) fail('Could not read the selected document.');
    }
  }

  Future<void> session() async {
    if (units.isEmpty || start.isEmpty || end.isEmpty) {
      fail('Choose covered units and audit dates first.');
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final team = await widget.repo.team(coverage);
      if (!mounted) return;
      final entry = await showModalBottomSheet<PlanJson>(
          context: context,
          isScrollControlled: true,
          useSafeArea: true,
          showDragHandle: true,
          backgroundColor: Colors.white,
          builder: (_) => _NewSession(
              start,
              end,
              {for (final u in units) u: r.units[u] ?? u},
              team.records('auditors')));
      if (entry == null || !mounted) return;
      final auditor = entry.strings('auditorIds').single;
      members.putIfAbsent(
          auditor,
          () => {
                'auditorId': auditor,
                'independenceNotes': entry.remove('notes')
              });
      entry.remove('notes');
      sessions.add(entry);
    } catch (e) {
      if (mounted) fail(describe(e));
    } finally {
      if (mounted)
        setState(() {
          busy = false;
        });
    }
  }

  Future<void> persist(bool submit) async {
    if (busy) return;
    if (preparer.isEmpty || campuses.isEmpty || units.isEmpty) {
      fail('Choose a campus and at least one covered unit.');
      return;
    }
    if (sessions.any((s) =>
        s['type'] == 'audit_session' && !units.contains(s.text('unitId')))) {
      fail(
          'Remove sessions outside the selected units or restore their coverage.');
      return;
    }
    if (submit) {
      if ([
        draft.text('cycle'),
        draft.text('iqaNumber'),
        start,
        end,
        draft.text('objectives'),
        draft.text('scope'),
        draft.text('criteria'),
        draft.text('procedureReference')
      ].contains('')) {
        fail(
            'Complete the plan details, dates, scope and independence procedure before submitting.');
        return;
      }
      if (!sessions.any((e) => e['type'] == 'audit_session') ||
          (file == null && attachment.isEmpty)) {
        fail('Add an audit session and supporting copy before submitting.');
        return;
      }
      final yes = await showDialog<bool>(
          context: context,
          builder: (ctx) => AlertDialog.adaptive(
                  title: const Text('Submit audit plan?'),
                  content: Text(
                      '${draft.text("cycle")} will be sent for external authorization. Assignments will remain inactive.'),
                  actions: [
                    TextButton(
                        onPressed: () => Navigator.pop(ctx, false),
                        child: const Text('Cancel')),
                    TextButton(
                        onPressed: () => Navigator.pop(ctx, true),
                        child: const Text('Submit'))
                  ]));
      if (!mounted || yes != true) return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final payload = <String, dynamic>{
        ...draft,
        ...coverage,
        'preparationSchema': 2,
        'auditType': draft.text('auditType').isEmpty
            ? 'regular_full'
            : draft['auditType'],
        'referenceRevisionIds': refs.toList(),
        'teamMembers': members.values.toList(),
        'scheduleEntries': sessions,
        'reviewerIds': original.strings('reviewerIds').isEmpty
            ? [preparer]
            : original.strings('reviewerIds'),
        'objectiveItems': draft.text('objectives').split('\n'),
        'scopeItems': draft.text('scope').split('\n'),
        'requestId': requestId,
        'action': 'save',
        'version': version,
        'remarks': 'Saved audit plan from mobile.'
      }
        ..remove('iqaContext')
        ..remove('supportingAttachment');
      final response = await widget.repo.save(id, payload);
      id = response.text('id');
      version = response['version'];
      saved = true;
      attachment = response
          .object('plan')
          .object('header')
          .object('supportingAttachment')
          .text('filename');
      if (file != null) {
        final uploaded = await widget.repo.attach(
            id!, version, uploadId, file!.name, await file!.readAsBytes());
        version = uploaded['version'];
        attachment = file!.name;
        file = null;
      }
      if (submit)
        await widget.repo.save(id, {
          'action': 'submit',
          'version': version,
          'remarks': 'Submitted for external authorization.'
        });
      if (mounted)
        Navigator.pop(
            context,
            submit
                ? 'Plan submitted for external authorization.'
                : 'Draft saved.');
    } catch (e) {
      if (mounted) fail('${saved ? "Draft saved. " : ""}${describe(e)}');
    } finally {
      if (mounted)
        setState(() {
          busy = false;
        });
    }
  }

  Widget input(String key, String label, {int lines = 1, int limit = 3000}) =>
      TextFormField(
          key: ValueKey(key),
          initialValue: draft.text(key),
          minLines: lines,
          maxLines: lines == 1 ? 1 : 6,
          maxLength: limit,
          decoration: InputDecoration(
              labelText: label, counterText: '', alignLabelWithHint: true),
          onChanged: (v) => draft[key] = v);
  Widget selection(
      String label, Map<String, String> choices, Set<String> selected,
      {VoidCallback? changed}) {
    final remaining = {
      for (final e in choices.entries)
        if (!selected.contains(e.key)) e.key: e.value
    };
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      for (final key in selected)
        ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(choices[key] ?? key),
            trailing: IconButton(
                tooltip: 'Remove ${choices[key] ?? key}',
                icon: const Icon(Icons.remove_circle_outline),
                onPressed: () => setState(() {
                      selected.remove(key);
                      changed?.call();
                    }))),
      if (remaining.isNotEmpty)
        PickerField<String>(
            key: ValueKey('$label-${selected.length}'),
            value: null,
            options: remaining,
            decoration: InputDecoration(labelText: label),
            onChanged: (v) => setState(() {
                  selected.add(v);
                  changed?.call();
                })),
      if (choices.isEmpty && selected.isEmpty)
        Text('No available options for ${label.toLowerCase()}.')
    ]);
  }

  void coverageChanged() {
    units.removeWhere((id) => !available.containsKey(id));
    draft['organizationGroupIds'] = <String>[];
    draft['selectAllUnits'] = false;
    attachment = '';
  }

  @override
  Widget build(BuildContext context) => PopScope(
      canPop: !busy && !saved,
      onPopInvokedWithResult: (popped, _) {
        if (!popped && !busy && saved) Navigator.pop(context, result);
      },
      child: Scaffold(
          backgroundColor: AppColors.ustpLight,
          appBar:
              AppBar(title: Text(id == null ? 'Prepare plan' : 'Edit draft')),
          body: AbsorbPointer(
              absorbing: busy,
              child: SingleChildScrollView(
                  keyboardDismissBehavior:
                      ScrollViewKeyboardDismissBehavior.onDrag,
                  padding: const EdgeInsets.all(16),
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 14,
                      children: [
                        _Surface(children: [
                          const _Heading('Plan details'),
                          input('cycle', 'Audit title', limit: 200),
                          input('iqaNumber', 'IQA number', limit: 100),
                          PickerField<String>(
                              value: draft.text('auditType').isEmpty
                                  ? 'regular_full'
                                  : draft.text('auditType'),
                              options: const {
                                'regular_full': 'Regular / full',
                                'special': 'Special'
                              },
                              decoration: const InputDecoration(
                                  labelText: 'Audit type'),
                              onChanged: (v) => draft['auditType'] = v),
                          _Fact('Preparing ATL', r.preparer.text('name'))
                        ]),
                        _Surface(children: [
                          const _Heading('Coverage'),
                          selection('Campus', r.campuses, campuses,
                              changed: coverageChanged),
                          if (campuses.isNotEmpty)
                            selection('Covered unit', available, units,
                                changed: coverageChanged),
                          for (final e in {
                            'scheduleStart': 'Start date',
                            'scheduleEnd': 'End date'
                          }.entries)
                            OutlinedButton.icon(
                                onPressed: () => chooseDate(e.key),
                                icon: const Icon(Icons.calendar_today_outlined,
                                    size: 18),
                                label: Text('${e.value}  ${draft.text(e.key)}'))
                        ]),
                        _Surface(children: [
                          const _Heading('Scope and criteria'),
                          input('objectives', 'Objectives', lines: 2),
                          input('scope', 'Audit scope', lines: 2),
                          input('criteria', 'Audit criteria', lines: 2),
                          input('procedureReference',
                              'Independence procedure reference',
                              lines: 2, limit: 1000),
                          if (r.references.isNotEmpty)
                            selection(
                                'Reference revision',
                                {
                                  for (final e in r.references.entries)
                                    e.key: _reference(e.value)
                                },
                                refs)
                        ]),
                        _Surface(children: [
                          const _Heading('Audit schedule'),
                          for (final e in sessions)
                            ListTile(
                                contentPadding: EdgeInsets.zero,
                                title: Text(e.text('processArea').isEmpty
                                    ? e.text('meetingTitle')
                                    : e.text('processArea')),
                                subtitle: Text([
                                  e.text('date'),
                                  e.text('startTime'),
                                  e.text('endTime'),
                                  r.units[e.text('unitId')] ?? '',
                                  _names(e.strings('auditorIds'), r.auditors)
                                ].where((s) => s.isNotEmpty).join(' · ')),
                                trailing: IconButton(
                                    tooltip: 'Remove session',
                                    icon:
                                        const Icon(Icons.remove_circle_outline),
                                    onPressed: () => setState(() {
                                          sessions.remove(e);
                                          final used = {
                                            for (final item in sessions) ...[
                                              ...item.strings('auditorIds'),
                                              for (final mapping
                                                  in item.records(
                                                      'additionalUnitMappings'))
                                                ...mapping.strings('auditorIds')
                                            ]
                                          };
                                          for (final auditor
                                              in e.strings('auditorIds')) {
                                            if (!used.contains(auditor) &&
                                                draft.text('secretaryId') !=
                                                    auditor &&
                                                !original
                                                    .records('teamMembers')
                                                    .any((m) =>
                                                        m.text('auditorId') ==
                                                        auditor)) {
                                              members.remove(auditor);
                                            }
                                          }
                                        }))),
                          OutlinedButton.icon(
                              onPressed: session,
                              icon: const Icon(Icons.add),
                              label: const Text('Add audit session')),
                          PickerField<String>(
                              key: ValueKey(members.length),
                              options: {
                                '': 'Unassigned',
                                preparer: r.preparer.text('name'),
                                for (final id in members.keys)
                                  id: r.auditors[id] ?? id
                              },
                              value: draft.text('secretaryId'),
                              onChanged: (v) => draft['secretaryId'] = v,
                              decoration: const InputDecoration(
                                  labelText: 'Audit secretary'))
                        ]),
                        _Surface(children: [
                          const _Heading('Supporting copy'),
                          if (file != null || attachment.isNotEmpty)
                            Text(file?.name ?? attachment),
                          Text(
                              '${r.attachmentPolicy.strings("extensions").join(", ").toUpperCase()}  ·  ${(r.attachmentPolicy["maxKilobytes"] ?? 20480) ~/ 1024} MB maximum'),
                          OutlinedButton.icon(
                              onPressed: pickFile,
                              icon: const Icon(Icons.attach_file),
                              label: Text(file != null || attachment.isNotEmpty
                                  ? 'Replace file'
                                  : 'Attach file'))
                        ])
                      ]))),
          bottomNavigationBar: Material(
              color: Colors.white,
              child: SafeArea(
                  top: false,
                  child: Padding(
                      padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                      child: Column(mainAxisSize: MainAxisSize.min, children: [
                        if (error != null)
                          Semantics(
                              liveRegion: true,
                              child: Text(error!,
                                  style: const TextStyle(
                                      color: Color(0xffb42318)))),
                        if (busy)
                          const LinearProgressIndicator()
                        else
                          Row(children: [
                            Expanded(
                                child: OutlinedButton(
                                    onPressed: () => persist(false),
                                    child: const Text('Save draft'))),
                            const SizedBox(width: 10),
                            Expanded(
                                child: FilledButton(
                                    onPressed: () => persist(true),
                                    child: const Text('Submit')))
                          ])
                      ]))))));
}

class _NewSession extends StatefulWidget {
  const _NewSession(this.start, this.end, this.units, this.auditors);
  final String start, end;
  final Map<String, String> units;
  final List<PlanJson> auditors;
  @override
  State<_NewSession> createState() => _NewSessionState();
}

class _NewSessionState extends State<_NewSession> {
  late String day = widget.start, unit = widget.units.keys.first;
  String? auditor;
  String process = '', notes = '', from = '', to = '';
  Future<void> time(bool first) async {
    final value = await showTimePicker(
        context: context,
        initialTime: TimeOfDay(hour: first ? 8 : 9, minute: 0));
    if (!mounted || value == null) return;
    final text =
        '${value.hour.toString().padLeft(2, "0")}:${value.minute.toString().padLeft(2, "0")}';
    setState(() {
      if (first) {
        from = text;
      } else {
        to = text;
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final eligible = {
      for (final a in widget.auditors)
        if (a.strings('unitIds').contains(unit)) a.text('id'): a.text('name')
    };
    return SafeArea(
        child: SingleChildScrollView(
            padding: EdgeInsets.fromLTRB(
                16, 0, 16, 16 + MediaQuery.viewInsetsOf(context).bottom),
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 12,
                children: [
                  const DashboardHeading.workspace('Audit session'),
                  PickerField<String>(
                      value: unit,
                      options: widget.units,
                      decoration:
                          const InputDecoration(labelText: 'Covered unit'),
                      onChanged: (v) => setState(() {
                            unit = v;
                            auditor = null;
                          })),
                  if (eligible.isEmpty)
                    const Text(
                        'No eligible auditors for this unit and date range.')
                  else
                    PickerField<String>(
                        key: ValueKey(unit),
                        value: auditor,
                        options: eligible,
                        decoration: const InputDecoration(labelText: 'Auditor'),
                        onChanged: (v) => setState(() => auditor = v)),
                  TextField(
                      decoration:
                          const InputDecoration(labelText: 'Process or area'),
                      maxLength: 500,
                      onChanged: (v) => setState(() => process = v.trim())),
                  TextField(
                      decoration: const InputDecoration(
                          labelText: 'Independence notes'),
                      maxLength: 2000,
                      onChanged: (v) => notes = v.trim()),
                  OutlinedButton(
                      onPressed: () async {
                        final date = await showDatePicker(
                            context: context,
                            initialDate: DateTime.parse(day),
                            firstDate: DateTime.parse(widget.start),
                            lastDate: DateTime.parse(widget.end));
                        if (mounted && date != null)
                          setState(() =>
                              day = DateFormat('yyyy-MM-dd').format(date));
                      },
                      child: Text(day)),
                  Row(children: [
                    Expanded(
                        child: OutlinedButton(
                            onPressed: () => time(true),
                            child: Text(from.isEmpty ? 'Start time' : from))),
                    const SizedBox(width: 8),
                    Expanded(
                        child: OutlinedButton(
                            onPressed: () => time(false),
                            child: Text(to.isEmpty ? 'End time' : to)))
                  ]),
                  if (to.isNotEmpty && to.compareTo(from) <= 0)
                    const Text('Choose an end time after the start time.'),
                  FilledButton(
                      onPressed: auditor == null ||
                              process.isEmpty ||
                              from.isEmpty ||
                              to.compareTo(from) <= 0
                          ? null
                          : () => Navigator.pop(context, <String, dynamic>{
                                'id': _planUuid(),
                                'date': day,
                                'startTime': from,
                                'endTime': to,
                                'unitId': unit,
                                'auditorIds': [auditor!],
                                'type': 'audit_session',
                                'processArea': process,
                                'notes': notes
                              }),
                      child: const Text('Add session'))
                ])));
  }
}
