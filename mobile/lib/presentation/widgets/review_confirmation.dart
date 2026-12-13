import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';

const _navy = AppColors.ustpNavy;

class ReviewConfirmation extends StatelessWidget {
  const ReviewConfirmation(
      {super.key,
      required this.title,
      required this.action,
      required this.icon,
      required this.content,
      this.returning = false});
  final String title, action;
  final Widget content;
  final IconData icon;
  final bool returning;
  @override
  Widget build(BuildContext context) {
    final accent = returning ? const Color(0xff92400e) : _navy;
    final cancel = OutlinedButton(
        style: OutlinedButton.styleFrom(
            foregroundColor: _navy,
            side: const BorderSide(color: Color(0xffbac9df)),
            minimumSize: const Size(0, 48),
            padding: const EdgeInsets.symmetric(horizontal: 10)),
        onPressed: () => Navigator.pop(context, false),
        child: const Text('Cancel'));
    final confirm = FilledButton(
        style: FilledButton.styleFrom(
            backgroundColor: accent,
            foregroundColor: Colors.white,
            minimumSize: const Size(0, 48),
            padding: const EdgeInsets.symmetric(horizontal: 10)),
        onPressed: () => Navigator.pop(context, true),
        child: Text(action, textAlign: TextAlign.center));
    return Dialog(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        insetPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 24),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
        clipBehavior: Clip.antiAlias,
        child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 370),
            child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Flexible(
                      child: SingleChildScrollView(
                          padding: const EdgeInsets.fromLTRB(20, 22, 20, 4),
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              children: [
                                Center(
                                    child: CircleAvatar(
                                        radius: 23,
                                        backgroundColor: returning
                                            ? const Color(0xfffff3db)
                                            : const Color(0xffeaf1ff),
                                        child: Icon(icon,
                                            size: 25, color: accent))),
                                const SizedBox(height: 12),
                                Semantics(
                                    namesRoute: true,
                                    header: true,
                                    child: Text('$title?',
                                        textAlign: TextAlign.center,
                                        style: const TextStyle(
                                            color: _navy,
                                            fontWeight: FontWeight.w700,
                                            fontSize: 19,
                                            height: 1.25))),
                                const SizedBox(height: 10),
                                content,
                              ]))),
                  Padding(
                      padding: const EdgeInsets.fromLTRB(20, 14, 20, 20),
                      child: LayoutBuilder(builder: (context, box) {
                        if (box.maxWidth <
                            MediaQuery.textScalerOf(context).scale(14) *
                                (action.length > 9 ? 23 : 14))
                          return Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              spacing: 10,
                              children: [confirm, cancel]);
                        return Row(spacing: 10, children: [
                          Expanded(child: cancel),
                          Expanded(child: confirm)
                        ]);
                      }))
                ])));
  }
}
