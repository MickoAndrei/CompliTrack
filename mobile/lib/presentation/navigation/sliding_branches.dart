import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../widgets/ustp_app_bar.dart';

Widget pinnedBranchContainer(BuildContext context,
    StatefulNavigationShell shell, List<Widget> children) {
  final path = shell.shellRouteContext.routerState.uri.path;
  // Nested auditor routes provide their own title or full-screen editor.
  final pinned = !path.startsWith('/auditor/checks/');
  final inbox =
      path == '/admin/notifications' || path == '/super-admin/notifications';
  final header = UstpAppBar(
      showNotificationBadge: !inbox, onNotificationTap: inbox ? () {} : null);
  return Column(children: [
    if (pinned)
      SizedBox(
          height:
              header.preferredSize.height + MediaQuery.paddingOf(context).top,
          child: header),
    Expanded(
        key: const ValueKey('role-pages'),
        child: PinnedAppBarScope(
            enabled: pinned,
            child: MediaQuery.removePadding(
                context: context,
                removeTop: pinned,
                child: slidingBranchContainer(context, shell, children))))
  ]);
}

const navigationSlideDuration = Duration(milliseconds: 260);
const navigationSlideCurve = Curves.easeInOutCubic;

Widget slidingBranchContainer(BuildContext context,
        StatefulNavigationShell shell, List<Widget> children) =>
    _SlidingBranches(
      index: shell.currentIndex,
      reduced: MediaQuery.disableAnimationsOf(context),
      children: children,
    );

class _SlidingBranches extends StatefulWidget {
  const _SlidingBranches(
      {required this.index, required this.reduced, required this.children});
  final int index;
  final bool reduced;
  final List<Widget> children;

  @override
  State<_SlidingBranches> createState() => _SlidingBranchesState();
}

class _SlidingBranchesState extends State<_SlidingBranches>
    with SingleTickerProviderStateMixin {
  late final _motion =
      AnimationController(vsync: this, duration: navigationSlideDuration);
  // Positions in viewport widths. Only the branches crossing the viewport move.
  Map<int, double> _starts = {};
  double _offset(int index) =>
      _starts[index]! -
      _starts[widget.index]! * navigationSlideCurve.transform(_motion.value);

  @override
  void didUpdateWidget(_SlidingBranches oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.reduced) {
      _motion.stop();
      _starts = {};
      return;
    }
    if (oldWidget.index == widget.index) return;
    final next = widget.index;
    final previous = oldWidget.index;
    // Retarget from the visible positions when another tab is tapped mid-slide.
    final shift = (_starts[previous] ?? 0) *
        navigationSlideCurve.transform(_motion.value);
    final positions = <int, double>{
      for (final e in _starts.entries)
        if ((e.value - shift).abs() < 1) e.key: e.value - shift,
    };
    if (positions.isEmpty) positions[previous] = 0;
    positions.putIfAbsent(
        next,
        () => next > previous
            ? positions.values.reduce((a, b) => a > b ? a : b) + 1
            : positions.values.reduce((a, b) => a < b ? a : b) - 1);
    _starts = positions;
    _motion.forward(from: 0);
  }

  @override
  void dispose() {
    _motion.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final direction = Directionality.of(context) == TextDirection.rtl ? -1 : 1;
    return ClipRect(
        child: Stack(fit: StackFit.expand, children: [
      for (final (index, child) in widget.children.indexed)
        AnimatedBuilder(
          animation: _motion,
          child: TickerMode(
              enabled: index == widget.index,
              child: ExcludeFocus(
                  excluding: index != widget.index,
                  child: ExcludeSemantics(
                      excluding: index != widget.index,
                      child: IgnorePointer(
                          ignoring: index != widget.index, child: child)))),
          builder: (_, branch) {
            final sliding = _motion.isAnimating && _starts.containsKey(index);
            final x = sliding ? _offset(index) : 0.0;
            return Offstage(
                offstage: index != widget.index && (!sliding || x.abs() >= 1),
                child: FractionalTranslation(
                    translation: Offset(x * direction, 0), child: branch));
          },
        )
    ]));
  }
}
