import 'dart:ui';
import 'package:complitrack/presentation/screens/auditee/page_geometry.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  for (final size in [
    const Size(1920, 1080),
    const Size(1080, 1920),
    const Size(1280, 960),
    const Size(960, 960)
  ]) {
    test('portrait PNG frame matches centered camera preview at $size', () {
      for (final inset in [0.0, 0.05, 0.22]) {
        final rect = pageCrop(size, inset);
        expect((rect.center - size.center(Offset.zero)).distance,
            lessThan(0.00001));
        expect(rect.width / rect.height, closeTo(pageRatio, 0.00001));
        expect(rect.width, lessThan(rect.height));
        expect(rect.left, greaterThanOrEqualTo(-0.00001));
        expect(rect.top, greaterThanOrEqualTo(-0.00001));
        final scale = size.aspectRatio >= pageRatio
            ? size.height
            : size.width / pageRatio;
        expect(rect.height, closeTo(scale * (1 - 2 * inset), 0.001));
      }
    });
  }
}
