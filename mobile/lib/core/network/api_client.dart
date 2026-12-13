import 'package:dio/dio.dart';
import '../services/mobile_telemetry.dart';
import '../constants/api_constants.dart';
import '../services/secure_storage_service.dart';

class ApiClient {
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
          final session = MobileTelemetry.active;
          if (session != null)
            timings[options] = (session, Stopwatch()..start());
          final token = await _storageService.getToken();
          if (token != null && token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          return handler.next(options);
        },
        onResponse: (response, handler) {
          finish(response.requestOptions, true);
          handler.next(response);
        },
        onError: (DioException error, handler) async {
          finish(error.requestOptions, false);
          if (error.response?.statusCode == 401) {
            await _storageService.clearAll();
          }
          return handler.next(error);
        },
      ),
    );
  }
}
