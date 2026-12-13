import '../navigation/sliding_branches.dart';
import 'dart:ui' show ImageFilter;

import 'package:flutter/material.dart';

import '../../core/constants/app_colors.dart';

class MobileNavigationDestination {
  const MobileNavigationDestination(
    this.label,
    this.icon, {
    this.selectedIcon,
    this.fitLabel = false,
    this.accessibilityLabel,
  });

  final String label;
  final IconData icon;
  final IconData? selectedIcon;
  final bool fitLabel;
  final String? accessibilityLabel;
}

class MobileNavigationFrame extends StatelessWidget {
  const MobileNavigationFrame({
    super.key,
    required this.destinations,
    required this.selectedIndex,
    required this.onDestinationSelected,
    this.floating = false,
  });

  final List<MobileNavigationDestination> destinations;
  final int? selectedIndex;
  final ValueChanged<int> onDestinationSelected;
  final bool floating;

  @override
  Widget build(BuildContext context) {
    final highContrast = MediaQuery.highContrastOf(context);
    final blur = floating && !highContrast;
    const shape = StadiumBorder();
    final bar = Material(
      color: blur
          ? const Color(0xEEF9FBFF)
          : highContrast
              ? Colors.white
              : const Color(0xFFFAFCFF),
      shape: StadiumBorder(
        side: BorderSide(
          color: highContrast ? AppColors.ustpNavy : const Color(0xFFCAD6E6),
        ),
      ),
      clipBehavior: Clip.antiAlias,
      child: Padding(
        padding: const EdgeInsets.all(4),
        child: Stack(children: [
          if (selectedIndex != null &&
              selectedIndex! >= 0 &&
              selectedIndex! < destinations.length)
            Positioned.fill(
                child: IgnorePointer(
                    child: AnimatedAlign(
                        alignment: AlignmentDirectional(
                            destinations.length == 1
                                ? 0
                                : 2 *
                                        selectedIndex! /
                                        (destinations.length - 1) -
                                    1,
                            0),
                        duration: MediaQuery.disableAnimationsOf(context)
                            ? Duration.zero
                            : navigationSlideDuration,
                        curve: navigationSlideCurve,
                        child: FractionallySizedBox(
                            widthFactor: 1 / destinations.length,
                            heightFactor: 1,
                            child: const Padding(
                                padding: EdgeInsets.symmetric(horizontal: 1),
                                child: DecoratedBox(
                                    key:
                                        ValueKey('mobile-navigation-indicator'),
                                    decoration: ShapeDecoration(
                                        color: Color(0xFFFFEDAB),
                                        shape: StadiumBorder()))))))),
          Material(
            type: MaterialType.transparency,
            child: IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (var index = 0; index < destinations.length; index++)
                    Expanded(
                      child: _DestinationButton(
                        destination: destinations[index],
                        selected: index == selectedIndex,
                        onTap: () => onDestinationSelected(index),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ]),
      ),
    );
    final bottomInset = MediaQuery.paddingOf(context).bottom;
    return AnimatedPadding(
      duration: MediaQuery.disableAnimationsOf(context)
          ? Duration.zero
          : const Duration(milliseconds: 180),
      curve: Curves.easeOutCubic,
      padding: EdgeInsets.only(bottom: bottomInset + 18),
      child: SafeArea(
        top: false,
        bottom: false,
        minimum: const EdgeInsets.fromLTRB(9, 6, 9, 0),
        child: Center(
          heightFactor: 1,
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 520),
            child: DecoratedBox(
              decoration: const ShapeDecoration(
                shape: shape,
                shadows: [
                  BoxShadow(
                    color: Color(0x21122648),
                    blurRadius: 18,
                    offset: Offset(0, 5),
                  ),
                ],
              ),
              child: blur
                  ? ClipPath.shape(
                      shape: shape,
                      child: BackdropFilter(
                        filter: ImageFilter.blur(sigmaX: 14, sigmaY: 14),
                        child: bar,
                      ),
                    )
                  : bar,
            ),
          ),
        ),
      ),
    );
  }
}

class _DestinationButton extends StatelessWidget {
  const _DestinationButton({
    required this.destination,
    required this.selected,
    required this.onTap,
  });

  final MobileNavigationDestination destination;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    const shape = StadiumBorder();
    final label = destination.accessibilityLabel ?? destination.label;
    final foreground = selected ? AppColors.ustpNavy : const Color(0xFF43536C);
    final caption = Text(
      destination.label,
      textAlign: TextAlign.center,
      maxLines: 2,
      overflow: TextOverflow.ellipsis,
      style: TextStyle(
        color: foreground,
        fontSize: 10.5,
        height: 1.1,
        fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
      ),
    );
    return Tooltip(
      message: label,
      excludeFromSemantics: true,
      child: Semantics(
        label: label,
        button: true,
        selected: selected,
        excludeSemantics: true,
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 1),
          child: InkWell(
            customBorder: shape,
            excludeFromSemantics: true,
            mouseCursor: SystemMouseCursors.click,
            onTap: onTap,
            overlayColor: WidgetStateProperty.resolveWith((states) {
              if (states.contains(WidgetState.pressed)) {
                return const Color(0x2400205B);
              }
              if (states.contains(WidgetState.focused)) {
                return const Color(0x1E00205B);
              }
              if (states.contains(WidgetState.hovered)) {
                return const Color(0x0D00205B);
              }
              return null;
            }),
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 50),
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 6),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Icon(
                      selected
                          ? destination.selectedIcon ?? destination.icon
                          : destination.icon,
                      size: 21,
                      color: foreground,
                    ),
                    const SizedBox(height: 3),
                    // Keep icons aligned across roles, even when every caption is one line.
                    ConstrainedBox(
                      constraints: BoxConstraints(
                          minHeight:
                              (MediaQuery.textScalerOf(context).scale(10.5) *
                                          1.1)
                                      .ceilToDouble() *
                                  2),
                      child: Center(
                          heightFactor: 1,
                          child: destination.fitLabel
                              ? FittedBox(fit: BoxFit.scaleDown, child: caption)
                              : caption),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class MobileNavigationWithMore extends StatelessWidget {
  const MobileNavigationWithMore({
    super.key,
    required this.destinations,
    required this.selectedIndex,
    required this.onDestinationSelected,
    this.floating = false,
  });

  static const _primaryCount = 4;

  final List<MobileNavigationDestination> destinations;
  final int selectedIndex;
  final ValueChanged<int> onDestinationSelected;
  final bool floating;

  Future<void> _showMore(BuildContext context) async {
    final section = await showModalBottomSheet<int>(
      context: context,
      useSafeArea: true,
      isScrollControlled: true,
      showDragHandle: true,
      sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
          ? AnimationStyle.noAnimation
          : null,
      constraints: const BoxConstraints(maxWidth: 440),
      builder: (context) => SafeArea(
        top: false,
        child: ConstrainedBox(
          constraints: BoxConstraints(
            maxHeight: MediaQuery.sizeOf(context).height * .65,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 8, 8),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        'More',
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                    ),
                    IconButton(
                      tooltip: 'Close More',
                      onPressed: () => Navigator.pop(context),
                      icon: const Icon(Icons.close),
                    ),
                  ],
                ),
              ),
              Flexible(
                child: GridView.count(
                  shrinkWrap: true,
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                  crossAxisCount:
                      destinations.length - _primaryCount == 2 ? 2 : 3,
                  mainAxisExtent: 92,
                  mainAxisSpacing: 8,
                  crossAxisSpacing: 8,
                  children: [
                    for (var index = _primaryCount;
                        index < destinations.length;
                        index++)
                      Semantics(
                        selected: selectedIndex == index,
                        child: OutlinedButton(
                          onPressed: () => Navigator.pop(context, index),
                          style: OutlinedButton.styleFrom(
                            padding: const EdgeInsets.symmetric(horizontal: 4),
                            foregroundColor: AppColors.ustpNavy,
                            backgroundColor: selectedIndex == index
                                ? const Color(0xFFFFF3CB)
                                : AppColors.ustpLight,
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(14),
                            ),
                          ),
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Icon(destinations[index].icon, size: 21),
                              const SizedBox(height: 5),
                              Text(
                                destinations[index].label,
                                textAlign: TextAlign.center,
                                maxLines: 3,
                                overflow: TextOverflow.ellipsis,
                                style:
                                    const TextStyle(fontSize: 11, height: 1.2),
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
    if (context.mounted && section != null) onDestinationSelected(section);
  }

  @override
  Widget build(BuildContext context) {
    return MobileNavigationFrame(
      floating: floating,
      destinations: [
        ...destinations.take(_primaryCount),
        const MobileNavigationDestination(
          'More',
          Icons.more_horiz,
          accessibilityLabel: 'More sections',
        ),
      ],
      selectedIndex:
          selectedIndex < _primaryCount ? selectedIndex : _primaryCount,
      onDestinationSelected: (index) {
        if (index == _primaryCount) {
          _showMore(context);
        } else {
          onDestinationSelected(index);
        }
      },
    );
  }
}
