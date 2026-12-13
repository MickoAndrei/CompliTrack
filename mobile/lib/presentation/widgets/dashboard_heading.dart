import 'package:flutter/material.dart';

import '../../core/constants/app_colors.dart';

class DashboardHeading extends StatelessWidget {
  const DashboardHeading(this.title, {super.key}) : _workspace = false;

  const DashboardHeading.workspace(this.title, {super.key}) : _workspace = true;

  final String title;
  final bool _workspace;

  @override
  Widget build(BuildContext context) {
    if (_workspace) {
      return Semantics(
        header: true,
        child: Text(
          title,
          style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                color: AppColors.ustpNavy,
                fontWeight: FontWeight.w700,
                letterSpacing: -.6,
              ),
        ),
      );
    }
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 17, vertical: 9),
      child: Semantics(
        header: true,
        child: Text(
          title,
          style: const TextStyle(
            fontFamily: 'Poppins',
            fontSize: 20,
            fontWeight: FontWeight.w700,
            color: AppColors.ustpNavy,
          ),
        ),
      ),
    );
  }
}
