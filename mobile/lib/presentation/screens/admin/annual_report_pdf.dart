import 'dart:typed_data';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import '../../../data/models/annual_report.dart';

Future<Uint8List> annualReportPdf(AnnualReport report) async {
  final doc = pw.Document();
  final total = report.total;
  doc.addPage(pw.MultiPage(
      pageFormat: PdfPageFormat.a4.landscape,
      maxPages: 20 + report.rows.length * 4,
      header: (ctx) => pw.Padding(
          padding: const pw.EdgeInsets.only(bottom: 12),
          child: pw.Text(
              'Annual IQA Reports  |  ${report.year}  |  Unofficial working analytics',
              style:
                  pw.TextStyle(fontSize: 16, fontWeight: pw.FontWeight.bold))),
      footer: (ctx) => pw.Text(
          'Generated ${report.generatedAt.toUtc()}   |   Page ${ctx.pageNumber}',
          style: const pw.TextStyle(fontSize: 9)),
      build: (ctx) => [
            pw.Text(report.plan),
            pw.SizedBox(height: 10),
            pw.Text(
                'Planned: ${total("planned")}    Accepted: ${total("accepted")}    Compliance: ${report.rate}    Open CARs: ${total("openCars")}    Completion: ${(100 * report.completion).toStringAsFixed(1)}%'),
            pw.SizedBox(height: 10),
            pw.Text(report.scope, style: const pw.TextStyle(fontSize: 9)),
            if (report.rows.isEmpty)
              pw.Text('No matching departments or offices.'),
            if (report.rows.isNotEmpty)
              for (final section in reportSections.entries) ...[
                pw.SizedBox(height: 14),
                pw.Text(section.key,
                    style: pw.TextStyle(fontWeight: pw.FontWeight.bold)),
                pw.SizedBox(height: 5),
                pw.TableHelper.fromTextArray(
                    headers: [
                      'Department / Office',
                      ...section.value.values
                    ],
                    data: [
                      for (final row in report.rows)
                        [
                          row['unit'].toString(),
                          for (final key in section.value.keys)
                            reportValue(row, key)
                        ]
                    ],
                    headerDecoration:
                        const pw.BoxDecoration(color: PdfColors.blueGrey100),
                    headerStyle: pw.TextStyle(
                        fontSize: 9, fontWeight: pw.FontWeight.bold),
                    cellStyle: const pw.TextStyle(fontSize: 9),
                    border: pw.TableBorder.all(color: PdfColors.grey300)),
              ]
          ]));
  return doc.save();
}
