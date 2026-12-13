import 'dart:math' as math;
import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';

/// The calling context must belong to the field that opens the menu.
Future<void> pickOption<T>(BuildContext context, Map<T, String> choices,
    T? selected, ValueChanged<T> onChanged,
    {Widget Function(T, String)? optionBuilder}) async {
  if (choices.isEmpty) return;
  final options = choices.entries.toList();
  final anchor = context.findRenderObject() as RenderBox;
  final overlay = Navigator.of(context, rootNavigator: true)
      .overlay!
      .context
      .findRenderObject() as RenderBox;
  final index = await showGeneralDialog<int>(
      context: context,
      barrierDismissible: true,
      barrierLabel: MaterialLocalizations.of(context).modalBarrierDismissLabel,
      barrierColor: Colors.black38,
      transitionDuration: MediaQuery.disableAnimationsOf(context)
          ? Duration.zero
          : const Duration(milliseconds: 140),
      pageBuilder: (ctx, _, __) => LayoutBuilder(builder: (ctx, box) {
            if (!anchor.attached) return const SizedBox.shrink();
            final rect = anchor.localToGlobal(Offset.zero, ancestor: overlay) &
                anchor.size;
            final safe = MediaQuery.paddingOf(ctx);
            final bottom = box.maxHeight -
                safe.bottom -
                MediaQuery.viewInsetsOf(ctx).bottom -
                8;
            final top = safe.top + 8;
            const gap = 6.0;
            final below = bottom - rect.bottom - gap;
            final above = rect.top - top - gap;
            final extent = math.max(
                52.0, MediaQuery.textScalerOf(ctx).scale(15) * 2.6 + 10);
            final limit = math.min(options.length, 5);
            final down = below >= extent * limit || below >= above;
            final rows =
                ((down ? below : above) / extent).floor().clamp(1, limit);
            final height = extent * rows;
            final width = math.min(math.max(208.0, rect.width),
                box.maxWidth - safe.horizontal - 24);
            final left = rect.left.clamp(
                safe.left + 12,
                math.max(
                    safe.left + 12, box.maxWidth - width - safe.right - 12));
            final y = (down ? rect.bottom + gap : rect.top - gap - height)
                .clamp(top, math.max(top, bottom - height));
            return Stack(children: [
              Positioned(
                  left: left.toDouble(),
                  top: y.toDouble(),
                  width: width,
                  height: height,
                  child: Material(
                      color: Colors.white,
                      elevation: 8,
                      shadowColor: Colors.black38,
                      borderRadius: BorderRadius.circular(22),
                      clipBehavior: Clip.antiAlias,
                      child: _PickerList(
                          key: ValueKey((rows, extent)),
                          labels: [for (final e in options) e.value],
                          optionBuilder: optionBuilder == null
                              ? null
                              : (i) => optionBuilder(
                                  options[i].key, options[i].value),
                          selected:
                              options.indexWhere((e) => e.key == selected),
                          extent: extent,
                          rows: rows)))
            ]);
          }));
  if (index != null && context.mounted) onChanged(options[index].key);
}

class PickerField<T> extends FormField<T> {
  PickerField(
      {super.key,
      required Map<T, String> options,
      required T? value,
      required ValueChanged<T> onChanged,
      required InputDecoration decoration,
      String? placeholder,
      super.autovalidateMode,
      Widget Function(T, String)? optionBuilder,
      super.validator})
      : super(
            initialValue: value,
            builder: (state) => InkWell(
                borderRadius: BorderRadius.circular(12),
                onTap: options.isEmpty
                    ? null
                    : () =>
                        pickOption<T>(state.context, options, state.value, (v) {
                          state.didChange(v);
                          onChanged(v);
                        }, optionBuilder: optionBuilder),
                child: InputDecorator(
                    isEmpty: false,
                    decoration: decoration.copyWith(
                        errorText: state.errorText,
                        suffixIcon: const Icon(Icons.arrow_drop_down)),
                    child: optionBuilder != null &&
                            options.containsKey(state.value)
                        ? optionBuilder(state.value as T, options[state.value]!)
                        : Text(
                            options[state.value] ??
                                placeholder ??
                                'Select an option',
                            style: state.value == null && placeholder != null
                                ? decoration.hintStyle
                                : null,
                            overflow: TextOverflow.ellipsis))));
}

class PickerButton<T> extends StatelessWidget {
  const PickerButton(
      {super.key,
      required this.options,
      required this.value,
      required this.onChanged,
      required this.child});
  final Map<T, String> options;
  final T value;
  final ValueChanged<T> onChanged;
  final Widget child;
  @override
  Widget build(BuildContext context) => InkWell(
      onTap: () => pickOption<T>(context, options, value, onChanged),
      child: child);
}

class _PickerList extends StatefulWidget {
  const _PickerList(
      {super.key,
      required this.labels,
      this.optionBuilder,
      required this.selected,
      required this.extent,
      required this.rows});
  final Widget Function(int)? optionBuilder;
  final List<String> labels;
  final int selected, rows;
  final double extent;
  @override
  State<_PickerList> createState() => _PickerListState();
}

class _PickerListState extends State<_PickerList> {
  late final controller = ScrollController(
      initialScrollOffset: (widget.selected - widget.rows ~/ 2)
              .clamp(0, widget.labels.length - widget.rows) *
          widget.extent);
  @override
  void dispose() {
    controller.dispose();
    super.dispose();
  }

  bool snap(ScrollEndNotification event) {
    final position = event.metrics;
    final target = ((position.pixels / widget.extent).round() * widget.extent)
        .clamp(0.0, position.maxScrollExtent);
    if ((target - position.pixels).abs() > 0.1) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted ||
            !controller.hasClients ||
            controller.position.isScrollingNotifier.value) return;
        if (MediaQuery.disableAnimationsOf(context)) {
          controller.jumpTo(target);
        } else {
          controller.animateTo(target,
              duration: const Duration(milliseconds: 120),
              curve: Curves.easeOut);
        }
      });
    }
    return false;
  }

  @override
  Widget build(BuildContext context) =>
      NotificationListener<ScrollEndNotification>(
          onNotification: snap,
          child: Scrollbar(
              controller: controller,
              thumbVisibility: widget.labels.length > widget.rows,
              child: ListView.builder(
                  key: const ValueKey('picker-options'),
                  padding: EdgeInsets.zero,
                  controller: controller,
                  itemExtent: widget.extent,
                  itemCount: widget.labels.length,
                  itemBuilder: (ctx, index) {
                    final selected = index == widget.selected;
                    return Semantics(
                        selected: selected,
                        child: MenuItemButton(
                            overflowAxis: Axis.vertical,
                            style: ButtonStyle(
                                shape: const WidgetStatePropertyAll(
                                    LinearBorder()),
                                padding: const WidgetStatePropertyAll(
                                    EdgeInsets.symmetric(horizontal: 16)),
                                backgroundColor: WidgetStatePropertyAll(selected
                                    ? const Color(0xffedf3fc)
                                    : Colors.white)),
                            onPressed: () => Navigator.pop(ctx, index),
                            trailingIcon: selected
                                ? const Icon(Icons.check_rounded,
                                    color: AppColors.ustpNavy, size: 20)
                                : null,
                            child: widget.optionBuilder?.call(index) ??
                                Text(widget.labels[index],
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                    style: TextStyle(
                                        color: AppColors.ustpNavy,
                                        fontSize: 15,
                                        fontWeight: selected
                                            ? FontWeight.w600
                                            : FontWeight.w400))));
                  })));
}
