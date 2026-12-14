part of 'audit_plans_screen.dart';

class _PlanDetails extends StatelessWidget {
  const _PlanDetails(
      {required this.plan, required this.register, required this.repository});

  final AuditPlan plan;
  final AuditPlanRegister register;
  final AuditPlanRepository repository;

  @override
  Widget build(BuildContext context) {
    final history = plan.plan.records('history');
    final scrollTabs = MediaQuery.textScalerOf(context).scale(1) > 1.3;
    return DefaultTabController(
      length: 4,
      child: Scaffold(
        backgroundColor: AppColors.ustpLight,
        appBar: AppBar(
          title: const Text('Plan details'),
          actions: [
            if (plan.row['canEdit'] == true &&
                plan.row['inlinePreparation'] == true)
              IconButton(
                  tooltip: 'Edit draft',
                  icon: const Icon(Icons.edit_outlined),
                  onPressed: () => Navigator.pop(context, true))
          ],
          bottom: TabBar(
            labelColor: Colors.white,
            unselectedLabelColor: const Color(0xFFD8E0F0),
            indicatorColor: AppColors.ustpGold,
            isScrollable: scrollTabs,
            tabAlignment: scrollTabs ? TabAlignment.start : TabAlignment.fill,
            labelPadding: const EdgeInsets.symmetric(horizontal: 4),
            tabs: const [
              Tab(text: 'Overview'),
              Tab(
                  height: 52,
                  child: Text('Audit Schedule', textAlign: TextAlign.center)),
              Tab(text: 'Assignments'),
              Tab(text: 'History'),
            ],
          ),
        ),
        body: TabBarView(
          children: [
            _PlanOverview(
                plan: plan, register: register, repository: repository),
            _PlanSchedule(plan: plan, register: register),
            if (register.canViewAssignments)
              _AssignmentRegister(repository: repository, planId: plan.id)
            else
              const Center(
                  child: Padding(
                      padding: EdgeInsets.all(24),
                      child: Text(
                          'Viewing assignments requires plan approval permission.'))),
            _DetailList(children: [
              _Surface(children: [
                const _Heading('Plan history'),
                if (history.isEmpty)
                  const Text('No decisions or revisions recorded yet.')
                else
                  HistoryTimeline(events: [
                    for (final event in history)
                      CarHistoryEvent(
                        title: _planAction(event.text('decision')),
                        actor: event.text('actorName'),
                        date:
                            event.text('at').isEmpty ? null : event.text('at'),
                        remarks: event.text('remarks'),
                        current: false,
                        completed: true,
                      ),
                  ]),
              ]),
              Builder(
                  builder: (context) => TextButton.icon(
                        onPressed: () =>
                            DefaultTabController.of(context).animateTo(2),
                        icon: const Icon(Icons.history_rounded),
                        label: const Text('Browse assignment history'),
                      )),
            ]),
          ],
        ),
      ),
    );
  }
}

class _PlanOverview extends StatelessWidget {
  const _PlanOverview(
      {required this.plan, required this.register, required this.repository});

  final AuditPlanRepository repository;

  final AuditPlan plan;
  final AuditPlanRegister register;

  @override
  Widget build(BuildContext context) {
    final header = plan.header;
    final campuses = header.strings('campusIds');
    final fallbackCampus = header.text('campusId');
    final clusters = header
        .object('iqaContext')
        .object('unitMemberships')
        .values
        .whereType<PlanJson>()
        .map((value) => [
              value.text('clusterName'),
              _humanize(value.text('verificationStatus'))
            ].where((text) => text.isNotEmpty).join(' · '))
        .where((value) => value.isNotEmpty)
        .toSet();
    final attachment = plan.row.object('attachment').text('filename');
    final evidence = plan.row.records('authorizationEvidence');
    final refs = header.records('referenceRevisions');
    String items(String field, String legacy) {
      final values = header.strings(field);
      return values.isEmpty
          ? header.text(legacy)
          : values
              .asMap()
              .entries
              .map((item) => '${item.key + 1}. ${item.value}')
              .join('\n');
    }

    return _DetailList(children: [
      _Heading(plan.title, large: true),
      if (plan.reference.isNotEmpty) Text(plan.reference),
      Align(alignment: Alignment.centerLeft, child: _Status(plan)),
      if (plan.row.text('legacyWarning').isNotEmpty)
        Text(plan.row.text('legacyWarning')),
      _Surface(children: [
        const _Heading('Plan overview'),
        _Fact('IQA no.', plan.iqa),
        _Fact('Schedule', _schedule(plan)),
        _Fact(
            'Supporting copy',
            attachment.isEmpty
                ? 'No supporting copy recorded'
                : '$attachment · Unverified'),
        _Fact('Independence procedure', header.text('procedureReference')),
      ]),
      _Surface(children: [
        const _Heading('Coverage & team'),
        _Fact(
            'Campuses',
            _names(
                campuses.isNotEmpty
                    ? campuses
                    : [if (fallbackCampus.isNotEmpty) fallbackCampus],
                register.campuses)),
        _Fact('IQA Cluster snapshot', clusters.join('\n')),
        _Fact('Covered units', _names(plan.unitIds, register.units)),
        _Fact('Authorized Audit Team Leaders',
            _names(header.strings('reviewerIds'), register.reviewers)),
      ]),
      _Surface(children: [
        const _Heading('Objectives & scope'),
        _Fact('Objectives', items('objectiveItems', 'objectives')),
        _Fact('Scope', items('scopeItems', 'scope')),
      ]),
      _Surface(children: [
        const _Heading('Criteria & references'),
        _Fact('Criteria', header.text('criteria')),
        if (refs.isEmpty)
          const _Fact('Controlled-reference revisions', 'None selected'),
        for (final ref in refs) _Fact('Controlled reference', _reference(ref)),
      ]),
      _Surface(children: [
        const _Heading('External authorization evidence'),
        if (plan.plan.text('version').isNotEmpty)
          _Fact('Plan version', plan.plan.text('version')),
        if (evidence.isEmpty)
          const Text(
              'No authorization evidence has been recorded for this plan.'),
        for (final entry in evidence) ...[
          const Divider(),
          _Fact(
              'Authorization reference', entry.text('authorizationReference')),
          if (entry.text('evidenceTitle').isNotEmpty)
            Text(entry.text('evidenceTitle')),
          Text(entry['matchesCurrentSnapshot'] != true
              ? 'Historical — does not match current plan'
              : entry.text('verificationStatus') == 'verified'
                  ? 'Verified'
                  : 'Recorded — verification pending'),
          _Fact('Plan version', entry.text('planVersion')),
          _Fact('Issuer', entry.text('issuerName')),
          _Fact('Authorization date', _date(entry.text('authorizationDate'))),
        ],
        if (plan.row.text('publicationBlocker').isNotEmpty)
          Text(plan.row.text('publicationBlocker')),
      ]),
      if (plan.status == 'submitted' &&
          ['canPublish', 'canAttachEvidence', 'canDecide', 'canApprove']
              .any((key) => plan.row[key] == true))
        _ReviewActions(
            plan: plan, repository: repository, today: register.today),
      if (['canEdit', 'canRevise', 'canExport']
          .any((flag) => plan.row[flag] == true))
        OutlinedButton.icon(
          onPressed: () => openAdminPortal(
              context, '/audit-plans?plan=${Uri.encodeComponent(plan.id)}'),
          icon: const Icon(Icons.open_in_new_rounded),
          label: const Text('More plan tools on web'),
        ),
    ]);
  }
}

String _reference(PlanJson ref) {
  final reference = ref.text('reference');
  final title = ref.text('title');
  final revision = ref.text('revisionNumber');
  return [
    if (reference.isNotEmpty) reference,
    if (title.isNotEmpty && title != reference) title,
    if (revision.isNotEmpty) 'Revision $revision' else ref.text('revisionId'),
  ].where((text) => text.isNotEmpty).join(' · ');
}

class _PlanSchedule extends StatelessWidget {
  const _PlanSchedule({required this.plan, required this.register});

  final AuditPlan plan;
  final AuditPlanRegister register;

  @override
  Widget build(BuildContext context) {
    final entries = plan.header.records('scheduleEntries');
    final grouped = <String, List<PlanJson>>{};
    for (final entry in entries) {
      (grouped[entry.text('date')] ??= []).add(entry);
    }
    final dates = grouped.keys.toList()..sort();
    final people = {...register.reviewers, ...register.auditors};
    final secretaries = {
      for (final entry in plan.header.records('dailySecretaries'))
        entry.text('date'): entry.text('userId'),
    };
    final secretary = plan.header.text('secretaryId');
    final references = {
      ...register.references,
      for (final ref in plan.header.records('referenceRevisions'))
        ref.text('revisionId'): ref,
    };
    return _DetailList(children: [
      const _Heading('Audit Schedule', large: true),
      if (_schedule(plan).isNotEmpty) Text(_schedule(plan)),
      if (secretary.isNotEmpty && secretaries.isEmpty)
        _Fact('Secretary', _names([secretary], people)),
      if (dates.isEmpty)
        const Text('No schedule sessions were recorded for this plan.'),
      for (final date in dates) ...[
        _Heading(date.isEmpty
            ? 'Date not recorded'
            : _date(date, 'EEEE, MMM d, yyyy')),
        if (secretaries[date]?.isNotEmpty == true)
          _Fact('Secretary', _names([secretaries[date]!], people)),
        for (final session
            in (grouped[date]!
              ..sort((a, b) =>
                  a.text('startTime').compareTo(b.text('startTime')))))
          _SessionCard(
              session: session,
              units: register.units,
              people: people,
              references: references),
      ],
    ]);
  }
}

class _SessionCard extends StatelessWidget {
  const _SessionCard(
      {required this.session,
      required this.units,
      required this.people,
      required this.references});

  final PlanJson session;
  final Map<String, String> units;
  final Map<String, String> people;
  final Map<String, PlanJson> references;

  @override
  Widget build(BuildContext context) {
    final isAudit = session.text('type') == 'audit_session';
    final mappings = [session, ...session.records('additionalUnitMappings')];
    final unitIds = mappings
        .map((item) => item.text('unitId'))
        .where((id) => id.isNotEmpty)
        .toSet();
    final auditorIds =
        mappings.expand((item) => item.strings('auditorIds')).toSet();
    final refIds = [
      ...session.strings('controlledRevisionIds'),
      ...session.strings('standardRevisionIds')
    ].toSet();
    final name = [
      session.text('meetingTitle'),
      session.text('processArea'),
      if (!isAudit) session.text('participantNotes'),
      if (isAudit)
        'Audit session'
      else if (session.text('type') == 'break')
        (session.text('startTime') == '12:00' ? 'Lunch Break' : 'Break')
      else
        'Meeting',
    ].firstWhere((value) => value.isNotEmpty);
    return _Surface(children: [
      Text(_timeRange(session), style: Theme.of(context).textTheme.labelLarge),
      _Heading(name),
      if (unitIds.isNotEmpty) _Fact('Covered units', _names(unitIds, units)),
      if (auditorIds.isNotEmpty) _Fact('Auditors', _names(auditorIds, people)),
      if (session.text('referenceStandards').isNotEmpty)
        _Fact('Reference standards', session.text('referenceStandards')),
      if (refIds.isNotEmpty)
        _Fact(
            'Controlled references',
            refIds
                .map((id) =>
                    references[id] == null ? id : _reference(references[id]!))
                .join('\n')),
      if (session.strings('participantGroups').isNotEmpty)
        _Fact('Participants',
            session.strings('participantGroups').map(_humanize).join(', ')),
      if (session.text('participantNotes').isNotEmpty &&
          session.text('participantNotes') != name)
        Text(session.text('participantNotes')),
    ]);
  }
}

String _timeRange(PlanJson row) => [row.text('startTime'), row.text('endTime')]
    .where((s) => s.isNotEmpty)
    .join('–');

class _HistoricalAssignments extends StatelessWidget {
  const _HistoricalAssignments({required this.repository});

  final AuditPlanRepository repository;

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: AppColors.ustpLight,
        appBar: AppBar(title: const Text('Historical assignments')),
        body: _AssignmentRegister(repository: repository),
      );
}

const _assignmentStatuses = {
  '': 'All statuses',
  'draft': 'Draft / preparing',
  'ready': 'In progress',
  'in_progress': 'In progress (recorded)',
  'submitted': 'Submitted',
  'returned': 'Returned',
  'accepted': 'Accepted / completed',
  'completed': 'Completed',
  'cancelled': 'Cancelled',
  'revoked': 'Revoked',
};

class _AssignmentRegister extends StatefulWidget {
  const _AssignmentRegister({required this.repository, this.planId});

  final AuditPlanRepository repository;
  final String? planId;

  @override
  State<_AssignmentRegister> createState() => _AssignmentRegisterState();
}

class _AssignmentRegisterState extends State<_AssignmentRegister>
    with AutomaticKeepAliveClientMixin {
  late var _assignments = _request(1);
  CancelToken? _requestToken;
  String _query = '';
  Map<String, String> _filters = const {};
  int _page = 1;

  @override
  bool get wantKeepAlive => true;

  @override
  void dispose() {
    _requestToken?.cancel();
    super.dispose();
  }

  Future<AuditAssignmentPage> _request(int page) {
    _requestToken?.cancel();
    final token = CancelToken();
    _requestToken = token;
    return widget.repository.getAssignments(
      planId: widget.planId,
      page: page,
      filters: {..._filters, if (_query.isNotEmpty) 'search': _query},
      cancelToken: token,
    );
  }

  Future<void> _load(int page) async {
    final next = _request(page);
    setState(() {
      _page = page;
      _assignments = next;
    });
    await next.then<void>((_) {}, onError: (Object _) {});
  }

  Future<void> _filter(AuditAssignmentPage page) async {
    final filters = await _showFilters(context, _filters, [
      (key: 'status', label: 'Status', choices: _assignmentStatuses),
      (
        key: 'departmentId',
        label: 'Department / office',
        choices: {'': 'All units', ...page.units}
      ),
      (
        key: 'auditorId',
        label: 'Assigned auditor',
        choices: {'': 'All auditors', ...page.auditors}
      ),
      (
        key: 'sort',
        label: 'Sort by',
        choices: const {
          '': 'Earliest scheduled first',
          'schedule_desc': 'Latest scheduled first'
        }
      ),
    ]);
    if (!mounted || filters == null) return;
    _filters = filters;
    _load(1);
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    final historical = widget.planId == null;
    return FutureBuilder<AuditAssignmentPage>(
      future: _assignments,
      builder: (context, snapshot) {
        final page = snapshot.data;
        return RefreshIndicator.adaptive(
          onRefresh: () => _load(_page),
          child: _DetailList(children: [
            if (!historical) const _Heading('Assignments', large: true),
            Text(historical
                ? 'Read-only records without a recorded plan relationship.'
                : 'Assignments from published plan versions.'),
            if (snapshot.connectionState == ConnectionState.waiting)
              const LinearProgressIndicator(
                  semanticsLabel: 'Loading audit assignments'),
            if (snapshot.hasError)
              _LoadFailure(error: snapshot.error!, retry: () => _load(_page)),
            if (page != null) ...[
              _Counts({
                'Total records': page.count('total'),
                'Assigned auditors': page.count('auditors'),
                'Departments / offices': page.count('departments'),
                'Preparing': page.count('draft'),
                'In progress': page.count('ready') + page.count('in_progress'),
                'Submitted': page.count('submitted'),
                'Completed': page.count('accepted') + page.count('completed'),
              }),
              RegisterSearch(
                label: 'Search assignments',
                onSearch: (value) {
                  _query = value.trim();
                  _load(1);
                },
                onFilter: () => _filter(page),
                filtered: _filters.values.any((value) => value.isNotEmpty),
              ),
              if (page.assignments.isEmpty)
                Text(switch ((
                  historical,
                  page.count('total'),
                  page.hasPublishedAssignments
                )) {
                  (true, _, _) =>
                    'No historical assignments match your search or filters.',
                  (_, 0, false) => 'No published assignments yet.',
                  (_, 0, true) =>
                    'No retained assignments are available within your current authorized scope.',
                  _ => 'No assignments match your search or filters.',
                }),
              for (final assignment in page.assignments)
                _AssignmentCard(assignment, historical: historical),
              if (page.total > 0)
                _Pagination(
                    page: page.page,
                    lastPage: page.lastPage,
                    total: page.total,
                    onChange: _load),
            ],
          ]),
        );
      },
    );
  }
}

class _AssignmentCard extends StatelessWidget {
  const _AssignmentCard(this.row, {required this.historical});

  final PlanJson row;
  final bool historical;

  @override
  Widget build(BuildContext context) {
    final code = row.text('code');
    final title = row.text('title');
    final history = row.records('history');
    return _Surface(children: [
      _Heading(code.isEmpty ? title : code),
      if (code.isNotEmpty && title.isNotEmpty && code != title) Text(title),
      Text(row.text('statusLabel'),
          style: const TextStyle(
              color: AppColors.ustpNavy, fontWeight: FontWeight.w600)),
      _Fact('Assigned auditor', row.text('auditor')),
      _Fact('Department / office', row.text('department')),
      _Fact('Process', row.text('process')),
      _Fact(
          'Schedule',
          [_date(row.text('schedule')), _timeRange(row)]
              .where((value) => value.isNotEmpty)
              .join(' · ')),
      _Fact('Scope', row.text('scope')),
      _Fact('Criteria', row.text('criteria')),
      if (!historical)
        _Fact(
            'Published plan version / session',
            [
              if (row.text('planVersion').isNotEmpty)
                row.text('planVersion')
              else
                'Historical version not recorded',
              if (row.text('scheduleEntryId').isNotEmpty)
                row.text('scheduleEntryId')
              else
                'Session not recorded',
            ].join(' · ')),
      if (row.text('changeRestriction').isNotEmpty)
        Text(row.text('changeRestriction'),
            style: Theme.of(context).textTheme.bodySmall),
      ExpansionTile(
        tilePadding: EdgeInsets.zero,
        shape: const Border(),
        collapsedShape: const Border(),
        iconColor: AppColors.ustpNavy,
        collapsedIconColor: AppColors.ustpNavy,
        expansionAnimationStyle: MediaQuery.disableAnimationsOf(context)
            ? AnimationStyle.noAnimation
            : null,
        leading: const Icon(Icons.history_rounded, color: AppColors.ustpNavy),
        title: const _Heading('Assignment history'),
        expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (history.isEmpty) const Text('No assignment events recorded.'),
          if (history.isNotEmpty)
            HistoryTimeline(events: [
              for (final event in history)
                CarHistoryEvent(
                  title: assignmentActionLabel(event.text('action')),
                  actor: event.text('actor'),
                  date: event.text('at').isEmpty ? null : event.text('at'),
                  remarks: event.text('notes'),
                  completed: true,
                  current: false,
                ),
            ]),
        ],
      ),
    ]);
  }
}

String _planAction(String decision) {
  final label = _humanize(decision.trim());
  return switch (decision) {
    'attached_supporting_copy' => 'Supporting copy attached',
    'removed_supporting_copy' => 'Supporting copy removed',
    'save' => 'Plan saved',
    'submit' => 'Plan submitted',
    'return' => 'Plan returned for revision',
    'approve' => 'Plan approved',
    'reject' => 'Plan rejected',
    'publish' => 'Plan published',
    _ => label.isEmpty
        ? 'Recorded event'
        : label[0].toUpperCase() + label.substring(1),
  };
}

class _DetailList extends StatelessWidget {
  const _DetailList({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => ListView.separated(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: EdgeInsets.fromLTRB(
            16, 16, 16, 20 + MediaQuery.paddingOf(context).bottom),
        itemCount: children.length,
        itemBuilder: (context, index) => children[index],
        separatorBuilder: (context, index) => const SizedBox(height: 12),
      );
}
