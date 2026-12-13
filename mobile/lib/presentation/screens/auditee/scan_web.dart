import 'dart:convert';
import 'dart:js_interop';
import 'dart:math' as math;
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:web/web.dart' as web;

import '../../../core/constants/app_colors.dart';
import 'page_geometry.dart';

Stream<Uint8List> scanPages(BuildContext context) async* {
  final pages = await Navigator.of(context, rootNavigator: true)
      .push<List<Uint8List>>(MaterialPageRoute(
          fullscreenDialog: true, builder: (_) => const _Camera()));
  if (pages != null) {
    for (final page in pages) {
      yield page;
    }
  }
}

class _Camera extends StatefulWidget {
  const _Camera();
  @override
  State<_Camera> createState() => _CameraState();
}

class _CameraState extends State<_Camera> with WidgetsBindingObserver {
  web.MediaStream? _stream;
  web.HTMLVideoElement? _video;
  String? _error;
  double _inset = 0.05;
  bool _ready = false;
  int _generation = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  void _stop() {
    _generation++;
    _ready = false;
    for (final track
        in _stream?.getTracks().toDart ?? <web.MediaStreamTrack>[]) {
      track.stop();
    }
    _stream = null;
    _video?.srcObject = null;
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.hidden ||
        state == AppLifecycleState.paused) {
      _stop();
      setState(() => _error = 'Camera paused. Reopen it to continue.');
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _stop();
    super.dispose();
  }

  Future<void> _open() async {
    final generation = ++_generation;
    try {
      final stream = await web.window.navigator.mediaDevices
          .getUserMedia(web.MediaStreamConstraints(
              audio: false.toJS,
              video: {
                'facingMode': {'ideal': 'environment'},
                'width': {'ideal': 1920},
                'height': {'ideal': 1440}
              }.jsify()!))
          .toDart;
      if (!mounted || generation != _generation) {
        for (final track in stream.getTracks().toDart) {
          track.stop();
        }
        return;
      }
      _stream = stream;
      final video = _video!..srcObject = stream;
      await video.play().toDart;
      if (video.videoWidth == 0 || video.videoHeight == 0)
        throw StateError('No video frame');
      if (mounted && generation == _generation) setState(() => _ready = true);
    } catch (_) {
      if (!mounted || generation != _generation) return;
      _stop();
      setState(() => _error =
          'Camera unavailable. Check camera access or go back and choose a file.');
    }
  }

  final _pages = <Uint8List>[];

  void _finish() {
    _stop();
    Navigator.pop(context, _pages);
  }

  void _capture() {
    final video = _video!;
    try {
      if (video.readyState < 2) throw StateError('Camera not ready');
      final crop = pageCrop(
          Size(video.videoWidth.toDouble(), video.videoHeight.toDouble()),
          _inset);
      final scale = math.min(1.0, 2200 / crop.height);
      final canvas = web.HTMLCanvasElement()
        ..width = (crop.width * scale).round()
        ..height = (crop.height * scale).round();
      final ctx = canvas.getContext('2d') as web.CanvasRenderingContext2D;
      ctx.drawImage(video, crop.left, crop.top, crop.width, crop.height, 0, 0,
          canvas.width, canvas.height);
      final bytes = base64Decode(canvas.toDataURL('image/png').split(',').last);
      setState(() => _pages.add(bytes));
    } catch (_) {
      _stop();
      setState(() =>
          _error = 'Could not capture the page. Try reopening the camera.');
    }
  }

  Widget _viewfinder() => AspectRatio(
      aspectRatio: pageRatio,
      child: ClipRRect(
          borderRadius: BorderRadius.circular(14),
          child: Stack(fit: StackFit.expand, children: [
            HtmlElementView.fromTagName(
                tagName: 'video',
                onElementCreated: (element) {
                  _video = (element as web.HTMLVideoElement)
                    ..muted = true
                    ..playsInline = true
                    ..style.pointerEvents = 'none'
                    ..style.width = '100%'
                    ..style.height = '100%'
                    ..style.objectFit = 'cover'
                    ..style.objectPosition = 'center';
                  _open();
                }),
            if (!_ready)
              const Center(
                  child: CircularProgressIndicator(color: Colors.white))
            else
              IgnorePointer(child: CustomPaint(painter: _PageFrame(_inset))),
          ])));

  @override
  Widget build(BuildContext context) => PopScope<List<Uint8List>>(
      canPop: _pages.isEmpty,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _finish();
      },
      child: Scaffold(
        backgroundColor: const Color(0xff091627),
        appBar: AppBar(
            backgroundColor: const Color(0xff091627),
            foregroundColor: Colors.white,
            title: const Text('Scan document',
                style: TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
            actions: [
              TextButton(
                  onPressed: _pages.isEmpty ? null : _finish,
                  style: TextButton.styleFrom(
                      foregroundColor: AppColors.ustpGold,
                      disabledForegroundColor: Colors.white38),
                  child: const Text('Done')),
            ]),
        body: SafeArea(
            child: Column(children: [
          Expanded(
              child: Center(
                  child: _error == null
                      ? _viewfinder()
                      : SingleChildScrollView(
                          padding: const EdgeInsets.all(20),
                          child:
                              Column(mainAxisSize: MainAxisSize.min, children: [
                            Text(_error!,
                                style: const TextStyle(color: Colors.white),
                                textAlign: TextAlign.center),
                            const SizedBox(height: 16),
                            FilledButton(
                                onPressed: () => setState(() => _error = null),
                                child: const Text('Reopen camera')),
                          ])))),
          if (_error == null) ...[
            const SizedBox(height: 10),
            Semantics(
                liveRegion: true,
                child: Text(
                    _pages.isEmpty
                        ? 'Fit the page inside the frame'
                        : 'Page ${_pages.length} captured · Scan more or tap Done',
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: Colors.white, fontSize: 13))),
            Padding(
                padding: const EdgeInsets.symmetric(horizontal: 28),
                child: Row(children: [
                  const Icon(Icons.crop_free, size: 19, color: Colors.white70),
                  Expanded(
                      child: Slider(
                          value: _inset,
                          max: 0.22,
                          activeColor: AppColors.ustpGold,
                          semanticFormatterCallback: (v) =>
                              'Crop ${(100 * v).round()} percent per side',
                          onChanged: _ready
                              ? (v) => setState(() => _inset = v)
                              : null)),
                  const Icon(Icons.zoom_in_rounded,
                      size: 21, color: Colors.white70),
                ])),
          ],
          Padding(
              padding: const EdgeInsets.fromLTRB(22, 2, 22, 16),
              child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    SizedBox(
                        width: 62,
                        child: IconButton(
                            tooltip: 'Undo last scan',
                            onPressed: _pages.isEmpty
                                ? null
                                : () => setState(() => _pages.removeLast()),
                            icon: const Icon(Icons.undo_rounded),
                            color: Colors.white,
                            disabledColor: Colors.white30)),
                    Tooltip(
                        message: 'Capture PNG',
                        child: Container(
                            padding: const EdgeInsets.all(4),
                            decoration: BoxDecoration(
                                shape: BoxShape.circle,
                                border:
                                    Border.all(color: Colors.white, width: 2)),
                            child: IconButton.filled(
                                onPressed: _ready ? _capture : null,
                                style: IconButton.styleFrom(
                                    backgroundColor: Colors.white,
                                    foregroundColor: AppColors.ustpNavy,
                                    minimumSize: const Size.square(58)),
                                icon: const Icon(Icons.camera_alt_rounded,
                                    size: 27)))),
                    SizedBox(
                        width: 62,
                        height: 72,
                        child: _pages.isEmpty
                            ? const Icon(Icons.filter_none_rounded,
                                color: Colors.white38)
                            : Tooltip(
                                message: 'Review scanned pages',
                                child: InkWell(
                                    onTap: _finish,
                                    child: Stack(
                                        alignment: Alignment.center,
                                        children: [
                                          ClipRRect(
                                              borderRadius:
                                                  BorderRadius.circular(6),
                                              child: Image.memory(_pages.last,
                                                  fit: BoxFit.cover,
                                                  width: 46,
                                                  height: 64,
                                                  cacheWidth: 150)),
                                          Positioned(
                                              right: 0,
                                              top: 0,
                                              child: CircleAvatar(
                                                  radius: 12,
                                                  backgroundColor:
                                                      AppColors.ustpGold,
                                                  child: Text(
                                                      '${_pages.length}',
                                                      style: const TextStyle(
                                                          fontSize: 12,
                                                          fontWeight:
                                                              FontWeight.bold,
                                                          color: AppColors
                                                              .ustpNavy)))),
                                        ])))),
                  ])),
        ])),
      ));
}

class _PageFrame extends CustomPainter {
  const _PageFrame(this.inset);
  final double inset;
  @override
  void paint(Canvas canvas, Size size) {
    final bounds = Offset.zero & size;
    final frame = pageCrop(size, inset);
    final mask = Path()
      ..fillType = PathFillType.evenOdd
      ..addRect(bounds)
      ..addRect(frame);
    canvas.drawPath(mask, Paint()..color = const Color(0x85000000));
    canvas.drawRect(
        frame,
        Paint()
          ..color = Colors.white54
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1);
    final pen = Paint()
      ..color = AppColors.ustpGold
      ..style = PaintingStyle.stroke
      ..strokeWidth = 3;
    for (final x in [-1, 1]) {
      for (final y in [-1, 1]) {
        final point =
            frame.center + Offset(x * frame.width / 2, y * frame.height / 2);
        canvas.drawPath(
            Path()
              ..moveTo(point.dx - x * 20, point.dy)
              ..lineTo(point.dx, point.dy)
              ..lineTo(point.dx, point.dy - y * 20),
            pen);
      }
    }
  }

  @override
  bool shouldRepaint(_PageFrame old) => old.inset != inset;
}
