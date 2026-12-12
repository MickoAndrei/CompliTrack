import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';

class RegisterSearch extends StatelessWidget {
  const RegisterSearch(
      {super.key,
      required this.label,
      required this.filtered,
      required this.onFilter,
      required this.onSearch,
      this.controller,
      this.onChanged,
      this.filterTooltip = 'Filters and sort',
      this.maxLength = 160,
      this.count,
      this.item = 'record',
      this.action});
  final String label, filterTooltip, item;
  final bool filtered;
  final VoidCallback onFilter;
  final ValueChanged<String> onSearch;
  final ValueChanged<String>? onChanged;
  final TextEditingController? controller;
  final int? maxLength, count;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    Widget field() => TextField(
        controller: controller,
        onChanged: onChanged,
        onSubmitted: onSearch,
        textInputAction: TextInputAction.search,
        maxLength: maxLength,
        decoration: InputDecoration(
            labelText: label,
            prefixIcon: const Icon(Icons.search_rounded),
            counterText: '',
            suffixIcon: controller?.text.isNotEmpty == true
                ? IconButton(
                    tooltip: 'Clear search',
                    icon: const Icon(Icons.clear),
                    onPressed: () {
                      controller!.clear();
                      onSearch('');
                    })
                : null));
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Row(children: [
        Expanded(
            child: controller == null
                ? field()
                : ValueListenableBuilder<TextEditingValue>(
                    valueListenable: controller!,
                    builder: (_, __, ___) => field())),
        const SizedBox(width: 8),
        IconButton.outlined(
            tooltip: filterTooltip,
            onPressed: onFilter,
            color: filtered ? AppColors.ustpNavy : null,
            icon: const Icon(Icons.tune_rounded))
      ]),
      if (count != null)
        ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 40),
            child: Row(children: [
              Expanded(
                  child: Semantics(
                      liveRegion: true,
                      child: Text('$count $item${count == 1 ? '' : 's'}',
                          style: Theme.of(context)
                              .textTheme
                              .labelLarge
                              ?.copyWith(
                                  color: const Color(0xff516480),
                                  fontWeight: FontWeight.w600)))),
              if (action != null) action!,
            ]))
    ]);
  }
}
