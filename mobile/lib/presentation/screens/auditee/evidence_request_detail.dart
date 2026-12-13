import '../../../core/services/mobile_telemetry.dart';
import 'package:flutter/material.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/repositories/evidence_repository.dart';
import '../../widgets/audit_dashboard.dart';
import 'evidence_response_form.dart';
import '../auditor/audit_file_preview.dart';
import '../../../data/repositories/compliance_repository.dart';

class EvidenceStatus extends StatelessWidget {
  const EvidenceStatus(this.record, {super.key});
  final EvidenceData record;
  @override
  Widget build(BuildContext context) {
    final (color, icon) = switch (record['status']) {
      'reviewed' => (
          const Color(0xff00745a),
          Icons.check_circle_outline_rounded
        ),
      'response_submitted' => (const Color(0xff205bbc), Icons.send_outlined),
      'needs_information' => (const Color(0xffb33632), Icons.info_outline),
      _ => (const Color(0xff945300), Icons.schedule_rounded),
    };
    return Align(
        alignment: Alignment.centerLeft,
        child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
            decoration: BoxDecoration(
                color: color.withValues(alpha: .08),
                borderRadius: BorderRadius.circular(12)),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Icon(icon, size: 15, color: color),
              const SizedBox(width: 6),
              Flexible(
                  child: Text(record['statusLabel'],
                      style: Theme.of(context).textTheme.labelMedium?.copyWith(
                          color: color, fontWeight: FontWeight.w700))),
            ])));
  }
}

class EvidenceRequestDetail extends StatefulWidget {
  const EvidenceRequestDetail(
      {super.key, required this.record, required this.repository});
  final EvidenceData record;
  final EvidenceRepository repository;
  @override
  State<EvidenceRequestDetail> createState() => _EvidenceRequestDetailState();
}

class _EvidenceRequestDetailState extends State<EvidenceRequestDetail>
    with LiveScreen<EvidenceRequestDetail> {
  @override
  Future<void> refreshVisible() => refreshFuture(() => detail,
      () => widget.repository.detail(widget.record), (next) => detail = next);
  late Future<EvidenceData> detail = widget.repository.detail(widget.record);
  Widget field(String label, String? value) =>
      Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label,
            style: Theme.of(context)
                .textTheme
                .labelMedium
                ?.copyWith(color: const Color(0xff516480))),
        const SizedBox(height: 3),
        Text(value == null || value.isEmpty ? 'Not recorded' : value),
      ]);

  @override
  Widget build(BuildContext context) => Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: AppBar(
          backgroundColor: AppColors.ustpNavy,
          surfaceTintColor: Colors.transparent,
          foregroundColor: Colors.white,
          titleSpacing: 0,
          centerTitle: false,
          title: const Text('Evidence Request',
              style: TextStyle(fontSize: 18, fontWeight: FontWeight.w600))),
      body: SafeArea(
          top: false,
          child: FutureBuilder<EvidenceData>(
              future: detail,
              builder: (context, s) {
                final record = s.data?['record'] ?? widget.record;
                final entry = s.data?['entry'];
                return SingleChildScrollView(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        spacing: 12,
                        children: [
                          DashboardPanel(
                              title: record['auditCode'],
                              child: Column(
                                  crossAxisAlignment:
                                      CrossAxisAlignment.stretch,
                                  spacing: 10,
                                  children: [
                                    Text(record['title'],
                                        style: Theme.of(context)
                                            .textTheme
                                            .titleMedium
                                            ?.copyWith(
                                                fontWeight: FontWeight.bold)),
                                    EvidenceStatus(record),
                                    field(
                                        'Related audit', record['auditTitle']),
                                    field('Department', record['department']),
                                    field('Requesting auditor',
                                        record['auditor']),
                                    field(
                                        'Due date',
                                        record['dueDate'] ??
                                            'No due date specified'),
                                  ])),
                          DashboardPanel(
                              title: 'Evidence requirements',
                              child: Column(
                                  crossAxisAlignment:
                                      CrossAxisAlignment.stretch,
                                  spacing: 10,
                                  children: [
                                    if (record['referenceStandard']
                                            ?.isNotEmpty ==
                                        true)
                                      Text(record['referenceStandard']),
                                    Text(record['description']),
                                    if (entry?['criteria']?.isNotEmpty == true)
                                      field('Applicable criterion',
                                          entry['criteria']),
                                    for (final ref
                                        in entry?['pinnedReferences'] ?? [])
                                      field(ref['title'] ?? 'Pinned reference',
                                          '${ref['reference'] ?? ''} · Revision ${ref['revisionNumber'] ?? 'not recorded'} · ${ref['revisionId']}'),
                                  ])),
                          if (s.hasError)
                            DashboardPanel(
                                child: Column(children: [
                              const Text(
                                  'Could not load the response history.'),
                              TextButton(
                                  onPressed: () => setState(() => detail =
                                      widget.repository.detail(widget.record)),
                                  child: const Text('Retry')),
                            ]))
                          else if (entry == null)
                            const LinearProgressIndicator()
                          else ...[
                            Semantics(
                                header: true,
                                child: Text('Submission history',
                                    style: Theme.of(context)
                                        .textTheme
                                        .titleMedium
                                        ?.copyWith(
                                            color: AppColors.ustpNavy,
                                            fontWeight: FontWeight.w700))),
                            if (entry['responses'].isEmpty)
                              const DashboardPanel(
                                  child: Text('No evidence submitted yet.')),
                            for (final response in entry['responses'])
                              _SubmissionCard(
                                  response: response,
                                  downloadIds:
                                      s.data?['downloadIds'] ?? const []),
                            if (entry['history'].isNotEmpty)
                              RequestStatusHistory(events: entry['history']),
                            if (record['canRespond'] == true)
                              EvidenceResponseForm(
                                  detail: s.data!,
                                  repository: widget.repository)
                            else
                              DashboardPanel(
                                  child: Text(record['status'] == 'reviewed'
                                      ? 'This request is complete. You can still review your responses.'
                                      : 'Responses are read-only during review or when the audit is locked.')),
                          ],
                        ]));
              })));
}

class _SubmissionCard extends StatelessWidget {
  const _SubmissionCard({required this.response, required this.downloadIds});
  final EvidenceData response;
  final List downloadIds;

  static const muted = Color(0xff516480);

  String _date(Object? date) => (date?.toString() ?? 'Date unavailable')
      .replaceFirst(' PHT (UTC+08:00)', ' PHT');

  Widget _field(BuildContext context, String label, String value) =>
      Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label,
            style: Theme.of(context)
                .textTheme
                .labelMedium
                ?.copyWith(color: muted)),
        const SizedBox(height: 3),
        Text(value),
      ]);

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final heading = text.titleSmall
        ?.copyWith(color: AppColors.ustpNavy, fontWeight: FontWeight.w700);
    final caption = text.bodySmall?.copyWith(color: muted);
    final method = response['method'];
    final archive = response['archiveId'];
    final revision =
        response['documentRevisionNumber']?.toString().trim() ?? '';
    final revisionId = response['documentRevisionId']?.toString().trim() ?? '';
    final reference = response['reference']?.toString().trim() ?? '';
    final notes = response['notes']?.toString().trim() ?? '';
    final icon = switch (method) {
      'physical-original' => Icons.description_outlined,
      'interview-process' => Icons.forum_outlined,
      'digital-reference' => Icons.link_rounded,
      _ => Icons.attach_file_rounded,
    };
    return DashboardPanel(
        child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        Row(children: [
          CircleAvatar(
              radius: 18,
              backgroundColor: const Color(0xffeaf1ff),
              child: Icon(icon, size: 20, color: AppColors.ustpNavy)),
          const SizedBox(width: 10),
          Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                Text(evidenceMethods[method] ?? 'Evidence response',
                    style: heading),
                const SizedBox(height: 3),
                Text('Submitted ${_date(response['date'])}', style: caption),
              ])),
        ]),
        if (reference.isNotEmpty) _field(context, 'Reference', reference),
        if (notes.isNotEmpty) _field(context, 'Submission notes', notes),
        if (response['availability'] != null)
          _field(
              context,
              'Original',
              response['availability'] == 'available'
                  ? 'Available for inspection'
                  : 'Inspection to be arranged'),
        if (revisionId.isNotEmpty)
          ExpansionTile(
            tilePadding: EdgeInsets.zero,
            shape: const Border(),
            collapsedShape: const Border(),
            minTileHeight: 44,
            expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
            title: Text(
                revision.isEmpty
                    ? 'Document details'
                    : 'Document revision $revision',
                style: heading),
            children: [
              Text('Revision ID', style: caption),
              SelectableText(revisionId, style: text.bodyMedium),
            ],
          )
        else if (revision.isNotEmpty)
          _field(context, 'Document revision', revision),
        if (archive is String &&
            archive.isNotEmpty &&
            downloadIds.contains(archive))
          OutlinedButton.icon(
              icon: const Icon(Icons.visibility_outlined, size: 20),
              label: const Text('View evidence file'),
              style: OutlinedButton.styleFrom(
                  foregroundColor: AppColors.ustpNavy,
                  minimumSize: const Size(0, 48),
                  side: const BorderSide(color: Color(0xffbac9df))),
              onPressed: () => previewFile(
                  context, ComplianceRepository(), archive, 'Evidence')),
        if (response['review'] case final Map review)
          Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                  color: const Color(0xfff1f5fb),
                  borderRadius: BorderRadius.circular(12)),
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(children: [
                      const Icon(Icons.chat_bubble_outline_rounded,
                          size: 17, color: AppColors.ustpNavy),
                      const SizedBox(width: 7),
                      Expanded(child: Text('Auditor feedback', style: heading)),
                    ]),
                    const SizedBox(height: 6),
                    Text(
                        review['feedback']?.toString().trim().isNotEmpty == true
                            ? review['feedback']
                            : 'No feedback recorded'),
                    if (review['signature'] case final String signature) ...[
                      const SizedBox(height: 10),
                      _field(
                          context,
                          'Signature verification',
                          switch (signature) {
                            'missing-incomplete' => 'Missing or incomplete',
                            'not-verified' => 'Not verified',
                            'not-required' => 'Not required',
                            'verified' => 'Verified',
                            _ => signature.replaceAll('-', ' '),
                          }),
                    ],
                    const SizedBox(height: 8),
                    Text('Reviewed ${_date(review['date'])}', style: caption),
                  ])),
      ],
    ));
  }
}

class RequestStatusHistory extends StatelessWidget {
  const RequestStatusHistory({super.key, required this.events});
  final List events;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return DashboardPanel(
        child: ExpansionTile(
      tilePadding: EdgeInsets.zero,
      childrenPadding: const EdgeInsets.only(top: 8, bottom: 4),
      shape: const Border(),
      collapsedShape: const Border(),
      iconColor: AppColors.ustpNavy,
      collapsedIconColor: AppColors.ustpMuted,
      title: Text('Request status history',
          style: text.titleSmall?.copyWith(
              color: AppColors.ustpNavy, fontWeight: FontWeight.w700)),
      children: [
        for (var i = 0; i < events.length; i++)
          _HistoryStep(
              label: events[i]['label'],
              date: events[i]['date'],
              latest: i == events.length - 1),
      ],
    ));
  }
}

class _HistoryStep extends StatelessWidget {
  const _HistoryStep(
      {required this.label, required this.date, required this.latest});
  final String label, date;
  final bool latest;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    const muted = Color(0xff516480);
    return Semantics(
        container: true,
        child: Stack(children: [
          if (!latest)
            const Positioned(
                left: 9,
                top: 18,
                bottom: 0,
                width: 2,
                child: ColoredBox(color: Color(0xffdce5f0))),
          Positioned(
              left: 0,
              top: 0,
              child: Icon(
                  latest
                      ? Icons.check_circle_rounded
                      : Icons.radio_button_checked_rounded,
                  size: 20,
                  color:
                      latest ? AppColors.ustpNavy : const Color(0xff7991ae))),
          Padding(
              padding: EdgeInsets.only(left: 32, bottom: latest ? 0 : 20),
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (latest)
                      Text('Latest update',
                          style: text.labelSmall?.copyWith(
                              color: muted, fontWeight: FontWeight.w600)),
                    SizedBox(
                        width: double.infinity,
                        child: Text(label,
                            style: text.bodyMedium?.copyWith(
                                color: AppColors.ustpNavy,
                                fontWeight: latest
                                    ? FontWeight.w700
                                    : FontWeight.w500))),
                    const SizedBox(height: 4),
                    Text(date.replaceFirst(' PHT (UTC+08:00)', ' PHT'),
                        style: text.bodySmall?.copyWith(color: muted)),
                  ])),
        ]));
  }
}
