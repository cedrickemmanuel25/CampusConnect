import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'app/app.dart';

/// Point d'entrée de l'application CAMPUS CONNECT.
///
/// L'environnement (dev / test / prod) est injecté au lancement :
///   flutter run --dart-define-from-file=env/dev.json
/// Voir lib/core/config/app_env.dart et docs/setup/CONFIGURATION.md.
void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const ProviderScope(child: CampusConnectApp()));
}
