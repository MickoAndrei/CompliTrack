import 'dart:convert';
import 'package:complitrack/core/services/mobile_telemetry.dart';
import 'package:complitrack/core/services/secure_storage_service.dart';
import 'dart:typed_data';
import 'package:complitrack/core/constants/api_constants.dart';
import 'package:complitrack/core/network/api_client.dart';
import 'package:complitrack/core/network/mobile_sync.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

class _Storage extends SecureStorageService {
  @override
  Future<String?> getToken() async => 'sample';
}

class _Transport implements HttpClientAdapter {
  final requests = <RequestOptions>[];
  @override
  void close({bool force = false}) {}
  @override
  Future<ResponseBody> fetch(RequestOptions request, Stream<Uint8List>? stream,
      Future<void>? cancel) async {
    requests.add(request);
    final packet = <String, dynamic>{
      'ctSyncV1': 'version',
      if (requests.length == 1) ...{
        'size': 321,
        'rows': [
          [
            ['data', 0],
            'tag'
          ]
        ],
        'body': {
          'data': [
            {'title': 'One'}
          ]
        },
      }
    };
    return ResponseBody.fromString(jsonEncode(packet), 200, headers: {
      'content-type': ['application/json']
    });
  }
}

void main() {
  test('PDF reuse requires matching server confirmation and signed-in session',
      () {
    final sync = MobileSync();
    final tag = 'a' * 64;
    RequestOptions prepare([String token = 'A']) {
      final request = RequestOptions(
          path: '/api/v1/documents/id/download',
          responseType: ResponseType.bytes);
      sync.prepare(request, token);
      return request;
    }

    Response reply(RequestOptions request, int status, [String body = '']) {
      final response = Response<List<int>>(
          requestOptions: request,
          statusCode: status,
          headers: Headers.fromMap({
            'x-ct-pdf': [tag]
          }),
          data: Uint8List.fromList(utf8.encode(body)));
      sync.restore(response);
      return response;
    }

    final first = prepare();
    expect(first.headers['X-CT-Pdf'], 'v1');
    reply(first, 200, '%PDF-test').data[0] = 0;
    final next = prepare();
    expect(next.headers['X-CT-Pdf'], tag);
    expect(reply(next, 204).data, utf8.encode('%PDF-test'));
    sync.forget(prepare());
    expect(prepare().headers['X-CT-Pdf'], 'v1');
    reply(prepare(), 200, '%PDF-test');
    final old = prepare();
    expect(prepare('B').headers['X-CT-Pdf'], 'v1');
    expect(() => reply(old, 204), throwsFormatException);
    expect(() => reply(prepare('B'), 204), throwsFormatException);
  });
  TestWidgetsFlutterBinding.ensureInitialized();
  test(
      'Dio revalidates and reuses the signed-in dashboard only after an authorized reply',
      () async {
    final session = MobileTelemetry()..start(realtime: false);
    addTearDown(session.dispose);
    final dio =
        ApiClient(baseUrl: 'https://example.test', storageService: _Storage())
            .dio;
    final adapter = _Transport();
    dio.httpClientAdapter = adapter;
    addTearDown(dio.close);
    const path = '/api/v1/admin/workspace';
    final full = await dio.get<Map<String, dynamic>>(path);
    final model = MobileSync.dashboard(full, Object.new);
    final same = await dio.get<Map<String, dynamic>>(path);
    expect(adapter.requests.last.headers['X-CT-Sync'], 'v1,version,tag');
    expect(same.data!['data'][0]['title'], 'One');
    expect(identical(model, MobileSync.dashboard(same, Object.new)), isTrue);
  });

  late MobileSync cache;
  setUp(() {
    cache = MobileSync();
  });
  RequestOptions request(
      [String token = 'session', String path = '/api/v1/notifications']) {
    final r = RequestOptions(baseUrl: 'http://localhost', path: path);
    cache.prepare(r, token);
    return r;
  }

  dynamic reply(RequestOptions r, Map<String, dynamic> packet) {
    final response =
        Response<Map<String, dynamic>>(requestOptions: r, data: packet);
    cache.restore(response);
    return response.data;
  }

  Map<String, dynamic> page(
          String version, List<String?> ids, List<String> tags) =>
      {
        'ctSyncV1': version,
        'size': 512,
        'body': {
          'data': {
            'records': [
              for (final id in ids)
                if (id == null) null else {'id': id}
            ]
          }
        },
        'rows': [
          for (final (i, t) in tags.indexed)
            [
              ['data', 'records', i],
              t
            ]
        ],
      };
  test(
      'only changed rows are received and removals and order follow the server',
      () {
    final first = request();
    expect(first.headers['X-CT-Sync'], 'v1');
    final a = reply(first, page('vA', ['1', '2', '3'], ['a', 'b', 'c']));
    a['data']['records'][1]['id'] = 'changed by consumer';
    final next = request();
    expect(next.headers['X-CT-Sync'], 'v1,vA,a,b,c');
    final b = reply(next, page('vB', ['4', null, '1 edited'], ['d', 'b', 'e']));
    expect(b['data']['records'], [
      {'id': '4'},
      {'id': '2'},
      {'id': '1 edited'}
    ]);
    expect(reply(request(), {'ctSyncV1': 'vB'}), b);
    expect(
        request('session', '/api/v1/notifications?page=2').headers['X-CT-Sync'],
        'v1');
  });
  test(
      'account switch, permission loss and logout discard outstanding baselines',
      () {
    reply(request(), page('vA', ['1'], ['a']));
    final old = request();
    final fresh = request('other');
    expect(fresh.headers['X-CT-Sync'], 'v1');
    expect(() => reply(old, {'ctSyncV1': 'vA'}), throwsFormatException);
    reply(fresh, page('vB', ['2'], ['b']));
    cache.forget(request('other'));
    expect(request('other').headers['X-CT-Sync'], 'v1');
    cache.clear();
    expect(request().headers['X-CT-Sync'], 'v1');
  });
  test('late results do not replace a newer page and older servers still work',
      () {
    final slow = request();
    reply(request(), page('vB', ['2'], ['b']));
    reply(slow, page('vA', ['1'], ['a']));
    expect(request().headers['X-CT-Sync'], 'v1,vB,b');
    expect(reply(request(), {'data': []}), {'data': []});
    expect(request().headers['X-CT-Sync'], 'v1');
  });
  test('bounded pages, no auth or file caching, no extra byte copy', () {
    for (var i = 0; i < 25; i++) {
      reply(request('session', '/api/v1/notifications?page=$i'),
          page('vA', ['1'], ['a']));
    }
    expect(
        request('session', '/api/v1/notifications?page=0').headers['X-CT-Sync'],
        'v1');
    for (final path in [
      '/api/v1/auth/me',
      '/api/v1/documents/x/download',
      '/api/v1/admin/audit-reviews/a'
    ]) {
      expect(
          request('session', path).headers.containsKey('X-CT-Sync'), isFalse);
    }
    final data = Uint8List(1000);
    expect(identical(data, ApiClient.bytes(data)), isTrue);
  });
  test('only the debug preview uses the local proxy', () {
    const url = 'https://undercook-ecosystem-detract.ngrok-free.dev';
    final preview = Uri.parse('http://127.0.0.1:8091/');
    expect(ApiConstants.previewEndpoint(url, preview, debugWeb: true),
        'http://127.0.0.1:8080');
    expect(ApiConstants.previewEndpoint(url, preview, debugWeb: false), url);
    expect(
        ApiConstants.previewEndpoint(url, Uri.parse('https://example.org'),
            debugWeb: true),
        url);
  });
}
