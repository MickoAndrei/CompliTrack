import 'package:flutter/material.dart';
import '../../widgets/anchored_picker.dart';
import '../../../core/constants/app_colors.dart';

typedef Answers = Map<String, dynamic>;
Future<Answers?> auditForm(BuildContext context, String title, String action,
    {required Map<String, String> fields,
    Map<String, Map<String, String>> options = const {},
    Answers initial = const {},
    bool planReview = false,
    bool verification = false,
    bool useRootNavigator = false,
    String? summary,
    Widget? details}) {
  final key = GlobalKey<FormState>();
  final values = Answers.from(initial);
  final navigator =
      Navigator.of(context, rootNavigator: verification || useRootNavigator);
  return navigator.push<Answers>(MaterialPageRoute(
      fullscreenDialog: true,
      builder: (ctx) => Scaffold(
          backgroundColor: AppColors.ustpLight,
          appBar: AppBar(title: Text(title)),
          body: SafeArea(
              child: Form(
                  key: key,
                  child: SingleChildScrollView(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            if (summary != null)
                              Padding(
                                  padding: const EdgeInsets.only(bottom: 18),
                                  child: Text(summary,
                                      style:
                                          Theme.of(ctx).textTheme.titleMedium)),
                            if (details != null) details,
                            if (verification)
                              _VerificationFields(
                                  values: values,
                                  options: options,
                                  fields: fields)
                            else
                              for (final e in fields.entries)
                                Padding(
                                    padding: const EdgeInsets.only(bottom: 18),
                                    child: options.containsKey(e.key)
                                        ? PickerField<String>(
                                            value: values[e.key],
                                            options: options[e.key]!,
                                            onChanged: (v) => values[e.key] = v,
                                            validator: (v) => v == null
                                                ? 'Select an option.'
                                                : null,
                                            decoration: InputDecoration(
                                                labelText: e.value))
                                        : TextFormField(
                                            initialValue: values[e.key],
                                            minLines:
                                                e.key == 'auditDate' ? 1 : 2,
                                            maxLines: 5,
                                            decoration: InputDecoration(
                                                labelText: e.value,
                                                alignLabelWithHint: true),
                                            validator: (v) {
                                              final s = v?.trim() ?? '';
                                              if (planReview &&
                                                  e.key == 'remarks') {
                                                if (values['decision'] ==
                                                        'return' &&
                                                    s.isEmpty)
                                                  return 'Explain what needs revision.';
                                                return s.length > 5000
                                                    ? 'Shorten this entry.'
                                                    : null;
                                              }
                                              if (s.isEmpty) return 'Required';
                                              if (e.key == 'auditDate' &&
                                                  (DateTime.tryParse(s)
                                                          ?.toIso8601String()
                                                          .split('T')
                                                          .first !=
                                                      s))
                                                return 'Enter YYYY-MM-DD';
                                              if (e.key == 'remarks' &&
                                                  s.length < 10)
                                                return 'Enter at least 10 characters.';
                                              if (s.length >
                                                  ({
                                                        'description': 2000,
                                                        'criterion': 2000,
                                                        'feedback': 3000
                                                      }[e.key] ??
                                                      5000))
                                                return 'Shorten this entry.';
                                              return null;
                                            },
                                            onSaved: (v) =>
                                                values[e.key] = v!.trim())),
                            FilledButton(
                                style: FilledButton.styleFrom(
                                    minimumSize: const Size(0, 48)),
                                onPressed: () {
                                  if (key.currentState!.validate()) {
                                    key.currentState!.save();
                                    Navigator.pop(ctx, values);
                                  }
                                },
                                child: Text(action))
                          ])))))));
}

class _VerificationFields extends StatelessWidget {
  const _VerificationFields(
      {required this.values, required this.options, required this.fields});
  final Answers values;
  final Map<String, Map<String, String>> options;
  final Map<String, String> fields;

  @override
  Widget build(BuildContext context) {
    final error = Theme.of(context).colorScheme.error;
    OutlineInputBorder outline(Color color, [double width = 1]) =>
        OutlineInputBorder(
            borderRadius: BorderRadius.circular(12),
            borderSide: BorderSide(color: color, width: width));
    final decoration = InputDecoration(
      filled: true,
      fillColor: const Color(0xfff8faff),
      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 14),
      enabledBorder: outline(const Color(0xffb9c9df)),
      focusedBorder: outline(AppColors.ustpNavy, 1.6),
      errorBorder: outline(error),
      focusedErrorBorder: outline(error, 1.6),
      errorMaxLines: 3,
      helperMaxLines: 2,
      hintStyle: const TextStyle(color: Color(0xff526480), fontSize: 14),
    );
    return Container(
        padding: const EdgeInsets.all(16),
        margin: const EdgeInsets.only(bottom: 16),
        decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(18),
            border: Border.all(color: const Color(0xffdce4ef))),
        child:
            Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          for (final field in fields.entries) ...[
            if (field.key != fields.keys.first) const SizedBox(height: 18),
            Text(field.value,
                style: const TextStyle(
                    color: AppColors.ustpNavy,
                    fontWeight: FontWeight.w600,
                    fontSize: 14)),
            const SizedBox(height: 7),
            if (options.containsKey(field.key))
              PickerField<String>(
                value: values[field.key],
                options: options[field.key]!,
                placeholder: field.key == 'method'
                    ? 'Select a method'
                    : 'Select an outcome',
                onChanged: (v) => values[field.key] = v,
                autovalidateMode: AutovalidateMode.onUserInteraction,
                validator: (v) => v != null
                    ? null
                    : field.key == 'method'
                        ? 'Choose how you verified the correction.'
                        : 'Choose pass or fail.',
                optionBuilder: (_, label) => Text(label,
                    style: const TextStyle(
                        fontSize: 14, color: AppColors.ustpDark)),
                decoration: decoration,
              )
            else
              TextFormField(
                initialValue: values[field.key],
                minLines: 3,
                maxLines: 7,
                textCapitalization: TextCapitalization.sentences,
                style: const TextStyle(
                    fontSize: 14, height: 1.45, color: AppColors.ustpDark),
                decoration: decoration.copyWith(
                    hintText: 'Describe what you checked and what you found.',
                    helperText: 'At least 10 characters'),
                autovalidateMode: AutovalidateMode.onUserInteraction,
                validator: (v) {
                  final length = (v ?? '').trim().runes.length;
                  if (length < 10) return 'Enter at least 10 characters.';
                  if (length > 5000) return 'Use 5,000 characters or fewer.';
                  return null;
                },
                onSaved: (v) => values[field.key] = v!.trim(),
              ),
          ],
        ]));
  }
}

Map<String, String> ownersOf(Map item) =>
    {for (final u in item['owners'] ?? []) u['id']: u['name']};

Future<Answers?> draftCar(
    BuildContext context, Map item, Map evaluation) async {
  final owners = ownersOf(item);
  if (owners.isEmpty) {
    ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
        content:
            Text('An active auditee must be assigned before sending a CAR.')));
    return null;
  }
  final data = await auditForm(context, 'Draft CAR', 'Send to ATL for review',
      summary:
          "N · ${evaluation['finding']}\n\nAfter approval, send the CAR from the CARs tab.",
      fields: const {
        'owner': 'Responsible auditee',
        'auditDate': 'Audit date (YYYY-MM-DD)',
        'scope': 'Audit scope',
        'criterion': 'Criterion',
        'evidence': 'Objective evidence',
        'proposedClassification': 'Proposed classification'
      },
      options: {
        'owner': owners,
        'proposedClassification': {'minor': 'Minor', 'major': 'Major'}
      },
      initial: {
        if (owners.length == 1) 'owner': owners.keys.first,
        'auditDate': item['auditDate'] ??
            DateTime.now().toIso8601String().split('T').first,
        'scope': item['scope'],
        'criterion': item['criteria'] ?? item['reference'],
        'evidence': [
          for (final e in item['evidence'] ?? [])
            if (e['notes'] != null) e['notes']
        ].join('\n')
      });
  if (data == null) return null;
  return {
    'shareEvaluation': true,
    'evaluationAuditeeId': data.remove('owner'),
    'carPart1': data
  };
}
