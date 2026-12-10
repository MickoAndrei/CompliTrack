import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/constants/app_icons.dart';
import '../../../data/models/assigned_audit_model.dart';
import '../../../data/repositories/compliance_repository.dart';
import '../../widgets/auditor_page_header.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/status_badge.dart';
import '../../widgets/ustp_app_bar.dart';

class ChecksListScreen extends StatefulWidget {
  const ChecksListScreen({super.key});

  @override
  State<ChecksListScreen> createState() => _ChecksListScreenState();
}

class _ChecksListScreenState extends State<ChecksListScreen> {
  final _repository = ComplianceRepository();
  late Future<AssignedAuditsResponseModel> _futureResponse;

  final _searchController = TextEditingController();
  String _selectedDepartmentId = '';
  String _selectedStatus = '';

  @override
  void initState() {
    super.initState();
    _loadAudits();
  }

  void _loadAudits() {
    _futureResponse = _repository.getAssignedAudits(
      search: _searchController.text.trim(),
      departmentId: _selectedDepartmentId,
      status: _selectedStatus,
      perPage: 100,
    );
  }

  Future<void> _refresh() async {
    setState(() => _loadAudits());
    await _futureResponse;
  }

  void _clearFilters() {
    setState(() {
      _searchController.clear();
      _selectedDepartmentId = '';
      _selectedStatus = '';
      _loadAudits();
    });
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: UstpAppBar(
        onNotificationTap: () async =>
            context.go('/auditor/profile/notifications'),
      ),
      body: FutureBuilder<AssignedAuditsResponseModel>(
        future: _futureResponse,
        builder: (context, snapshot) {
          if (snapshot.hasError) {
            return _AuditsError(onRetry: _refresh);
          }
          if (!snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }

          final response = snapshot.data!;
          final summary = response.summary;
          final audits = response.audits;
          final departments = response.departments;

          return RefreshIndicator(
            onRefresh: _refresh,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(12, 0, 12, 32),
              children: [
                const AuditorPageHeader(
                  title: 'My Assigned Audits',
                  subtitle:
                      'Manage your checklists, monitor progress, and track submissions.',
                ),
                _SummaryCards(summary: summary),
                const SizedBox(height: 12),
                _FilterToolbar(
                  searchController: _searchController,
                  departments: departments,
                  selectedDepartmentId: _selectedDepartmentId,
                  selectedStatus: _selectedStatus,
                  onSearchSubmitted: (_) => setState(() => _loadAudits()),
                  onDepartmentChanged: (val) => setState(() {
                    _selectedDepartmentId = val ?? '';
                    _loadAudits();
                  }),
                  onStatusChanged: (val) => setState(() {
                    _selectedStatus = val ?? '';
                    _loadAudits();
                  }),
                  onClear: _clearFilters,
                ),
                const SizedBox(height: 12),
                if (audits.isEmpty)
                  const SizedBox(
                    height: 280,
                    child: EmptyState(
                      title: 'No assigned audits found',
                      subtitle:
                          'No audits match your current filters or assignments.',
                      icon: AppIcons.compliance,
                    ),
                  )
                else
                  for (final audit in audits)
                    _AssignedAuditCard(audit: audit),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _SummaryCards extends StatelessWidget {
  const _SummaryCards({required this.summary});

  final AssignedAuditsSummaryModel summary;

  @override
  Widget build(BuildContext context) {
    return GridView.count(
      crossAxisCount: 2,
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      crossAxisSpacing: 8,
      mainAxisSpacing: 8,
      childAspectRatio: 2.2,
      children: [
        _MetricCard(
          label: 'TOTAL AUDITS',
          value: summary.total,
          icon: AppIcons.compliance,
          iconColor: AppColors.ustpNavy,
        ),
        _MetricCard(
          label: 'IN PROGRESS',
          value: summary.inProgress,
          icon: AppIcons.inProgress,
          iconColor: AppColors.warning,
        ),
        _MetricCard(
          label: 'AWAITING REVIEW',
          value: summary.awaitingReview,
          icon: AppIcons.open,
          iconColor: AppColors.info,
        ),
        _MetricCard(
          label: 'COMPLETED',
          value: summary.completed,
          icon: AppIcons.closed,
          iconColor: AppColors.success,
        ),
      ],
    );
  }
}

class _MetricCard extends StatelessWidget {
  const _MetricCard({
    required this.label,
    required this.value,
    required this.icon,
    required this.iconColor,
  });

  final String label;
  final int value;
  final IconData icon;
  final Color iconColor;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(8),
      decoration: BoxDecoration(
        color: AppColors.ustpWhite,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Row(
        children: [
          Container(
            padding: const EdgeInsets.all(7),
            decoration: BoxDecoration(
              color: AppColors.ustpLight,
              borderRadius: BorderRadius.circular(8),
            ),
            child: Icon(icon, size: 16, color: iconColor),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 8,
                    fontWeight: FontWeight.w600,
                    color: AppColors.ustpMuted,
                  ),
                ),
                Text(
                  '$value',
                  style: const TextStyle(
                    fontFamily: 'Poppins',
                    fontSize: 16,
                    fontWeight: FontWeight.bold,
                    color: AppColors.ustpDark,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _FilterToolbar extends StatelessWidget {
  const _FilterToolbar({
    required this.searchController,
    required this.departments,
    required this.selectedDepartmentId,
    required this.selectedStatus,
    required this.onSearchSubmitted,
    required this.onDepartmentChanged,
    required this.onStatusChanged,
    required this.onClear,
  });

  final TextEditingController searchController;
  final List<Map<String, String>> departments;
  final String selectedDepartmentId;
  final String selectedStatus;
  final ValueChanged<String> onSearchSubmitted;
  final ValueChanged<String?> onDepartmentChanged;
  final ValueChanged<String?> onStatusChanged;
  final VoidCallback onClear;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: AppColors.ustpWhite,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        children: [
          TextField(
            controller: searchController,
            onSubmitted: onSearchSubmitted,
            style: const TextStyle(fontSize: 11),
            decoration: InputDecoration(
              hintText: 'Search audit title, reference, or department...',
              hintStyle: const TextStyle(fontSize: 10, color: AppColors.ustpMuted),
              prefixIcon: const Icon(AppIcons.search, size: 16),
              suffixIcon: searchController.text.isNotEmpty
                  ? IconButton(
                      icon: const Icon(AppIcons.close, size: 14),
                      onPressed: () {
                        searchController.clear();
                        onSearchSubmitted('');
                      },
                    )
                  : null,
              isDense: true,
              contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
              border: OutlineInputBorder(
                borderRadius: BorderRadius.circular(8),
                borderSide: const BorderSide(color: Color(0xFFCBD5E1)),
              ),
              enabledBorder: OutlineInputBorder(
                borderRadius: BorderRadius.circular(8),
                borderSide: const BorderSide(color: Color(0xFFCBD5E1)),
              ),
            ),
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(
                child: DropdownButtonFormField<String>(
                  // ignore: deprecated_member_use
                  value: selectedDepartmentId.isEmpty ? '' : selectedDepartmentId,
                  isExpanded: true,
                  style: const TextStyle(fontSize: 10, color: AppColors.ustpDark),
                  decoration: InputDecoration(
                    isDense: true,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                    border: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(6),
                      borderSide: const BorderSide(color: Color(0xFFCBD5E1)),
                    ),
                  ),
                  items: [
                    const DropdownMenuItem(value: '', child: Text('All Departments')),
                    for (final dept in departments)
                      DropdownMenuItem(
                        value: dept['id'],
                        child: Text(dept['name'] ?? '', overflow: TextOverflow.ellipsis),
                      ),
                  ],
                  onChanged: onDepartmentChanged,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: DropdownButtonFormField<String>(
                  // ignore: deprecated_member_use
                  value: selectedStatus.isEmpty ? '' : selectedStatus,
                  isExpanded: true,
                  style: const TextStyle(fontSize: 10, color: AppColors.ustpDark),
                  decoration: InputDecoration(
                    isDense: true,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                    border: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(6),
                      borderSide: const BorderSide(color: Color(0xFFCBD5E1)),
                    ),
                  ),
                  items: const [
                    DropdownMenuItem(value: '', child: Text('All Statuses')),
                    DropdownMenuItem(value: 'draft', child: Text('Draft')),
                    DropdownMenuItem(value: 'ready', child: Text('Ready')),
                    DropdownMenuItem(value: 'in_progress', child: Text('In Progress')),
                    DropdownMenuItem(value: 'submitted', child: Text('Submitted')),
                    DropdownMenuItem(value: 'returned', child: Text('Returned')),
                    DropdownMenuItem(value: 'accepted', child: Text('Accepted')),
                  ],
                  onChanged: onStatusChanged,
                ),
              ),
              if (selectedDepartmentId.isNotEmpty ||
                  selectedStatus.isNotEmpty ||
                  searchController.text.isNotEmpty) ...[
                const SizedBox(width: 6),
                IconButton(
                  tooltip: 'Clear Filters',
                  icon: const Icon(AppIcons.close, size: 16, color: AppColors.error),
                  onPressed: onClear,
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }
}

class _AssignedAuditCard extends StatelessWidget {
  const _AssignedAuditCard({required this.audit});

  final AssignedAuditModel audit;

  @override
  Widget build(BuildContext context) {
    final progress = audit.progress;
    final feedback = audit.feedback;

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.fromLTRB(12, 11, 12, 10),
      decoration: BoxDecoration(
        color: AppColors.ustpWhite,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  audit.code,
                  style: const TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.bold,
                    color: AppColors.ustpNavy,
                  ),
                ),
              ),
              StatusBadge(status: audit.status),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            audit.title,
            style: const TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w600,
              color: AppColors.ustpDark,
            ),
          ),
          const SizedBox(height: 6),
          _DetailRow(
            icon: Icons.business,
            text: audit.department,
          ),
          _DetailRow(
            icon: Icons.calendar_today,
            text: audit.scheduled,
          ),
          if (audit.process.isNotEmpty)
            _DetailRow(
              icon: Icons.miscellaneous_services,
              text: 'Process: ${audit.process}',
            ),
          const SizedBox(height: 8),
          Container(
            padding: const EdgeInsets.all(8),
            decoration: BoxDecoration(
              color: AppColors.ustpLight,
              borderRadius: BorderRadius.circular(8),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      'Checklist Progress (${progress.percent}%)',
                      style: const TextStyle(
                        fontSize: 9,
                        fontWeight: FontWeight.bold,
                        color: AppColors.ustpDark,
                      ),
                    ),
                    Text(
                      '${progress.evaluated} / ${progress.total} evaluated',
                      style: const TextStyle(
                        fontSize: 8,
                        color: AppColors.ustpMuted,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 5),
                ClipRRect(
                  borderRadius: BorderRadius.circular(4),
                  child: LinearProgressIndicator(
                    value: progress.total > 0
                        ? progress.evaluated / progress.total
                        : 0,
                    minHeight: 6,
                    backgroundColor: const Color(0xFFE2E8F0),
                    valueColor: AlwaysStoppedAnimation<Color>(
                      _progressColor(audit.status),
                    ),
                  ),
                ),
                const SizedBox(height: 6),
                Row(
                  children: [
                    _BadgeChip(
                      label: '${progress.c} Compliant',
                      color: AppColors.success,
                    ),
                    const SizedBox(width: 5),
                    _BadgeChip(
                      label: '${progress.n} Non-Compliant',
                      color: AppColors.error,
                    ),
                    const SizedBox(width: 5),
                    _BadgeChip(
                      label: '${progress.o} Observation',
                      color: AppColors.warning,
                    ),
                  ],
                ),
              ],
            ),
          ),
          if (feedback != null && feedback.notes.isNotEmpty) ...[
            const SizedBox(height: 8),
            Container(
              padding: const EdgeInsets.all(8),
              decoration: BoxDecoration(
                color: const Color(0xFFFEF2F2),
                borderRadius: BorderRadius.circular(8),
                border: Border.all(color: const Color(0xFFFCA5A5)),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Row(
                    children: [
                      Icon(Icons.warning_amber_rounded, size: 12, color: AppColors.error),
                      SizedBox(width: 4),
                      Text(
                        'Feedback & Revision Required',
                        style: TextStyle(
                          fontSize: 9,
                          fontWeight: FontWeight.bold,
                          color: AppColors.error,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 3),
                  Text(
                    feedback.notes,
                    style: const TextStyle(
                      fontSize: 9,
                      color: AppColors.ustpDark,
                    ),
                  ),
                ],
              ),
            ),
          ],
          const Padding(
            padding: EdgeInsets.only(top: 8),
            child: Divider(height: 1, color: Color(0xFFE2E8F0)),
          ),
          const SizedBox(height: 6),
          Row(
            mainAxisAlignment: MainAxisAlignment.end,
            children: [
              FilledButton.icon(
                onPressed: () {
                  // Link to audit detail / workspace in web parity
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(
                      content: Text('Opening ${audit.code} workspace: ${audit.action}'),
                      duration: const Duration(seconds: 2),
                    ),
                  );
                },
                style: FilledButton.styleFrom(
                  backgroundColor: _actionButtonColor(audit.status),
                  foregroundColor: AppColors.ustpWhite,
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                  minimumSize: const Size(80, 28),
                  textStyle: const TextStyle(
                    fontSize: 10,
                    fontWeight: FontWeight.bold,
                  ),
                ),
                icon: const Icon(Icons.arrow_forward, size: 12),
                label: Text(audit.action),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Color _progressColor(String status) => switch (status) {
        'accepted' => AppColors.success,
        'submitted' => AppColors.info,
        'returned' => AppColors.error,
        _ => AppColors.ustpNavy,
      };

  Color _actionButtonColor(String status) => switch (status) {
        'draft' || 'ready' || 'in_progress' || 'returned' => AppColors.ustpNavy,
        'submitted' => AppColors.info,
        'accepted' => AppColors.success,
        _ => AppColors.ustpNavy,
      };
}

class _DetailRow extends StatelessWidget {
  const _DetailRow({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 3),
      child: Row(
        children: [
          Icon(icon, size: 12, color: AppColors.ustpMuted),
          const SizedBox(width: 6),
          Expanded(
            child: Text(
              text,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontSize: 9,
                color: AppColors.ustpMuted,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _BadgeChip extends StatelessWidget {
  const _BadgeChip({required this.label, required this.color});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 2),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Text(
        label,
        style: TextStyle(
          fontSize: 8,
          fontWeight: FontWeight.bold,
          color: color,
        ),
      ),
    );
  }
}

class _AuditsError extends StatelessWidget {
  const _AuditsError({required this.onRetry});

  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Text('Could not load assigned audits.'),
          const SizedBox(height: 10),
          OutlinedButton.icon(
            onPressed: onRetry,
            icon: const Icon(AppIcons.refresh),
            label: const Text('Retry'),
          ),
        ],
      ),
    );
  }
}
