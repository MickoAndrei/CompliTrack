import 'package:flutter/material.dart';

Future<T?> openAuditeeDetail<T>(
    BuildContext context, String name, Widget child) {
  final reduced = MediaQuery.disableAnimationsOf(context);
  return Navigator.of(context, rootNavigator: true).push<T>(
    PageRouteBuilder<T>(
      settings: RouteSettings(name: name),
      transitionDuration:
          reduced ? Duration.zero : const Duration(milliseconds: 320),
      reverseTransitionDuration:
          reduced ? Duration.zero : const Duration(milliseconds: 250),
      pageBuilder: (_, animation, secondary) => child,
      transitionsBuilder: (context, animation, secondary, child) {
        if (reduced) return child;
        return SlideTransition(
          textDirection: Directionality.of(context),
          position: animation
              .drive(CurveTween(curve: Curves.easeInOutCubic))
              .drive(
                  Tween<Offset>(begin: const Offset(1, 0), end: Offset.zero)),
          child: child,
        );
      },
    ),
  );
}
