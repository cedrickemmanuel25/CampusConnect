// Tests de widgets d'ACC-11 Centre d'aide et contact (maquettes « Mobile/Commun/ACC-11/V2/* »,
// 7796:5065).
//
// Contenu statique des maquettes ; session simulée par le double FakeAuth (aucun appel réseau,
// aucune donnée en base). Captures : flutter test --dart-define=SHOT_DIR=<dossier> test/help_test.dart
import 'package:campus_connect/app/router.dart';
import 'package:campus_connect/core/network/api_exception.dart';
import 'package:campus_connect/core/theme/nexus_theme.dart';
import 'package:campus_connect/features/account/data/account_repository.dart';
import 'package:campus_connect/features/auth/data/auth_repository.dart';
import 'package:campus_connect/features/help/data/help_content.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import 'support/harness.dart';

Future<FakeAuth> _pump(
  WidgetTester tester,
  String location, {
  bool token = true,
  ApiException? meError,
}) async {
  tester.view.devicePixelRatio = 2;
  tester.view.physicalSize = const Size(780, 1688);
  tester.view.padding = const FakeViewPadding(top: 84, bottom: 0);
  tester.view.viewPadding = const FakeViewPadding(top: 84, bottom: 0);
  addTearDown(tester.view.reset);
  final auth = FakeAuth()
    ..token = token
    ..meError = meError;
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        authRepositoryProvider.overrideWithValue(auth),
        accountRepositoryProvider.overrideWithValue(FakeAccount()),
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
  return auth;
}

/// Adresse de l'écran affiché (en tête de pile, y compris après `push`).
String _location(WidgetTester tester) =>
    GoRouterState.of(tester.element(find.byType(Scaffold).last)).uri.toString();

Finder _tap(String label) => find.bySemanticsLabel(label);

void main() {
  setUpAll(loadFonts);

  test('recherche : « connexion » donne les deux articles de la maquette', () {
    expect(searchHelp('connexion', isPublic: false), [
      HelpArticle.account,
      HelpArticle.technical,
    ]);
    expect(searchHelp('CONNEXION', isPublic: true), [
      HelpArticle.account,
      HelpArticle.technical,
    ]);
    expect(searchHelp('xyz123', isPublic: false), isEmpty);
    // Sans accent, et uniquement dans les thèmes visibles.
    expect(searchHelp('securite', isPublic: false), [HelpArticle.security]);
    expect(searchHelp('securite', isPublic: true), isEmpty);
    expect(searchHelp('   ', isPublic: false), isEmpty);
  });

  testWidgets('home connecté : thèmes, questions, thème puis article', (
    tester,
  ) async {
    await _pump(tester, HelpRoutes.home);
    await shot(tester, 'acc11-home');
    expect(find.text('Centre d’aide'), findsOneWidget);
    expect(find.text('Trouvez rapidement une réponse.'), findsOneWidget);
    for (final t in HelpTheme.values) {
      expect(find.text(t.title), findsOneWidget);
    }
    expect(find.text('Récupérer mon compte'), findsOneWidget);

    await tester.tap(_tap('Compte et connexion, Identifiants et récupération'));
    await settle(tester);
    expect(_location(tester), '/m/aide/themes/compte-et-connexion');
    await shot(tester, 'acc11-cat-account');
    expect(find.text('ARTICLES D’AIDE'), findsOneWidget);

    await tester.tap(_tap('Comment récupérer mon mot de passe ?'));
    await settle(tester);
    expect(_location(tester), '/m/aide/articles/recuperer-mon-mot-de-passe');
    await shot(tester, 'acc11-account');
    expect(find.text('COMPTE ET CONNEXION'), findsOneWidget);
    expect(find.text('Depuis la connexion'), findsOneWidget);
    expect(find.text('Nouveau mot de passe'), findsOneWidget);

    await tester.tap(_tap('J’ai toujours besoin d’aide'));
    await settle(tester);
    expect(_location(tester), HelpRoutes.contact);
    await shot(tester, 'acc11-contact');
    expect(find.text('Nouvelle demande d’aide'), findsOneWidget);
    await tester.tap(_tap('Consulter mes tickets'));
    await settle(tester);
    expect(_location(tester), '/m/aide/tickets');
    await finish(tester);
  });

  testWidgets('recherche : résultats, saisie filtrée, aucun résultat', (
    tester,
  ) async {
    await _pump(tester, HelpRoutes.home);
    await tester.enterText(find.byType(TextField), 'connexion');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await settle(tester);
    expect(_location(tester), '/m/aide/recherche?q=connexion');
    FocusManager.instance.primaryFocus?.unfocus();
    await settle(tester);
    await shot(tester, 'acc11-results');
    expect(find.text('2 RÉSULTATS POUR « CONNEXION »'), findsOneWidget);
    expect(find.text('Résoudre un problème de connexion'), findsOneWidget);

    await tester.enterText(find.byType(TextField), 'xyz123');
    FocusManager.instance.primaryFocus?.unfocus();
    await settle(tester);
    await shot(tester, 'acc11-empty');
    expect(find.text('Aucun résultat'), findsOneWidget);
    expect(find.text('SUGGESTIONS'), findsOneWidget);

    await tester.tap(_tap('Effacer la recherche'));
    await settle(tester);
    expect(find.text('Aucun résultat'), findsNothing);
    await finish(tester);
  });

  testWidgets('public : deux thèmes, thème → article, contact public', (
    tester,
  ) async {
    await _pump(tester, HelpRoutes.home, token: false);
    await shot(tester, 'acc11-public');
    expect(find.text('Consultez l’aide sans vous connecter.'), findsOneWidget);
    expect(find.text('Sécurité du compte'), findsNothing);
    expect(find.text('Rattachement'), findsNothing);
    expect(find.text('Options de contact'), findsOneWidget);

    await tester.tap(_tap('Compte et connexion, Identifiants et récupération'));
    await settle(tester);
    expect(_location(tester), '/m/aide/articles/recuperer-mon-mot-de-passe');
    await shot(tester, 'acc11-public-account');

    await tester.tap(_tap('J’ai toujours besoin d’aide'));
    await settle(tester);
    await shot(tester, 'acc11-publiccontact');
    expect(find.text('Contact public'), findsOneWidget);
    expect(find.text('Canal non configuré'), findsOneWidget);
    await tester.tap(_tap('Se connecter'));
    await settle(tester);
    expect(_location(tester), '/m/connexion');
    await finish(tester);
  });

  testWidgets('public : un thème réservé n’est pas affiché', (tester) async {
    await _pump(
      tester,
      '/m/aide/articles/gerer-mes-appareils-connectes',
      meError: const ApiException(ApiErrorKind.unauthenticated),
    );
    expect(find.text('Comment gérer mes appareils connectés ?'), findsNothing);
    expect(find.text('Consultez l’aide sans vous connecter.'), findsOneWidget);
    await finish(tester);
  });

  testWidgets('indisponible : « Réessayer » relance la vérification', (
    tester,
  ) async {
    final auth = await _pump(
      tester,
      HelpRoutes.home,
      meError: const ApiException(ApiErrorKind.network),
    );
    await shot(tester, 'acc11-offline');
    expect(find.text('Centre indisponible'), findsOneWidget);
    auth.meError = null;
    await tester.tap(_tap('Réessayer'));
    await settle(tester);
    expect(find.text('Trouvez rapidement une réponse.'), findsOneWidget);
    expect(auth.calls.where((c) => c == 'me').length, 2);
    await finish(tester);
  });
}
