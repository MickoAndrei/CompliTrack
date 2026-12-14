import 'dart:convert';
import 'dart:typed_data';

import 'package:complitrack/presentation/screens/auditee/scan_native.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('scanner converts non-PNG image data into a real PNG', () async {
    final input =
        base64Decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');
    final bytes = await encodeScanPng(input);
    expect(bytes.take(8), [137, 80, 78, 71, 13, 10, 26, 10]);
    final header = ByteData.sublistView(bytes);
    expect(header.getUint32(16), 1);
    expect(header.getUint32(20), 1);
  });

  test('a corrupt scan cannot be attached', () async {
    await expectLater(encodeScanPng(Uint8List(5)), throwsA(anything));
  });
}
