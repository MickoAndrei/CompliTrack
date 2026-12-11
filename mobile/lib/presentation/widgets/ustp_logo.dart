import 'package:flutter/material.dart';

import '../../core/constants/app_colors.dart';

class CompliTrackEmblem extends StatelessWidget {
  const CompliTrackEmblem({super.key, required this.size});

  final double size;

  @override
  Widget build(BuildContext context) => SizedBox.square(
        dimension: size,
        child: ClipOval(
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              // Leave a small margin between the web emblem and the circle.
              Positioned(
                left: -size * .048,
                top: -size * .285,
                width: size * 3.03,
                child: Image.asset(
                  'assets/images/complitrack-brand.png',
                  filterQuality: FilterQuality.high,
                  excludeFromSemantics: true,
                ),
              ),
            ],
          ),
        ),
      );
}

class UstpLogo extends StatelessWidget {
  static const brandSubtitle = 'USTP QUALITY ASSURANCE';

  final bool showEmblem;
  final bool isLightMode;
  final double fontSize;
  final String? subtitle;

  const UstpLogo({
    super.key,
    this.showEmblem = true,
    this.isLightMode = false,
    this.fontSize = 20,
    this.subtitle = brandSubtitle,
  });

  @override
  Widget build(BuildContext context) {
    final textColor = isLightMode ? AppColors.ustpNavy : AppColors.ustpWhite;
    final subtitleColor = AppColors.ustpMuted;

    return Row(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.center,
      children: [
        if (showEmblem) ...[
          CompliTrackEmblem(size: fontSize * 1.75),
          SizedBox(width: fontSize * 0.45),
        ],

        // CompliTrack Wordmark & Subtitle Column
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            RichText(
              text: TextSpan(
                style: TextStyle(
                  fontFamily: 'Poppins',
                  fontSize: fontSize,
                  fontWeight: FontWeight.bold,
                ),
                children: [
                  TextSpan(
                    text: 'Compli',
                    style: TextStyle(color: textColor),
                  ),
                  const TextSpan(
                    text: 'Track',
                    style: TextStyle(color: AppColors.ustpGold),
                  ),
                ],
              ),
            ),
            if (subtitle != null && subtitle!.isNotEmpty)
              Text(
                subtitle!,
                style: TextStyle(
                  fontFamily: 'Inter',
                  fontSize: fontSize * 0.42,
                  color: subtitleColor,
                  letterSpacing: 0.8,
                  fontWeight: FontWeight.w600,
                ),
              ),
          ],
        ),
      ],
    );
  }
}
