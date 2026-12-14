import 'package:flutter/material.dart';

// Match the audit workspace badges in public/css/audit-workspace.css.
const _tones = {
  'pending': (Color(0xff465970), Color(0xffe4eaf2)),
  'N': (Color(0xffdc2626), Color(0xfffef2f2)),
  'C': (Color(0xff16a34a), Color(0xfff0fdf4)),
  'O': (Color(0xffd97706), Color(0xfffffbeb)),
};
Widget auditBadge(String? code, String label) {
  final tone = _tones[code];
  if (tone == null) return Text(label);
  return Align(
      alignment: Alignment.centerLeft,
      widthFactor: 1,
      child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
          decoration: BoxDecoration(
              color: tone.$2, borderRadius: BorderRadius.circular(10)),
          child: Text(label,
              style: TextStyle(
                  color: tone.$1, fontWeight: FontWeight.w700, fontSize: 14))));
}

class AuditCounts extends StatelessWidget {
  const AuditCounts(this.n, this.c, this.o, {super.key});
  final num n, c, o;
  @override
  Widget build(BuildContext context) =>
      Wrap(spacing: 8, runSpacing: 6, children: [
        for (final e in {
          'N': ('Non-conformance', n),
          'C': ('Compliant', c),
          'O': ('Observation', o)
        }.entries)
          Semantics(
              label: '${e.value.$1} ${e.value.$2}',
              excludeSemantics: true,
              child: Tooltip(
                  message: e.value.$1,
                  child: auditBadge(e.key, '${e.key}  ${e.value.$2}')))
      ]);
}

/// A single selection with the same palette as the saved checklist results.
class AuditDecisionField extends FormField<String> {
  AuditDecisionField(
      {super.key,
      required String? value,
      required Map<String, String> labels,
      required ValueChanged<String> onChanged})
      : super(
            initialValue: value,
            autovalidateMode: AutovalidateMode.onUserInteraction,
            validator: (v) =>
                labels.containsKey(v) ? null : 'Select a decision.',
            builder: (state) {
              final context = state.context;
              final duration = MediaQuery.disableAnimationsOf(context)
                  ? Duration.zero
                  : const Duration(milliseconds: 160);
              Widget choice(String code) {
                final selected = state.value == code;
                final (ink, tint) = _tones[code]!;
                final radius = BorderRadius.circular(12);
                return Expanded(
                    child: Semantics(
                        selected: selected,
                        inMutuallyExclusiveGroup: true,
                        button: true,
                        label: labels[code],
                        child: AnimatedContainer(
                            duration: duration,
                            curve: Curves.easeOut,
                            decoration: BoxDecoration(
                                color: tint,
                                borderRadius: radius,
                                border: Border.all(
                                    color: selected
                                        ? ink
                                        : ink.withValues(alpha: 0.16),
                                    width: 2)),
                            child: Material(
                                type: MaterialType.transparency,
                                child: InkWell(
                                    borderRadius: radius,
                                    highlightColor: ink.withValues(alpha: 0.14),
                                    onTap: () {
                                      if (selected) return;
                                      state.didChange(code);
                                      onChanged(code);
                                    },
                                    child: ConstrainedBox(
                                        constraints:
                                            const BoxConstraints(minHeight: 48),
                                        child: Stack(
                                            alignment: Alignment.center,
                                            children: [
                                              Text(code,
                                                  style: TextStyle(
                                                      color: ink,
                                                      fontWeight:
                                                          FontWeight.w800,
                                                      fontSize: 20)),
                                              Positioned(
                                                  right: 6,
                                                  child: AnimatedOpacity(
                                                      duration: duration,
                                                      opacity: selected ? 1 : 0,
                                                      child: Icon(
                                                          Icons.check_rounded,
                                                          color: ink,
                                                          size: 17)))
                                            ])))))));
              }

              return Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 8,
                  children: [
                    Text('Decision',
                        style: Theme.of(context).textTheme.titleSmall),
                    Row(spacing: 8, children: [
                      for (final code in labels.keys) choice(code)
                    ]),
                    if (labels.containsKey(state.value))
                      Text(labels[state.value]!,
                          style: Theme.of(context).textTheme.bodyMedium),
                    if (state.hasError)
                      Text(state.errorText!,
                          style: TextStyle(
                              color: Theme.of(context).colorScheme.error))
                  ]);
            });
}
