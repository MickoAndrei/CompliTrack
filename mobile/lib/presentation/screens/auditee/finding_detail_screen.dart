import '../../../core/utils/car_status.dart';
import '../../widgets/car_history.dart';
import 'package:flutter/material.dart';
import '../../../core/constants/app_colors.dart';
import '../../widgets/audit_dashboard.dart';

class FindingDetailScreen extends StatelessWidget {
  const FindingDetailScreen({
    super.key,
    required this.checkCode,
    required this.referenceStandard,
    required this.auditor,
    required this.status,
    required this.statusHistory,
    this.linkedEvidence = const [],
  });

  final String checkCode;
  final String referenceStandard;
  final String auditor;
  final String status;
  final List<Map<String, dynamic>> statusHistory;
  final List<String> linkedEvidence;

  static Future<void> show(
    BuildContext context, {
    required String checkCode,
    required String referenceStandard,
    required String auditor,
    required String status,
    required List<Map<String, dynamic>> statusHistory,
    List<String> linkedEvidence = const [],
  }) {
    return showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: AppColors.ustpLight,
      shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
      clipBehavior: Clip.antiAlias,
      builder: (context) => ConstrainedBox(
        constraints:
            BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * .9),
        child: FindingDetailScreen(
          checkCode: checkCode,
          referenceStandard: referenceStandard,
          auditor: auditor,
          status: status,
          statusHistory: statusHistory,
          linkedEvidence: linkedEvidence,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return SafeArea(
        top: false,
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          const SizedBox(height: 10),
          Container(
              width: 36,
              height: 4,
              decoration: BoxDecoration(
                  color: const Color(0xffbfcbdb),
                  borderRadius: BorderRadius.circular(4))),
          Padding(
              padding: const EdgeInsets.fromLTRB(16, 6, 8, 6),
              child: Row(children: [
                const Icon(Icons.history_rounded, color: AppColors.ustpNavy),
                const SizedBox(width: 8),
                Expanded(
                    child: Semantics(
                        header: true,
                        child: Text('Status history',
                            style: text.titleLarge?.copyWith(
                                fontSize: 19,
                                fontWeight: FontWeight.w700,
                                color: AppColors.ustpNavy)))),
                IconButton(
                    tooltip: 'Close history',
                    onPressed: () => Navigator.pop(context),
                    icon: const Icon(Icons.close_rounded,
                        color: AppColors.ustpNavy)),
              ])),
          Flexible(
              child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 12,
                      children: [
                        CarHistorySummary(
                            checkCode: checkCode,
                            status: status.trim().isEmpty ? '' : _label(status),
                            referenceStandard: referenceStandard,
                            auditor: auditor),
                        timeline(statusHistory),
                        DashboardPanel(
                            title: 'Linked evidence',
                            child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                spacing: 8,
                                children: [
                                  if (linkedEvidence.isEmpty)
                                    const Text('No evidence linked.',
                                        style: TextStyle(color: _muted)),
                                  for (final file in linkedEvidence)
                                    Row(children: [
                                      const Icon(Icons.description_outlined,
                                          color: AppColors.ustpNavy, size: 20),
                                      const SizedBox(width: 8),
                                      Expanded(child: Text('Archive $file')),
                                    ]),
                                ])),
                      ]))),
        ]));
  }

  static Widget timeline(List<Map<String, dynamic>> statusHistory,
          {String title = 'Timeline'}) =>
      CarTimeline(title: title, events: [
        for (final (index, entry) in statusHistory.indexed)
          CarHistoryEvent.fromPortal({
            'label': entry['label'] ?? _label(entry['status']),
            'actor': entry['actor'] ?? entry['changedByName'],
            'remarks': entry['remarks'],
            'at': entry['timestamp'],
            'state':
                index == statusHistory.length - 1 ? 'current' : 'completed',
          }, carStatus: canonicalCarStatus(entry['status']?.toString())),
      ]);
  static String _label(Object? raw) {
    final value =
        canonicalCarStatus(raw?.toString().trim())?.replaceAll('_', ' ') ?? '';
    return value.isEmpty
        ? 'Status updated'
        : value[0].toUpperCase() + value.substring(1);
  }
}

const _muted = Color(0xff516480);
