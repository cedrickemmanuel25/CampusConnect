// Tests de widgets d'ACC-14 Accès indisponible (maquettes « Mobile/Commun/ACC-14/* », 390 × 844).
//
// Dépôts remplacés par des doubles de test (test/support/harness.dart) : aucune donnée en base.
// Captures : flutter test --dart-define=SHOT_DIR=<dossier> test/access_unavailable_test.dart
import 'dart:convert';
import 'dart:typed_data';

import 'package:campus_connect/app/app.dart';
import 'package:campus_connect/app/router.dart';
import 'package:campus_connect/core/network/interruption_signal.dart';
import 'package:campus_connect/core/network/api_client.dart';
import 'package:campus_connect/core/network/api_exception.dart';
import 'package:campus_connect/core/providers.dart';
import 'package:campus_connect/core/storage/secure_token_storage.dart';
import 'package:campus_connect/features/account/data/account_repository.dart';
import 'package:campus_connect/features/account/presentation/account_routes.dart';
import 'package:campus_connect/features/auth/data/auth_repository.dart';
import 'package:campus_connect/features/auth/presentation/auth_routes.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

FakeAuth _signedIn() => FakeAuth()
  ..token = true
  ..list = threeSpaces;

void main() {
  setUpAll(loadFonts);

  group('ACC-14 états', () {
    final cases = {
      'web': (
        'CANAL WEB',
        'Disponible sur le Web',
        'Vous devrez vous authentifier séparément sur le Web. Aucune donnée privée n’est transférée.',
        ['Ouvrir CAMPUS CONNECT Web', 'Retour à la connexion'],
      ),
      'revoked': (
        'ACCÈS MODIFIÉ',
        'Cet accès n’est plus disponible',
        'Les données de l’ancien espace ne sont plus accessibles.',
        ['Revenir aux espaces disponibles', 'Retour à la connexion'],
      ),
      'suspended': (
        'CONTEXTE INDISPONIBLE',
        'Espace indisponible',
        'Aucune information privée de l’espace concerné n’est affichée.',
        ['Revenir aux espaces disponibles', 'Retour à la connexion'],
      ),
      'expired': (
        'SESSION EXPIRÉE',
        'Votre accès a expiré',
        'Votre ancien contexte ne peut plus être utilisé.',
        ['Se reconnecter'],
      ),
      'none': (
        'ACCÈS INDISPONIBLE',
        'Aucun espace accessible',
        'Seuls les espaces autorisés par le serveur peuvent être ouverts.',
        ['Retour à la connexion', 'Ouvrir CAMPUS CONNECT Web'],
      ),
    };
    for (final MapEntry(key: motif, value: c) in cases.entries) {
      testWidgets(motif, (tester) async {
        await pumpApp(tester, _signedIn(), AuthRoutes.accessUnavailable(motif));
        expect(find.text(c.$1), findsOneWidget);
        expect(find.text(c.$2), findsOneWidget);
        expect(find.text(c.$3), findsOneWidget);
        for (final label in c.$4) {
          expect(find.text(label), findsOneWidget);
        }
        await shot(tester, 'acc14-$motif');
        await finish(tester);
      });
    }

    testWidgets('revoked → espaces disponibles', (tester) async {
      final auth = _signedIn();
      await pumpApp(tester, auth, AuthRoutes.accessUnavailable('revoked'));
      await tester.tap(find.text('Revenir aux espaces disponibles'));
      await settle(tester);
      expect(auth.calls, contains('contexts'));
      expect(auth.calls, isNot(contains('logout')));
      await finish(tester);
    });

    testWidgets('suspended → retour à la connexion révoque le jeton', (
      tester,
    ) async {
      final auth = _signedIn();
      await pumpApp(tester, auth, AuthRoutes.accessUnavailable('suspended'));
      await tester.tap(find.text('Retour à la connexion'));
      await settle(tester);
      expect(auth.calls, contains('logout'));
      expect(find.text('Connexion'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('expired → se reconnecter sans appel serveur', (tester) async {
      final auth = _signedIn();
      await pumpApp(tester, auth, AuthRoutes.accessUnavailable('expired'));
      await tester.tap(find.text('Se reconnecter'));
      await settle(tester);
      expect(auth.calls, contains('clear'));
      expect(auth.calls, isNot(contains('logout')));
      expect(find.text('Connexion'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('motif inconnu → aucun espace accessible', (tester) async {
      await pumpApp(tester, _signedIn(), '/m/acces-indisponible?motif=x');
      expect(find.text('Aucun espace accessible'), findsOneWidget);
      await finish(tester);
    });
  });

  group('ACC-14 déclenchement', () {
    test('le client HTTP publie les codes de perte d’accès', () async {
      final signal = InterruptionSignal();
      final seen = <String>[];
      signal.stream.listen(seen.add);
      final api = ApiClient(
        tokenStorage: _NoToken(),
        interruptions: signal,
        dio: Dio(BaseOptions(baseUrl: 'http://api.test'))
          ..httpClientAdapter = _Respond(403, 'CONTEXT_SUSPENDED'),
      );
      await expectLater(
        api.getJson('/x'),
        throwsA(
          isA<ApiException>().having(
            (e) => e.code,
            'code',
            'CONTEXT_SUSPENDED',
          ),
        ),
      );
      final other = ApiClient(
        tokenStorage: _NoToken(),
        interruptions: signal,
        dio: Dio(BaseOptions(baseUrl: 'http://api.test'))
          ..httpClientAdapter = _Respond(403, 'CONTEXT_FORBIDDEN'),
      );
      await expectLater(other.getJson('/x'), throwsA(isA<ApiException>()));
      await Future<void>.delayed(Duration.zero);
      expect(seen, ['CONTEXT_SUSPENDED']);
    });

    testWidgets('l’application ouvre ACC-14 sur signal', (tester) async {
      tester.view.devicePixelRatio = 2;
      tester.view.physicalSize = const Size(780, 1688);
      addTearDown(tester.view.reset);
      final signal = InterruptionSignal();
      await tester.pumpWidget(
        ProviderScope(
          overrides: [
            authRepositoryProvider.overrideWithValue(_signedIn()),
            accountRepositoryProvider.overrideWithValue(FakeAccount()),
            interruptionProvider.overrideWithValue(signal),
            routerProvider.overrideWithValue(
              createRouter(initialLocation: AccountRoutes.profile),
            ),
          ],
          child: const CampusConnectApp(),
        ),
      );
      await settle(tester);
      expect(find.text('Mon profil'), findsOneWidget);
      signal.report('CONTEXT_REVOKED');
      await settle(tester);
      expect(find.text('Cet accès n’est plus disponible'), findsOneWidget);
      signal.report('WEB_ONLY');
      await settle(tester);
      expect(find.text('Disponible sur le Web'), findsOneWidget);
      await finish(tester);
    });
  });
}

class _NoToken extends SecureTokenStorage {
  @override
  Future<String?> readToken() async => null;
}

/// Réponse HTTP fixe au format d'erreur de l'API.
class _Respond implements HttpClientAdapter {
  _Respond(this.status, this.code);
  final int status;
  final String code;

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async => ResponseBody.fromString(
    jsonEncode({
      'error': {'code': code, 'message': ''},
    }),
    status,
    headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    },
  );

  @override
  void close({bool force = false}) {}
}
