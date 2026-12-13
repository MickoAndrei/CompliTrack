import 'anchored_picker.dart';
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
    return PickerField<T>(
        key: ValueKey(value),
        value: value,
        options: options,
        onChanged: onChanged,
        decoration: InputDecoration(
            labelText: label,
            floatingLabelBehavior: FloatingLabelBehavior.always,
            border: const OutlineInputBorder()));
  }
}
