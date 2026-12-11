import 'package:flutter/material.dart';

class DirectoryFilterSelect<T> extends StatelessWidget {
  const DirectoryFilterSelect({
    super.key,
    required this.label,
    required this.value,
    required this.options,
    required this.onChanged,
  });

  final String label;
  final T value;
  final Map<T, String> options;
  final ValueChanged<T> onChanged;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) => MenuAnchor(
        crossAxisUnconstrained: false,
        style: MenuStyle(
          alignment: AlignmentDirectional.bottomStart,
          padding: const WidgetStatePropertyAll(kMaterialListPadding),
          minimumSize: WidgetStatePropertyAll(Size(constraints.maxWidth, 0)),
          maximumSize: WidgetStatePropertyAll(
            Size(
              constraints.maxWidth,
              5 * kMinInteractiveDimension + kMaterialListPadding.vertical,
            ),
          ),
        ),
        menuChildren: [
          for (final entry in options.entries)
            MenuItemButton(
              style: const ButtonStyle(
                minimumSize: WidgetStatePropertyAll(
                  Size(double.infinity, kMinInteractiveDimension),
                ),
                visualDensity: VisualDensity.standard,
              ),
              trailingIcon: entry.key == value ? const Icon(Icons.check) : null,
              onPressed: () => onChanged(entry.key),
              child: Text(entry.value, overflow: TextOverflow.ellipsis),
            ),
        ],
        builder: (context, controller, child) => Semantics(
          expanded: controller.isOpen,
          child: InkWell(
            borderRadius: BorderRadius.circular(4),
            onTap: () {
              if (controller.isOpen) {
                controller.close();
              } else {
                controller.open();
              }
            },
            child: InputDecorator(
              isFocused: controller.isOpen,
              decoration: InputDecoration(
                labelText: label,
                floatingLabelBehavior: FloatingLabelBehavior.always,
                border: const OutlineInputBorder(),
              ),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      options[value] ?? 'Select an option',
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  Icon(controller.isOpen
                      ? Icons.arrow_drop_up
                      : Icons.arrow_drop_down),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
