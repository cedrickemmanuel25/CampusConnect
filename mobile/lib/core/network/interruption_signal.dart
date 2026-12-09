import 'dart:async';

/// Interruptions signalées par l'API en cours d'utilisation. Le client HTTP publie le code ;
/// l'application l'écoute (lib/app/app.dart) et ouvre l'écran correspondant :
/// - ACC-14 « Accès indisponible » : `WEB_ONLY`, `CONTEXT_REVOKED`, `CONTEXT_SUSPENDED` (403) ;
/// - ACC-15 « Maintenance, réseau et reprise » : `MAINTENANCE`, `SERVICE_UNAVAILABLE` (503).
class InterruptionSignal {
  static const codes = {
    'WEB_ONLY',
    'CONTEXT_REVOKED',
    'CONTEXT_SUSPENDED',
    'MAINTENANCE',
    'SERVICE_UNAVAILABLE',
  };

  final _controller = StreamController<String>.broadcast();

  Stream<String> get stream => _controller.stream;

  void report(String code) {
    if (codes.contains(code)) _controller.add(code);
  }

  Future<void> dispose() => _controller.close();
}
