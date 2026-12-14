import 'package:flutter/foundation.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';

class ApiConstants {
  static const _apiUrlOverride = String.fromEnvironment('COMPLITRACK_API_URL');
  static const _realtimeUrlOverride =
      String.fromEnvironment('COMPLITRACK_REALTIME_URL');

  static final baseUrl = _configuredUrl(
    'COMPLITRACK_API_URL',
    _apiUrlOverride,
    'http://10.222.10.1:8000',
  );

  static final realtimeUrl = _configuredUrl(
    'COMPLITRACK_REALTIME_URL',
    _realtimeUrlOverride,
    'http://10.0.2.2:4000',
  );

  // The repository's local Flutter preview and tunnel share the same proxy.
  // Explicit launch overrides, deployed web builds and devices keep their hosts.
  static String previewEndpoint(String url, Uri page,
      {required bool debugWeb}) {
    if (debugWeb &&
        page.scheme == 'http' &&
        page.host == '127.0.0.1' &&
        page.port == 8091 &&
        (url == 'https://undercook-ecosystem-detract.ngrok-free.dev' ||
            url == 'https://undercook-ecosystem-detract.ngrok-free.dev/')) {
      return 'http://127.0.0.1:8080';
    }
    return url;
  }

  static String apiEndpoint(String url) => _apiUrlOverride.isNotEmpty
      ? url
      : previewEndpoint(url, Uri.base, debugWeb: kIsWeb && kDebugMode);
  static String get socketEndpoint => _realtimeUrlOverride.isNotEmpty
      ? realtimeUrl
      : previewEndpoint(realtimeUrl, Uri.base, debugWeb: kIsWeb && kDebugMode);

  static const apiPrefix = '/api/v1';

  static String _configuredUrl(
    String key,
    String dartDefine,
    String defaultValue,
  ) {
    if (dartDefine.trim().isNotEmpty) return dartDefine.trim();
    final configured = dotenv.env[key];
    return configured == null || configured.trim().isEmpty
        ? defaultValue
        : configured.trim();
  }
}
