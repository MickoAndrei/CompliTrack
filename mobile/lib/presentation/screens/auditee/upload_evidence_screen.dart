import 'dart:math' as math;
import 'dart:ui' as ui;
import 'scan_native.dart' if (dart.library.js_interop) 'scan_web.dart';
import 'package:cross_file/cross_file.dart';
import 'package:file_picker/file_picker.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/utils/file_validator.dart';
import '../../../data/models/compliance_check_model.dart';
import '../../../data/repositories/archive_repository.dart';
import '../../../data/repositories/compliance_repository.dart';

class UploadEvidenceScreen extends StatefulWidget {
  const UploadEvidenceScreen({
    super.key,
    this.scanner,
    this.repository,
    this.checkId,
    this.checkCode,
    this.referenceStandard,
  });

  final Stream<Uint8List> Function(BuildContext)? scanner;
  final ArchiveRepository? repository;
  final String? checkId;
  final String? checkCode;
  final String? referenceStandard;

  static Future<void> show(
    BuildContext context, {
    required String checkId,
    required String checkCode,
    required String referenceStandard,
  }) {
    return showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder: (context) => Dialog(
        insetPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 24),
        constraints: const BoxConstraints(maxWidth: 460),
        backgroundColor: Colors.transparent,
        child: UploadEvidenceScreen(
          checkId: checkId,
          checkCode: checkCode,
          referenceStandard: referenceStandard,
        ),
      ),
    );
  }

  static Future<void> showQuick(BuildContext context) {
    return showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder: (context) => const Dialog(
        insetPadding: EdgeInsets.symmetric(horizontal: 18, vertical: 24),
        constraints: const BoxConstraints(maxWidth: 460),
        backgroundColor: Colors.transparent,
        child: UploadEvidenceScreen(),
      ),
    );
  }

  @override
  State<UploadEvidenceScreen> createState() => _UploadEvidenceScreenState();
}

class _UploadEvidenceScreenState extends State<UploadEvidenceScreen> {
  PlatformFile? _selectedFile;
  String? _errorMessage;
  bool _isPickingFile = false;
  bool _isScanningDocument = false;
  bool _isUploading = false;
  double? _uploadProgress;
  String? _selectedCheckId;
  late Future<List<ComplianceCheckModel>> _eligibleChecks;
  int _fileBytes = 0;
  late final _archiveRepository = widget.repository ?? ArchiveRepository();
  final _pages = <Uint8List>[];
  final _batch = DateTime.now().millisecondsSinceEpoch;
  final _name = TextEditingController();

  bool get _asPdf => _pages.length > 1;
  String get _extension => _selectedFile?.extension ?? (_asPdf ? 'pdf' : 'png');

  String get _stem {
    final text = _name.text.trim();
    if (_selectedFile == null)
      return text
          .replaceFirst(RegExp(r'\.(png|pdf)$', caseSensitive: false), '')
          .trim();
    final suffix = '.$_extension';
    return text.toLowerCase().endsWith(suffix.toLowerCase())
        ? text.substring(0, text.length - suffix.length).trim()
        : text;
  }

  String? get _nameError {
    if (_name.text.trim().isEmpty) return null;
    if (_stem.isEmpty ||
        _stem.startsWith('.') ||
        _stem.endsWith('.') ||
        RegExp(r'[<>:"/\\|?*\x00-\x1f]').hasMatch(_stem)) {
      return 'Use a file name without paths or special characters.';
    }
    return null;
  }

  String get _uploadName {
    if (_stem.isEmpty && _selectedFile != null) return _selectedFile!.name;
    final base = _stem.isEmpty ? 'scan-$_batch' : _stem;
    return '$base.$_extension';
  }

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  Future<PlatformFile> _scanFile() async {
    if (!_asPdf)
      return _ScannedPlatformFile(name: _uploadName, bytes: _pages.single);
    final doc = pw.Document();
    for (final page in _pages) {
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
    return _ScannedPlatformFile(name: _uploadName, bytes: bytes);
  }

  bool _rotating = false;
  Future<void> _rotate(int index) async {
    setState(() => _rotating = true);
    try {
      final codec = await ui.instantiateImageCodec(_pages[index]);
      try {
        final source = (await codec.getNextFrame()).image;
        try {
          final recorder = ui.PictureRecorder();
          ui.Canvas(recorder)
            ..translate(source.height.toDouble(), 0)
            ..rotate(math.pi / 2)
            ..drawImage(source, Offset.zero, Paint());
          final picture = recorder.endRecording();
          try {
            final rotated = await picture.toImage(source.height, source.width);
            try {
              final data =
                  await rotated.toByteData(format: ui.ImageByteFormat.png);
              if (data == null ||
                  data.lengthInBytes > FileValidator.maxFileSizeBytes)
                throw const FormatException();
              if (mounted)
                setState(() => _pages[index] = Uint8List.sublistView(data));
            } finally {
              rotated.dispose();
            }
          } finally {
            picture.dispose();
          }
        } finally {
          source.dispose();
        }
      } finally {
        codec.dispose();
      }
    } catch (_) {
      if (mounted)
        setState(() => _errorMessage =
            'Could not rotate this page. The original is still attached.');
    } finally {
      if (mounted) setState(() => _rotating = false);
    }
  }

  Future<void> _previewPage(int index) => showDialog<void>(
      context: context,
      builder: (ctx) => Dialog.fullscreen(
          child: Scaffold(
              appBar:
                  AppBar(title: Text('Page ${index + 1} of ${_pages.length}')),
              body: Center(
                  child: InteractiveViewer(
                      maxScale: 5,
                      child:
                          Image.memory(_pages[index], fit: BoxFit.contain))))));

  @override
  void initState() {
    super.initState();
    _selectedCheckId = widget.checkId;
    if (widget.checkId == null) _eligibleChecks = _loadChecks();
  }

  Future<void> _pickFile() async {
    setState(() {
      _isPickingFile = true;
      _errorMessage = null;
    });
    try {
      final result = await FilePicker.pickFiles(
        type: FileType.custom,
        allowedExtensions: FileValidator.allowedExtensions.toList(),
      );
      if (!mounted) return;
      if (result.isEmpty) {
        setState(() => _isPickingFile = false);
        return;
      }

      final file = result.single;
      final fileSize = await file.length() ?? 0;
      if (!mounted) return;
      final validationError = FileValidator.validate(
        extension: file.extension,
        sizeInBytes: fileSize,
      );
      setState(() {
        _isPickingFile = false;
        _fileBytes = fileSize;
        _selectedFile = validationError == null ? file : null;
        _errorMessage = validationError;
      });
    } on PlatformException catch (error) {
      if (!mounted) return;
      setState(() {
        _isPickingFile = false;
        _errorMessage = error.message ?? 'Unable to open the file picker.';
      });
    } catch (_) {
      if (mounted)
        setState(() {
          _isPickingFile = false;
          _errorMessage = 'Could not read this file. Choose another file.';
        });
    }
  }

  Future<void> _scanDocument() async {
    if (_busy) return;
    setState(() {
      _isScanningDocument = true;
      _errorMessage = null;
    });
    try {
      await for (final bytes in (widget.scanner ?? scanPages)(context)) {
        if (!mounted) return;
        final error =
            FileValidator.validate(extension: 'png', sizeInBytes: bytes.length);
        if (error != null) throw FormatException(error);
        setState(() => _pages.add(bytes));
      }
    } on FormatException catch (error) {
      if (mounted) setState(() => _errorMessage = error.message);
    } catch (_) {
      if (mounted)
        setState(() => _errorMessage =
            'Could not scan this page. Try again or choose a file.');
    } finally {
      if (mounted) setState(() => _isScanningDocument = false);
    }
  }

  Future<void> _startUpload() async {
    if (_selectedFile == null && _pages.isEmpty) {
      setState(() => _errorMessage = 'Choose a valid evidence file first.');
      return;
    }
    List<ComplianceCheckModel> checks = const [];
    if (widget.checkId == null) {
      try {
        checks = await _eligibleChecks;
      } on DioException catch (error) {
        final body = error.response?.data;
        final message = body is Map && body['message'] is String
            ? body['message'] as String
            : 'Unable to load checks for evidence upload.';
        if (mounted) setState(() => _errorMessage = message);
        return;
      } on FormatException catch (error) {
        if (mounted) setState(() => _errorMessage = error.message);
        return;
      }
    }
    if (!mounted || _busy) return;
    final matches = checks.where((check) => check.id == _selectedCheckId);
    final selected = matches.isEmpty ? null : matches.first;
    final checkCode = selected?.checkCode ?? widget.checkCode;
    final referenceStandard =
        selected?.referenceStandard ?? widget.referenceStandard;
    if (_selectedCheckId == null ||
        checkCode == null ||
        referenceStandard == null) {
      setState(() => _errorMessage =
          'Select a non-compliant check before uploading evidence.');
      return;
    }

    setState(() {
      _isUploading = true;
      _errorMessage = null;
      _uploadProgress = _asPdf ? null : 0;
    });
    try {
      final file = _selectedFile ?? await _scanFile();
      if (!mounted) return;
      await _archiveRepository.uploadEvidence(
        checkId: _selectedCheckId!,
        referenceStandard: referenceStandard,
        file: file,
        uploadName: _uploadName,
        onSendProgress: (sent, total) {
          if (mounted && total > 0)
            setState(() => _uploadProgress = sent / total);
        },
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
            content: Text('Evidence uploaded and encrypted successfully.')),
      );
      Navigator.pop(context);
    } on DioException catch (error) {
      final body = error.response?.data;
      final message = body is Map && body['message'] is String
          ? body['message'] as String
          : 'The evidence upload failed. Please try again.';
      if (mounted) setState(() => _errorMessage = message);
    } on FormatException catch (error) {
      if (mounted) setState(() => _errorMessage = error.message);
    } catch (_) {
      if (mounted)
        setState(() =>
            _errorMessage = 'Could not upload this file. Please try again.');
    } finally {
      if (mounted) setState(() => _isUploading = false);
    }
  }

  bool get _busy =>
      _rotating || _isPickingFile || _isScanningDocument || _isUploading;

  Future<List<ComplianceCheckModel>> _loadChecks() async {
    final checks = await ComplianceRepository().getChecks();
    return checks.where((c) => c.canUploadEvidence).toList();
  }

  @override
  Widget build(BuildContext context) {
    final file = _selectedFile;
    final ready = _nameError == null &&
        !_busy &&
        (file != null || _pages.isNotEmpty) &&
        _selectedCheckId != null;
    final progress = ((_uploadProgress ?? 0) * 100).round().clamp(0, 100);
    final panel = Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(22),
      clipBehavior: Clip.antiAlias,
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(18, 12, 18, 18),
        child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(children: [
                const Expanded(
                    child: Text('Upload evidence',
                        style: TextStyle(
                            fontSize: 20,
                            fontWeight: FontWeight.w700,
                            color: AppColors.ustpNavy))),
                IconButton(
                    tooltip: 'Cancel',
                    onPressed: _busy ? null : () => Navigator.maybePop(context),
                    icon: const Icon(Icons.close_rounded,
                        size: 22, color: _muted)),
              ]),
              const SizedBox(height: 6),
              if (widget.checkId != null)
                _CheckSummary(
                    code: widget.checkCode ?? 'Selected check',
                    standard: widget.referenceStandard ?? '')
              else
                FutureBuilder<List<ComplianceCheckModel>>(
                    future: _eligibleChecks,
                    builder: (context, snapshot) {
                      if (snapshot.hasError) {
                        return Column(children: [
                          const Text('Could not load related checks.'),
                          TextButton(
                              onPressed: () => setState(
                                  () => _eligibleChecks = _loadChecks()),
                              child: const Text('Try again')),
                        ]);
                      }
                      final checks = snapshot.data;
                      if (checks == null)
                        return const LinearProgressIndicator();
                      if (checks.isEmpty)
                        return const Text(
                            'No non-compliant checks are available for evidence upload.');
                      final selected = checks
                          .where((c) => c.id == _selectedCheckId)
                          .firstOrNull;
                      return Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            DropdownButtonFormField<String>(
                              initialValue: _selectedCheckId,
                              isExpanded: true,
                              decoration: const InputDecoration(
                                  labelText: 'Related check',
                                  hintText: 'Select a non-compliant check'),
                              items: [
                                for (final c in checks)
                                  DropdownMenuItem(
                                      value: c.id,
                                      child: Text(
                                          '${c.checkCode} · ${c.referenceStandard}',
                                          overflow: TextOverflow.ellipsis))
                              ],
                              onChanged: _busy
                                  ? null
                                  : (value) =>
                                      setState(() => _selectedCheckId = value),
                            ),
                            if (selected != null)
                              Padding(
                                  padding: const EdgeInsets.only(top: 8),
                                  child: Text(
                                      'Reference standard · ${selected.referenceStandard}',
                                      style: _caption)),
                          ]);
                    }),
              const SizedBox(height: 20),
              const Text('Evidence file',
                  style: TextStyle(
                      fontSize: 15,
                      fontWeight: FontWeight.w700,
                      color: AppColors.ustpDark)),
              const SizedBox(height: 9),
              if (file == null && _pages.isEmpty)
                Material(
                    color: const Color(0xfff3f7ff),
                    shape: RoundedRectangleBorder(
                        side: const BorderSide(color: Color(0xffb8cbea)),
                        borderRadius: BorderRadius.circular(14)),
                    clipBehavior: Clip.antiAlias,
                    child: InkWell(
                        onTap: _busy ? null : () => _pickFile(),
                        child: Padding(
                            padding: const EdgeInsets.symmetric(
                                vertical: 18, horizontal: 10),
                            child: Column(children: [
                              const CircleAvatar(
                                  radius: 22,
                                  backgroundColor: Color(0xffdfeafe),
                                  child: Icon(Icons.cloud_upload_outlined,
                                      color: AppColors.ustpNavy, size: 26)),
                              const SizedBox(height: 9),
                              Text(
                                  _isPickingFile
                                      ? 'Opening files…'
                                      : 'Choose a file',
                                  style: const TextStyle(
                                      fontSize: 16,
                                      fontWeight: FontWeight.w700,
                                      color: AppColors.ustpNavy)),
                              const SizedBox(height: 4),
                              const Text('PDF, DOCX, JPG, JPEG or PNG',
                                  textAlign: TextAlign.center, style: _caption),
                              const Text('Up to 20 MB', style: _caption),
                            ])))),
              if (_pages.isNotEmpty) ...[
                Text(
                    _pages.length == 1
                        ? '1 PNG page'
                        : '${_pages.length} pages · One PDF',
                    style: _caption),
                const SizedBox(height: 8),
                ConstrainedBox(
                    constraints: const BoxConstraints(maxHeight: 280),
                    child: ListView.separated(
                      primary: false,
                      shrinkWrap: true,
                      itemCount: _pages.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 8),
                      itemBuilder: (context, i) => Material(
                          color: const Color(0xfff1f5fb),
                          borderRadius: BorderRadius.circular(14),
                          clipBehavior: Clip.antiAlias,
                          child: Padding(
                              padding: const EdgeInsets.all(10),
                              child: Row(children: [
                                Expanded(
                                    child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                      Padding(
                                          padding:
                                              const EdgeInsets.only(left: 6),
                                          child: Text('Page ${i + 1}',
                                              style: const TextStyle(
                                                  fontWeight: FontWeight.w700,
                                                  fontSize: 15,
                                                  color: AppColors.ustpNavy))),
                                      Padding(
                                          padding: const EdgeInsets.only(
                                              left: 6, top: 4),
                                          child: Text(
                                              '${(_pages[i].length / 1024).ceil()} KB',
                                              style: _caption)),
                                      Wrap(children: [
                                        IconButton(
                                            tooltip: 'Rotate page ${i + 1}',
                                            onPressed:
                                                _busy ? null : () => _rotate(i),
                                            icon: const Icon(
                                                Icons.rotate_right_rounded,
                                                color: AppColors.ustpNavy)),
                                        IconButton(
                                            tooltip: 'Remove page ${i + 1}',
                                            onPressed: _busy
                                                ? null
                                                : () => setState(() {
                                                      _pages.removeAt(i);
                                                      if (_pages.isEmpty)
                                                        _name.clear();
                                                      _errorMessage = null;
                                                    }),
                                            icon: const Icon(
                                                Icons.delete_outline_rounded,
                                                color: Color(0xffb42318),
                                                size: 21)),
                                      ]),
                                    ])),
                                const SizedBox(width: 6),
                                InkWell(
                                    onTap: _busy ? null : () => _previewPage(i),
                                    child: ClipRRect(
                                        borderRadius: BorderRadius.circular(6),
                                        child: ColoredBox(
                                            color: Colors.white,
                                            child: Image.memory(_pages[i],
                                                width: 78,
                                                height: 110,
                                                cacheWidth: 240,
                                                fit: BoxFit.contain,
                                                semanticLabel:
                                                    'Preview page ${i + 1}')))),
                              ]))),
                    )),
              ],
              if (file != null)
                DecoratedBox(
                    decoration: BoxDecoration(
                        color: const Color(0xffeef8f4),
                        borderRadius: BorderRadius.circular(12)),
                    child: Padding(
                        padding: const EdgeInsets.fromLTRB(12, 12, 2, 12),
                        child: Row(children: [
                          const Icon(Icons.check_circle_rounded,
                              color: Color(0xff137657)),
                          const SizedBox(width: 10),
                          Expanded(
                              child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                Text(file.name,
                                    maxLines: 3,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                        fontWeight: FontWeight.w600,
                                        fontSize: 14)),
                                Text(
                                    _fileBytes < 1048576
                                        ? '${(_fileBytes / 1024).ceil()} KB'
                                        : '${(_fileBytes / 1048576).toStringAsFixed(1)} MB',
                                    style: _caption),
                              ])),
                          IconButton(
                              tooltip: 'Remove file',
                              onPressed: _busy
                                  ? null
                                  : () => setState(() {
                                        _selectedFile = null;
                                        _name.clear();
                                        _errorMessage = null;
                                      }),
                              icon: const Icon(Icons.close_rounded)),
                        ]))),
              if (file == null) ...[
                const SizedBox(height: 10),
                OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(
                      minimumSize: const Size(0, 48),
                      foregroundColor: AppColors.ustpNavy,
                      side: const BorderSide(color: Color(0xffc4cfe2)),
                      shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12))),
                  onPressed: _busy ? null : _scanDocument,
                  icon: const Icon(Icons.document_scanner_outlined, size: 21),
                  label: Text(
                      _isScanningDocument
                          ? 'Scanning…'
                          : _pages.isEmpty
                              ? 'Scan document'
                              : 'Add page',
                      textAlign: TextAlign.center),
                ),
              ],
              if (file != null || _pages.isNotEmpty) ...[
                const SizedBox(height: 16),
                TextField(
                  controller: _name,
                  enabled: !_busy,
                  maxLength: 56,
                  textInputAction: TextInputAction.done,
                  decoration: InputDecoration(
                    labelText: 'File name (optional)',
                    hintText: 'e.g. Inspection report',
                    floatingLabelBehavior: FloatingLabelBehavior.always,
                    border: const OutlineInputBorder(),
                    counterText: '',
                    helperText: 'Saved as $_uploadName',
                    helperMaxLines: 3,
                    errorText: _nameError,
                    errorMaxLines: 3,
                  ),
                  onChanged: (_) => setState(() {}),
                ),
              ],
              if (_errorMessage != null)
                Padding(
                    padding: const EdgeInsets.only(top: 12),
                    child: Semantics(
                        liveRegion: true,
                        child: Text(_errorMessage!,
                            style: const TextStyle(
                                fontSize: 13, color: Color(0xffb42318))))),
              if (_isUploading)
                Padding(
                    padding: const EdgeInsets.only(top: 16),
                    child: LinearProgressIndicator(value: _uploadProgress)),
              const SizedBox(height: 18),
              const Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                Icon(Icons.lock_outline_rounded, size: 16, color: _muted),
                SizedBox(width: 6),
                Flexible(
                    child: Text('Protected with AES-256-GCM encryption',
                        style: _caption, textAlign: TextAlign.center)),
              ]),
              const SizedBox(height: 12),
              FilledButton.icon(
                style: FilledButton.styleFrom(
                    minimumSize: const Size(0, 52),
                    foregroundColor: AppColors.ustpNavy,
                    backgroundColor: AppColors.ustpGold,
                    disabledBackgroundColor: const Color(0xffe7ecf4),
                    disabledForegroundColor: _muted,
                    shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(13))),
                onPressed: ready ? _startUpload : null,
                icon: const Icon(Icons.file_upload_outlined, size: 21),
                label: Text(
                    _isUploading
                        ? _uploadProgress == null
                            ? 'Preparing PDF…'
                            : (progress == 100
                                ? 'Finishing upload…'
                                : 'Uploading $progress%')
                        : _asPdf
                            ? 'Upload PDF'
                            : 'Upload evidence',
                    style: const TextStyle(
                        fontSize: 15, fontWeight: FontWeight.w700),
                    textAlign: TextAlign.center),
              ),
            ]),
      ),
    );
    return PopScope(
        canPop: !_busy,
        child: widget.checkId == null && ModalRoute.of(context) is PageRoute
            ? Scaffold(
                body: SafeArea(
                    child: Center(
                        child: ConstrainedBox(
                            constraints: const BoxConstraints(maxWidth: 460),
                            child: panel))))
            : panel);
  }
}

const _muted = Color(0xff52647e);
const _caption = TextStyle(fontSize: 12.5, height: 1.4, color: _muted);

class _CheckSummary extends StatelessWidget {
  const _CheckSummary({required this.code, required this.standard});
  final String code, standard;
  @override
  Widget build(BuildContext context) => DecoratedBox(
        decoration: BoxDecoration(
            color: const Color(0xfff5f7fb),
            borderRadius: BorderRadius.circular(12)),
        child: Padding(
            padding: const EdgeInsets.all(14),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Icon(Icons.assignment_outlined,
                  color: AppColors.ustpNavy, size: 21),
              const SizedBox(width: 10),
              Expanded(
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                    const Text('Related check', style: _caption),
                    Text(code,
                        style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.w700,
                            color: AppColors.ustpNavy)),
                    if (standard.trim().isNotEmpty) ...[
                      const SizedBox(height: 8),
                      const Text('Reference standard', style: _caption),
                      Text(standard,
                          style: const TextStyle(
                              fontWeight: FontWeight.w500,
                              fontSize: 14,
                              color: AppColors.ustpDark)),
                    ],
                  ])),
            ])),
      );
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
