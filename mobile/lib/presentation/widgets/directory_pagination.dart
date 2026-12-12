import 'anchored_picker.dart';
import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';

class DirectoryPagination extends StatelessWidget {
  const DirectoryPagination({
    super.key,
    required this.total,
    required this.page,
    required this.lastPage,
    required this.pageSize,
    required this.onPageChanged,
    required this.onPageSizeChanged,
  });

  final int total, page, lastPage, pageSize;
  final ValueChanged<int> onPageChanged, onPageSizeChanged;

  @override
  Widget build(BuildContext context) {
    final countLabel = total == 1 ? 'record' : 'records';
    final buttonStyle = OutlinedButton.styleFrom(
      foregroundColor: AppColors.ustpNavy,
      disabledForegroundColor: AppColors.ustpMuted,
      backgroundColor: AppColors.ustpLight,
      disabledBackgroundColor: Colors.white,
      side: const BorderSide(color: Color(0xFFD5DEE9)),
      minimumSize: const Size(0, 32),
      padding: const EdgeInsets.symmetric(horizontal: 8),
      textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
    );

    return Padding(
      padding: const EdgeInsets.fromLTRB(10, 0, 10, 8),
      child: Column(
        children: [
          Row(
            children: [
              Expanded(
                child: Align(
                  alignment: Alignment.centerLeft,
                  child: OutlinedButton(
                    style: buttonStyle,
                    onPressed: page > 1 ? () => onPageChanged(page - 1) : null,
                    child: const FittedBox(
                      fit: BoxFit.scaleDown,
                      child: Text('Previous'),
                    ),
                  ),
                ),
              ),
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const Text('Rows', style: TextStyle(fontSize: 12)),
                  const SizedBox(width: 6),
                  Semantics(
                    label: 'Rows per page',
                    child: PickerButton<int>(
                        value: pageSize,
                        options: {
                          for (final size in [5, 10, 20, 50, 100])
                            size: size.toString()
                        },
                        onChanged: (size) {
                          if (size != pageSize) onPageSizeChanged(size);
                        },
                        child: SizedBox(
                            height: 48,
                            child:
                                Row(mainAxisSize: MainAxisSize.min, children: [
                              Text(pageSize.toString(),
                                  style: const TextStyle(
                                      fontSize: 12, color: AppColors.ustpNavy)),
                              const Icon(Icons.arrow_drop_down)
                            ]))),
                  ),
                ],
              ),
              Expanded(
                child: Align(
                  alignment: Alignment.centerRight,
                  child: OutlinedButton(
                    style: buttonStyle,
                    onPressed:
                        page < lastPage ? () => onPageChanged(page + 1) : null,
                    child: const FittedBox(
                      fit: BoxFit.scaleDown,
                      child: Text('Next'),
                    ),
                  ),
                ),
              ),
            ],
          ),
          Semantics(
            liveRegion: true,
            child: Text(
              '$total $countLabel · Page $page of $lastPage',
              textAlign: TextAlign.center,
              style: const TextStyle(fontSize: 12, color: AppColors.ustpMuted),
            ),
          ),
        ],
      ),
    );
  }
}
