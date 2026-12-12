import 'package:flutter/material.dart';
import '../../widgets/anchored_picker.dart';
import '../../../core/constants/app_colors.dart';

typedef Answers = Map<String, dynamic>;
Future<Answers?> auditForm(BuildContext context, String title, String action,
    {required Map<String, String> fields,
    Map<String, Map<String, String>> options = const {},
    Answers initial = const {},
    String? summary,
    Widget? details}) {
  final key = GlobalKey<FormState>();
  final values = Answers.from(initial);
  return Navigator.of(context).push<Answers>(MaterialPageRoute(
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
