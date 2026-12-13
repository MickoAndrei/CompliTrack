import 'dart:convert';
import 'dart:typed_data';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;

class CarLog {
  CarLog.fromJson(Map<String, dynamic> data)
      : headings = List<String>.from(data['headings']),
        rows = [for (final row in data['rows']) List<String>.from(row)];
  final List<String> headings;
  final List<List<String>> rows;

  Uint8List csv() {
    String quote(String value) {
      final safe =
          RegExp(r'^\s*[=+@-]|^[\t\r\n]').hasMatch(value) ? "'$value" : value;
      return '"${safe.replaceAll('"', '""')}"';
    }

    return Uint8List.fromList(utf8.encode('\uFEFF${[
      headings,
      ...rows
    ].map((row) => row.map(quote).join(',')).join('\r\n')}'));
  }

  // A PDF table row cannot break across pages. Continue long fields in smaller rows.
  Iterable<List<String>> _printRows() sync* {
    for (final row in rows) {
      final parts = row.map((value) {
        final chunks = <String>[];
        var text = StringBuffer();
        var lines = 0;
        for (final rune in value.runes) {
          text.writeCharCode(rune);
          if (rune == 10) lines++;
          if (text.length >= 300 || lines >= 22) {
            chunks.add(text.toString());
            text = StringBuffer();
            lines = 0;
          }
        }
        if (text.isNotEmpty || chunks.isEmpty) chunks.add(text.toString());
        return chunks;
      }).toList();
      for (var i = 0; parts.any((p) => i < p.length); i++) {
        yield [for (final p in parts) i < p.length ? p[i] : ''];
      }
    }
  }

  Future<Uint8List> pdf() async {
    final document = pw.Document();
    document.addPage(pw.MultiPage(
        pageFormat: PdfPageFormat.a3.landscape,
        margin: const pw.EdgeInsets.all(28),
        maxPages: rows.length * 20 + 10,
        header: (context) => pw.Padding(
            padding: const pw.EdgeInsets.only(bottom: 12),
            child: pw.Text(
                'USTP Corrective Action Request (CAR) Log   |   FM-USTP-009-2   |   ${rows.length} formal CARs   |   ${DateTime.now().toIso8601String().substring(0, 10)}')),
        footer: (context) =>
            pw.Text('Page ${context.pageNumber} of ${context.pagesCount}'),
        build: (context) => [
              pw.TableHelper.fromTextArray(
                  headers: headings,
                  data: _printRows().toList(),
                  headerStyle: pw.TextStyle(
                      fontSize: 9,
                      fontWeight: pw.FontWeight.bold,
                      color: PdfColors.white),
                  headerDecoration:
                      const pw.BoxDecoration(color: PdfColors.blue900),
                  cellStyle: const pw.TextStyle(fontSize: 8),
                  cellPadding: const pw.EdgeInsets.all(5),
                  border: pw.TableBorder.all(color: PdfColors.grey400),
                  columnWidths: {
                    for (int i = 0; i < headings.length; i++)
                      i: pw.FlexColumnWidth(i == 6 || i == 13 ? 2 : 1)
                  })
            ]));
    return document.save();
  }
}
