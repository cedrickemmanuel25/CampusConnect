// Tests de widgets d'ACC-15 Maintenance, réseau et reprise (maquettes « Mobile/Commun/ACC-15/* »).
//
// Vérification du service remplacée par un double : aucun appel réseau, aucune donnée en base.
// Captures : flutter test --dart-define=SHOT_DIR=<dossier> test/service_unavailable_test.dart
import 'dart:async';

import 'package:campus_connect/app/app.dart';
import 'package:campus_connect/app/router.dart';
import 'package:campus_connect/core/network/interruption_signal.dart';
import 'package:campus_connect/core/network/service_health.dart';
import 'package:campus_connect/core/providers.dart';
import 'package:campus_connect/core/theme/nexus_theme.dart';
import 'package:campus_connect/features/account/data/account_repository.dart';
import 'package:campus_connect/features/account/presentation/account_routes.dart';
import 'package:campus_connect/features/auth/data/auth_repository.dart';
import 'package:campus_connect/features/auth/presentation/auth_routes.dart';
import 'package:campus_connect/features/auth/presentation/service_unavailable_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

/// Résultats successifs de la vérification ; `null` = réponse retenue jusqu'à [release].
class _Health {
  final results = <ServiceHealth>[];
  int calls = 0;
  Completer<void>? gate;

  Future<ServiceHealth> check() async {
    calls++;
    if (gate != null) await gate!.future;
    return results.removeAt(0);
  }
}

Future<void> _pump(WidgetTester tester, String location, _Health health) async {
  tester.view.devicePixelRatio = 2;
  tester.view.physicalSize = const Size(780, 1688);
  tester.view.padding = const FakeViewPadding(top: 84, bottom: 0);
  tester.view.viewPadding = const FakeViewPadding(top: 84, bottom: 0);
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        authRepositoryProvider.overrideWithValue(FakeAuth()..token = true),
        accountRepositoryProvider.overrideWithValue(FakeAccount()),
        serviceHealthCheckProvider.overrideWithValue(health.check),
      ],
      child: RepaintBoundary(
        key: shotKey,
        child: MaterialApp.router(
          debugShowCheckedModeBanner: false,
          theme: NexusTheme.light(),
          routerConfig: createRouter(initialLocation: location),
        ),
      ),
    ),
  );
  await settle(tester);
}

void main() {
  setUpAll(loadFonts);

  test('date de dernière actualisation', () {
    expect(formatRefresh(DateTime(2026, 12, 8, 9, 5)), '8 déc. 2026, 09:05');
  });

  testWidgets('états d’entrée', (tester) async {
    for (final (motif, title, value) in [
      ('maintenance', 'Maintenance en cours', 'CAMPUS CONNECT · maintenance'),
      (
        'outage',
        'Service temporairement indisponible',
        'CAMPUS CONNECT · indisponible',
      ),
      ('offline', 'Vous êtes hors ligne', 'Connexion non disponible'),
    ]) {
      await _pump(tester, AuthRoutes.maintenance(motif), _Health());
      expect(find.text(title), findsOneWidget);
      expect(find.text(value), findsOneWidget);
      expect(find.textContaining('Dernière actualisation · '), findsOneWidget);
      expect(find.text('Réessayer'), findsOneWidget);
      expect(find.text('Aide'), findsOneWidget);
      await shot(tester, 'acc15-$motif');
      await finish(tester);
    }
  });

  testWidgets('réessayer : une tentative, échec, hors ligne, puis reprise', (
    tester,
  ) async {
    final health = _Health()
      ..gate = Completer<void>()
      ..results.addAll([
        ServiceHealth.unavailable,
        ServiceHealth.offline,
        ServiceHealth.maintenance,
        ServiceHealth.available,
      ]);
    await _pump(
      tester,
      AuthRoutes.maintenance('outage', retour: AccountRoutes.profile),
      health,
    );
    await tester.tap(find.text('Réessayer'));
    await tester.pump();
    expect(find.text('Vérification du service'), findsOneWidget);
    expect(find.text('Une seule tentative est en cours.'), findsOneWidget);
    expect(find.text('Réessayer'), findsNothing);
    await shot(tester, 'acc15-checking');
    health.gate!.complete();
    health.gate = null;
    await settle(tester);
    expect(find.text('Toujours indisponible'), findsOneWidget);
    expect(find.text('État du service'), findsOneWidget);
    await shot(tester, 'acc15-failed');
    await tester.tap(find.text('Réessayer'));
    await settle(tester);
    expect(find.text('Vous êtes hors ligne'), findsOneWidget);
    await tester.tap(find.text('Réessayer'));
    await settle(tester);
    expect(find.text('Maintenance en cours'), findsOneWidget);
    await tester.tap(find.text('Réessayer'));
    await settle(tester);
    expect(find.text('Le service est de nouveau disponible'), findsOneWidget);
    expect(find.text('REPRISE CONFIRMÉE'), findsOneWidget);
    await shot(tester, 'acc15-restored');
    expect(health.calls, 4);
    await tester.tap(find.text('Revenir à ma page'));
    await settle(tester);
    expect(find.text('Mon profil'), findsOneWidget);
    await finish(tester);
  });

  testWidgets('retour hors application → démarrage', (tester) async {
    final health = _Health()..results.add(ServiceHealth.available);
    await _pump(
      tester,
      '/m/maintenance?motif=outage&retour=https://exemple.test',
      health,
    );
    await tester.tap(find.text('Réessayer'));
    await settle(tester);
    await tester.tap(find.text('Revenir à ma page'));
    await settle(tester);
    expect(find.text('Le service est de nouveau disponible'), findsNothing);
    expect(find.text('Mon profil'), findsNothing);
    await finish(tester);
  });

  testWidgets('l’application ouvre ACC-15 sur 503, page d’origine gardée', (
    tester,
  ) async {
    tester.view.devicePixelRatio = 2;
    tester.view.physicalSize = const Size(780, 1688);
    addTearDown(tester.view.reset);
    final signal = InterruptionSignal();
    final router = createRouter(initialLocation: AccountRoutes.profile);
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          authRepositoryProvider.overrideWithValue(FakeAuth()..token = true),
          accountRepositoryProvider.overrideWithValue(FakeAccount()),
          interruptionProvider.overrideWithValue(signal),
          routerProvider.overrideWithValue(router),
        ],
        child: const CampusConnectApp(),
      ),
    );
    await settle(tester);
    signal.report('MAINTENANCE');
    await settle(tester);
    expect(find.text('Maintenance en cours'), findsOneWidget);
    final uri = router.routerDelegate.currentConfiguration.uri;
    expect(uri.queryParameters['retour'], AccountRoutes.profile);
    // Déjà sur ACC-15 : un nouveau 503 ne relance pas la navigation.
    signal.report('SERVICE_UNAVAILABLE');
    await settle(tester);
    expect(find.text('Maintenance en cours'), findsOneWidget);
    await finish(tester);
  });
}
