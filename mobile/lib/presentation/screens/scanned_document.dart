import 'dart:typed_data';
import 'package:cross_file/cross_file.dart';
import 'package:file_picker/file_picker.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import '../../core/utils/file_validator.dart';

export 'auditee/scan_native.dart'
    if (dart.library.js_interop) 'auditee/scan_web.dart' show scanPages;

Future<PlatformFile> buildScannedDocument(
    List<Uint8List> pages, String name) async {
  if (pages.length == 1 && name.endsWith(".png"))
    return _ScannedPlatformFile(name: name, bytes: pages.single);
  final doc = pw.Document();
  for (final page in pages) {
    final image = pw.MemoryImage(page);
    final format = image.width! > image.height!
        ? PdfPageFormat.a4.landscape
        : PdfPageFormat.a4;
    doc.addPage(pw.Page(
      pageFormat: format,
      margin: pw.EdgeInsets.zero,
      build: (_) => pw.Image(image,
          fit: pw.BoxFit.contain, width: format.width, height: format.height),
    ));
    await Future<void>.delayed(Duration.zero);
  }
  final bytes = await doc.save();
  final error =
      FileValidator.validate(extension: 'pdf', sizeInBytes: bytes.length);
  if (error != null)
    throw const FormatException(
        'The combined PDF exceeds 20 MB. Remove a page or scan at a lower resolution.');
  return _ScannedPlatformFile(name: name, bytes: bytes);
}

base class _ScannedPlatformFile extends PlatformFile {
  _ScannedPlatformFile({required String name, required Uint8List bytes})
      : name = name,
        _bytes = bytes,
        uri = Uri.parse('memory://scanned/${Uri.encodeComponent(name)}');

  @override
  final String name;

  final Uint8List _bytes;

  @override
  final Uri uri;

  @override
  XFile get xFile => XFile.fromData(
        _bytes,
        name: name,
        mimeType: name.endsWith('.pdf') ? 'application/pdf' : 'image/png',
      );

  @override
  int? lengthSync() => _bytes.length;

  @override
  Future<int?> length() async => _bytes.length;

  @override
  Future<Uint8List> readAsBytes() async => _bytes;

  @override
  Stream<Uint8List> readAsByteStream() => Stream<Uint8List>.value(_bytes);
}
