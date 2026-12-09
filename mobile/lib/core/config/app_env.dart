/// Environnement d'exécution, injecté par `--dart-define-from-file=env/<env>.json`.
///
/// - env/dev.json  : téléphone Android en USB → API locale via `adb reverse tcp:8000 tcp:8000`
///                  (127.0.0.1 du téléphone = 127.0.0.1 du PC ; voir scripts/start-mobile.ps1)
/// - env/test.json : tests / recette
/// - env/prod.json : production (URL HTTPS obligatoire)
enum AppFlavor { dev, test, prod }

abstract final class AppEnv {
  static const String _flavor = String.fromEnvironment(
    'APP_ENV',
    defaultValue: 'dev',
  );
  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://127.0.0.1:8000',
  );
  static const String apiPrefix = String.fromEnvironment(
    'API_PREFIX',
    defaultValue: '/api/v1',
  );

  /// Plateforme Web (liens « Accéder à la plateforme Web », « Besoin d'aide ? »).
  /// En dev, le téléphone l'atteint via `adb reverse tcp:5173 tcp:5173` (scripts/start-mobile.ps1).
  static const String webBaseUrl = String.fromEnvironment(
    'WEB_BASE_URL',
    defaultValue: 'http://localhost:5173',
  );

  static AppFlavor get flavor => switch (_flavor) {
    'prod' => AppFlavor.prod,
    'test' => AppFlavor.test,
    _ => AppFlavor.dev,
  };

  static String get apiUrl => '$apiBaseUrl$apiPrefix';
}
