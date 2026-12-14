import '../../widgets/blurred_dialog.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/models/compliance_check_model.dart';
import '../../../data/repositories/compliance_repository.dart';
import 'upload_evidence_screen.dart';

const _fields = {
  'rootCause': 'Root cause',
  'correction': 'Correction / containment',
  'correctiveAction': 'Corrective action',
};
const _implementation = 'Implementation completed';

String _error(Object e) {
  if (e is DioException) {
    if (e.response?.statusCode == 409)
      return 'This CAR changed. Reopen the form to review the latest version.';
    final body = e.response?.data;
    if (e.response?.statusCode == 422 &&
        body is Map &&
        body['message'] is String) return body['message'];
  }
  return 'Could not save this change. Check the CAR status and try again.';
}

class CarActionPanel extends StatefulWidget {
  const CarActionPanel(
      {super.key,
      required this.check,
      required this.repo,
      required this.reload,
      this.showDetails = true});
  final bool showDetails;
  final ComplianceCheckModel check;
  final ComplianceRepository repo;
  final VoidCallback reload;
  @override
  State<CarActionPanel> createState() => _CarActionPanelState();
}

class _CarActionPanelState extends State<CarActionPanel> {
  bool busy = false;

  Future<void> _act() async {
    final c = widget.check;
    final repo = widget.repo;
    ScaffoldMessenger.of(context).hideCurrentSnackBar();
    setState(() => busy = true);
    try {
      String? message;
      if (c.auditeeStage == 'acknowledge') {
        final confirmed = await showBlurredDialog<bool>(
            context,
            (ctx) => AlertDialog(
                  title: const Text('Acknowledge Part 1?'),
                  content: Text(
                      'Confirm receipt of ${c.checkCode}. You can then prepare the corrective action plan.'),
                  actions: [
                    TextButton(
                        onPressed: () => Navigator.pop(ctx),
                        child: const Text('Cancel')),
                    FilledButton(
                        onPressed: () => Navigator.pop(ctx, true),
                        child: const Text('Confirm receipt')),
                  ],
                ));
        if (confirmed != true || !mounted) return;
        message = await repo.auditPost(
            'auditee/finding-details/${c.id}/acknowledge-part-1',
            c.recordVersion, {});
      } else {
        message = await Navigator.push<String>(
            context,
            MaterialPageRoute(
                fullscreenDialog: true, builder: (_) => _PlanEditor(c, repo)));
      }
      if (mounted && message != null) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(message)));
      }
    } catch (e) {
      if (mounted)
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(_error(e))));
    } finally {
      if (mounted) {
        setState(() => busy = false);
        widget.reload();
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = widget.check;
    final stage = c.auditeeStage;
    final returned = c.planReview['decision'] == 'returned';
    final notes = c.planReview['remarks']?.toString().trim() ?? '';
    final title = switch (stage) {
      'acknowledge' => 'Part 1 · Review the finding',
      'plan' => 'Part 2 · Corrective action plan',
      'pending' => 'Awaiting auditor approval',
      'approved' => 'Action plan approved',
      'legacy' => 'Corrective action',
      _ => c.correctiveStatus == 'awaiting_verification'
          ? 'Awaiting verification'
          : 'Corrective action plan',
    };
    if (stage == 'read_only' && c.part2.isEmpty) return const SizedBox.shrink();
    return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (widget.showDetails)
            const Divider(height: 20, color: Color(0xffdce4ef)),
          if (widget.showDetails)
            Text(title,
                style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    color: AppColors.ustpNavy, fontWeight: FontWeight.bold)),
          if (stage == 'acknowledge') ...[
            for (final field in const {
              'criterion': 'Requirement',
              'evidence': 'Objective evidence',
              'finalClassification': 'Classification'
            }.entries)
              if ((c.carPart1[field.key] ?? '').toString().isNotEmpty)
                Text('${field.value}\n${c.carPart1[field.key]}'),
            FilledButton.icon(
                style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
                icon: const Icon(Icons.edit_note),
                onPressed: busy ? null : _act,
                label: const Text('Acknowledge Part 1')),
          ],
          if (c.correctiveStatus == 'returned_for_revision' &&
              c.furtherAction != null)
            _ReviewNote(
                title: 'Further action required',
                message: c.furtherAction!,
                attention: true),
          if (returned || notes.isNotEmpty)
            _ReviewNote(
                title: returned ? 'Revision requested' : 'Auditor comments',
                message: notes,
                attention: returned),
          if (stage == 'pending')
            const Text(
                'The assigned auditor will review your plan. You can attach evidence after approval.'),
          if (widget.showDetails && c.part2.isNotEmpty)
            CarPlanDetails(check: c, expanded: returned),
          if (stage == 'plan' || stage == 'legacy')
            FilledButton.icon(
                style: FilledButton.styleFrom(
                    minimumSize: const Size(0, 48),
                    backgroundColor: AppColors.ustpNavy),
                icon: const Icon(Icons.edit_outlined, size: 19),
                onPressed: busy ? null : _act,
                label: Text(returned
                    ? 'Revise action plan'
                    : c.part2.isEmpty
                        ? 'Prepare action plan'
                        : 'Edit action plan')),
          if (c.canUploadEvidence) ...[
            if (c.linkedArchiveIds.isNotEmpty)
              Text('Linked files · ${c.linkedArchiveIds.length}'),
            if (widget.showDetails)
              const Text(
                  'Attach supporting evidence, then describe the work completed and request verification.'),
            FilledButton.icon(
                style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
                icon: const Icon(Icons.upload_file_outlined),
                label: const Text('Upload evidence'),
                onPressed: busy
                    ? null
                    : () async {
                        await UploadEvidenceScreen.show(context,
                            checkId: c.id,
                            checkCode: c.checkCode,
                            referenceStandard: c.referenceStandard);
                        if (mounted) widget.reload();
                      }),
            OutlinedButton(
                onPressed: busy ? null : _act,
                child: const Text('Request verification')),
          ],
        ]);
  }
}

class _ReviewNote extends StatelessWidget {
  const _ReviewNote(
      {required this.title, required this.message, required this.attention});
  final String title, message;
  final bool attention;

  @override
  Widget build(BuildContext context) {
    final ink = attention ? const Color(0xff874400) : AppColors.ustpNavy;
    return Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
            color:
                attention ? const Color(0xfffff7e5) : const Color(0xffeef5ff),
            borderRadius: BorderRadius.circular(14),
            border: Border.all(
                color: attention
                    ? const Color(0xffffdfa0)
                    : const Color(0xffd6e6ff))),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Icon(
                attention
                    ? Icons.rate_review_outlined
                    : Icons.chat_bubble_outline_rounded,
                size: 19,
                color: ink),
            const SizedBox(width: 8),
            Expanded(
                child: Text(title,
                    style: TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w700,
                        color: ink))),
          ]),
          if (message.isNotEmpty) ...[
            const SizedBox(height: 8),
            if (attention)
              const Text('Auditor comments',
                  style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w500,
                      color: Color(0xff785423))),
            Text(message,
                style: const TextStyle(
                    fontSize: 14, height: 1.45, color: AppColors.ustpDark)),
          ],
        ]));
  }
}

class CarPlanDetails extends StatelessWidget {
  const CarPlanDetails(
      {super.key, required this.check, required this.expanded});
  final ComplianceCheckModel check;
  final bool expanded;

  String _value(String key) {
    final raw = check.part2[key]?.toString().trim() ?? '';
    if (key != 'targetDate') return raw;
    final date = DateTime.tryParse(raw);
    return date == null ? raw : DateFormat.yMMMd().format(date);
  }

  @override
  Widget build(BuildContext context) {
    const outline = RoundedRectangleBorder(
        side: BorderSide(color: Color(0xffdce4ef)),
        borderRadius: BorderRadius.all(Radius.circular(14)));
    return ExpansionTile(
        key: PageStorageKey(
            'plan-details-${check.id}-${check.planReview['decision']}'),
        initiallyExpanded: expanded,
        shape: outline,
        collapsedShape: outline,
        backgroundColor: AppColors.ustpLight,
        collapsedBackgroundColor: AppColors.ustpLight,
        tilePadding: const EdgeInsets.symmetric(horizontal: 12),
        childrenPadding: const EdgeInsets.fromLTRB(12, 0, 12, 14),
        expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
        iconColor: AppColors.ustpNavy,
        collapsedIconColor: AppColors.ustpNavy,
        title: const Row(children: [
          Icon(Icons.assignment_outlined, size: 19, color: AppColors.ustpNavy),
          SizedBox(width: 8),
          Expanded(
              child: Text('Plan details',
                  style: TextStyle(
                      fontSize: 14,
                      fontWeight: FontWeight.w600,
                      color: AppColors.ustpNavy)))
        ]),
        children: [
          const Divider(height: 1, color: Color(0xffdce4ef)),
          for (final field in const {
            ..._fields,
            'targetDate': 'Target date',
            'implementation': _implementation
          }.entries)
            if ((check.part2[field.key]?.toString().trim() ?? '').isNotEmpty)
              Padding(
                  padding: const EdgeInsets.only(top: 10),
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(field.value,
                            style: const TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w500,
                                color: Color(0xff516480))),
                        const SizedBox(height: 2),
                        Text(_value(field.key),
                            style: const TextStyle(
                                fontSize: 14,
                                height: 1.4,
                                color: AppColors.ustpDark)),
                      ])),
        ]);
  }
}

class _PlanEditor extends StatefulWidget {
  const _PlanEditor(this.check, this.repo);
  final ComplianceCheckModel check;
  final ComplianceRepository repo;
  @override
  State<_PlanEditor> createState() => _PlanEditorState();
}

class _PlanEditorState extends State<_PlanEditor> {
  final form = GlobalKey<FormState>();
  final values = <String, dynamic>{};
  bool saving = false;
  String? error;
  bool get implementing => widget.check.canUploadEvidence;
  bool get legacy => widget.check.auditeeStage == 'legacy';
  late final date = TextEditingController(
      text: widget.check.part2['targetDate'] ??
          (widget.check.dueDate == null
              ? ''
              : DateFormat('yyyy-MM-dd').format(widget.check.dueDate!
                  .toUtc()
                  .add(const Duration(hours: 8)))));
  @override
  void dispose() {
    date.dispose();
    super.dispose();
  }

  Future<void> _save(String action) async {
    if (saving || (action != 'draft' && !form.currentState!.validate())) return;
    form.currentState!.save();
    final c = widget.check;
    setState(() {
      saving = true;
      error = null;
    });
    try {
      final message = await widget.repo.auditPost(
          'auditee/finding-details/${c.id}/corrective-action',
          c.recordVersion, {
        'action': action,
        ...values,
        if (!implementing) 'targetDate': date.text.isEmpty ? null : date.text,
      });
      if (mounted) Navigator.pop(context, message);
    } catch (e) {
      if (mounted)
        setState(() {
          saving = false;
          error = _error(e);
        });
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = widget.check;
    final verifying = implementing || legacy;
    return PopScope(
        canPop: !saving,
        child: Scaffold(
            appBar: AppBar(
                title: Text(implementing
                    ? 'Implementation'
                    : 'Corrective action plan')),
            body: SafeArea(
                child: Form(
                    key: form,
                    child: SingleChildScrollView(
                        padding: const EdgeInsets.all(20),
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            spacing: 18,
                            children: [
                              Text(c.checkCode,
                                  style:
                                      Theme.of(context).textTheme.titleMedium),
                              if ((c.planReview['remarks'] ?? '')
                                  .toString()
                                  .isNotEmpty)
                                Text(
                                    'Auditor comments\n${c.planReview['remarks']}'),
                              for (final field in {
                                if (!implementing) ..._fields,
                                if (verifying) 'implementation': _implementation
                              }.entries)
                                TextFormField(
                                    initialValue: c.part2[field.key],
                                    enabled: !saving,
                                    minLines: 3,
                                    maxLines: 8,
                                    maxLength: 5000,
                                    decoration: InputDecoration(
                                        labelText: field.value,
                                        alignLabelWithHint: true,
                                        border: const OutlineInputBorder()),
                                    validator: (v) =>
                                        (v?.trim().runes.length ?? 0) < 5
                                            ? 'Enter at least 5 characters.'
                                            : null,
                                    onSaved: (v) =>
                                        values[field.key] = v!.trim()),
                              if (!implementing)
                                TextFormField(
                                    controller: date,
                                    readOnly: true,
                                    enabled: !saving,
                                    decoration: const InputDecoration(
                                        labelText: 'Target date',
                                        suffixIcon:
                                            Icon(Icons.calendar_today_outlined),
                                        border: OutlineInputBorder()),
                                    validator: (v) => v!.isEmpty
                                        ? 'Choose a target date.'
                                        : null,
                                    onTap: () async {
                                      final chosen = await showDatePicker(
                                          context: context,
                                          initialDate:
                                              DateTime.tryParse(date.text) ??
                                                  DateTime.now(),
                                          firstDate: DateTime(1900),
                                          lastDate: DateTime(2200));
                                      if (chosen != null && mounted)
                                        date.text = DateFormat('yyyy-MM-dd')
                                            .format(chosen);
                                    }),
                              if (error != null)
                                Text(error!,
                                    style: TextStyle(
                                        color: Theme.of(context)
                                            .colorScheme
                                            .error)),
                              FilledButton(
                                  onPressed: saving
                                      ? null
                                      : () => _save(
                                          verifying ? 'submit' : 'submit_plan'),
                                  child: Text(verifying
                                      ? 'Submit for verification'
                                      : 'Submit for approval')),
                              if (!implementing)
                                OutlinedButton(
                                    onPressed:
                                        saving ? null : () => _save('draft'),
                                    child: const Text('Save draft')),
                            ]))))));
  }
}
