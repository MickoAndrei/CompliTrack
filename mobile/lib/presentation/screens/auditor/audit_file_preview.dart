import 'dart:convert';
import 'dart:typed_data';
import 'package:archive/archive.dart';
import 'package:flutter/material.dart';
import 'package:pdfrx/pdfrx.dart';
import 'package:xml/xml.dart';
import '../../../data/repositories/compliance_repository.dart';
import '../../../core/constants/app_colors.dart';

class DpmHeading extends StatelessWidget {
  const DpmHeading(this.dpms, this.repository, {super.key});
  final List<Map<String, dynamic>> dpms;
  final ComplianceRepository repository;
  @override
  Widget build(BuildContext context) => Column(children: [
        for (final d in dpms)
          ListTile(
              contentPadding: EdgeInsets.zero,
              title: Text(d['title'],
                  style: const TextStyle(
                      fontSize: 19,
                      fontWeight: FontWeight.w700,
                      color: AppColors.ustpNavy)),
              subtitle: Text("${d['code']} · ${d['revision']}"),
              trailing: const Tooltip(
                  message: 'Preview DPM',
                  child: Icon(Icons.visibility_outlined,
                      color: AppColors.ustpNavy)),
              onTap: () =>
                  previewFile(context, repository, d['id'], d['title']))
      ]);
}

Future<bool?> previewFile(BuildContext context, ComplianceRepository repo,
        String id, String title, {bool review = false}) =>
    Navigator.of(context, rootNavigator: true).push<bool>(MaterialPageRoute(
        fullscreenDialog: true,
        builder: (_) => _Preview(repo, id, title, review)));

class _Preview extends StatefulWidget {
  const _Preview(this.repo, this.id, this.title, this.review);
  final ComplianceRepository repo;
  final String id, title;
  final bool review;
  @override
  State<_Preview> createState() => _PreviewState();
}

class _PreviewState extends State<_Preview> {
  late final file = widget.repo.auditFile(widget.id).then(_render);
  bool ready = false;
  void loaded() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted && !ready) setState(() => ready = true);
    });
    WidgetsBinding.instance.ensureVisualUpdate();
  }

  Widget _render(Uint8List bytes) {
    if (bytes.length < 4) throw const FormatException();
    if (ascii.decode(bytes.take(4).toList(), allowInvalid: true) == '%PDF') {
      return PdfViewer.data(bytes,
          sourceName: widget.id,
          params: PdfViewerParams(onViewerReady: (_, __) => loaded()));
    }
    if (bytes[0] == 80 && bytes[1] == 75) {
      final rows = officeRows(bytes);
      if (rows.isEmpty) throw const FormatException();
      loaded();
      return ListView.separated(
          padding: const EdgeInsets.all(18),
          itemCount: rows.length + 1,
          separatorBuilder: (_, __) => const SizedBox(height: 10),
          itemBuilder: (_, i) => i == 0
              ? const Text(
                  'Office content preview · Layout, charts and formatting may differ.',
                  style: TextStyle(color: AppColors.ustpMuted))
              : SelectableText(rows[i - 1]));
    }
    return InteractiveViewer(
        maxScale: 6,
        child: Center(
            child: Image.memory(bytes,
                frameBuilder: (_, child, frame, __) {
                  if (frame != null && !ready) loaded();
                  return child;
                },
                errorBuilder: (_, __, ___) => failure)));
  }

  static const failure = Center(
      child: Padding(
          padding: EdgeInsets.all(24),
          child: Text(
              'Preview unavailable. Check file access and format. No review was recorded.')));
  @override
  Widget build(BuildContext context) => Scaffold(
      appBar: AppBar(title: Text(widget.title)),
      body: SafeArea(
          child: FutureBuilder<Widget>(
              future: file,
              builder: (_, s) => s.hasError
                  ? failure
                  : s.data ??
                      const Center(child: CircularProgressIndicator()))),
      bottomNavigationBar: widget.review
          ? SafeArea(
              minimum: const EdgeInsets.all(16),
              child: FilledButton.icon(
                  style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
                  onPressed: ready ? () => Navigator.pop(context, true) : null,
                  icon: const Icon(Icons.check_circle_outline),
                  label: const Text('I reviewed this evidence')))
          : null);
}

List<String> officeRows(Uint8List bytes) {
  final zip = ZipDecoder().decodeBytes(bytes);
  if (zip.files.fold<int>(0, (n, f) => n + f.size) > 64000000 ||
      zip.files.length > 4000) throw const FormatException();
  Iterable<XmlElement> tags(XmlNode node, String name) => node.descendants
      .whereType<XmlElement>()
      .where((e) => e.name.local == name);
  XmlDocument read(ArchiveFile f) {
    if (f.size > 12000000) throw const FormatException();
    final xml = utf8.decode(f.content);
    if (xml.contains('<!DOCTYPE')) throw const FormatException();
    return XmlDocument.parse(xml);
  }

  String runs(XmlElement e) => tags(e, 't').map((t) => t.innerText).join();
  final shared = zip.findFile('xl/sharedStrings.xml');
  final strings =
      shared == null ? <String>[] : tags(read(shared), 'si').map(runs).toList();
  final parts = zip.files
      .where((f) => RegExp(
              r'^(word/document|xl/worksheets/sheet[0-9]+|ppt/slides/slide[0-9]+)\.xml$')
          .hasMatch(f.name))
      .toList();
  int number(ArchiveFile f) =>
      int.tryParse(f.name.replaceAll(RegExp('[^0-9]'), '')) ?? 0;
  parts.sort((a, b) => number(a).compareTo(number(b)));
  final rows = <String>[];
  for (final part in parts) {
    final doc = read(part);
    if (part.name.startsWith('xl/')) {
      final start = rows.length;
      for (final row in tags(doc, 'row')) {
        final cells = <String>[];
        for (final c in tags(row, 'c')) {
          final raw = tags(c, 'v').firstOrNull?.innerText ?? runs(c);
          if (raw.isEmpty) continue;
          final val =
              c.getAttribute('t') == 's' ? strings[int.parse(raw)] : raw;
          cells.add("${c.getAttribute('r') ?? ''}  $val");
        }
        if (cells.isNotEmpty) rows.add(cells.join('   ·   '));
      }
      if (rows.length > start) rows.insert(start, 'Sheet ${number(part)}');
    } else {
      final text =
          tags(doc, 'p').map(runs).where((v) => v.trim().isNotEmpty).toList();
      if (text.isNotEmpty && part.name.startsWith('ppt/'))
        rows.add('Slide ${number(part)}');
      rows.addAll(text);
    }
  }
  return rows;
}
