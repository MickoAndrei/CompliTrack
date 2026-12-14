import 'package:flutter/scheduler.dart';
import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';

class BackToTopController {
  BackToTopController({this.showAfter});
  final double? showAfter;
  final scroll = ScrollController();
  final _topMode = ValueNotifier(_TopMode.hidden);

  bool trackList(Notification event) {
    if (event is ScrollNotification && event.depth != 0) return false;
    if (event is ScrollMetricsNotification && event.depth != 0) return false;
    if ((event is ScrollNotification || event is ScrollMetricsNotification) &&
        scroll.hasClients) {
      // Appending a batch can change the scroll activity during layout.
      if (SchedulerBinding.instance.schedulerPhase ==
          SchedulerPhase.persistentCallbacks) {
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (scroll.hasClients) _updateMode();
        });
      } else {
        _updateMode(ended: event is ScrollEndNotification);
      }
    }
    return false;
  }

  void _updateMode({bool ended = false}) {
    final position = scroll.position;
    if (!position.hasContentDimensions) return;
    _topMode.value = position.pixels < (showAfter ?? position.viewportDimension)
        ? _TopMode.hidden
        : !ended && position.isScrollingNotifier.value
            ? _TopMode.compact
            : _TopMode.full;
  }

  Widget get button => _BackToTop(scroll, _topMode);
  void dispose() {
    scroll.dispose();
    _topMode.dispose();
  }
}

enum _TopMode { hidden, compact, full }

class _BackToTop extends StatelessWidget {
  const _BackToTop(this.controller, this.mode);
  final ScrollController controller;
  final ValueNotifier<_TopMode> mode;

  @override
  Widget build(BuildContext context) {
    final reduced = MediaQuery.disableAnimationsOf(context);
    final duration = Duration(milliseconds: reduced ? 0 : 180);
    return ValueListenableBuilder<_TopMode>(
        valueListenable: mode,
        builder: (context, state, _) {
          final compact = state == _TopMode.compact;
          final hidden = state == _TopMode.hidden;
          return IgnorePointer(
              ignoring: hidden,
              child: AnimatedSwitcher(
                  duration: Duration(milliseconds: reduced ? 80 : 150),
                  child: hidden
                      ? const SizedBox.square(dimension: 50)
                      : AnimatedSlide(
                          duration: duration,
                          curve: Curves.easeOutCubic,
                          offset:
                              compact ? const Offset(.22, .18) : Offset.zero,
                          child: Tooltip(
                              message: 'Back to top',
                              child: Semantics(
                                  button: true,
                                  child: GestureDetector(
                                      behavior: HitTestBehavior.opaque,
                                      onTap: () {
                                        if (!controller.hasClients) return;
                                        if (reduced) {
                                          controller.jumpTo(0);
                                          return;
                                        }
                                        controller.animateTo(0,
                                            duration: const Duration(
                                                milliseconds: 420),
                                            curve: Curves.easeOutCubic);
                                      },
                                      child: SizedBox.square(
                                          dimension: 50,
                                          child: Center(
                                              child: AnimatedScale(
                                                  scale: compact ? 0.66 : 1,
                                                  duration: duration,
                                                  curve: Curves.easeOutCubic,
                                                  child: const Material(
                                                      key: ValueKey(
                                                          'back-to-top-circle'),
                                                      shape: CircleBorder(),
                                                      color: AppColors.ustpNavy,
                                                      elevation: 4,
                                                      child: SizedBox.square(
                                                          dimension: 50,
                                                          child: Icon(
                                                              Icons
                                                                  .arrow_upward_rounded,
                                                              size: 25,
                                                              color: Colors
                                                                  .white))))))))))));
        });
  }
}

/// Keeps the floating control inside the list bounds, including in a dialog.
class BackToTopList extends StatefulWidget {
  const BackToTopList(
      {super.key, required this.builder, this.footer, this.showAfter});
  final double? showAfter;
  final Widget? footer;
  final Widget Function(ScrollController controller) builder;

  @override
  State<BackToTopList> createState() => _BackToTopListState();
}

class _BackToTopListState extends State<BackToTopList> {
  late final _top = BackToTopController(showAfter: widget.showAfter);
  @override
  void dispose() {
    _top.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final list = NotificationListener<Notification>(
        onNotification: _top.trackList, child: widget.builder(_top.scroll));
    if (widget.footer case final footer?) {
      return Column(children: [
        Expanded(child: list),
        const Divider(height: 1),
        Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
            child: Row(children: [
              const SizedBox(width: 50),
              Expanded(child: footer),
              _top.button
            ])),
      ]);
    }
    return Stack(children: [
      list,
      Positioned(
          right: 16,
          bottom: 16 + MediaQuery.paddingOf(context).bottom,
          child: _top.button)
    ]);
  }
}
