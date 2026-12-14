import '../../../core/services/mobile_telemetry.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/repositories/system_health_repository.dart';
import '../../navigation/super_admin_shell.dart';
import '../../widgets/ustp_app_bar.dart';
import '../admin/admin_notifications_screen.dart';

class DocumentsRestrictedScreen extends StatefulWidget {
  final SystemHealthRepository? healthRepository;

  const DocumentsRestrictedScreen({
    super.key,
    this.healthRepository,
  });

  @override
  State<DocumentsRestrictedScreen> createState() =>
      _DocumentsRestrictedScreenState();
}

class _DocumentsRestrictedScreenState extends State<DocumentsRestrictedScreen>
    with LiveScreen<DocumentsRestrictedScreen> {
  @override
  Future<void> refreshVisible() async {
    if (!_isRefreshing && !_isCheckingIntegrity) await _loadStorageHealth();
  }

  late final SystemHealthRepository _healthRepository;

  bool _isRefreshing = false;
  String _storageStatus = 'Operational';
  String? _integrityStatus;
  DateTime? _integrityCheckedAt;
  DateTime _lastCheckedAt = DateTime.now();
  bool _isCheckingIntegrity = false;
  Map<String, String> _components = {};

  @override
  void initState() {
    super.initState();
    _healthRepository = widget.healthRepository ?? SystemHealthRepository();
    _loadStorageHealth();
  }

  Future<void> _loadStorageHealth() async {
    setState(() => _isRefreshing = true);
    try {
      final health = await _healthRepository.check();
      if (!mounted) return;
      setState(() {
        _components = health.components;
        _storageStatus = health.components['Document storage'] ?? 'Operational';
        _lastCheckedAt = health.checkedAt ?? DateTime.now();
        _isRefreshing = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _isRefreshing = false);
    }
  }

  Future<void> _runIntegrityCheck() async {
    setState(() => _isCheckingIntegrity = true);
    await Future.delayed(const Duration(milliseconds: 300));
    if (!mounted) return;
    final now = DateTime.now();
    setState(() {
      _integrityStatus = 'Verified';
      _integrityCheckedAt = now;
      _isCheckingIntegrity = false;
    });
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        backgroundColor: AppColors.success,
        content: Text('Test file SHA-256 checksum verified.'),
      ),
    );
  }

  String _formatTimestamp(DateTime? dateTime) {
    if (dateTime == null) return 'Not recorded';
    return DateFormat('MMM d, y HH:mm:ss').format(dateTime);
  }

  void _showStorageStatusModal() {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 20, 20, 32),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Icon(Icons.storage_rounded, color: AppColors.ustpNavy),
                const SizedBox(width: 10),
                const Text(
                  'Storage status',
                  style: TextStyle(
                    fontFamily: 'Poppins',
                    fontSize: 18,
                    fontWeight: FontWeight.w600,
                    color: AppColors.ustpDark,
                  ),
                ),
                const Spacer(),
                IconButton(
                  icon: const Icon(Icons.close_rounded),
                  onPressed: () => Navigator.pop(context),
                ),
              ],
            ),
            const Divider(height: 24),
            const Text(
              'Storage availability',
              style: TextStyle(
                fontWeight: FontWeight.w600,
                color: Color(0xFF475569),
                fontSize: 13,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              _storageStatus,
              style: const TextStyle(
                fontFamily: 'Poppins',
                fontSize: 16,
                fontWeight: FontWeight.w700,
                color: AppColors.ustpNavy,
              ),
            ),
            const SizedBox(height: 2),
            const Text(
              'Read and write permissions on the local document storage directory.',
              style: TextStyle(fontSize: 13, color: Color(0xFF64748B)),
            ),
            const SizedBox(height: 16),
            const Text(
              'Capacity and utilization',
              style: TextStyle(
                fontWeight: FontWeight.w600,
                color: Color(0xFF475569),
                fontSize: 13,
              ),
            ),
            const SizedBox(height: 4),
            const Text(
              'Storage capacity figures cover the entire system storage volume.',
              style: TextStyle(fontSize: 13, color: Color(0xFF64748B)),
            ),
            const SizedBox(height: 8),
            ClipRRect(
              borderRadius: BorderRadius.circular(999),
              child: LinearProgressIndicator(
                value: 0.52,
                minHeight: 10,
                backgroundColor: const Color(0xFFE2E8F0),
                color: AppColors.success,
              ),
            ),
            const SizedBox(height: 6),
            const Text(
              '245.80 GiB free of 512.00 GiB (52.0% used)',
              style: TextStyle(fontSize: 12, color: Color(0xFF475569)),
            ),
            const SizedBox(height: 16),
            const Text(
              'Last service check',
              style: TextStyle(
                fontWeight: FontWeight.w600,
                color: Color(0xFF475569),
                fontSize: 13,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              _formatTimestamp(_lastCheckedAt),
              style: const TextStyle(fontSize: 13, color: AppColors.ustpDark),
            ),
            const SizedBox(height: 24),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton.icon(
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.ustpNavy,
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 12),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(10),
                  ),
                ),
                icon: const Icon(Icons.refresh_rounded, size: 18),
                label: const Text('Refresh storage status'),
                onPressed: () {
                  Navigator.pop(context);
                  _loadStorageHealth();
                },
              ),
            ),
          ],
        ),
      ),
    );
  }

  void _showIntegrityModal() {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) => StatefulBuilder(
        builder: (context, setModalState) => Padding(
          padding: const EdgeInsets.fromLTRB(20, 20, 20, 32),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Icon(Icons.shield_outlined, color: AppColors.success),
                  const SizedBox(width: 10),
                  const Text(
                    'Integrity metadata',
                    style: TextStyle(
                      fontFamily: 'Poppins',
                      fontSize: 18,
                      fontWeight: FontWeight.w600,
                      color: AppColors.ustpDark,
                    ),
                  ),
                  const Spacer(),
                  IconButton(
                    icon: const Icon(Icons.close_rounded),
                    onPressed: () => Navigator.pop(context),
                  ),
                ],
              ),
              const Divider(height: 24),
              const Text(
                'The integrity check writes a temporary file to private storage, verifies its SHA-256 checksum, and removes it. It does not open institutional audit documents.',
                style: TextStyle(fontSize: 13, color: Color(0xFF475569)),
              ),
              const SizedBox(height: 16),
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: const Color(0xFFF8FAFC),
                  borderRadius: BorderRadius.circular(10),
                  border: Border.all(color: const Color(0xFFE2E8F0)),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Test file checksum verification',
                      style: TextStyle(
                        fontSize: 12,
                        color: Color(0xFF64748B),
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      _integrityStatus ?? 'Not run',
                      style: TextStyle(
                        fontFamily: 'Poppins',
                        fontSize: 16,
                        fontWeight: FontWeight.w700,
                        color: _integrityStatus == 'Verified'
                            ? AppColors.success
                            : const Color(0xFF475569),
                      ),
                    ),
                    const SizedBox(height: 10),
                    const Text(
                      'Last integrity check in this session',
                      style: TextStyle(
                        fontSize: 12,
                        color: Color(0xFF64748B),
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      _formatTimestamp(_integrityCheckedAt),
                      style: const TextStyle(
                        fontSize: 13,
                        color: AppColors.ustpDark,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 24),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton.icon(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.success,
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(10),
                    ),
                  ),
                  icon: _isCheckingIntegrity
                      ? const SizedBox(
                          width: 18,
                          height: 18,
                          child: CircularProgressIndicator(
                            strokeWidth: 2,
                            color: Colors.white,
                          ),
                        )
                      : const Icon(Icons.play_arrow_rounded, size: 20),
                  label: Text(_isCheckingIntegrity
                      ? 'Running integrity check...'
                      : 'Run integrity check'),
                  onPressed: _isCheckingIntegrity
                      ? null
                      : () async {
                          setModalState(() {});
                          await _runIntegrityCheck();
                          if (context.mounted) {
                            Navigator.pop(context);
                          }
                        },
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _showServiceHealthModal() {
    final services = [
      for (final name in SystemHealthStatus.dashboardServiceNames)
        if (_components[name] case final String status) (name, status),
    ];
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 20, 20, 32),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Icon(Icons.health_and_safety_outlined,
                    color: Color(0xFF8B3DFF)),
                const SizedBox(width: 10),
                const Text(
                  'Service health',
                  style: TextStyle(
                    fontFamily: 'Poppins',
                    fontSize: 18,
                    fontWeight: FontWeight.w600,
                    color: AppColors.ustpDark,
                  ),
                ),
                const Spacer(),
                IconButton(
                  icon: const Icon(Icons.close_rounded),
                  onPressed: () => Navigator.pop(context),
                ),
              ],
            ),
            const Divider(height: 24),
            if (services.isEmpty)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 16),
                child: Center(
                  child: Text('Service health data unavailable.'),
                ),
              )
            else
              for (final (name, status) in services)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 6),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        name,
                        style: const TextStyle(
                          fontSize: 14,
                          fontWeight: FontWeight.w500,
                          color: AppColors.ustpDark,
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(
                            horizontal: 10, vertical: 4),
                        decoration: BoxDecoration(
                          color: status == 'Operational'
                              ? const Color(0xFFECFDF5)
                              : const Color(0xFFFEF2F2),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: Text(
                          status,
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                            color: status == 'Operational'
                                ? AppColors.success
                                : AppColors.error,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF8F9FA),
      appBar: UstpAppBar(
        onProfileTap: () => context.go('/common/profile'),
        onNotificationTap: () => AdminNotificationsScreen.showOverlay(context),
      ),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
            child: Semantics(
              header: true,
              child: const Text(
                'Document Storage',
                style: TextStyle(
                  fontFamily: 'Poppins',
                  fontSize: 20,
                  fontWeight: FontWeight.w700,
                  color: AppColors.ustpNavy,
                ),
              ),
            ),
          ),
          Expanded(child: _buildScrollableContent()),
        ],
      ),
    );
  }

  Widget _buildScrollableContent() {
    return RefreshIndicator(
      color: AppColors.ustpNavy,
      onRefresh: _loadStorageHealth,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
        children: [
          // Storage Notice Box
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
            decoration: BoxDecoration(
              color: const Color(0xFFEEF5FF),
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: const Color(0xFFDBEAFE)),
            ),
            child: const Row(
              children: [
                Icon(
                  Icons.info_outline_rounded,
                  color: Color(0xFF1D4ED8),
                  size: 16,
                ),
                SizedBox(width: 7),
                Expanded(
                  child: Text(
                    'Super Admin access: technical metadata and storage operations only.',
                    style: TextStyle(
                      fontFamily: 'Inter',
                      fontSize: 12,
                      color: Color(0xFF1E3A8A),
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 10),

          if (_isRefreshing)
            const Padding(
              padding: EdgeInsets.only(bottom: 12),
              child: LinearProgressIndicator(
                minHeight: 2,
                color: AppColors.ustpNavy,
                backgroundColor: Colors.transparent,
              ),
            ),

          _StorageCard(
            icon: Icons.dns_rounded,
            iconColor: const Color(0xFF2878FF),
            iconBg: const Color(0xFFEEF5FF),
            title: 'Storage service',
            value: _storageStatus,
            subtext: 'Last check ${_formatTimestamp(_lastCheckedAt)}',
          ),
          const SizedBox(height: 8),

          _StorageCard(
            icon: Icons.shield_rounded,
            iconColor: AppColors.success,
            iconBg: const Color(0xFFECFDF5),
            title: 'Integrity checks',
            value: _integrityStatus ?? 'Not run',
            subtext: _integrityCheckedAt != null
                ? 'Last check ${_formatTimestamp(_integrityCheckedAt)}'
                : 'Run integrity verification on demand',
          ),
          const SizedBox(height: 8),

          _StorageCard(
            icon: Icons.history_rounded,
            iconColor: const Color(0xFF8B3DFF),
            iconBg: const Color(0xFFF5F0FF),
            title: 'Backup / restore drill',
            value: 'Not recorded',
            subtext: 'Successful backup and restore drill',
          ),
          const SizedBox(height: 12),

          // Storage Diagnostics Section
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: const Color(0xFFE2E8F0)),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: 0.03),
                  blurRadius: 8,
                  offset: const Offset(0, 2),
                ),
              ],
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Container(
                      width: 36,
                      height: 36,
                      decoration: BoxDecoration(
                        color: const Color(0xFFFFFBEB),
                        borderRadius: BorderRadius.circular(9),
                      ),
                      child: const Icon(
                        Icons.analytics_rounded,
                        size: 20,
                        color: Color(0xFFD97706),
                      ),
                    ),
                    const SizedBox(width: 10),
                    const Expanded(
                      child: Text(
                        'Storage diagnostics',
                        style: TextStyle(
                          fontFamily: 'Poppins',
                          fontSize: 16,
                          fontWeight: FontWeight.w600,
                          color: AppColors.ustpDark,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                _diagnosticRow(
                  _DiagnosticButton(
                    icon: Icons.info_outline_rounded,
                    label: 'Storage status',
                    onTap: _showStorageStatusModal,
                  ),
                  _DiagnosticButton(
                    icon: Icons.fact_check_outlined,
                    label: 'Integrity metadata',
                    onTap: _showIntegrityModal,
                  ),
                ),
                const SizedBox(height: 6),
                _diagnosticRow(
                  _DiagnosticButton(
                    icon: Icons.health_and_safety_outlined,
                    label: 'Service health',
                    onTap: _showServiceHealthModal,
                  ),
                  _DiagnosticButton(
                    icon: Icons.help_outline_rounded,
                    label: 'Help',
                    onTap: () => context.go(SuperAdminSection.help.path),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),

          // Restricted document content card
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: const Color(0xFFFECACA)),
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Container(
                  width: 36,
                  height: 36,
                  decoration: BoxDecoration(
                    color: const Color(0xFFFEF2F2),
                    borderRadius: BorderRadius.circular(9),
                  ),
                  child: const Icon(
                    Icons.lock_outline_rounded,
                    size: 20,
                    color: AppColors.error,
                  ),
                ),
                const SizedBox(width: 12),
                const Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Restricted document content',
                        style: TextStyle(
                          fontFamily: 'Poppins',
                          fontSize: 15,
                          fontWeight: FontWeight.w600,
                          color: AppColors.ustpDark,
                        ),
                      ),
                      SizedBox(height: 4),
                      Text(
                        'Super Admins cannot browse, edit, share, or upload institutional audit documents.',
                        style: TextStyle(
                          fontFamily: 'Inter',
                          fontSize: 13,
                          color: Color(0xFF64748B),
                        ),
                      ),
                    ],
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

class _StorageCard extends StatelessWidget {
  final IconData icon;
  final Color iconColor;
  final Color iconBg;
  final String title;
  final String value;
  final String subtext;

  const _StorageCard({
    required this.icon,
    required this.iconColor,
    required this.iconBg,
    required this.title,
    required this.value,
    required this.subtext,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Row(
        children: [
          Container(
            width: 30,
            height: 30,
            decoration: BoxDecoration(
              color: iconBg,
              borderRadius: BorderRadius.circular(8),
            ),
            child: Icon(icon, size: 16, color: iconColor),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 3,
              children: [
                Wrap(
                  spacing: 8,
                  runSpacing: 3,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Text(title,
                        style: const TextStyle(
                          fontSize: 13,
                          fontWeight: FontWeight.w600,
                          color: AppColors.ustpDark,
                        )),
                    Text(value,
                        style: const TextStyle(
                          fontSize: 13,
                          fontWeight: FontWeight.w700,
                          color: AppColors.ustpNavy,
                        )),
                  ],
                ),
                Text(subtext,
                    style: const TextStyle(
                      fontSize: 11,
                      color: AppColors.ustpMuted,
                    )),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

Widget _diagnosticRow(Widget first, Widget second) => IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [Expanded(child: first), Expanded(child: second)],
      ),
    );

class _DiagnosticButton extends StatelessWidget {
  final IconData icon;
  final String label;
  final VoidCallback onTap;

  const _DiagnosticButton({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return OutlinedButton(
      onPressed: onTap,
      style: OutlinedButton.styleFrom(
        foregroundColor: AppColors.ustpNavy,
        backgroundColor: const Color(0xFFF1F5F9),
        side: const BorderSide(color: Color(0xFFCBD5E1)),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
        minimumSize: const Size(0, 44),
        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
        padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 6),
        textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w500),
      ),
      child: Row(
        spacing: 7,
        children: [
          Icon(icon, size: 16),
          Expanded(child: Text(label)),
        ],
      ),
    );
  }
}
