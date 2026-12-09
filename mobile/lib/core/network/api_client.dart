import 'package:dio/dio.dart';

import '../config/app_env.dart';
import '../storage/secure_token_storage.dart';
import 'interruption_signal.dart';
import 'api_exception.dart';

/// Client HTTP unique vers l'API Laravel (/api/v1).
/// Authentification native : jeton Sanctum en en-tête `Authorization: Bearer`.
class ApiClient {
  ApiClient({
    required SecureTokenStorage tokenStorage,
    Dio? dio,
    InterruptionSignal? interruptions,
  }) : _dio =
           dio ??
           Dio(
             BaseOptions(
               baseUrl: AppEnv.apiUrl,
               connectTimeout: const Duration(seconds: 10),
               receiveTimeout: const Duration(seconds: 20),
               headers: {'Accept': 'application/json'},
             ),
           ) {
    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          final token = await tokenStorage.readToken();
          if (token != null) options.headers['Authorization'] = 'Bearer $token';
          handler.next(options);
        },
        onError: (error, handler) {
          final data = error.response?.data;
          final body = data is Map ? data['error'] : null;
          final code = body is Map ? body['code'] : null;
          final status = error.response?.statusCode;
          if (status == 403 && code is String) {
            interruptions?.report(code);
          } else if (status == 503) {
            interruptions?.report(
              code == 'MAINTENANCE' ? 'MAINTENANCE' : 'SERVICE_UNAVAILABLE',
            );
          }
          handler.next(error);
        },
      ),
    );
  }

  final Dio _dio;

  Future<Map<String, dynamic>> getJson(
    String path, {
    Map<String, dynamic>? query,
  }) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        path,
        queryParameters: query,
      );
      return response.data ?? const {};
    } on DioException catch (e) {
      throw ApiException.fromDio(e);
    }
  }

  /// POST JSON. Une réponse vide (204, 202 sans corps) renvoie une table vide.
  /// [headers] : en-têtes propres à l'appel (ex. `Idempotency-Key`).
  Future<Map<String, dynamic>> postJson(
    String path, {
    Map<String, dynamic>? data,
    Map<String, String>? headers,
  }) async {
    try {
      final response = await _dio.post<Object?>(
        path,
        data: data ?? const {},
        options: headers == null ? null : Options(headers: headers),
      );
      final body = response.data;
      return body is Map<String, dynamic> ? body : const {};
    } on DioException catch (e) {
      throw ApiException.fromDio(e);
    }
  }

  /// PATCH, PUT ou DELETE JSON. Une réponse vide renvoie une table vide.
  Future<Map<String, dynamic>> sendJson(
    String method,
    String path, {
    Map<String, dynamic>? data,
  }) async {
    try {
      final response = await _dio.request<Object?>(
        path,
        data: data,
        options: Options(method: method),
      );
      final body = response.data;
      return body is Map<String, dynamic> ? body : const {};
    } on DioException catch (e) {
      throw ApiException.fromDio(e);
    }
  }

  /// Envoi d'un fichier (multipart/form-data, champ [field]).
  Future<Map<String, dynamic>> postFile(
    String path, {
    required String field,
    required String filename,
    required List<int> bytes,
  }) async {
    try {
      final form = FormData.fromMap({
        field: MultipartFile.fromBytes(bytes, filename: filename),
      });
      final response = await _dio.post<Object?>(path, data: form);
      final body = response.data;
      return body is Map<String, dynamic> ? body : const {};
    } on DioException catch (e) {
      throw ApiException.fromDio(e);
    }
  }
}
