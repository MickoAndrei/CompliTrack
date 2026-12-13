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
            body: TabBarView(children: [
              RefreshIndicator.adaptive(
                  onRefresh: _refresh,
                  child: _ReviewList(_checklist(context, detail))),
              _ReviewList(_evidence(context, detail)),
              _ReviewList(_findings(context, detail)),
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
  final status = detail.text('status');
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
      if (status == 'submitted' || status == 'accepted')
        OutlinedButton.icon(
          onPressed: () => _openWebReview(context, detail),
          icon: const Icon(Icons.open_in_new_rounded),
          label: Text(status == 'submitted'
              ? 'Review decision on web'
              : 'Deliberation on web'),
        ),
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

List<Widget> _evidence(BuildContext context, _ReviewData detail) => [
      _title(context, 'Evidence Reviewed'),
      _ReviewCard([
        _title(context, 'Authorized evidence references'),
        if (detail.records('attachments').isEmpty)
          const Text(
              'No linked files are available within your archive permissions.'),
        for (final entry in detail.records('attachments'))
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(entry.text('name')),
            subtitle: Text(entry['canDownload'] == true
                ? 'Open review on web for downloads'
                : 'Download not authorized'),
            trailing: entry['canDownload'] == true
                ? const Icon(Icons.open_in_new_rounded)
                : null,
            onTap: entry['canDownload'] == true
                ? () => _openWebReview(context, detail)
                : null,
          ),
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
          Text(entry.text('status', 'Not recorded').replaceAll('_', ' ')),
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

List<Widget> _findings(BuildContext context, _ReviewData detail) {
  final items =
      detail.records('items').where((item) => item.text('finding').isNotEmpty);
  return [
    _title(context, 'Findings and Corrective Actions'),
    if (items.isEmpty) const Text('No checklist findings recorded.'),
    for (final item in items)
      _ReviewCard([
        _title(context, item.text('question', 'Question not recorded')),
        auditBadge(item["result"], _result(item)),
        Text(item.text('finding')),
      ]),
    Text(
        "${detail.number('linkedCars')} checklist-linked CARs in Corrective Monitoring."),
  ];
}

List<Widget> _history(BuildContext context, _ReviewData detail) => [
      _title(context, 'Submission and Review History'),
      if (detail.records('history').isEmpty)
        const Text('No submission or review history recorded.'),
      for (final event in detail.records('history'))
        _ReviewCard([
          _ReviewExpansion(
              _line(event, ['action', 'date']).replaceAll('_', ' '), [
            _ReviewFact('Actor', event.text('actor', 'Account unavailable')),
            if (event.text('notes').isNotEmpty) Text(event.text('notes')),
            if (event.object('previousAssignment').isNotEmpty) ...[
              _title(context, 'Previous assignment'),
              ..._facts(event.object('previousAssignment'), {
                'title': 'Audit title',
                'schedule': 'Schedule',
                'scope': 'Scope',
                'criteria': 'Criteria',
              }),
            ],
            if (event.records('previousItems').isNotEmpty) ...[
              _title(context, 'Previous evaluation snapshot'),
              for (final item in event.records('previousItems')) ...[
                const Divider(),
                Text(item.text('question', 'Question not recorded')),
                ..._itemText(item),
              ],
            ],
          ]),
        ]),
    ];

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
      Text(row.text('method', label),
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

void _openWebReview(BuildContext context, _ReviewData detail) {
  final query = Uri(queryParameters: {
    'view': 'reviews',
    'status': detail.text('status'),
    'search': detail.text('code'),
  }).query;
  openAdminPortal(context, '/audits?$query');
}
