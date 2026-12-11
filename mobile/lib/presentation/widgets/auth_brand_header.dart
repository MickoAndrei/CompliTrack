import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';
import 'ustp_logo.dart';

class AuthBrandHeader extends StatelessWidget {
  const AuthBrandHeader({super.key});

  @override
  Widget build(BuildContext context) => SizedBox(
        height: 220,
        width: double.infinity,
        child: Stack(
          clipBehavior: Clip.hardEdge,
          children: [
            const Positioned.fill(
              child: ColoredBox(color: AppColors.ustpNavy),
            ),
            const Positioned(
              top: -48,
              right: -48,
              child: _HeaderCircle(diameter: 138),
            ),
            const Positioned(
              left: -30,
              top: 110,
              child: _HeaderCircle(diameter: 140),
            ),
            Positioned(
              left: 20,
              bottom: 20,
              child: const UstpLogo(fontSize: 18),
            ),
          ],
        ),
      );
}

class _HeaderCircle extends StatelessWidget {
  const _HeaderCircle({required this.diameter});
  final double diameter;

  @override
  Widget build(BuildContext context) => Container(
        width: diameter,
        height: diameter,
        decoration: const BoxDecoration(
          color: Color(0xFF102F68),
          shape: BoxShape.circle,
        ),
      );
}
