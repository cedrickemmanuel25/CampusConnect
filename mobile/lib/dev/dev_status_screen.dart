import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/config/app_env.dart';
import '../core/network/api_exception.dart';
import '../core/providers.dart';

/// Résultat de l'appel technique GET /api/v1/health.
final apiHealthProvider = FutureProvider.autoDispose<Map<String, dynamic>>(
  (ref) => ref.watch(apiClientProvider).getJson('/health'),
);

/// Écran TECHNIQUE de développement (hors maquettes) : vérifie la communication avec l'API.
/// Il sera retiré dès qu'ACC-01 (validé) le remplacera.
class DevStatusScreen extends ConsumerWidget {
  const DevStatusScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final health = ref.watch(apiHealthProvider);
    return Scaffold(
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'CAMPUS CONNECT',
                style: Theme.of(context).textTheme.headlineMedium,
              ),
              const SizedBox(height: 8),
              const Text(
                'Environnement de développement — aucun écran métier.',
              ),
              const SizedBox(height: 24),
              Text('Environnement : ${AppEnv.flavor.name}'),
              Text('API : ${AppEnv.apiUrl}'),
              const SizedBox(height: 8),
              Semantics(
                liveRegion: true,
                child: health.when(
                  loading: () => const Text('Statut API : vérification…'),
                  data: (d) => Text(
                    'Statut API : ${d['status']} (base : ${d['database']})',
                    key: const Key('api-status-ok'),
                  ),
                  error: (e, _) => Text(
                    'Statut API : injoignable (${e is ApiException ? e.kind.name : e})',
                    key: const Key('api-status-error'),
                  ),
                ),
              ),
              const SizedBox(height: 16),
              OutlinedButton(
                onPressed: () => ref.invalidate(apiHealthProvider),
                child: const Text('Revérifier'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
