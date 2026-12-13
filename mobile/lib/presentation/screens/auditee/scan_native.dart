import 'dart:io';
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:cunning_document_scanner/cunning_document_scanner.dart';
import 'package:flutter/widgets.dart';

Stream<Uint8List> scanPages(BuildContext context) async* {
  if (!Platform.isAndroid && !Platform.isIOS) {
    throw const FormatException(
        'Use the mobile app or browser to scan a document.');
  }
  try {
    final result = await CunningDocumentScanner.scanDocuments(
      noOfPages: 100,
      scannerSource: ScannerSource.camera,
      output: ScanOutput.images,
    );
    if (result == null) return;
    if (result.images.isEmpty)
      throw const FormatException('No page was captured. Please try again.');
    for (final path in result.images) {
      if (!context.mounted) return;
      yield await encodeScanPng(await File(path).readAsBytes());
    }
    if (result.discardedPages > 0) {
      throw const FormatException(
          'Only the first 100 pages were included. Scan the remaining pages separately.');
    }
  } on CunningDocumentScannerException catch (e) {
    throw FormatException(e.code == 'permission_denied'
        ? 'Allow camera access to scan a document.'
        : 'Could not start the scanner. Try again or choose a file.');
  } finally {
    try {
      await CunningDocumentScanner.cleanCache();
    } on CunningDocumentScannerException {
      debugPrint('Unable to clear temporary document scans.');
    }
  }
}

// Bound the long edge so even a four-channel scan fits the 20 MB file limit.
Future<Uint8List> encodeScanPng(Uint8List bytes) async {
  final codec = await ui.instantiateImageCodecWithSize(
    await ui.ImmutableBuffer.fromUint8List(bytes),
    getTargetSize: (width, height) => width >= height
        ? ui.TargetImageSize(width: width.clamp(1, 2200))
        : ui.TargetImageSize(height: height.clamp(1, 2200)),
  );
  try {
    final image = (await codec.getNextFrame()).image;
    try {
      final data = await image.toByteData(format: ui.ImageByteFormat.png);
      if (data == null)
        throw const FormatException('Could not convert this page to PNG.');
      return Uint8List.sublistView(data);
    } finally {
      image.dispose();
    }
  } finally {
    codec.dispose();
  }
}
