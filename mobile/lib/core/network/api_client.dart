import 'dart:typed_data';
import 'package:dio/dio.dart';
import '../services/mobile_telemetry.dart';
import '../constants/api_constants.dart';
import '../services/secure_storage_service.dart';

class ApiClient {
  // Share the transport, never the Authorization header.
  static final shared = ApiClient();
  static Options downloadOptions() => Options(
      connectTimeout: const Duration(seconds: 60),
      receiveTimeout: const Duration(minutes: 2),
      responseType: ResponseType.bytes);
  static Uint8List bytes(List<int> data) =>
      data is Uint8List ? data : Uint8List.fromList(data);

  late final Dio dio;
  final SecureStorageService _storageService;

  ApiClient({
    String? baseUrl,
    SecureStorageService? storageService,
  }) : _storageService = storageService ?? SecureStorageService() {
    dio = Dio(
      BaseOptions(
        baseUrl: baseUrl ?? ApiConstants.baseUrl,
        connectTimeout: const Duration(seconds: 15),
        receiveTimeout: const Duration(seconds: 15),
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'ngrok-skip-browser-warning': 'true',
        },
      ),
    );

    final timings = Expando<(MobileTelemetry, Stopwatch)>();
    void finish(RequestOptions options, bool success) {
      final timing = timings[options];
      timings[options] = null;
      timing?.$1.recordRequest(
          success: success,
          method: options.method,
          milliseconds: timing.$2.elapsedMilliseconds);
    }

    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          if (baseUrl == null)
            options.baseUrl = ApiConstants.apiEndpoint(options.baseUrl);
          final session = MobileTelemetry.active;
          if (session != null)
            timings[options] = (session, Stopwatch()..start());
          final token = await _storageService.getToken();
          if (token != null && token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
            session?.sync.prepare(options, token);
          }
          return handler.next(options);
        },
        onResponse: (response, handler) {
          final session = timings[response.requestOptions]?.$1;
          try {
            session?.sync.restore(response);
          } catch (e) {
            session?.sync.clear();
            finish(response.requestOptions, false);
            return handler.reject(DioException(
                requestOptions: response.requestOptions, error: e));
          }
          finish(response.requestOptions, true);
          handler.next(response);
        },
        onError: (DioException error, handler) async {
          final session = timings[error.requestOptions]?.$1;
          if (error.response?.statusCode == 401) {
            session?.sync.clear();
          } else if (const {403, 404}.contains(error.response?.statusCode)) {
            session?.sync.forget(error.requestOptions);
          }
          finish(error.requestOptions, false);
          if (error.response?.statusCode == 401 &&
              identical(session, MobileTelemetry.active)) {
            await _storageService.clearAll();
          }
          return handler.next(error);
        },
      ),
    );
  }
}
