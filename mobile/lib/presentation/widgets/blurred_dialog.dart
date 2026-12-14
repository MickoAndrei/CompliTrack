import 'dart:ui' show ImageFilter;
import 'package:flutter/material.dart';

Future<T?> showBlurredDialog<T>(BuildContext context, WidgetBuilder builder,
    {bool barrierDismissible = true}) {
  final reduced = MediaQuery.disableAnimationsOf(context);
  return showGeneralDialog<T>(
      context: context,
      barrierDismissible: barrierDismissible,
      barrierLabel: MaterialLocalizations.of(context).modalBarrierDismissLabel,
      barrierColor: const Color(0x6607132c),
      transitionDuration:
          reduced ? Duration.zero : const Duration(milliseconds: 210),
      transitionBuilder: (_, animation, __, child) {
        final t = Curves.easeOutCubic.transform(animation.value);
        return BackdropFilter(
            filter: ImageFilter.blur(sigmaX: 5 * t, sigmaY: 5 * t),
            child: Opacity(
                opacity: t,
                child: Transform.scale(scale: .96 + .04 * t, child: child)));
      },
      pageBuilder: (dialogContext, __, ___) =>
          SafeArea(child: builder(dialogContext)));
}
