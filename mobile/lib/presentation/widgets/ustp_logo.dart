import 'package:flutter/material.dart';

class UstpLogo extends StatelessWidget {
  const UstpLogo({super.key, this.width = 148});

  final double width;

  @override
  Widget build(BuildContext context) {
    final imageHeight = width * 1087 / 1447;

    return SizedBox(
      width: width,
      height: width * 0.25 + 12,
      child: ClipRect(
        child: OverflowBox(
          // Clip the transparent top and bottom margins of the source PNG.
          maxHeight: imageHeight,
          child: Image.asset(
            'assets/images/complitrack_logo_white.png',
            width: width,
            height: imageHeight,
            fit: BoxFit.contain,
            semanticLabel: 'CompliTrack, USTP Quality Assurance',
          ),
        ),
      ),
    );
  }
}
