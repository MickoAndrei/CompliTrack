import '../../widgets/audit_badge.dart';
import 'audit_forms.dart';
import 'dart:math' as math;
import '../../../core/constants/app_colors.dart';
import 'package:flutter/material.dart';
import '../../widgets/anchored_picker.dart';

const decisions = {
  'N': 'Non-conformance',
  'C': 'Compliant',
  'O': 'Observation'
};
const evidenceMethods = {
  'physical-original': 'Physical original',
  'restricted': 'Restricted evidence',
  'interview-process': 'Interview or process observation',
  'digital': 'Digital document'
};

class AuditItemEditor extends StatefulWidget {
  const AuditItemEditor(
      {super.key,
      required this.action,
      required this.item,
      required this.references});
  final String action;
  final Map<String, dynamic> item;
  final List<Map<String, dynamic>> references;
  @override
  State<AuditItemEditor> createState() => _AuditItemEditorState();
}

class _AuditItemEditorState extends State<AuditItemEditor> {
  final _form = GlobalKey<FormState>();
  final _values = <String, dynamic>{};
  late final _selected = widget.references.length == 1
      ? <String>{widget.references.single['id']}
      : Set<String>.from(widget.item['referenceRevisionIds'] ?? []);
  late String? _decision = widget.item['result'];
  String? _method, _signature;
  bool _missing = false;

  Widget _text(String key, String label, int limit,
          {bool requiredField = false, String? initial}) =>
      TextFormField(
          key: ValueKey(key),
          initialValue: initial,
          maxLength: limit,
          minLines: 2,
          maxLines: 6,
          decoration:
              InputDecoration(labelText: label, alignLabelWithHint: true),
          validator: (value) => requiredField && (value ?? '').trim().isEmpty
              ? 'Enter ${label.toLowerCase()}.'
              : null,
          onSaved: (value) => _values[key] = value?.trim() ?? '');
  @override
  Widget build(BuildContext context) {
    final item = widget.item;
    final evaluation = widget.action == 'evaluate',
        evidence = widget.action == 'evidence';
    final title = switch (widget.action) {
      'evaluate' => 'Evaluate item',
      'evidence' => 'Record evidence',
      'edit' => 'Edit question',
      _ => 'Add checklist'
    };
    final pinned = widget.references.isNotEmpty;
    return Scaffold(
        appBar: AppBar(leading: const CloseButton(), title: Text(title)),
        body: SafeArea(
            child: SingleChildScrollView(
                keyboardDismissBehavior:
                    ScrollViewKeyboardDismissBehavior.onDrag,
                padding: const EdgeInsets.all(16),
                child: Form(
                    key: _form,
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        spacing: 16,
                        children: [
                          if (evaluation || evidence)
                            Text(item['question'] ?? '',
                                style: Theme.of(context).textTheme.titleMedium),
                          if (evaluation) ...[
                            AuditDecisionField(
                                value: _decision,
                                labels: decisions,
                                onChanged: (v) =>
                                    setState(() => _decision = v)),
                            _text('remarks', 'Remarks', 5000,
                                requiredField: true, initial: item['remarks']),
                            if (_decision != 'C')
                              _text('finding', 'Finding', 5000,
                                  requiredField: _decision == 'N',
                                  initial: item['finding']),
                          ] else if (evidence) ...[
                            PickerField<String>(
                                value: _method,
                                options: Map.of(evidenceMethods)
                                  ..remove('digital'),
                                onChanged: (v) => setState(() => _method = v),
                                decoration: const InputDecoration(
                                    labelText: 'Evidence method'),
                                validator: (v) =>
                                    v == null ? 'Select a method.' : null),
                            if (_method == 'physical-original')
                              PickerField<String>(
                                  value: _signature,
                                  options: const {
                                    'verified': 'Verified',
                                    'missing-incomplete':
                                        'Missing or incomplete',
                                    'not-verified': 'Not verified',
                                    'not-required': 'Not required'
                                  },
                                  onChanged: (v) => _signature = v,
                                  decoration: const InputDecoration(
                                      labelText: 'Signature'),
                                  validator: (v) => v == null
                                      ? 'Select a signature status.'
                                      : null),
                            _text('reference', 'Reference', 500),
                            _text('notes', 'Review notes', 5000,
                                requiredField: true),
                          ] else ...[
                            _text('question', 'Question', 2000,
                                requiredField: true, initial: item['question']),
                            _text('criteria', 'Criterion', 1000,
                                requiredField: pinned,
                                initial: item['criteria'] ?? item['reference']),
                            _text('expectedEvidence', 'Expected evidence', 3000,
                                initial: item['expectedEvidence']),
                          ],
                          if (!evaluation && widget.references.length > 1)
                            _RevisionSearch(
                                references: widget.references,
                                selected: _selected,
                                missing: _missing,
                                toggle: (id) => setState(() {
                                      if (!_selected.remove(id))
                                        _selected.add(id);
                                      _missing = false;
                                    })),
                          FilledButton(
                              onPressed: () async {
                                final valid = _form.currentState!.validate();
                                if (!evaluation &&
                                    !evidence &&
                                    pinned &&
                                    _selected.isEmpty) {
                                  setState(() => _missing = true);
                                  return;
                                }
                                if (!valid) return;
                                _form.currentState!.save();
                                final draft = evaluation && _decision == 'N'
                                    ? await draftCar(context, item, _values)
                                    : <String, dynamic>{};
                                if (draft == null || !context.mounted) return;
                                Navigator.pop(context, <String, dynamic>{
                                  ...draft,
                                  ..._values,
                                  if (evaluation) 'result': _decision,
                                  if (evidence) 'method': _method,
                                  if (_method == 'physical-original')
                                    'signature': _signature,
                                  if (!evaluation && (!evidence || pinned))
                                    'referenceRevisionIds': _selected.toList()
                                });
                              },
                              child: Text(evaluation && _decision == 'N'
                                  ? 'Draft CAR'
                                  : 'Save'))
                        ])))));
  }
}

class _RevisionSearch extends StatelessWidget {
  const _RevisionSearch(
      {required this.references,
      required this.selected,
      required this.toggle,
      required this.missing});
  final List<Map<String, dynamic>> references;
  final Set<String> selected;
  final ValueChanged<String> toggle;
  final bool missing;

  @override
  Widget build(BuildContext context) {
    final choices = {
      for (final ref in references) ref['id'] as String: ref['label'] as String
    };
    Iterable<String> matches(String query) => choices.keys.where((id) =>
        choices[id]!.toLowerCase().contains(query.trim().toLowerCase()));
    return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          RawAutocomplete<String>(
              key: ValueKey(selected.length),
              optionsViewOpenDirection: OptionsViewOpenDirection.mostSpace,
              displayStringForOption: (id) => choices[id]!,
              optionsBuilder: (value) => matches(value.text),
              onSelected: (id) {
                FocusScope.of(context).unfocus();
                toggle(id);
              },
              fieldViewBuilder: (context, controller, focus, submit) =>
                  ValueListenableBuilder<TextEditingValue>(
                      valueListenable: controller,
                      builder: (_, value, child) => TextField(
                          controller: controller,
                          focusNode: focus,
                          textInputAction: TextInputAction.search,
                          onSubmitted: (_) => submit(),
                          onTapOutside: (_) => focus.unfocus(),
                          decoration: InputDecoration(
                              labelText: 'Search DPM revisions',
                              prefixIcon: const Icon(Icons.search_rounded),
                              errorText:
                                  missing ? 'Select a pinned revision.' : null,
                              helperText: value.text.isNotEmpty &&
                                      matches(value.text).isEmpty
                                  ? 'No matching pinned revisions'
                                  : null,
                              suffixIcon: value.text.isEmpty
                                  ? const Icon(Icons.unfold_more_rounded)
                                  : IconButton(
                                      tooltip: 'Clear search',
                                      onPressed: controller.clear,
                                      icon: const Icon(Icons.clear_rounded))))),
              optionsViewBuilder: (context, select, options) {
                final ids = options.toList();
                final extent = math.max(52.0,
                    MediaQuery.textScalerOf(context).scale(15) * 2.6 + 10);
                final highlighted = AutocompleteHighlightedOption.of(context);
                return Padding(
                    padding: const EdgeInsets.symmetric(vertical: 6),
                    child: TweenAnimationBuilder<double>(
                        duration: MediaQuery.disableAnimationsOf(context)
                            ? Duration.zero
                            : const Duration(milliseconds: 140),
                        tween: Tween(begin: 0.0, end: 1.0),
                        curve: Curves.easeOut,
                        builder: (_, value, child) =>
                            Opacity(opacity: value, child: child),
                        child: Material(
                            color: Colors.white,
                            elevation: 8,
                            shadowColor: Colors.black38,
                            borderRadius: BorderRadius.circular(22),
                            clipBehavior: Clip.antiAlias,
                            child: SizedBox(
                                width: double.infinity,
                                height: extent * math.min(5, ids.length),
                                child: ListView.builder(
                                    key: ValueKey(ids.join(',')),
                                    primary: false,
                                    padding: EdgeInsets.zero,
                                    itemExtent: extent,
                                    itemCount: ids.length,
                                    itemBuilder: (ctx, index) {
                                      final id = ids[index];
                                      final checked = selected.contains(id);
                                      return ListTile(
                                          selected: checked,
                                          selectedTileColor:
                                              const Color(0xffedf3fc),
                                          tileColor: index == highlighted
                                              ? AppColors.ustpLight
                                              : null,
                                          title: Text(choices[id]!,
                                              maxLines: 2,
                                              overflow: TextOverflow.ellipsis,
                                              style: TextStyle(
                                                  fontSize: 15,
                                                  color: AppColors.ustpNavy,
                                                  fontWeight: checked
                                                      ? FontWeight.w600
                                                      : FontWeight.w400)),
                                          trailing: checked
                                              ? const Icon(Icons.check_rounded,
                                                  color: AppColors.ustpNavy)
                                              : null,
                                          onTap: () => select(id));
                                    })))));
              }),
          if (selected.isNotEmpty)
            Wrap(spacing: 6, runSpacing: 4, children: [
              for (final id in selected)
                InputChip(
                    label: Text(choices[id] ?? id,
                        overflow: TextOverflow.ellipsis),
                    deleteButtonTooltipMessage: 'Remove ${choices[id] ?? id}',
                    onDeleted: () => toggle(id))
            ])
        ]);
  }
}
