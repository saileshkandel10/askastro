import 'package:dio/dio.dart';

import '../config/app_config.dart';
import '../storage/token_storage.dart';

/// Error from the API envelope {success:false, error:{code,message,details}}.
class ApiException implements Exception {
  ApiException(this.code, this.message, {this.status, this.details});
  final String code;
  final String message;
  final int? status;
  final Map<String, dynamic>? details;
  @override
  String toString() => message;
}

/// Dio client that unwraps the ASK ASTRO envelope and attaches the
/// Sanctum bearer token + locale. All money stays server-side; the app
/// only displays paisa amounts returned by the API.
class ApiClient {
  ApiClient(this._tokens, {String Function()? locale, Dio? dio})
      : _locale = locale ?? (() => 'en'),
        _dio = dio ??
            Dio(BaseOptions(
              baseUrl: AppConfig.apiBaseUrl,
              connectTimeout: const Duration(seconds: 15),
              receiveTimeout: const Duration(seconds: 30),
              headers: {'Accept': 'application/json'},
            )) {
    _dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) async {
        final token = await _tokens.readToken();
        if (token != null) options.headers['Authorization'] = 'Bearer $token';
        options.headers['Accept-Language'] = _locale();
        options.headers['X-App-Version'] = AppConfig.appVersion;
        handler.next(options);
      },
    ));
  }

  final TokenStorage _tokens;
  final String Function() _locale;
  final Dio _dio;

  Future<Map<String, dynamic>> get(String path,
          {Map<String, dynamic>? query}) =>
      _send(() => _dio.get<dynamic>(path, queryParameters: query));

  Future<Map<String, dynamic>> post(String path, {Object? body}) =>
      _send(() => _dio.post<dynamic>(path, data: body));

  Future<Map<String, dynamic>> put(String path, {Object? body}) =>
      _send(() => _dio.put<dynamic>(path, data: body));

  Future<Map<String, dynamic>> delete(String path, {Object? body}) =>
      _send(() => _dio.delete<dynamic>(path, data: body));

  Future<Map<String, dynamic>> _send(
      Future<Response<dynamic>> Function() run) async {
    try {
      final response = await run();
      return _unwrap(response.data, response.statusCode);
    } on DioException catch (e) {
      final data = e.response?.data;
      if (data is Map<String, dynamic>) {
        return _unwrap(data, e.response?.statusCode);
      }
      throw ApiException('network', 'Network error. Check your connection.',
          status: e.response?.statusCode);
    }
  }

  Map<String, dynamic> _unwrap(dynamic data, int? status) {
    if (data is Map<String, dynamic>) {
      if (data['success'] == true) {
        final inner = data['data'];
        if (inner is Map<String, dynamic>) return inner;
        return {'value': inner, 'message': data['message']};
      }
      final error = data['error'];
      if (error is Map<String, dynamic>) {
        throw ApiException(
          (error['code'] ?? 'error').toString(),
          (error['message'] ?? 'Request failed.').toString(),
          status: status,
          details: error['details'] is Map<String, dynamic>
              ? error['details'] as Map<String, dynamic>
              : null,
        );
      }
    }
    throw ApiException('invalid_response', 'Unexpected server response.',
        status: status);
  }
}

/// NPR formatting from integer paisa (server is source of truth).
String formatPaisa(Object? paisa, {String currency = 'NPR'}) {
  final value = paisa is num ? paisa.toInt() : int.tryParse('$paisa') ?? 0;
  final rupees = value / 100;
  return '$currency ${rupees.toStringAsFixed(rupees % 1 == 0 ? 0 : 2)}';
}
