import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/constants/api_constants.dart';
import '../../../core/constants/app_colors.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/ustp_app_bar.dart';

Future<void> openAdminPortal(BuildContext context, String path) async {
  final url = Uri.parse(ApiConstants.baseUrl).resolve(path);
  var opened = false;
  try {
    opened = await launchUrl(url, mode: LaunchMode.externalApplication);
  } catch (_) {
    // Report launcher failures the same way as an unsupported URL.
  }
  if (!opened && context.mounted) {
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
          content: Text('Could not open the CompliTrack web portal.')),
    );
  }
}

class AdminPortalSectionScreen extends StatelessWidget {
  const AdminPortalSectionScreen({
    super.key,
    required this.title,
    required this.path,
    required this.icon,
    this.description,
  });

  final String title;
  final String path;
  final IconData icon;
  final String? description;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: const UstpAppBar(),
      body: ListView(
        children: [
          DashboardHeading(title),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 17),
            child: Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (description != null) ...[
                      Text(description!),
                      const SizedBox(height: 12),
                    ],
                    FilledButton.icon(
                      onPressed: () => openAdminPortal(context, path),
                      icon: Icon(icon),
                      label: const Text('Open in web portal'),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
