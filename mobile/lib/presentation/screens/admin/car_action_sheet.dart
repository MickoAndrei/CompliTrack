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
    FocusScope.of(context).unfocus();
    final yes = await showDialog<bool>(
        context: context,
        builder: (_) => _CarConfirmation(
                title: label,
                reference: d.reference,
                department: d.str('departmentName'),
                returning: decision == 'return',
                action: decision == 'return'
                    ? 'Return'
                    : issue
                        ? 'Confirm'
                        : 'Record',
                details: {
                  if (issue) ...{
                    if (auditee != null)
                      'Responsible auditee': d
                          .rows('part1Auditees')
                          .firstWhere((u) => u.str('id') == auditee)
                          .str('name'),
                    'Classification':
                        classification == 'major' ? 'Major' : 'Minor',
                    'Due date': formatPortalDate(date.text),
                  },
                  if (!issue && !review) ...{
                    'Actual close-out date': formatPortalDate(date.text),
                    'Signed approval reference': approval.text.trim()
                  },
                  if (!issue)
                    (review ? 'ATL review remarks' : 'Closure remarks'):
                        remarks.text.trim(),
                }));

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
        child: Padding(
            padding: EdgeInsets.only(
                bottom: MediaQuery.viewInsetsOf(context).bottom),
            child: SafeArea(
                top: false,
                child: SingleChildScrollView(
                    keyboardDismissBehavior:
                        ScrollViewKeyboardDismissBehavior.onDrag,
                    padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
                    child: AbsorbPointer(
                        absorbing: busy,
                        child: Form(
                            key: form,
                            child: Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  Row(children: [
                                    Expanded(
                                        child: Semantics(
                                            header: true,
                                            child: Text(widget.title,
                                                style: const TextStyle(
                                                    fontSize: 21,
                                                    height: 1.2,
                                                    fontWeight: FontWeight.w700,
                                                    color: _navy)))),
                                    IconButton.filledTonal(
                                        tooltip: 'Cancel',
                                        onPressed: busy
                                            ? null
                                            : () => Navigator.pop(context),
                                        style: IconButton.styleFrom(
                                            backgroundColor:
                                                AppColors.ustpLight,
                                            foregroundColor: _muted,
                                            minimumSize: const Size.square(44)),
                                        icon: const Icon(Icons.close_rounded,
                                            size: 20)),
                                  ]),
                                  const SizedBox(height: 12),
                                  Container(
                                      padding: const EdgeInsets.symmetric(
                                          horizontal: 14, vertical: 12),
                                      decoration: BoxDecoration(
                                          color: const Color(0xffeff4fd),
                                          borderRadius:
                                              BorderRadius.circular(14)),
                                      child: Row(children: [
                                        const Icon(Icons.assignment_outlined,
                                            color: _navy, size: 22),
                                        const SizedBox(width: 12),
                                        Expanded(
                                            child: Column(
                                                crossAxisAlignment:
                                                    CrossAxisAlignment.start,
                                                children: [
                                              Text(d.reference,
                                                  style: const TextStyle(
                                                      color: _navy,
                                                      fontWeight:
                                                          FontWeight.w700,
                                                      fontSize: 15)),
                                              if (d
                                                  .str('departmentName')
                                                  .isNotEmpty) ...[
                                                const SizedBox(height: 3),
                                                Text(d.str('departmentName'),
                                                    style: const TextStyle(
                                                        color: _muted,
                                                        fontSize: 13,
                                                        height: 1.35)),
                                              ]
                                            ]))
                                      ])),
                                  const SizedBox(height: 20),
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
                                  if (!issue) ...[
                                    if (!review) const SizedBox(height: 12),
                                    Text(
                                        review
                                            ? 'ATL review remarks'
                                            : 'Closure remarks',
                                        style: const TextStyle(
                                            color: _navy,
                                            fontSize: 14,
                                            fontWeight: FontWeight.w600)),
                                    const SizedBox(height: 8),
                                    TextFormField(
                                        controller: remarks,
                                        minLines: 3,
                                        maxLines: 6,
                                        maxLength: 5000,
                                        textCapitalization:
                                            TextCapitalization.sentences,
                                        style: const TextStyle(
                                            fontSize: 14,
                                            height: 1.45,
                                            color: AppColors.ustpDark),
                                        autovalidateMode:
                                            AutovalidateMode.onUserInteraction,
                                        decoration: InputDecoration(
                                            filled: true,
                                            fillColor: const Color(0xfff8faff),
                                            hintText: review
                                                ? 'Explain your decision or what needs clarification.'
                                                : 'Describe the closure decision.',
                                            hintMaxLines: 3,
                                            hintStyle: const TextStyle(
                                                color: _muted, fontSize: 14),
                                            helperText: review
                                                ? 'At least 10 characters'
                                                : null,
                                            helperMaxLines: 2,
                                            errorMaxLines: 3,
                                            contentPadding:
                                                const EdgeInsets.all(14),
                                            enabledBorder: _border(
                                                const Color(0xffbdcbe0)),
                                            focusedBorder: _border(_navy),
                                            errorBorder: _border(_red),
                                            focusedErrorBorder: _border(_red)),
                                        validator: (v) => remarks.text
                                                    .trim()
                                                    .runes
                                                    .length <
                                                (review ? 10 : 1)
                                            ? (review
                                                ? 'Enter at least 10 characters.'
                                                : 'Enter closure remarks.')
                                            : null),
                                  ],
                                  if (error != null)
                                    Semantics(
                                        liveRegion: true,
                                        child: Text(error!,
                                            style:
                                                const TextStyle(color: _red))),
                                  const SizedBox(height: 18),
                                  if (busy)
                                    const Center(
                                        child: CircularProgressIndicator
                                            .adaptive())
                                  else ...[
                                    FilledButton(
                                        style: FilledButton.styleFrom(
                                            minimumSize: const Size(0, 50),
                                            backgroundColor: _navy,
                                            foregroundColor: Colors.white),
                                        onPressed: () => submit(
                                            review
                                                ? 'Record ATL concurrence'
                                                : widget.title,
                                            decision: review ? 'concur' : null),
                                        child: Text(
                                            review
                                                ? 'Record ATL concurrence'
                                                : widget.title,
                                            textAlign: TextAlign.center)),
                                    if (review) ...[
                                      const SizedBox(height: 12),
                                      OutlinedButton(
                                          style: OutlinedButton.styleFrom(
                                              minimumSize: const Size(0, 50),
                                              foregroundColor: _navy,
                                              side: const BorderSide(
                                                  color: Color(0xffb6c6df))),
                                          onPressed: () => submit(
                                              'Return for clarification',
                                              decision: 'return'),
                                          child: const Text(
                                              'Return for clarification',
                                              textAlign: TextAlign.center)),
                                    ],
                                  ],
                                ])))))));
  }

  OutlineInputBorder _border(Color color) => OutlineInputBorder(
      borderRadius: BorderRadius.circular(12),
      borderSide: BorderSide(color: color, width: 1.2));
}

class _CarConfirmation extends StatelessWidget {
  const _CarConfirmation(
      {required this.title,
      required this.reference,
      required this.department,
      required this.action,
      required this.returning,
      required this.details});
  final String title, reference, department, action;
  final bool returning;
  final Map<String, String> details;

  @override
  Widget build(BuildContext context) {
    return ReviewConfirmation(
        title: title,
        action: action,
        returning: returning,
        icon: returning ? Icons.undo_rounded : Icons.fact_check_outlined,
        content:
            Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text(reference,
              textAlign: TextAlign.center,
              style: const TextStyle(
                  fontSize: 15, fontWeight: FontWeight.w600, color: _navy)),
          if (department.isNotEmpty)
            Text(department,
                textAlign: TextAlign.center,
                style:
                    const TextStyle(fontSize: 14, color: _muted, height: 1.4)),
          const SizedBox(height: 16),
          Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                  color: AppColors.ustpLight,
                  borderRadius: BorderRadius.circular(14)),
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 10,
                  children: [
                    for (final entry in details.entries)
                      Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          spacing: 4,
                          children: [
                            Text(entry.key,
                                style: const TextStyle(
                                    fontSize: 13,
                                    fontWeight: FontWeight.w600,
                                    color: _muted)),
                            Text(entry.value,
                                style: const TextStyle(
                                    fontSize: 14,
                                    height: 1.4,
                                    color: Color(0xff16243b))),
                          ])
                  ]))
        ]));
  }
}
