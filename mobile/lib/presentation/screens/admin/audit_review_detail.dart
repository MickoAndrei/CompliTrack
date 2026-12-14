part of 'audit_reviews_screen.dart';

class _ReviewDetail extends StatefulWidget {
  const _ReviewDetail({required this.id, required this.repository});
  final String id;
  final AuditReviewRepository repository;

  @override
  State<_ReviewDetail> createState() => _ReviewDetailState();
}

class _ReviewDetailState extends State<_ReviewDetail>
    with LiveScreen<_ReviewDetail> {
  @override
  Future<void> refreshVisible() => refreshFuture(() => _detail,
      () => widget.repository.detail(widget.id), (next) => _detail = next);
  late Future<_ReviewData> _detail = widget.repository.detail(widget.id);

  Future<void> _act(_ReviewData detail, [_ReviewData? item]) async {
    final result = await Navigator.push<String>(
        context,
        MaterialPageRoute(
            fullscreenDialog: true,
            builder: (_) => _ReviewAction(detail, widget.repository, item)));
    if (!mounted || result == null) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(result)));
    await _refresh();
  }

  Future<void> _refresh() async {
    final next = widget.repository.detail(widget.id);
    setState(() {
      _detail = next;
    });
    await next.then<void>((_) {}, onError: (Object _) {});
  }

  @override
  Widget build(BuildContext context) {
    final scrollTabs = MediaQuery.textScalerOf(context).scale(1) > 1.3;
    return FutureBuilder<_ReviewData>(
      future: _detail,
      builder: (context, snapshot) {
        final detail = snapshot.data;
        if (detail == null) {
          return Scaffold(
            appBar: AppBar(title: const Text('Audit Results Review')),
            backgroundColor: AppColors.ustpLight,
            body: _ReviewList([
              if (snapshot.hasError)
                _ReviewError(snapshot.error!, onRetry: _refresh)
              else
                const LinearProgressIndicator(
                    semanticsLabel: 'Loading audit results'),
            ]),
          );
        }
        return DefaultTabController(
          length: 4,
          child: Scaffold(
            backgroundColor: AppColors.ustpLight,
            appBar: AppBar(
              title: const Text('Audit Results Review'),
              bottom: TabBar(
                labelColor: Colors.white,
                unselectedLabelColor: const Color(0xFFD8E0F0),
                indicatorColor: AppColors.ustpGold,
                isScrollable: scrollTabs,
                tabAlignment:
                    scrollTabs ? TabAlignment.start : TabAlignment.fill,
                labelPadding: const EdgeInsets.symmetric(horizontal: 4),
                tabs: const [
                  Tab(text: 'Checklist'),
                  Tab(text: 'Evidence'),
                  Tab(text: 'Findings'),
                  Tab(text: 'History'),
                ],
              ),
            ),
            bottomNavigationBar: ['submitted', 'accepted']
                    .contains(detail.text('status'))
                ? SafeArea(
                    minimum: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                    child: detail.object('snapshot').text('id').isEmpty ||
                            detail['version'] == null
                        ? const Text(
                            'The result version is unavailable. Refresh the checklist before reviewing.')
                        : FilledButton.icon(
                            style: FilledButton.styleFrom(
                                minimumSize: const Size(0, 48),
                                shape: RoundedRectangleBorder(
                                    borderRadius: BorderRadius.circular(14))),
                            onPressed:
                                snapshot.connectionState == ConnectionState.done
                                    ? () => _act(detail)
                                    : null,
                            icon: const Icon(Icons.fact_check_outlined),
                            label: Text(detail['status'] == 'submitted'
                                ? 'Review decision'
                                : 'Deliberation')))
                : null,
            body: TabBarView(children: [
              RefreshIndicator.adaptive(
                  onRefresh: _refresh,
                  child: _ReviewList(_checklist(context, detail))),
              _ReviewList(_evidence(context, detail, widget.repository)),
              _ReviewList(_findings(context, detail, widget.repository,
                  (item) => _act(detail, item))),
              _ReviewList(_history(context, detail)),
            ]),
          ),
        );
      },
    );
  }
}

List<Widget> _checklist(BuildContext context, _ReviewData detail) {
  final progress = detail.object('progress');
  final number = detail.object('snapshot').text('number');

  return [
    _ReviewCard([
      Text(detail.text('code'), style: Theme.of(context).textTheme.labelLarge),
      _title(context, detail.text('department', 'Unit not recorded')),
      Text(detail.text('title')),
      Text(detail.text('statusLabel'),
          style: const TextStyle(fontWeight: FontWeight.w700)),
      _ReviewFact('Assigned auditor', detail.text('auditor')),
      _ReviewFact('Submitted', detail.text('submitted')),
      if (detail['resubmitted'] == true) const Text('Resubmission'),
      _ReviewFact('Scheduled', detail.text('scheduled')),
      _ReviewFact('Submitted result version',
          number.isEmpty ? 'Legacy snapshot unavailable' : '#$number'),
      _ReviewExpansion('Scope, criteria and submission details', [
        _ReviewFact('Scope', detail.text('scope')),
        _ReviewFact('Criteria', detail.text('criteria')),
        if (number.isNotEmpty) ...[
          _ReviewFact(
              'Exact submitted result', detail.object('snapshot').text('id')),
          _ReviewFact('SHA-256', detail.object('snapshot').text('hash')),
        ],
      ]),
    ]),
    _ReviewCard([
      _title(context, 'Review Summary'),
      Text(_evaluated(progress)),
      LinearProgressIndicator(
        value: progress.number('percent').clamp(0, 100) / 100,
        semanticsLabel: 'Checklist progress',
      ),
      AuditCounts(
          progress.number('N'), progress.number('C'), progress.number('O')),
      Text("Linked CARs ${detail.number('linkedCars')}"),
    ]),
    _title(context, 'Checklist Evaluation'),
    if (detail.records('items').isEmpty)
      const Text('No checklist questions recorded.'),
    for (final (index, item) in detail.records('items').indexed)
      _ReviewCard([
        _title(context,
            "${index + 1}. ${item.text('question', 'Question not recorded')}"),
        auditBadge(item["result"], _result(item)),
        if (item.text('revision').isNotEmpty) Text(item.text('revision')),
        _ReviewFact('Reference', item.text('reference')),
        _ReviewFact('Auditor remarks', item.text('remarks')),
        _ReviewFact('Finding', item.text('finding', 'No finding recorded')),
        if (item.object('previous').isNotEmpty)
          _ReviewExpansion('Previously returned evaluation',
              _itemText(item.object('previous'))),
        _ReviewExpansion('Evidence reviews', [
          if (item.records('evidence').isEmpty)
            const Text('No evidence reviews recorded.'),
          for (final entry in item.records('evidence'))
            ..._evidenceEntry(entry, 'Evidence review'),
        ]),
      ]),
  ];
}

List<Widget> _evidence(
        BuildContext context, _ReviewData detail, AuditReviewRepository repo) =>
    [
      _ReviewCard([
        Row(children: [
          Expanded(child: _title(context, 'Evidence files')),
          EvidenceCount(detail.records('attachments').length)
        ]),
        if (detail.records('attachments').isEmpty)
          const Text(
              'No linked files are available within your archive permissions.'),
        Column(children: [
          for (final (index, entry)
              in detail.records('attachments').indexed) ...[
            if (index > 0) EvidenceFileRow.divider,
            EvidenceFileRow(
                name: entry.text('name', entry.text('fileName', 'Evidence')),
                fileName: entry.text('fileName', entry.text('name')),
                open:
                    entry['canDownload'] == true && entry.text('id').isNotEmpty
                        ? () => previewBytes(
                            context,
                            () => repo.files.auditFile(entry.text('id')),
                            entry.text('id'),
                            entry.text('fileName', entry.text('name')),
                            allowSave: true)
                        : null),
          ],
        ]),
      ]),
      _title(context, 'Submitted evidence responses'),
      if (detail.records('evidenceRequests').isEmpty)
        const Text('No evidence requests recorded.'),
      for (final entry in detail.records('evidenceRequests'))
        _ReviewCard([
          _title(
              context,
              entry.text(
                  'title', entry.text('description', 'Evidence request'))),
          EvidenceStatus({
            'status': entry['status'],
            'statusLabel': switch (entry['status']) {
              'reviewed' => 'Reviewed',
              'response_submitted' => 'Response submitted',
              'needs_information' => 'More information requested',
              'requested' => 'Awaiting response',
              _ => entry.text('status', 'Not recorded').replaceAll('_', ' '),
            }
          }),
          if (entry.records('responses').isEmpty)
            const Text('No submitted responses recorded.'),
          for (final response in entry.records('responses')) ...[
            const Divider(),
            ..._evidenceEntry(response, 'Response'),
            if (response.object('review').isNotEmpty) ...[
              _ReviewFact('Evidence review',
                  response.object('review').text('feedback')),
              _ReviewFact('Review signature',
                  response.object('review').text('signature')),
            ],
          ],
        ]),
      _title(context, 'Audit interviews and process notes'),
      if (detail.records('interviews').isEmpty)
        const Text('No interview notes recorded.'),
      for (final entry in detail.records('interviews'))
        _ReviewCard([
          _title(context, entry.text('auditeeName', 'Interview')),
          ..._facts(entry, {
            'process': 'Process',
            'topics': 'Topics',
            'responses': 'Responses',
            'notes': 'Notes',
            'date': 'Date'
          }),
        ]),
    ];

List<Widget> _findings(BuildContext context, _ReviewData detail,
    AuditReviewRepository repo, ValueChanged<_ReviewData> prepare) {
  final items = detail.records('items').where(
      (item) => item.text('finding').isNotEmpty || item['result'] == 'N');
  return [
    _title(context, 'Findings and Corrective Actions'),
    if (items.isEmpty) const Text('No checklist findings recorded.'),
    for (final item in items)
      _ReviewCard([
        _title(context, item.text('question', 'Question not recorded')),
        auditBadge(item["result"], _result(item)),
        Text(item.text('finding', 'No finding recorded')),
        if (detail['status'] == 'accepted' &&
            item['result'] == 'N' &&
            detail.object('snapshot').isNotEmpty) ...[
          if (item.object('car').isNotEmpty)
            ListTile(
                contentPadding: EdgeInsets.zero,
                title:
                    Text(item.object('car').text('code', 'Review CAR Part 1')),
                subtitle: Text(item.object('car').text('label')),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => openReviewCar(
                    context, repo.cars, item.object('car').text('id'))),
          if (item.object('car').isEmpty ||
              item.object('car')['needsOwner'] == true)
            if (detail.object('deliberation').records('decisions').any((d) =>
                d['itemId'] == item['id'] && d['decision'] == 'confirmed'))
              OutlinedButton(
                  onPressed: () => prepare(item),
                  child: const Text('Create or link CAR'))
            else
              const Text(
                  'Confirm this finding in Deliberation and save the draft to assign a CAR.'),
        ],
      ]),
    Text(
        "${detail.number('linkedCars')} checklist-linked CARs in Corrective Monitoring."),
  ];
}

List<Widget> _history(BuildContext context, _ReviewData detail) => [
      _ReviewCard([
        _title(context, 'Submission and Review History'),
        if (detail.records('history').isEmpty)
          const Text('No submission or review history recorded.')
        else
          HistoryTimeline(events: [
            for (final event in detail.records('history'))
              CarHistoryEvent(
                title: assignmentActionLabel(event.text('action')),
                date: null,
                dateLabel: event.text('date', 'Not recorded'),
                actor: event.text('actor', 'Account unavailable'),
                remarks: event.text('notes'),
                current: false,
                completed: true,
                details: event.object('previousAssignment').isEmpty &&
                        event.records('previousItems').isEmpty
                    ? null
                    : _PreviousDetails(event),
              ),
          ]),
      ]),
    ];

class _PreviousDetails extends StatelessWidget {
  const _PreviousDetails(this.event);
  final _ReviewData event;

  @override
  Widget build(BuildContext context) {
    final assignment = event.object('previousAssignment');
    final items = event.records('previousItems');
    final label = assignment.isEmpty
        ? 'Previous evaluation'
        : items.isEmpty
            ? 'Previous assignment'
            : 'Previous details';
    return ExpansionTile(
      tilePadding: EdgeInsets.zero,
      childrenPadding: const EdgeInsets.only(bottom: 4),
      shape: const Border(),
      collapsedShape: const Border(),
      iconColor: AppColors.ustpNavy,
      collapsedIconColor: AppColors.ustpMuted,
      expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
      expansionAnimationStyle: MediaQuery.disableAnimationsOf(context)
          ? AnimationStyle.noAnimation
          : null,
      title: Text(label,
          style: const TextStyle(
              fontSize: 14,
              fontWeight: FontWeight.w600,
              color: AppColors.ustpNavy)),
      children: [
        Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              if (assignment.isNotEmpty)
                _SnapshotSection([
                  if (items.isNotEmpty)
                    const Text('Assignment',
                        style: TextStyle(fontWeight: FontWeight.w600)),
                  ..._facts(assignment, {
                    'title': 'Audit title',
                    'schedule': 'Schedule',
                    'auditorId': 'Auditor ID',
                    'scope': 'Scope',
                    'criteria': 'Criteria'
                  }),
                ]),
              for (final (index, item) in items.indexed)
                _SnapshotSection([
                  Wrap(
                      alignment: WrapAlignment.spaceBetween,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      spacing: 8,
                      runSpacing: 4,
                      children: [
                        Text('Item ${index + 1} of ${items.length}',
                            style: Theme.of(context)
                                .textTheme
                                .labelMedium
                                ?.copyWith(
                                    color: AppColors.ustpMuted,
                                    fontWeight: FontWeight.w600)),
                        auditBadge(
                            _result(item) == 'Pending'
                                ? 'pending'
                                : item['result'],
                            _result(item)),
                      ]),
                  Text(item.text('question', 'Question not recorded'),
                      style: const TextStyle(
                          fontWeight: FontWeight.w600,
                          color: AppColors.ustpDark,
                          height: 1.35)),
                  ..._facts(item, {
                    'reference': 'Reference',
                    'remarks': 'Auditor remarks',
                    'finding': 'Finding'
                  }),
                ]),
            ]),
      ],
    );
  }
}

class _SnapshotSection extends StatelessWidget {
  const _SnapshotSection(this.children);
  final List<Widget> children;
  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
            color: AppColors.ustpLight,
            borderRadius: BorderRadius.circular(13)),
        child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: children),
      );
}

class _ReviewExpansion extends StatelessWidget {
  const _ReviewExpansion(this.title, this.children);
  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => ExpansionTile(
        tilePadding: EdgeInsets.zero,
        expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
        title: Text(title),
        children: [
          Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: children),
        ],
      );
}

List<Widget> _facts(_ReviewData row, Map<String, String> fields) => [
      for (final field in fields.entries)
        if (row.text(field.key).isNotEmpty)
          _ReviewFact(field.value, row.text(field.key)),
    ];

List<Widget> _evidenceEntry(_ReviewData row, String label) => [
      Text(
          evidenceMethods[row.text('method')] ??
              row.text('method', label).replaceAll('-', ' '),
          style: const TextStyle(fontWeight: FontWeight.w600)),
      ..._facts(row, {
        'reference': 'Reference',
        'notes': 'Notes',
        'signature': 'Signature',
        'date': 'Date'
      }),
    ];

List<Widget> _itemText(_ReviewData item) => [
      auditBadge(item["result"], _result(item)),
      ..._facts(item, {'remarks': 'Auditor remarks', 'finding': 'Finding'}),
    ];

String _result(_ReviewData item) => switch (item['result']) {
      'C' => 'Compliant',
      'N' => 'Nonconformity',
      'O' => 'Observation',
      _ => 'Pending',
    };
