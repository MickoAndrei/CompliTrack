import 'dart:math' as math;
import 'package:flutter/material.dart';

class AdminTotals extends StatelessWidget {
  const AdminTotals({super.key, required this.children});
  final List<AdminTotal> children;
  @override
  Widget build(BuildContext context) => Material(
      color: Colors.white,
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(18),
          side: const BorderSide(color: Color(0xffdee5ee))),
      child: LayoutBuilder(builder: (context, box) {
        final width = math.max(box.maxWidth,
            MediaQuery.textScalerOf(context).scale(12) * 6 * children.length);
        final row = SizedBox(
            width: width,
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              for (final child in children) Expanded(child: child)
            ]));
        if (width <= box.maxWidth) return row;
        return SingleChildScrollView(
            scrollDirection: Axis.horizontal, child: row);
      }));
}

class AdminTotal extends StatelessWidget {
  const AdminTotal(this.label, this.count, this.color,
      {super.key, this.onTap, this.semanticLabel, this.selected})
      : formatted = null;
  const AdminTotal.formatted(this.label, this.formatted, this.color,
      {super.key})
      : count = null,
        onTap = null,
        selected = null,
        semanticLabel = null;
  final String? formatted;
  final String label;
  final String? semanticLabel;
  final bool? selected;
  final int? count;
  final Color color;
  final VoidCallback? onTap;
  @override
  Widget build(BuildContext context) {
    final content = Padding(
        padding: const EdgeInsets.symmetric(vertical: 14),
        child: Column(children: [
          SizedBox(
              height: MediaQuery.textScalerOf(context).scale(32),
              child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                      formatted == "Not yet assessed"
                          ? "—"
                          : formatted ?? count.toString(),
                      semanticsLabel: formatted,
                      style: TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 22,
                          color: color,
                          fontFeatures: const [
                            FontFeature.tabularFigures()
                          ])))),
          const SizedBox(height: 4),
          if (formatted != null)
            FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(label,
                    style: const TextStyle(
                        fontSize: 12,
                        color: Color(0xff516480),
                        fontWeight: FontWeight.w500)))
          else
            Text(label,
                semanticsLabel: semanticLabel,
                textAlign: TextAlign.center,
                style: const TextStyle(
                    fontSize: 12,
                    color: Color(0xff516480),
                    fontWeight: FontWeight.w500))
        ]));
    if (onTap == null) return content;
    return Semantics(
        button: true,
        selected: selected,
        child: InkWell(
            onTap: onTap,
            child: selected == true
                ? DecoratedBox(
                    decoration: BoxDecoration(
                        color: color.withValues(alpha: 0.07),
                        border:
                            Border(bottom: BorderSide(color: color, width: 3))),
                    child: content)
                : content));
  }
}
