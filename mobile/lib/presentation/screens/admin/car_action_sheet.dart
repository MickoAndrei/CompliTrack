part of 'car_register_screen.dart';

class _CarAction extends StatefulWidget {
  const _CarAction(this.data, this.title, this.repo);
  final _Data data;
  final String title;
  final CarRegisterRepository repo;
  @override
  State<_CarAction> createState() => _CarActionState();
}

class _CarActionState extends State<_CarAction> {
  final form = GlobalKey<FormState>();
  final remarks = TextEditingController();
  final approval = TextEditingController();
  final date = TextEditingController();
  bool get issue => widget.data['canIssuePart1'] == true;
  bool get review => widget.data['canConcur'] == true;
  late String classification =
      widget.data.obj('carPart1').str('proposedClassification') == 'major'
          ? 'major'
          : 'minor';
  String? auditee;
  String? error;
  bool busy = false;
  @override
  void dispose() {
    remarks.dispose();
    approval.dispose();
    date.dispose();
    super.dispose();
  }

  Future<void> chooseDate() async {
    final today = DateUtils.dateOnly(
        DateTime.now().toUtc().add(const Duration(hours: 8)));
    final choice = await showDatePicker(
        context: context,
        initialDate: DateTime.tryParse(date.text) ?? today,
        firstDate: issue ? today : DateTime(1900),
        lastDate: issue ? DateTime(9999, 12, 31) : today);
    if (choice != null && mounted)
      date.text = choice.toIso8601String().substring(0, 10);
  }

  Future<void> submit(String label, {String? decision}) async {
    if (busy || !form.currentState!.validate()) return;
    final d = widget.data;
    final yes = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog.adaptive(
                title: Text('$label?'),
                content: Text([
                  d.reference,
                  d.str('departmentName'),
                  if (issue) 'Classification: $classification',
                  if (!review) date.text,
                  if (!issue && !review) approval.text.trim()
                ].join('\n')),
                actions: [
                  TextButton(
                      onPressed: () => Navigator.pop(ctx, false),
                      child: const Text('Cancel')),
                  TextButton(
                      onPressed: () => Navigator.pop(ctx, true),
                      child: const Text('Confirm'))
                ]));
    if (!mounted || yes != true) return;
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final message = await widget.repo.submit(
          d.str('_id'),
          issue
              ? 'issue-part-1'
              : review
                  ? 'concurrence'
                  : 'closure',
          {
            'version': d['recordVersion'],
            if (issue) ...{
              'classification': classification,
              'dueDate': date.text,
              if (auditee != null) 'auditeeId': auditee
            },
            if (!issue) 'remarks': remarks.text.trim(),
            if (review) 'decision': decision,
            if (!issue && !review) ...{
              'closedDate': date.text,
              'approvalReference': approval.text.trim()
            }
          });
      if (mounted) Navigator.pop(context, message);
    } on DioException catch (e) {
      if (!mounted) return;
      final status = e.response?.statusCode;
      if ([403, 404, 409].contains(status)) {
        Navigator.pop(context,
            'This CAR or your access changed. Review the latest details.');
        return;
      }
      final body = e.response?.data;
      setState(() {
        busy = false;
        error = status == 422 && body is _Data
            ? body.str('message', 'Check the required fields.')
            : 'Could not confirm the update. Check the record before retrying.';
      });
    } catch (_) {
      if (mounted)
        setState(() {
          busy = false;
          error =
              'Could not confirm the update. Check the record before retrying.';
        });
    }
  }

  @override
  Widget build(BuildContext context) {
    final d = widget.data;
    final users = d.rows('part1Auditees');
    return PopScope(
        canPop: !busy,
        child: SafeArea(
            child: SingleChildScrollView(
                padding: EdgeInsets.fromLTRB(
                    20, 0, 20, 16 + MediaQuery.viewInsetsOf(context).bottom),
                child: AbsorbPointer(
                    absorbing: busy,
                    child: Form(
                        key: form,
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              DashboardHeading.workspace(widget.title),
                              Padding(
                                  padding:
                                      const EdgeInsets.symmetric(vertical: 12),
                                  child: Text(
                                      '${d.reference} · ${d.str("departmentName")}',
                                      style: const TextStyle(color: _muted))),
                              if (issue) ...[
                                if (d['part1Auditees'] != null) ...[
                                  PickerField<String>(
                                      value: auditee,
                                      decoration: const InputDecoration(
                                          labelText: 'Responsible auditee'),
                                      options: {
                                        for (final u in users)
                                          u.str('id'): u.str('name')
                                      },
                                      onChanged: (v) => auditee = v,
                                      validator: (v) => v == null
                                          ? (users.isEmpty
                                              ? 'No active auditees in this department.'
                                              : 'Select an auditee.')
                                          : null),
                                  const SizedBox(height: 14)
                                ],
                                const Text('Final classification'),
                                const SizedBox(height: 6),
                                SegmentedButton<String>(
                                    segments: const [
                                      ButtonSegment(
                                          value: 'minor',
                                          label: Text('Minor NC')),
                                      ButtonSegment(
                                          value: 'major',
                                          label: Text('Major NC'))
                                    ],
                                    selected: {
                                      classification
                                    },
                                    showSelectedIcon: false,
                                    onSelectionChanged: (v) => setState(
                                        () => classification = v.first)),
                                const SizedBox(height: 14)
                              ],
                              if (!review)
                                TextFormField(
                                    controller: date,
                                    readOnly: true,
                                    onTap: chooseDate,
                                    decoration: InputDecoration(
                                        labelText: issue
                                            ? 'Response due date'
                                            : 'Actual close-out date',
                                        suffixIcon: const Icon(
                                            Icons.calendar_today_outlined)),
                                    validator: (v) => date.text.isEmpty
                                        ? 'Choose a date.'
                                        : null),
                              if (!issue && !review)
                                Padding(
                                    padding: const EdgeInsets.only(top: 14),
                                    child: TextFormField(
                                        controller: approval,
                                        maxLength: 500,
                                        decoration: const InputDecoration(
                                            labelText:
                                                'Signed approval reference'),
                                        validator: (v) => approval.text
                                                .trim()
                                                .isEmpty
                                            ? 'Enter the signed approval reference.'
                                            : null)),
                              if (!issue)
                                Padding(
                                    padding: const EdgeInsets.only(top: 12),
                                    child: TextFormField(
                                        controller: remarks,
                                        minLines: 3,
                                        maxLines: 6,
                                        maxLength: 5000,
                                        decoration: InputDecoration(
                                            labelText: review
                                                ? 'ATL review remarks'
                                                : 'Closure remarks',
                                            alignLabelWithHint: true),
                                        validator: (v) => remarks.text
                                                    .trim()
                                                    .length <
                                                (review ? 10 : 1)
                                            ? (review
                                                ? 'Enter at least 10 characters.'
                                                : 'Enter closure remarks.')
                                            : null)),
                              if (error != null)
                                Semantics(
                                    liveRegion: true,
                                    child: Text(error!,
                                        style: const TextStyle(color: _red))),
                              const SizedBox(height: 12),
                              if (busy)
                                const Center(
                                    child: CircularProgressIndicator.adaptive())
                              else ...[
                                FilledButton(
                                    onPressed: () => submit(
                                        review
                                            ? 'Record ATL concurrence'
                                            : widget.title,
                                        decision: review ? 'concur' : null),
                                    child: Text(review
                                        ? 'Record ATL concurrence'
                                        : widget.title)),
                                if (review)
                                  OutlinedButton(
                                      onPressed: () => submit(
                                          'Return for clarification',
                                          decision: 'return'),
                                      child: const Text(
                                          'Return for clarification')),
                                TextButton(
                                    onPressed: () => Navigator.pop(context),
                                    child: const Text('Cancel'))
                              ]
                            ]))))));
  }
}
