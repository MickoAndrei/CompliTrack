import 'dart:convert';
import 'package:dio/dio.dart' show DioException, DioExceptionType;
import 'package:file_picker/file_picker.dart';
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
        String id, String title,
        {bool review = false}) =>
    previewBytes(context, () => repo.auditFile(id), id, title, review: review);

Future<bool?> previewBytes(BuildContext context,
        Future<Uint8List> Function() load, String id, String title,
        {bool review = false, bool allowSave = false}) =>
    Navigator.of(context, rootNavigator: true).push<bool>(MaterialPageRoute(
        fullscreenDialog: true,
        builder: (_) => _Preview(load, id, title, review, allowSave)));

class _Preview extends StatefulWidget {
  const _Preview(this.load, this.id, this.title, this.review, this.allowSave);
  final Future<Uint8List> Function() load;
  final String id, title;
  final bool review, allowSave;
  @override
  State<_Preview> createState() => _PreviewState();
}

class _PreviewState extends State<_Preview> {
  late Future<Uint8List> bytes = widget.load();
  late Future<Widget> file = bytes.then(_render);
  bool saving = false;
  Future<void> _save() async {
    if (saving) return;
    setState(() => saving = true);
    try {
      final data = await bytes;
      if (mounted)
        await FilePicker.saveFile(
            fileName: widget.title.replaceAll(RegExp(r'[\\/:*?"<>|]'), '_'),
            bytes: data);
    } catch (_) {
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('Could not save this evidence file.')));
    } finally {
      if (mounted) setState(() => saving = false);
    }
  }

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
          params: PdfViewerParams(
              // Prioritize visible pages. Zoomed regions still render at full detail.
              horizontalCacheExtent: 0,
              verticalCacheExtent: 0.25,
              maxImageBytesCachedOnMemory: 48 * 1024 * 1024,
              getPageRenderingScale: (_, page, __, scale) => scale
                  .clamp(
                      0.0,
                      1280 /
                          (page.width > page.height ? page.width : page.height))
                  .toDouble(),
              onViewerReady: (_, __) => loaded()));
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
                errorBuilder: (_, error, ___) => failure(error))));
  }

  void retry() {
    setState(() {
      ready = false;
      bytes = widget.load();
      file = bytes.then(_render);
    });
  }

  Widget failure(Object? error) {
    final message = switch (error) {
      DioException(response: final response) when response?.statusCode == 401 =>
        'Sign in again to open this file.',
      DioException(response: final response)
          when response?.statusCode == 403 || response?.statusCode == 404 =>
        'This file was removed or your account does not have access.',
      DioException(
        type: DioExceptionType.receiveTimeout ||
            DioExceptionType.connectionTimeout
      ) =>
        'The download timed out. Check your connection and try again.',
      DioException() =>
        'Could not download the file. Check your connection and try again.',
      _ =>
        'This file could not be displayed. Check that the original opens correctly.',
    };
    return Center(
        child: SingleChildScrollView(
            padding: const EdgeInsets.all(28),
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              const Icon(Icons.description_outlined,
                  size: 44, color: AppColors.ustpMuted),
              const SizedBox(height: 14),
              const Text('Unable to open file',
                  style: TextStyle(
                      fontWeight: FontWeight.w600,
                      fontSize: 19,
                      color: AppColors.ustpNavy)),
              const SizedBox(height: 8),
              Text(message,
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: AppColors.ustpMuted)),
              if (widget.review)
                const Padding(
                    padding: EdgeInsets.only(top: 8),
                    child: Text('No review was recorded.')),
              const SizedBox(height: 16),
              FilledButton.tonalIcon(
                  onPressed: retry,
                  icon: const Icon(Icons.refresh),
                  label: const Text('Try again'),
                  style:
                      FilledButton.styleFrom(minimumSize: const Size(150, 46))),
            ])));
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      appBar: AppBar(
          backgroundColor: AppColors.ustpNavy,
          foregroundColor: Colors.white,
          actions: [
            if (widget.allowSave)
              IconButton(
                  tooltip: 'Save evidence',
                  onPressed: saving ? null : _save,
                  icon: const Icon(Icons.download_outlined))
          ],
          title: Text(widget.title,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style:
                  const TextStyle(fontSize: 18, fontWeight: FontWeight.w600))),
      body: SafeArea(
          child: FutureBuilder<Widget>(
              key: ObjectKey(file),
              future: file,
              builder: (_, s) => s.hasError
                  ? failure(s.error)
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
