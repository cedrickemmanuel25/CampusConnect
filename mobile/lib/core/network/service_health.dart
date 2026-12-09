import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../providers.dart';
import 'api_exception.dart';

/// Résultat d'une vérification du service (ACC-15 « Réessayer »).
enum ServiceHealth { available, maintenance, unavailable, offline }

/// Une seule vérification `GET /health` (pas de boucle de réessai, cahier ACC-15).
final serviceHealthCheckProvider = Provider<Future<ServiceHealth> Function()>((
  ref,
) {
  final api = ref.watch(apiClientProvider);
  return () async {
    try {
      await api.getJson('/health');
      return ServiceHealth.available;
    } on ApiException catch (e) {
      if (e.kind == ApiErrorKind.network) return ServiceHealth.offline;
      if (e.code == 'MAINTENANCE') return ServiceHealth.maintenance;
      return ServiceHealth.unavailable;
    }
  };
});
