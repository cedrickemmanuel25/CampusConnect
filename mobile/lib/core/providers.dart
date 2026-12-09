import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'network/interruption_signal.dart';
import 'network/api_client.dart';
import 'storage/secure_token_storage.dart';

/// Dépendances transverses (Riverpod). Les providers métier vivront dans `lib/features/<module>/`.
final secureTokenStorageProvider = Provider<SecureTokenStorage>(
  (ref) => SecureTokenStorage(),
);

/// Interruptions (ACC-14 accès, ACC-15 service) publiées par le client HTTP.
final interruptionProvider = Provider<InterruptionSignal>((ref) {
  final signal = InterruptionSignal();
  ref.onDispose(signal.dispose);
  return signal;
});

final apiClientProvider = Provider<ApiClient>(
  (ref) => ApiClient(
    tokenStorage: ref.watch(secureTokenStorageProvider),
    interruptions: ref.watch(interruptionProvider),
  ),
);
