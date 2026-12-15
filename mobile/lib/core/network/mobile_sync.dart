import 'dart:typed_data';
import 'dart:collection';
import 'dart:convert';
import 'package:crypto/crypto.dart';
import 'package:dio/dio.dart';

typedef _Json = Map<String, dynamic>;

// Repositories may sort or edit their results. Never expose the saved baseline.
dynamic _copy(dynamic value) {
  if (value is _Json) return value.map((k, v) => MapEntry(k, _copy(v)));
  if (value is List) return value.map(_copy).toList();
  return value;
}

class _Page {
  _Page(this.version, this.body, this.rows, this.size);
  final String version;
  final _Json body;
  final Map<String, _Json> rows;
  final int size;
  Object? model;
  final created = DateTime.now();
}

/// Private to one signed-in session. No disk storage or offline authorization.
class MobileSync {
  static final _eligible = RegExp(
      r'^/api/v1/(notifications|admin/(workspace|audit-reviews|cars)|audit-plans(/historical-assignments|/[^/]+/assignments)?|auditor/(audits|metrics)|auditee/(metrics|evidence-requests|my-findings)|documents(/tree|/audit-folders)?|compliance-checks|system/dashboard|users|logs)$');
  final _pages = LinkedHashMap<String, _Page>();
  final _pending = Expando<(String, _Page?, int)>();
  int _bytes = 0, _generation = 0;
  String? _identity;

  // Retain only the last PDF, scoped to this token and the exact authorized URI.
  static final _pdfRoute = RegExp(
      r'^/api/v1/(documents/[^/]+/(download|preview)|audit-plans/[^/]+/attachment/preview)$');
  final _fileRequests = Expando<(String, Uint8List?, int)>();
  ({String key, String tag, Uint8List bytes})? _pdf;

  void clear() {
    _pdf = null;
    _pages.clear();
    _identity = null;
    _bytes = 0;
    _generation++;
  }

  void _remove(String key) {
    _bytes -= _pages.remove(key)?.size ?? 0;
  }

  void prepare(RequestOptions request, String token) {
    if (request.method != 'GET') return;
    final file = request.responseType == ResponseType.bytes &&
        _pdfRoute.hasMatch(request.uri.path);
    if (!file &&
        (request.responseType != ResponseType.json ||
            !_eligible.hasMatch(request.uri.path) ||
            request.queryParameters['countOnly'] != null)) return;
    final identity = sha256.convert(utf8.encode(token)).toString();
    if (_identity != identity) {
      clear();
      _identity = identity;
    }
    final key = request.uri.toString();
    if (file) {
      final tag = _pdf?.key == key ? _pdf?.tag : null;
      request.headers['X-CT-Pdf'] = tag ?? 'v1';
      _fileRequests[request] =
          (key, tag == null ? null : _pdf?.bytes, _generation);
      return;
    }
    final previous = _pages[key];
    if (previous != null &&
        DateTime.now().difference(previous.created) >
            const Duration(minutes: 10)) _remove(key);
    final page = _pages[key];
    request.headers['X-CT-Sync'] = [
      'v1',
      if (page != null) ...[page.version, ...page.rows.keys]
    ].join(',');
    _pending[request] = (key, page, _generation);
  }

  void forget(RequestOptions request) {
    final file = _fileRequests[request];
    _fileRequests[request] = null;
    if (file != null && file.$3 == _generation && _pdf?.key == file.$1)
      _pdf = null;
    final pending = _pending[request];
    if (pending != null && pending.$3 == _generation) _remove(pending.$1);
    _pending[request] = null;
  }

  // Only immutable dashboard view models opt in to identity reuse.
  static T dashboard<T extends Object>(Response response, T Function() parse) {
    final page = response.extra['ctDashboard'];
    if (page is! _Page) return parse();
    final model = page.model;
    if (model is T) return model;
    final value = parse();
    page.model = value;
    return value;
  }

  void restore(Response response) {
    final file = _fileRequests[response.requestOptions];
    if (file != null) {
      _fileRequests[response.requestOptions] = null;
      final (key, previous, generation) = file;
      if (generation != _generation)
        throw const FormatException('Session changed.');
      final tag = response.headers.value('X-CT-Pdf');
      final cached = _pdf;
      if (response.statusCode == 204) {
        if (previous == null ||
            tag == null ||
            response.requestOptions.headers['X-CT-Pdf'] != tag) {
          throw const FormatException('PDF cache changed. Reopen the file.');
        }
        response.data = Uint8List.fromList(previous);
        response.statusCode = 200;
        return;
      }
      final bytes = response.data;
      if (response.statusCode == 200 &&
          tag != null &&
          tag.length == 64 &&
          bytes is Uint8List &&
          bytes.length <= 20 * 1024 * 1024 &&
          bytes.length >= 4 &&
          bytes[0] == 37 &&
          bytes[1] == 80 &&
          bytes[2] == 68 &&
          bytes[3] == 70) {
        _pdf = (key: key, tag: tag, bytes: bytes);
        response.data = Uint8List.fromList(bytes);
      } else if (cached?.key == key) {
        _pdf = null;
      }
      return;
    }
    final pending = _pending[response.requestOptions];
    if (pending == null) return;
    _pending[response.requestOptions] = null;
    final (key, previous, generation) = pending;
    final packet = response.data;
    if (generation != _generation)
      throw const FormatException('Session changed.');
    if (packet is! _Json || packet['ctSyncV1'] is! String) {
      _remove(key);
      return;
    }
    final dashboard = const {
      '/api/v1/admin/workspace',
      '/api/v1/auditor/metrics',
      '/api/v1/auditee/metrics'
    }.contains(response.requestOptions.uri.path);
    final version = packet['ctSyncV1'] as String;
    if (previous != null && version == previous.version) {
      if (dashboard) response.extra["ctDashboard"] = previous;
      response.data = _copy(previous.body);
      if (identical(_pages[key], previous)) {
        _pages.remove(key);
        _pages[key] = previous;
      }
      return;
    }
    final body = packet['body'] as _Json;
    final rows = <String, _Json>{};
    for (final pair in packet['rows'] as List) {
      final path = pair[0] as List;
      final tag = pair[1] as String;
      dynamic parent = body;
      for (var i = 0; i < path.length - 1; i++) {
        parent = parent[path[i]];
      }
      final index = path.last as int;
      parent[index] ??= previous?.rows[tag];
      rows[tag] = parent[index] as _Json;
    }
    final size = packet['size'] as int;
    response.data = _copy(body);
    if (!identical(_pages[key], previous)) return;
    _remove(key);
    _pages[key] = _Page(version, body, rows, size);
    if (dashboard) response.extra["ctDashboard"] = _pages[key];
    _bytes += size;
    while (_pages.length > 24 || _bytes > 4 * 1024 * 1024) {
      _remove(_pages.keys.first);
    }
  }
}
