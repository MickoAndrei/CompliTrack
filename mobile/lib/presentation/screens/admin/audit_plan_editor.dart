part of 'audit_plans_screen.dart';

String _planUuid() {
  final random = math.Random.secure();
  final bytes = List.generate(16, (_) => random.nextInt(256));
  bytes[6] = (bytes[6] & 15) | 64;
  bytes[8] = (bytes[8] & 63) | 128;
  final hex = bytes.map((v) => v.toRadixString(16).padLeft(2, '0')).join();
  return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
}

enum _ExitPlan { save, discard }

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
  final _anchors = <String, GlobalKey>{};
  String? _validation;
  Map<String, String> _issues = {};
  static const _warning = Color(0xffb42318);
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

  bool _confirmingExit = false;
  String? _savedFields;

  // Compare only persisted editor values. Empty bullet rows and default
  // picker values should not turn a pristine draft into an unsaved one.
  String _fields({bool initial = false}) {
    final data = initial ? original : draft;
    String bullets(String key, String items) {
      final lines = initial && original.strings(items).isNotEmpty
          ? original.strings(items)
          : data.text(key).split('\n');
      return lines.map((v) => v.trim()).where((v) => v.isNotEmpty).join('\n');
    }

    return jsonEncode([
      for (final key in [
        'cycle',
        'iqaNumber',
        'scheduleStart',
        'scheduleEnd',
        'criteria',
        'procedureReference',
        'secretaryId'
      ])
        data.text(key),
      data.text('auditType').isEmpty ? 'regular_full' : data.text('auditType'),
      bullets('objectives', 'objectiveItems'),
      bullets('scope', 'scopeItems'),
      if (initial)
        {
          ...original.strings('campusIds'),
          if (original.text('campusId').isNotEmpty) original.text('campusId')
        }.toList()
      else
        campuses.toList(),
      initial ? original.strings('unitIds') : units.toList(),
      initial ? original.strings('referenceRevisionIds') : refs.toList(),
      initial ? original.records('scheduleEntries') : sessions,
      initial ? original.records('teamMembers') : members.values.toList(),
      data.strings('organizationGroupIds'),
      data['selectAllUnits'] == true,
      initial
          ? original.object('supportingAttachment').text('filename')
          : attachment,
    ]);
  }

  Future<void> _leave() async {
    if (busy || _confirmingExit) return;
    if (file != null || _fields() != (_savedFields ?? _fields(initial: true))) {
      _confirmingExit = true;
      FocusScope.of(context).unfocus();
      final choice = await showBlurredDialog<_ExitPlan>(
          context,
          (ctx) => Dialog(
              insetPadding:
                  const EdgeInsets.symmetric(horizontal: 24, vertical: 20),
              constraints: const BoxConstraints(maxWidth: 380),
              backgroundColor: Colors.white,
              shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(24)),
              child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(20, 24, 20, 12),
                  child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        const Center(
                            child: CircleAvatar(
                                radius: 24,
                                backgroundColor: Color(0xffedf3fc),
                                child: Icon(Icons.edit_note_rounded,
                                    color: AppColors.ustpNavy, size: 28))),
                        const SizedBox(height: 14),
                        const Text('Leave this audit plan?',
                            textAlign: TextAlign.center,
                            style: TextStyle(
                                fontSize: 20,
                                fontWeight: FontWeight.w700,
                                letterSpacing: -.4,
                                color: AppColors.ustpNavy)),
                        const SizedBox(height: 8),
                        Text(
                            id == null
                                ? 'Save a draft before leaving or you’ll lose your progress.'
                                : 'Save your changes before leaving or you’ll lose edits made since the last save.',
                            textAlign: TextAlign.center,
                            style: caption.copyWith(fontSize: 15)),
                        const SizedBox(height: 20),
                        FilledButton(
                            style: secondary.copyWith(
                                backgroundColor: const WidgetStatePropertyAll(
                                    AppColors.ustpNavy),
                                foregroundColor:
                                    const WidgetStatePropertyAll(Colors.white)),
                            onPressed: () => Navigator.pop(ctx, _ExitPlan.save),
                            child: const Text('Save draft and leave')),
                        const SizedBox(height: 8),
                        FilledButton.tonal(
                            style: secondary,
                            onPressed: () => Navigator.pop(ctx),
                            child: const Text('Keep editing')),
                        TextButton(
                            style: TextButton.styleFrom(
                                foregroundColor: const Color(0xffb42318)),
                            onPressed: () =>
                                Navigator.pop(ctx, _ExitPlan.discard),
                            child: const Text('Leave without saving')),
                      ]))));
      _confirmingExit = false;
      if (!mounted || choice == null) return;
      if (choice == _ExitPlan.save) {
        await persist(false);
        return;
      }
    }
    if (mounted) Navigator.pop(context, saved ? 'Draft saved.' : null);
  }

  void fail(String message) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  List<String> _items(String key) => draft
      .text(key)
      .split('\n')
      .map((s) => s.trim())
      .where((s) => s.isNotEmpty)
      .toList();

  Map<String, String> _validate(String? mode) {
    if (mode == null) return {};
    final submit = mode == 'submit';
    final dates = submit || mode == 'session';
    final issues = <String, String>{};
    if (submit && draft.text('cycle').isEmpty)
      issues['cycle'] = 'Enter the audit title.';
    if (submit && draft.text('iqaNumber').isEmpty)
      issues['iqaNumber'] = 'Enter the IQA number.';
    if (preparer.isEmpty && mode != 'session')
      issues['preparer'] = 'No preparing ATL found. Reload the plan.';
    if (campuses.isEmpty) {
      issues['campus'] = 'Select a campus.';
    } else if (units.isEmpty) {
      issues['unit'] = 'Select at least one covered unit.';
    }
    if (dates && start.isEmpty) {
      issues['scheduleStart'] = 'Select a start date.';
    } else if (start.isNotEmpty &&
        (DateTime.tryParse(start) == null ||
            (submit &&
                r.earliestStart.isNotEmpty &&
                start.compareTo(r.earliestStart) < 0))) {
      issues['scheduleStart'] = 'Choose a valid future date.';
    }
    if (dates && end.isEmpty) {
      issues['scheduleEnd'] = 'Select an end date.';
    } else if (end.isNotEmpty &&
        (DateTime.tryParse(end) == null || end.compareTo(start) < 0)) {
      issues['scheduleEnd'] = 'Choose a date on or after the start date.';
    }
    if (mode == 'session') return issues;
    for (final key in ['objectives', 'scope']) {
      final items = _items(key);
      if (submit && items.isEmpty) {
        issues[key] = key == 'objectives'
            ? 'Add at least one objective.'
            : 'Add at least one scope item.';
      } else if (items.length > 25) {
        issues[key] = 'Keep this list to 25 items.';
      } else if (items.any((item) => item.length > 1000)) {
        issues[key] = 'Keep each item to 1,000 characters.';
      } else if (items.join('\n').length > 3000) {
        issues[key] = 'Shorten this list to 3,000 characters.';
      }
    }
    if (submit) {
      if (draft.text('criteria').isEmpty)
        issues['criteria'] = 'Enter the audit criteria.';
      final procedure = draft.text('procedureReference');
      if (procedure.isEmpty) {
        issues['procedureReference'] =
            'Enter the independence procedure code or reference.';
      } else if (procedure.runes.length < 5 ||
          !RegExp(r'\p{L}', unicode: true).hasMatch(procedure) ||
          const {
            'none',
            'na',
            'notapplicable',
            'nil',
            'null',
            'tbd',
            'tobeconfirmed',
            'unknown',
            'pending',
            'test',
            'placeholder'
          }.contains(
              procedure.toLowerCase().replaceAll(RegExp('[^a-z0-9]'), ''))) {
        issues['procedureReference'] =
            'Use a real procedure reference with at least 5 characters, including a letter.';
      }
    }
    final audits = sessions.where((s) => s.text('type') == 'audit_session');
    if (audits.any((s) => !units.contains(s.text('unitId')))) {
      issues['sessions'] =
          'Restore the covered unit or remove the session outside your coverage.';
    } else if (submit && audits.isEmpty) {
      issues['sessions'] = 'Add at least one audit session.';
    }
    if (submit && file == null && attachment.isEmpty)
      issues['attachment'] = 'Scan or attach a supporting copy.';
    return issues;
  }

  bool _check(String mode) {
    FocusScope.of(context).unfocus();
    final issues = _validate(mode);
    setState(() {
      if (mode != 'session' || _validation != 'submit') _validation = mode;
    });
    if (issues.isEmpty) return true;
    final first = issues.keys.first;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final target = _anchors[first]?.currentContext;
      if (target != null)
        Scrollable.ensureVisible(target,
            alignment: .18,
            curve: Curves.easeOutCubic,
            duration: MediaQuery.disableAnimationsOf(context)
                ? Duration.zero
                : const Duration(milliseconds: 260));
    });
    return false;
  }

  void _edit(String key, String value) {
    draft[key] = value;
    if (_validation != null && _issues[key] != _validate(_validation)[key])
      setState(() {});
  }

  Widget _checked(String key, Widget child) {
    final message = _issues[key];
    return Column(
        key: _anchors.putIfAbsent(key, () => GlobalKey()),
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          child,
          if (message != null)
            Padding(
                padding: const EdgeInsets.only(top: 5, bottom: 4),
                child: Semantics(
                    liveRegion: true,
                    child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Icon(Icons.error_outline_rounded,
                              size: 17, color: _warning),
                          const SizedBox(width: 6),
                          Expanded(
                              child: Text(message,
                                  style: const TextStyle(
                                      color: _warning,
                                      fontSize: 13,
                                      height: 1.35,
                                      fontWeight: FontWeight.w500)))
                        ])))
        ]);
  }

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

  List<String> get extensions => r.attachmentPolicy
      .strings('extensions')
      .map((s) => s.toLowerCase())
      .toList();
  int get maxBytes => (r.attachmentPolicy['maxKilobytes'] ?? 20480) * 1024;
  bool accepts(String ext) => extensions.isEmpty || extensions.contains(ext);

  Future<void> previewCopy() async {
    final pending = file;
    final planId = id;
    if (pending != null) {
      await previewBytes(context, pending.readAsBytes, uploadId, pending.name);
    } else if (planId != null) {
      await previewBytes(context, () => widget.repo.supportingCopy(planId),
          'plan-$planId-$version', attachment);
    }
  }

  Future<void> chooseCopy({bool scan = false}) async {
    if (busy) return;
    setState(() {
      busy = true;
    });
    try {
      final PlatformFile f;
      if (scan) {
        final pages = <Uint8List>[];
        var total = 0;
        await for (final page in scanPages(context)) {
          if (!mounted) return;
          total += page.length;
          if (total > maxBytes)
            throw const FormatException(
                'Scan exceeds the attachment limit. Try fewer pages.');
          pages.add(page);
        }
        if (!mounted || pages.isEmpty) return;
        final ext = pages.length == 1 && accepts('png') ? 'png' : 'pdf';
        if (!accepts(ext))
          throw const FormatException(
              'Only a single page can be attached as PNG.');
        f = await buildScannedDocument(pages,
            'Audit-plan-${DateFormat("yyyyMMdd-HHmmss").format(DateTime.now())}.$ext');
      } else {
        final picked = await FilePicker.pickFiles(
            type: extensions.isEmpty ? FileType.any : FileType.custom,
            allowedExtensions: extensions.isEmpty ? null : extensions);
        if (!mounted || picked.isEmpty) return;
        f = picked.single;
      }
      if (!mounted) return;
      final size = f.lengthSync() ?? 0;
      if (size == 0 || size > maxBytes)
        throw const FormatException(
            'Choose a nonempty file within the size limit.');
      file = f;
      uploadId = _planUuid();
    } on FormatException catch (ex) {
      if (mounted) fail(ex.message);
    } catch (_) {
      if (mounted)
        fail(scan
            ? 'Could not scan the document. Try again or attach a file.'
            : 'Could not read the selected document.');
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> session() async {
    if (!_check('session')) return;
    setState(() {
      busy = true;
    });
    try {
      final team = await widget.repo.team(coverage);
      if (!mounted) return;
      setState(() => busy = false);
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
              team.records('auditors'),
              {
                for (final ref in r.references.entries)
                  if (ref.key.isNotEmpty &&
                      ref.value.text('referenceKind').toLowerCase() == 'dpm')
                    ref.key: ref.value
              }));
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
    if (busy || !_check(submit ? 'submit' : 'draft')) return;
    for (final key in ['objectives', 'scope']) {
      final items = _items(key);
      draft[key] = items.join('\n');
      draft[key == 'objectives' ? 'objectiveItems' : 'scopeItems'] = items;
    }
    if (submit) {
      final yes = await showBlurredDialog<bool>(
          context,
          (ctx) => AlertDialog.adaptive(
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
    });
    try {
      final payload = <String, dynamic>{
        ...draft,
        ...coverage,
        'preparationSchema': 2,
        'auditType': draft.text('auditType').isEmpty
            ? 'regular_full'
            : draft['auditType'],
        'referenceRevisionIds': {...refs, ...linkedIds}.toList(),
        'teamMembers': members.values.toList(),
        'scheduleEntries': sessions,
        'reviewerIds': original.strings('reviewerIds').isEmpty
            ? [preparer]
            : original.strings('reviewerIds'),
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
      _savedFields = _fields();
      if (file != null) {
        final uploaded = await widget.repo.attach(
            id!, version, uploadId, file!.name, await file!.readAsBytes());
        version = uploaded['version'];
        attachment = file!.name;
        file = null;
        _savedFields = _fields();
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

  static const caption =
      TextStyle(color: Color(0xff52647e), fontSize: 13, height: 1.4);
  final secondary = FilledButton.styleFrom(
      backgroundColor: const Color(0xffedf3fc),
      foregroundColor: AppColors.ustpNavy,
      minimumSize: const Size(0, 46),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(13)));

  Widget section(String title, IconData icon) => Padding(
      padding: const EdgeInsets.only(bottom: 5),
      child: Row(children: [
        Container(
            padding: const EdgeInsets.all(7),
            decoration: BoxDecoration(
                color: const Color(0xffedf3fc),
                borderRadius: BorderRadius.circular(10)),
            child: Icon(icon, size: 19, color: AppColors.ustpNavy)),
        const SizedBox(width: 10),
        Expanded(child: _Heading(title))
      ]));

  Widget dateTile(String key, String label) {
    final day = DateTime.tryParse(draft.text(key));
    return Material(
        color: AppColors.ustpLight,
        borderRadius: BorderRadius.circular(12),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
            onTap: () => chooseDate(key),
            child: Padding(
                padding: const EdgeInsets.all(12),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(children: [
                        Expanded(child: Text(label, style: caption)),
                        const Icon(Icons.calendar_today_outlined,
                            size: 16, color: AppColors.ustpNavy)
                      ]),
                      const SizedBox(height: 4),
                      Text(
                          day == null
                              ? 'Select date'
                              : DateFormat.yMMMd().format(day),
                          style: const TextStyle(
                              color: AppColors.ustpNavy,
                              fontSize: 14,
                              fontWeight: FontWeight.w600))
                    ]))));
  }

  late final lists = {
    for (final key in ['objectives', 'scope'])
      key: [
        for (final line in draft.text(key).split('\n'))
          TextEditingController(text: line)
      ]
  };

  @override
  void dispose() {
    for (final rows in lists.values) {
      for (final row in rows) {
        row.dispose();
      }
    }
    super.dispose();
  }

  Widget bullets(String key, String title, String item, String hint) {
    final rows = lists[key]!;
    void sync() => _edit(key, rows.map((c) => c.text).join('\n'));
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Text(title,
          style: const TextStyle(
              fontWeight: FontWeight.w600,
              fontSize: 15,
              color: AppColors.ustpDark)),
      for (final row in rows)
        Padding(
            key: ObjectKey(row),
            padding: const EdgeInsets.only(top: 6),
            child: TextFormField(
                key: ValueKey('$key-${rows.indexOf(row)}'),
                controller: row,
                textInputAction: TextInputAction.done,
                minLines: 1,
                maxLines: null,
                maxLength: 1000,
                textCapitalization: TextCapitalization.sentences,
                style: const TextStyle(fontSize: 15, height: 1.4),
                decoration: InputDecoration(
                    prefixIcon: const Icon(Icons.circle,
                        size: 7, color: AppColors.ustpNavy),
                    prefixIconConstraints: const BoxConstraints(minWidth: 29),
                    hintText: hint,
                    hintMaxLines: 2,
                    counterText: '',
                    contentPadding: const EdgeInsets.symmetric(
                        vertical: 13, horizontal: 12),
                    suffixIcon: rows.length == 1
                        ? null
                        : IconButton(
                            tooltip: 'Remove $item ${rows.indexOf(row) + 1}',
                            icon: const Icon(Icons.remove_circle_outline,
                                size: 20),
                            onPressed: () => setState(() {
                                  rows.remove(row);
                                  row.dispose();
                                  sync();
                                }))),
                onChanged: (_) => sync())),
      if (rows.length < 25)
        Align(
            alignment: Alignment.centerLeft,
            child: TextButton.icon(
                style: TextButton.styleFrom(
                    padding: const EdgeInsets.symmetric(horizontal: 4)),
                onPressed: () =>
                    setState(() => rows.add(TextEditingController())),
                icon: const Icon(Icons.add_circle_outline, size: 18),
                label: Text('Add $item')))
    ]);
  }

  Widget input(String key, String label, {int lines = 1, int limit = 3000}) =>
      TextFormField(
          key: ValueKey(key),
          initialValue: draft.text(key),
          style: const TextStyle(
              fontSize: 15, height: 1.4, color: AppColors.ustpDark),
          minLines: lines,
          maxLines: lines == 1 ? 1 : 6,
          maxLength: limit,
          decoration: InputDecoration(
              labelStyle:
                  const TextStyle(fontSize: 15, color: Color(0xff52647e)),
              labelText: label,
              counterText: '',
              alignLabelWithHint: true),
          onChanged: (v) => _edit(key, v));
  Widget coverageGroup({required bool campus}) {
    final choices = campus ? r.campuses : available;
    final selected = campus ? campuses : units;
    final remaining =
        choices.keys.where((id) => !selected.contains(id)).toList();
    final label = campus ? 'Campus' : 'Covered unit';
    final title = selected.length <= 1
        ? label
        : campus
            ? 'Campuses'
            : 'Covered units';
    final action = selected.isEmpty
        ? (campus ? 'Select campus' : 'Select unit')
        : (campus ? 'Add another campus' : 'Add another unit');
    String campusName(String id) => campus || campuses.length < 2
        ? ''
        : r.campuses[r.unitCampuses[id]] ?? '';
    Widget name(String id) => Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(choices[id] ?? id,
                  style: const TextStyle(
                      fontSize: 15,
                      height: 1.35,
                      fontWeight: FontWeight.w500,
                      color: AppColors.ustpDark)),
              if (campusName(id).isNotEmpty)
                Text(campusName(id), style: caption)
            ]);
    Future<void> pick() async {
      var filter = '';
      final choice = await showModalBottomSheet<String>(
          context: context,
          useSafeArea: true,
          isScrollControlled: true,
          showDragHandle: true,
          backgroundColor: Colors.white,
          sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
              ? AnimationStyle.noAnimation
              : null,
          builder: (ctx) => StatefulBuilder(builder: (ctx, update) {
                final options = remaining
                    .where((id) => '${choices[id]} ${campusName(id)}'
                        .toLowerCase()
                        .contains(filter))
                    .toList();
                return Padding(
                    padding: EdgeInsets.only(
                        bottom: MediaQuery.viewInsetsOf(ctx).bottom),
                    child: ConstrainedBox(
                        constraints: BoxConstraints(
                            maxHeight: MediaQuery.sizeOf(ctx).height * .65),
                        child: Column(
                            mainAxisSize: MainAxisSize.min,
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              Padding(
                                  padding:
                                      const EdgeInsets.fromLTRB(20, 0, 8, 8),
                                  child: Row(children: [
                                    Expanded(
                                        child: _Heading(action, large: true)),
                                    IconButton(
                                        tooltip: 'Close',
                                        icon: const Icon(Icons.close_rounded),
                                        onPressed: () => Navigator.pop(ctx))
                                  ])),
                              if (remaining.length > 6)
                                Padding(
                                    padding:
                                        const EdgeInsets.fromLTRB(16, 0, 16, 8),
                                    child: TextField(
                                        decoration: InputDecoration(
                                            prefixIcon: const Icon(
                                                Icons.search_rounded),
                                            hintText: campus
                                                ? 'Search campuses'
                                                : 'Search units'),
                                        onChanged: (value) => update(() =>
                                            filter =
                                                value.trim().toLowerCase()))),
                              Flexible(
                                  child: ListView.separated(
                                      shrinkWrap: true,
                                      padding:
                                          const EdgeInsets.only(bottom: 16),
                                      keyboardDismissBehavior:
                                          ScrollViewKeyboardDismissBehavior
                                              .onDrag,
                                      itemCount:
                                          options.isEmpty ? 1 : options.length,
                                      separatorBuilder: (_, __) =>
                                          const Divider(
                                              height: 1,
                                              indent: 20,
                                              endIndent: 20),
                                      itemBuilder: (_, index) {
                                        if (options.isEmpty)
                                          return const ListTile(
                                              title: Text('No matches found.'));
                                        final id = options[index];
                                        return ListTile(
                                            contentPadding:
                                                const EdgeInsets.symmetric(
                                                    horizontal: 20),
                                            title: name(id),
                                            trailing: const Icon(
                                                Icons
                                                    .add_circle_outline_rounded,
                                                color: AppColors.ustpNavy,
                                                size: 21),
                                            onTap: () =>
                                                Navigator.pop(ctx, id));
                                      }))
                            ])));
              }));
      if (!mounted || choice == null) return;
      setState(() {
        selected.add(choice);
        coverageChanged();
      });
    }

    return Padding(
        padding: const EdgeInsets.only(bottom: 6),
        child:
            Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Row(children: [
            Expanded(
                child: Text(title,
                    style: const TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w600,
                        color: AppColors.ustpDark))),
            if (selected.length > 1)
              Text('${selected.length} selected', style: caption)
          ]),
          const SizedBox(height: 6),
          Material(
              color: AppColors.ustpLight,
              borderRadius: BorderRadius.circular(12),
              clipBehavior: Clip.antiAlias,
              child: Column(children: [
                for (final id in selected) ...[
                  if (id != selected.first)
                    const Divider(height: 1, indent: 12, endIndent: 12),
                  Padding(
                      padding: const EdgeInsets.only(left: 12),
                      child: Row(children: [
                        const Icon(Icons.check_circle_rounded,
                            size: 18, color: AppColors.ustpNavy),
                        const SizedBox(width: 9),
                        Expanded(
                            child: Padding(
                                padding:
                                    const EdgeInsets.symmetric(vertical: 12),
                                child: name(id))),
                        IconButton(
                            tooltip: 'Remove ${choices[id] ?? id}',
                            icon: const Icon(Icons.close_rounded,
                                size: 19, color: AppColors.ustpMuted),
                            onPressed: () => setState(() {
                                  selected.remove(id);
                                  coverageChanged();
                                }))
                      ]))
                ],
                if (remaining.isNotEmpty) ...[
                  if (selected.isNotEmpty)
                    const Divider(height: 1, indent: 12, endIndent: 12),
                  InkWell(
                      key: ValueKey('$label-${selected.length}'),
                      onTap: pick,
                      child: Padding(
                          padding: const EdgeInsets.symmetric(
                              horizontal: 12, vertical: 14),
                          child: Row(children: [
                            Icon(
                                selected.isEmpty
                                    ? (campus
                                        ? Icons.account_balance_outlined
                                        : Icons.apartment_rounded)
                                    : Icons.add_circle_outline_rounded,
                                size: 19,
                                color: AppColors.ustpNavy),
                            const SizedBox(width: 8),
                            Expanded(
                                child: Text(action,
                                    style: const TextStyle(
                                        color: AppColors.ustpNavy,
                                        fontSize: 14,
                                        fontWeight: FontWeight.w600))),
                            if (selected.isEmpty)
                              const Icon(Icons.keyboard_arrow_down_rounded,
                                  color: AppColors.ustpNavy, size: 20)
                          ])))
                ] else if (selected.isEmpty)
                  Padding(
                      padding: const EdgeInsets.all(12),
                      child: Text(
                          campus
                              ? 'No campuses available.'
                              : 'No units available for this coverage.',
                          style: caption))
              ]))
        ]));
  }

  Set<String> sessionIds(PlanJson entry) => {
        for (final mapping in [
          entry,
          ...entry.records('additionalUnitMappings')
        ]) ...[
          ...mapping.strings('controlledRevisionIds'),
          ...mapping.strings('standardRevisionIds')
        ]
      };

  Set<String> get linkedIds => sessions.expand(sessionIds).toSet();
  late final documents = {
    for (final ref in original.records('referenceRevisions'))
      ref.text('revisionId'): ref,
    ...r.references,
  };

  Widget extraReferences() {
    final linked = linkedIds;
    final extra = refs.difference(linked);
    final choices = {
      for (final ref in r.references.entries)
        if (!refs.contains(ref.key) && !linked.contains(ref.key))
          ref.key: ref.value
    };
    return _Surface(children: [
      section('Additional references', Icons.library_books_outlined),
      const Text(
          'Session DPMs are included automatically. Add other documents here if needed.',
          style: caption),
      for (final key in extra)
        Material(
            color: AppColors.ustpLight,
            borderRadius: BorderRadius.circular(12),
            child: Padding(
                padding: const EdgeInsets.only(left: 12),
                child: Row(children: [
                  Expanded(
                      child: Padding(
                          padding: const EdgeInsets.symmetric(vertical: 12),
                          child: _DocumentLabel(
                              documents[key] ?? {'title': key}))),
                  IconButton(
                      tooltip: 'Remove ${documents[key]?.text("title") ?? key}',
                      onPressed: () => setState(() => refs.remove(key)),
                      icon: const Icon(Icons.close_rounded,
                          size: 19, color: AppColors.ustpMuted))
                ]))),
      if (choices.isNotEmpty)
        FilledButton.tonalIcon(
            style: secondary,
            icon: const Icon(Icons.add),
            label: const Text('Add reference'),
            onPressed: () async {
              final id =
                  await _pickReference(context, choices, 'Add reference');
              if (mounted && id != null) setState(() => refs.add(id));
            })
    ]);
  }

  void removeSession(PlanJson e) => setState(() {
        sessions.remove(e);
        final used = {
          for (final item in sessions) ...[
            ...item.strings('auditorIds'),
            for (final mapping in item.records('additionalUnitMappings'))
              ...mapping.strings('auditorIds')
          ]
        };
        for (final auditor in e.strings('auditorIds')) {
          if (!used.contains(auditor) &&
              draft.text('secretaryId') != auditor &&
              !original
                  .records('teamMembers')
                  .any((m) => m.text('auditorId') == auditor)) {
            members.remove(auditor);
          }
        }
      });

  Widget sessionCard(PlanJson entry) {
    final ids = sessionIds(entry);
    final process = entry.text('processArea');
    final meeting = entry.text('meetingTitle');
    final date = _date(entry.text('date'), 'MMM d, yyyy');
    final time = _timeRange(entry);
    final isAudit = entry.text('type') == 'audit_session';
    final showProcess = process.isNotEmpty &&
        !ids.any((key) =>
            documents[key] != null && _reference(documents[key]!) == process);
    Widget field(String label, String value) =>
        Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label, style: caption),
          const SizedBox(height: 2),
          Text(value,
              style: const TextStyle(
                  fontSize: 15,
                  height: 1.3,
                  color: AppColors.ustpDark,
                  fontWeight: FontWeight.w500))
        ]);
    return Container(
        padding: const EdgeInsets.fromLTRB(14, 4, 14, 14),
        decoration: BoxDecoration(
            color: AppColors.ustpLight,
            borderRadius: BorderRadius.circular(14)),
        child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              Row(children: [
                const Icon(Icons.schedule_rounded,
                    size: 19, color: AppColors.ustpNavy),
                const SizedBox(width: 8),
                Expanded(
                    child: Wrap(spacing: 10, runSpacing: 2, children: [
                  Text(date.isEmpty ? 'Date not set' : date,
                      style: const TextStyle(
                          fontSize: 15,
                          fontWeight: FontWeight.w700,
                          color: AppColors.ustpNavy)),
                  if (time.isNotEmpty)
                    Text(time,
                        style: const TextStyle(
                            fontSize: 15,
                            color: AppColors.ustpNavy,
                            fontWeight: FontWeight.w600))
                ])),
                IconButton(
                    tooltip: 'Remove session',
                    icon: const Icon(Icons.close_rounded,
                        size: 20, color: AppColors.ustpMuted),
                    onPressed: () => removeSession(entry))
              ]),
              if (meeting.isNotEmpty || showProcess || !isAudit)
                _Heading(meeting.isNotEmpty
                    ? meeting
                    : showProcess
                        ? process
                        : entry.text('type') == 'break'
                            ? 'Break'
                            : 'Meeting'),
              for (final mapping in [
                entry,
                ...entry.records('additionalUnitMappings')
              ]) ...[
                if (mapping.text('unitId').isNotEmpty)
                  field(
                      'Covered unit',
                      r.units[mapping.text('unitId')] ??
                          mapping.text('unitId')),
                if (mapping.strings('auditorIds').isNotEmpty)
                  field(
                      mapping.strings('auditorIds').length > 1
                          ? 'Auditors'
                          : 'Auditor',
                      _names(mapping.strings('auditorIds'), r.auditors)),
              ],
              if (ids.isNotEmpty)
                const Divider(height: 1, color: Color(0xffdce3ec)),
              for (final key in ids)
                _DocumentLabel(documents[key] ?? {'title': key})
            ]));
  }

  void coverageChanged() {
    units.removeWhere((id) => !available.containsKey(id));
    draft['organizationGroupIds'] = <String>[];
    draft['selectAllUnits'] = false;
    attachment = '';
  }

  @override
  Widget build(BuildContext context) {
    _issues = _validate(_validation);
    return PopScope(
        canPop: false,
        onPopInvokedWithResult: (popped, _) {
          if (!popped) _leave();
        },
        child: Scaffold(
            backgroundColor: AppColors.ustpLight,
            appBar: AppBar(
                centerTitle: true,
                backgroundColor: AppColors.ustpNavy,
                foregroundColor: Colors.white,
                title: Text(id == null ? 'Prepare plan' : 'Edit draft',
                    style: const TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.w600,
                        letterSpacing: -.3))),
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
                            section('Plan details', Icons.assignment_outlined),
                            _checked('cycle',
                                input('cycle', 'Audit title', limit: 200)),
                            _checked('iqaNumber',
                                input('iqaNumber', 'IQA number', limit: 100)),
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
                            _checked(
                                'preparer',
                                Row(children: [
                                  const Icon(Icons.person_outline_rounded,
                                      size: 20, color: AppColors.ustpMuted),
                                  const SizedBox(width: 6),
                                  const Text('Preparing ATL', style: caption),
                                  const SizedBox(width: 8),
                                  Expanded(
                                      child: Text(r.preparer.text('name'),
                                          textAlign: TextAlign.end,
                                          style: const TextStyle(
                                              fontSize: 14,
                                              fontWeight: FontWeight.w600)))
                                ]))
                          ]),
                          _Surface(children: [
                            section('Coverage', Icons.location_on_outlined),
                            _checked('campus', coverageGroup(campus: true)),
                            if (campuses.isNotEmpty)
                              _checked('unit', coverageGroup(campus: false)),
                            Row(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Expanded(
                                      child: _checked(
                                          'scheduleStart',
                                          dateTile(
                                              'scheduleStart', 'Start date'))),
                                  const SizedBox(width: 10),
                                  Expanded(
                                      child: _checked('scheduleEnd',
                                          dateTile('scheduleEnd', 'End date')))
                                ])
                          ]),
                          _Surface(children: [
                            section(
                                'Scope and criteria', Icons.checklist_rounded),
                            _checked(
                                'objectives',
                                bullets('objectives', 'Objectives', 'objective',
                                    'What should the audit verify?')),
                            _checked(
                                'scope',
                                bullets('scope', 'Audit scope', 'scope item',
                                    'Which process or area?')),
                            _checked('criteria',
                                input('criteria', 'Audit criteria', lines: 2)),
                            _checked(
                                'procedureReference',
                                input('procedureReference',
                                    'Independence procedure reference',
                                    lines: 2, limit: 1000)),
                          ]),
                          _Surface(children: [
                            _checked(
                                'sessions',
                                section('Audit schedule',
                                    Icons.event_note_rounded)),
                            if (sessions.isEmpty &&
                                !_issues.containsKey('sessions'))
                              Text(
                                  units.isEmpty || start.isEmpty || end.isEmpty
                                      ? 'Select a covered unit and dates to schedule a session.'
                                      : 'Add the first session and assign an auditor.',
                                  style: caption),
                            for (final e in sessions) sessionCard(e),
                            FilledButton.tonalIcon(
                                style: secondary,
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
                          if (refs.difference(linkedIds).isNotEmpty ||
                              r.references.keys
                                  .any((key) => !linkedIds.contains(key)))
                            extraReferences(),
                          _Surface(children: [
                            _checked(
                                'attachment',
                                section('Supporting copy',
                                    Icons.file_copy_outlined)),
                            if (file != null || attachment.isNotEmpty)
                              Material(
                                  color: AppColors.ustpLight,
                                  borderRadius: BorderRadius.circular(12),
                                  clipBehavior: Clip.antiAlias,
                                  child: Row(children: [
                                    Expanded(
                                        child: InkWell(
                                            onTap: previewCopy,
                                            child: Padding(
                                                padding:
                                                    const EdgeInsets.all(12),
                                                child: Row(children: [
                                                  const Icon(
                                                      Icons
                                                          .description_outlined,
                                                      color:
                                                          AppColors.ustpNavy),
                                                  const SizedBox(width: 10),
                                                  Expanded(
                                                      child: Column(
                                                          crossAxisAlignment:
                                                              CrossAxisAlignment
                                                                  .start,
                                                          children: [
                                                        Text(
                                                            file?.name ??
                                                                attachment,
                                                            style: const TextStyle(
                                                                fontWeight:
                                                                    FontWeight
                                                                        .w600,
                                                                fontSize: 14)),
                                                        const SizedBox(
                                                            height: 4),
                                                        const Row(children: [
                                                          Icon(
                                                              Icons
                                                                  .visibility_outlined,
                                                              size: 16,
                                                              color: AppColors
                                                                  .ustpNavy),
                                                          SizedBox(width: 5),
                                                          Flexible(
                                                              child: Text(
                                                                  'Preview file',
                                                                  style: TextStyle(
                                                                      fontSize:
                                                                          13,
                                                                      color: AppColors
                                                                          .ustpNavy,
                                                                      fontWeight:
                                                                          FontWeight
                                                                              .w600)))
                                                        ])
                                                      ]))
                                                ])))),
                                    if (file != null)
                                      IconButton(
                                          tooltip: 'Remove selected file',
                                          icon:
                                              const Icon(Icons.cancel_outlined),
                                          onPressed: () =>
                                              setState(() => file = null))
                                  ])),
                            if (accepts('pdf') || accepts('png'))
                              FilledButton.tonalIcon(
                                  style: secondary,
                                  onPressed: () => chooseCopy(scan: true),
                                  icon: const Icon(
                                      Icons.document_scanner_outlined,
                                      size: 21),
                                  label: const Text('Scan document')),
                            TextButton.icon(
                                onPressed: () => chooseCopy(),
                                icon: const Icon(Icons.attach_file, size: 20),
                                label: Text(
                                    file != null || attachment.isNotEmpty
                                        ? 'Replace file'
                                        : 'Attach file')),
                            Text(
                                [
                                  if (extensions.isNotEmpty)
                                    extensions.join(', ').toUpperCase(),
                                  '${maxBytes ~/ 1048576} MB maximum'
                                ].join(' · '),
                                textAlign: TextAlign.center,
                                style: caption)
                          ])
                        ]))),
            bottomNavigationBar: Material(
                elevation: 10,
                shadowColor: AppColors.ustpNavy.withValues(alpha: .18),
                color: Colors.white,
                child: SafeArea(
                    top: false,
                    child: Padding(
                        padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                        child:
                            Column(mainAxisSize: MainAxisSize.min, children: [
                          if (busy)
                            const LinearProgressIndicator()
                          else
                            Row(children: [
                              Expanded(
                                  child: FilledButton.tonal(
                                      style: secondary,
                                      onPressed: () => persist(false),
                                      child: const Text('Save draft'))),
                              const SizedBox(width: 10),
                              Expanded(
                                  child: FilledButton(
                                      style: FilledButton.styleFrom(
                                          minimumSize: const Size(0, 46),
                                          backgroundColor: AppColors.ustpNavy,
                                          shape: RoundedRectangleBorder(
                                              borderRadius:
                                                  BorderRadius.circular(13))),
                                      onPressed: () => persist(true),
                                      child: const Text('Submit')))
                            ])
                        ]))))));
  }
}

class _DocumentLabel extends StatelessWidget {
  const _DocumentLabel(this.ref);
  final PlanJson ref;
  @override
  Widget build(BuildContext context) {
    final title = ref.text('title');
    final code = ref.text('reference');
    final revision = ref.text('revisionNumber');
    final kind = switch (ref.text('referenceKind').toLowerCase()) {
      'dpm' => 'DPM',
      'standard' => 'Standard',
      _ => 'Reference'
    };
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(
          [
            kind,
            if (code.isNotEmpty && code != title && title.isNotEmpty) code,
            if (revision.isNotEmpty) 'Rev. $revision',
            if (ref.text('revisionKind') == 'working') 'Working draft'
          ].join(' · '),
          style: _PlanEditorState.caption),
      const SizedBox(height: 3),
      Text(
          title.isNotEmpty
              ? title
              : code.isNotEmpty
                  ? code
                  : ref.text('revisionId'),
          style: const TextStyle(
              fontSize: 15,
              height: 1.3,
              fontWeight: FontWeight.w600,
              color: AppColors.ustpNavy))
    ]);
  }
}

Future<String?> _pickReference(
    BuildContext context, Map<String, PlanJson> choices, String title) {
  var query = '';
  return showModalBottomSheet<String>(
      context: context,
      useSafeArea: true,
      isScrollControlled: true,
      showDragHandle: true,
      backgroundColor: Colors.white,
      sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
          ? AnimationStyle.noAnimation
          : null,
      builder: (ctx) => StatefulBuilder(builder: (ctx, update) {
            final rows = choices.entries
                .where((e) => _reference(e.value).toLowerCase().contains(query))
                .toList();
            return Padding(
                padding: EdgeInsets.only(
                    bottom: MediaQuery.viewInsetsOf(ctx).bottom),
                child: ConstrainedBox(
                    constraints: BoxConstraints(
                        maxHeight: MediaQuery.sizeOf(ctx).height * .68),
                    child: Column(mainAxisSize: MainAxisSize.min, children: [
                      Padding(
                          padding: const EdgeInsets.fromLTRB(20, 0, 8, 8),
                          child: Row(children: [
                            Expanded(child: _Heading(title, large: true)),
                            IconButton(
                                tooltip: 'Close',
                                icon: const Icon(Icons.close_rounded),
                                onPressed: () => Navigator.pop(ctx))
                          ])),
                      if (choices.length > 6)
                        Padding(
                            padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
                            child: TextField(
                                decoration: const InputDecoration(
                                    prefixIcon: Icon(Icons.search_rounded),
                                    hintText: 'Search by title or code'),
                                onChanged: (v) => update(
                                    () => query = v.trim().toLowerCase()))),
                      Flexible(
                          child: ListView.separated(
                              shrinkWrap: true,
                              keyboardDismissBehavior:
                                  ScrollViewKeyboardDismissBehavior.onDrag,
                              padding: const EdgeInsets.only(bottom: 16),
                              itemCount: rows.isEmpty ? 1 : rows.length,
                              separatorBuilder: (_, __) => const Divider(
                                  height: 1, indent: 20, endIndent: 20),
                              itemBuilder: (_, i) {
                                if (rows.isEmpty)
                                  return const ListTile(
                                      title: Text('No matches found.'));
                                return ListTile(
                                    contentPadding: const EdgeInsets.symmetric(
                                        horizontal: 20, vertical: 4),
                                    title: _DocumentLabel(rows[i].value),
                                    trailing: const Icon(
                                        Icons.add_circle_outline_rounded,
                                        color: AppColors.ustpNavy),
                                    onTap: () =>
                                        Navigator.pop(ctx, rows[i].key));
                              }))
                    ])));
          }));
}

class _NewSession extends StatefulWidget {
  const _NewSession(this.start, this.end, this.units, this.auditors, this.dpms);
  final String start, end;
  final Map<String, String> units;
  final List<PlanJson> auditors;
  final Map<String, PlanJson> dpms;
  @override
  State<_NewSession> createState() => _NewSessionState();
}

class _NewSessionState extends State<_NewSession> {
  late String day = widget.start, unit = widget.units.keys.first;
  String? auditor;
  String? dpm;
  String notes = '', from = '', to = '';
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
                  Material(
                      color: AppColors.ustpLight,
                      borderRadius: BorderRadius.circular(12),
                      clipBehavior: Clip.antiAlias,
                      child: ListTile(
                          title: dpm == null
                              ? Text(widget.dpms.isEmpty
                                  ? 'No DPMs available'
                                  : 'Select a DPM')
                              : _DocumentLabel(widget.dpms[dpm]!),
                          trailing: const Icon(Icons.chevron_right_rounded),
                          onTap: widget.dpms.isEmpty
                              ? null
                              : () async {
                                  final id = await _pickReference(
                                      context, widget.dpms, 'Select a DPM');
                                  if (mounted && id != null)
                                    setState(() => dpm = id);
                                })),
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
                              dpm == null ||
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
                                'processArea': _reference(widget.dpms[dpm]!)
                                    .characters
                                    .take(500)
                                    .toString(),
                                'controlledRevisionIds': [dpm!],
                                'notes': notes
                              }),
                      child: const Text('Add session'))
                ])));
  }
}
