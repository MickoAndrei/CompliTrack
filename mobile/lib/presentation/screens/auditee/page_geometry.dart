import 'dart:math' as math;
import 'dart:ui';

const pageRatio = 1 / math.sqrt2;

// Match the centered object-fit: cover video and the visible portrait frame.
Rect pageCrop(Size source, double inset) {
  final h = math.min(source.height, source.width / pageRatio) * (1 - 2 * inset);
  return Rect.fromCenter(
      center: source.center(Offset.zero), width: h * pageRatio, height: h);
}
