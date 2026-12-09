import 'package:dio/dio.dart';

/// Catégories d'erreurs alignées sur les états des maquettes (hors ligne, limitation,
/// indisponibilité, accès refusé…) — sans exposer de détail technique à l'interface.
enum ApiErrorKind {
  network,
  validation,
  unauthenticated,
  forbidden,
  rateLimited,
  unavailable,
  server,
  unknown,
}

/// Erreur API. Format serveur (docs/setup/API.md) : `{"error": {"code", "message", "fields"}}`.
class ApiException implements Exception {
  const ApiException(
    this.kind, {
    this.status = 0,
    this.code,
    this.message = '',
    this.fields = const {},
    this.retryAfter,
  });

  final ApiErrorKind kind;
  final int status;

  /// Code métier stable (ex. `INVALID_CREDENTIALS`, `MFA_REQUIRED`, `RESET_TOKEN_INVALID`).
  final String? code;
  final String message;
  final Map<String, List<String>> fields;
  final Duration? retryAfter;

  factory ApiException.fromDio(DioException e) {
    final response = e.response;
    if (response == null) return const ApiException(ApiErrorKind.network);
    final status = response.statusCode ?? 0;
    final data = response.data is Map<String, dynamic>
        ? response.data as Map<String, dynamic>
        : const <String, dynamic>{};
    final error = data['error'] is Map<String, dynamic>
        ? data['error'] as Map<String, dynamic>
        : data;
    final code = error['code'] as String?;
    final message = error['message'] as String? ?? '';
    final rawFields = error['fields'] ?? error['errors'];
    final fields = rawFields is Map<String, dynamic>
        ? rawFields.map(
            (k, v) => MapEntry(
              k,
              v is List ? v.map((e) => '$e').toList() : <String>['$v'],
            ),
          )
        : const <String, List<String>>{};
    final retryAfter = switch (int.tryParse(
      response.headers.value('retry-after') ?? '',
    )) {
      final int s => Duration(seconds: s),
      null => null,
    };
    final kind = switch (status) {
      422 => ApiErrorKind.validation,
      401 => ApiErrorKind.unauthenticated,
      403 => ApiErrorKind.forbidden,
      429 => ApiErrorKind.rateLimited,
      503 => ApiErrorKind.unavailable,
      _ => ApiErrorKind.server,
    };
    return ApiException(
      kind,
      status: status,
      code: code,
      message: message,
      fields: fields,
      retryAfter: retryAfter,
    );
  }

  @override
  String toString() => 'ApiException(${kind.name}, $status, $code)';
}
