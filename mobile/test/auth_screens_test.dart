// Tests de widgets des écrans d'accès ACC-01 à ACC-08 (maquettes mobiles 390 × 844).
//
// Le dépôt d'authentification est remplacé par un double de test : aucune donnée n'est écrite
// en base. Les captures d'écran (comparaison visuelle avec les maquettes) ne sont produites que si
// SHOT_DIR est fourni : flutter test --dart-define=SHOT_DIR=<dossier> test/auth_screens_test.dart
import 'dart:async';

import 'package:campus_connect/core/network/api_exception.dart';
import 'package:campus_connect/features/auth/data/auth_models.dart';
import 'package:campus_connect/features/auth/data/auth_repository.dart';
import 'package:campus_connect/features/auth/data/evidence_picker.dart';
import 'package:campus_connect/features/auth/presentation/auth_routes.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

void main() {
  setUpAll(loadFonts);

  group('ACC-01 Démarrage', () {
    testWidgets('sans jeton → connexion', (tester) async {
      final auth = FakeAuth();
      await pumpApp(tester, auth, AuthRoutes.start);
      expect(find.text('Connexion'), findsOneWidget);
      expect(auth.calls, isEmpty);
      await finish(tester);
    });

    testWidgets('session valide → choix de l’espace', (tester) async {
      final auth = FakeAuth()
        ..token = true
        ..list = threeSpaces;
      await pumpApp(tester, auth, AuthRoutes.start);
      expect(find.text('Choisissez votre espace'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('jeton refusé → purge locale puis connexion', (tester) async {
      final auth = FakeAuth()
        ..token = true
        ..meError = const ApiException(
          ApiErrorKind.unauthenticated,
          status: 401,
        );
      await pumpApp(tester, auth, AuthRoutes.start);
      expect(auth.calls, contains('clear'));
      expect(find.text('Connexion'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('réseau indisponible → Réessayer relance la vérification', (
      tester,
    ) async {
      final auth = FakeAuth()
        ..token = true
        ..meError = networkError;
      await pumpApp(tester, auth, AuthRoutes.start);
      expect(find.text('Aucune connexion Internet'), findsOneWidget);
      await shot(tester, 'acc01-offline');
      auth
        ..meError = null
        ..list = threeSpaces;
      await tester.tap(find.text('Réessayer'));
      await settle(tester);
      expect(auth.calls.take(2), ['me', 'me']);
      expect(find.text('Choisissez votre espace'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('capture : vérification de session', (tester) async {
      // me() ne répond jamais : l'écran reste sur « Vérification de votre session… ».
      final pending = _PendingAuth();
      await pumpApp(tester, pending, AuthRoutes.start);
      expect(find.text('Vérification de votre session…'), findsOneWidget);
      await shot(tester, 'acc01-splash');
      await finish(tester);
    });
  });

  group('ACC-02 Connexion', () {
    testWidgets('champs requis, identifiants incorrects, visibilité', (
      tester,
    ) async {
      final auth = FakeAuth()..loginResult = (_) => validationError;
      await pumpApp(tester, auth, AuthRoutes.login);
      await shot(tester, 'acc02-default');
      await tester.tap(find.text('Se connecter'));
      await settle(tester, 2);
      expect(
        find.text('Renseignez votre identifiant et votre mot de passe.'),
        findsOneWidget,
      );
      expect(auth.calls, isEmpty);
      await tester.enterText(find.byType(TextField).at(0), 'test@exemple.test');
      await tester.enterText(find.byType(TextField).at(1), 'motdepasse1');
      await tester.tap(find.bySemanticsLabel('Afficher : Mot de passe'));
      await tester.pump();
      expect(
        tester.widget<TextField>(find.byType(TextField).at(1)).obscureText,
        isFalse,
      );
      await tester.tap(find.text('Se connecter'));
      await settle(tester, 2);
      expect(
        find.text('Identifiant ou mot de passe incorrect.'),
        findsOneWidget,
      );
      await shot(tester, 'acc02-invalid');
      await finish(tester);
    });

    testWidgets('limitation temporaire avec délai serveur', (tester) async {
      final auth = FakeAuth()
        ..loginResult = (_) => const ApiException(
          ApiErrorKind.rateLimited,
          status: 429,
          retryAfter: Duration(seconds: 2),
        );
      await pumpApp(tester, auth, AuthRoutes.login);
      await tester.enterText(find.byType(TextField).at(0), 'test@exemple.test');
      await tester.enterText(find.byType(TextField).at(1), 'motdepasse1');
      await tester.tap(find.text('Se connecter'));
      await settle(tester, 2);
      expect(find.text('Réessayer dans 00:02'), findsOneWidget);
      expect(
        find.text('Trop de tentatives. Réessayez dans 00:02.'),
        findsOneWidget,
      );
      await shot(tester, 'acc02-limited');
      await tester.tap(find.text('Réessayer dans 00:02'));
      await tester.pump();
      expect(
        auth.calls,
        hasLength(1),
        reason: 'bouton inactif pendant le délai',
      );
      await tester.pump(const Duration(seconds: 2));
      await tester.pump();
      expect(find.text('Se connecter'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('réseau indisponible', (tester) async {
      final auth = FakeAuth()..loginResult = (_) => networkError;
      await pumpApp(tester, auth, AuthRoutes.login);
      await tester.enterText(find.byType(TextField).at(0), 'test@exemple.test');
      await tester.enterText(find.byType(TextField).at(1), 'motdepasse1');
      await tester.tap(find.text('Se connecter'));
      await settle(tester, 2);
      expect(
        find.text('Réseau indisponible. Vérifiez votre connexion.'),
        findsOneWidget,
      );
      expect(find.text('Réessayer'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('succès → choix de l’espace ; lien de récupération', (
      tester,
    ) async {
      final auth = FakeAuth()..list = threeSpaces;
      await pumpApp(tester, auth, AuthRoutes.login);
      await tester.tap(find.text('Mot de passe oublié ?'));
      await settle(tester);
      expect(find.text('Récupération de compte'), findsOneWidget);
      await tester.tap(find.text('‹  Retour à la connexion'));
      await settle(tester);
      await tester.enterText(find.byType(TextField).at(0), 'test@exemple.test');
      await tester.enterText(find.byType(TextField).at(1), 'motdepasse1');
      await tester.tap(find.text('Se connecter'));
      await settle(tester);
      expect(find.text('Choisissez votre espace'), findsOneWidget);
      await finish(tester);
    });
  });

  group('ACC-03 Vérification', () {
    testWidgets('accès direct sans défi → connexion', (tester) async {
      await pumpApp(tester, FakeAuth(), AuthRoutes.verification);
      expect(find.text('Connexion'), findsOneWidget);
      await finish(tester);
    });

    testWidgets(
      'code requis, incorrect, expiré, renvoi, quota, assistance, succès',
      (tester) async {
        var sends = 0;
        final auth = FakeAuth()
          ..list = const ContextList(contexts: [], webOnlyCount: 0)
          ..loginResult = (code) {
            if (code == null) {
              sends++;
              return sends >= 3
                  ? const ApiException(ApiErrorKind.rateLimited, status: 429)
                  : mfaError;
            }
            if (code == '000000') return validationError;
            if (code == '111111') {
              return const ApiException(
                ApiErrorKind.validation,
                status: 422,
                code: 'MFA_CODE_EXPIRED',
              );
            }
            return null;
          };
        await pumpApp(tester, auth, AuthRoutes.login);
        await tester.enterText(
          find.byType(TextField).at(0),
          'test@exemple.test',
        );
        await tester.enterText(find.byType(TextField).at(1), 'motdepasse1');
        await tester.tap(find.text('Se connecter'));
        await settle(tester);
        expect(find.text('Vérifiez votre identité'), findsOneWidget);
        expect(find.text('t•••••@exemple.test'), findsOneWidget);
        expect(find.text('Renvoyer dans 00:03'), findsOneWidget);
        await shot(tester, 'acc03-default');

        await tester.tap(find.text('Valider le code'));
        await tester.pump();
        expect(find.text('Saisissez les 6 chiffres du code.'), findsOneWidget);

        final otp = find.bySemanticsLabel('Code de vérification');
        await tester.enterText(find.byType(TextField), '12a3');
        await tester.pump();
        expect(
          tester.widget<TextField>(find.byType(TextField)).controller!.text,
          '123',
        );
        expect(otp, findsOneWidget);

        await tester.enterText(find.byType(TextField), '000000');
        await tester.tap(find.text('Valider le code'));
        await settle(tester, 2);
        expect(
          find.text('Code incorrect. Vérifiez-le puis réessayez.'),
          findsOneWidget,
        );
        // Laisse l'onde de toucher (InkSparkle) se dissiper avant la capture.
        await tester.pump(const Duration(seconds: 1));
        await shot(tester, 'acc03-invalid');

        await tester.enterText(find.byType(TextField), '111111');
        await tester.tap(find.text('Valider le code'));
        await settle(tester, 2);
        expect(
          find.text('Ce code a expiré. Demandez un nouveau code.'),
          findsOneWidget,
        );

        await tester.pump(const Duration(seconds: 3));
        await tester.tap(find.text('Renvoyer le code'));
        await settle(tester, 2);
        expect(find.text('Un nouveau code a été demandé.'), findsOneWidget);
        expect(find.text('Renvoyer dans 00:03'), findsOneWidget);

        await tester.pump(const Duration(seconds: 3));
        await tester.tap(find.text('Renvoyer le code'));
        await settle(tester, 2);
        expect(
          find.text('Limite de renvoi atteinte. Patientez.'),
          findsOneWidget,
        );
        expect(find.text('Renvoyer dans 00:05'), findsOneWidget);

        await tester.tap(find.text('Besoin d’aide ?'));
        await settle(tester, 2);
        expect(find.text('Vous ne recevez pas votre code ?'), findsOneWidget);
        await shot(tester, 'acc03-assistance');
        await tester.tap(find.text('‹  Revenir à la vérification'));
        await settle(tester, 2);

        await tester.enterText(find.byType(TextField), '482916');
        await tester.tap(find.text('Valider le code'));
        await settle(tester, 3);
        expect(find.text('Identité vérifiée'), findsOneWidget);
        await shot(tester, 'acc03-success');
        await tester.pump(const Duration(milliseconds: 1700));
        await settle(tester);
        expect(find.text('Rejoindre votre établissement'), findsOneWidget);
        await finish(tester);
      },
    );
  });

  group('ACC-04 Récupération', () {
    testWidgets('requis, hors ligne, assistance, confirmation neutre', (
      tester,
    ) async {
      final auth = FakeAuth()..resetRequestError = networkError;
      await pumpApp(tester, auth, AuthRoutes.recovery);
      await shot(tester, 'acc04-default');
      await tester.tap(find.text('Envoyer la demande'));
      await tester.pump();
      expect(
        find.text('Renseignez votre identifiant ou votre adresse e-mail.'),
        findsOneWidget,
      );
      await tester.enterText(find.byType(TextField), 'test@exemple.test');
      await tester.tap(find.text('Envoyer la demande'));
      await settle(tester, 2);
      expect(
        find.text('Réseau indisponible. Vérifiez votre connexion.'),
        findsOneWidget,
      );
      expect(find.text('Réessayer'), findsOneWidget);

      await tester.tap(find.text('Je n’ai plus accès à mon adresse'));
      await settle(tester, 2);
      expect(find.text('Accès à votre adresse perdu ?'), findsOneWidget);
      await shot(tester, 'acc04-assistance');
      await tester.tap(find.text('‹  Revenir à la récupération'));
      await settle(tester, 2);

      auth.resetRequestError = null;
      await tester.tap(find.text('Réessayer'));
      await settle(tester, 4);
      expect(find.text('Consultez vos messages'), findsOneWidget);
      await shot(tester, 'acc04-success');
      await finish(tester);
    });
  });

  group('ACC-05 Nouveau mot de passe', () {
    final token = 'a' * 64;

    testWidgets('lien absent → lien invalide', (tester) async {
      await pumpApp(tester, FakeAuth(), AuthRoutes.reset);
      expect(find.text('Lien invalide'), findsOneWidget);
      await shot(tester, 'acc05-invalid');
      await tester.tap(find.text('Demander un nouveau lien'));
      await settle(tester);
      expect(find.text('Récupération de compte'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('règles, confirmation, jeton refusé, succès', (tester) async {
      final auth = FakeAuth()
        ..resetError = const ApiException(
          ApiErrorKind.validation,
          status: 422,
          code: 'RESET_TOKEN_INVALID',
        );
      await pumpApp(tester, auth, '${AuthRoutes.reset}?token=$token');
      expect(find.text('12 caractères minimum.'), findsOneWidget);
      await shot(tester, 'acc05-default');
      final fields = find.byType(TextField);
      await tester.enterText(fields.at(0), 'court');
      await tester.pump();
      expect(find.text('Le mot de passe est trop court.'), findsOneWidget);
      await tester.enterText(fields.at(0), 'ExempleCampus26!');
      await tester.enterText(fields.at(1), 'ExempleCampus26');
      await tester.pump();
      expect(find.text('12 caractères minimum · respecté.'), findsOneWidget);
      expect(
        find.text('Les deux mots de passe doivent être identiques.'),
        findsOneWidget,
      );
      await tester.tap(find.text('Valider le mot de passe'));
      await tester.pump();
      expect(
        auth.calls,
        isEmpty,
        reason: 'bouton inactif tant que les règles ne sont pas respectées',
      );
      await tester.enterText(fields.at(1), 'ExempleCampus26!');
      await tester.pump();
      expect(
        find.text('Les deux mots de passe correspondent.'),
        findsOneWidget,
      );
      await shot(tester, 'acc05-ready');
      await tester.tap(find.text('Valider le mot de passe'));
      await settle(tester, 2);
      expect(find.text('LIEN NON VALIDE'), findsOneWidget);
      await finish(tester);

      final ok = FakeAuth();
      await pumpApp(tester, ok, '${AuthRoutes.reset}?token=$token');
      await tester.enterText(find.byType(TextField).at(0), 'ExempleCampus26!');
      await tester.enterText(find.byType(TextField).at(1), 'ExempleCampus26!');
      await tester.pump();
      await tester.tap(find.text('Valider le mot de passe'));
      await settle(tester, 4);
      expect(find.text('Mot de passe modifié'), findsOneWidget);
      await shot(tester, 'acc05-success');
      await finish(tester);
    });
  });

  group('ACC-06 Choix de l’espace', () {
    testWidgets('choix, contrôle, espace prêt, retour, autorisation expirée', (
      tester,
    ) async {
      var revokeNext = false;
      final auth = FakeAuth()
        ..token = true
        ..list = threeSpaces;
      auth.selectResult = (id) {
        if (!revokeNext) return null;
        revokeNext = false;
        auth.list = ContextList(
          contexts: threeSpaces.contexts.where((c) => c.id != id).toList(),
          webOnlyCount: 0,
        );
        return const ApiException(ApiErrorKind.forbidden, status: 403);
      };
      await pumpApp(tester, auth, AuthRoutes.spaces);
      expect(find.text('Compte Test'), findsOneWidget);
      expect(find.text('Établissement A'), findsNWidgets(2));
      await shot(tester, 'acc06-default');

      await tester.tap(find.text('Continuer'));
      await tester.pump();
      expect(auth.calls.where((c) => c.startsWith('select')), isEmpty);

      await tester.tap(find.text('Enseignant'));
      await tester.pump(const Duration(milliseconds: 300));
      await shot(tester, 'acc06-selected');
      await tester.tap(find.text('Continuer'));
      await settle(tester, 3);
      expect(auth.calls, contains('select:c2'));
      expect(find.text('Votre espace est prêt'), findsOneWidget);
      expect(find.text('Établissement A · Enseignant'), findsOneWidget);
      await shot(tester, 'acc06-ready');

      await tester.tap(find.text('Revenir aux espaces'));
      await settle(tester, 2);
      revokeNext = true;
      await tester.tap(find.text('Étudiant'));
      await tester.pump();
      await tester.tap(find.text('Continuer'));
      await settle(tester, 4);
      expect(
        find.text('Une autorisation a expiré. La liste a été actualisée.'),
        findsOneWidget,
      );
      expect(find.text('Étudiant'), findsNothing);

      await tester.tap(find.text('Retour à la connexion'));
      await settle(tester);
      expect(auth.calls, contains('logout'));
      expect(find.text('Connexion'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('un seul espace : ouverture directe sans retour aux espaces', (
      tester,
    ) async {
      final auth = FakeAuth()
        ..token = true
        ..list = ContextList(
          contexts: [threeSpaces.contexts.first],
          webOnlyCount: 0,
        );
      await pumpApp(tester, auth, AuthRoutes.spaces);
      expect(auth.calls, contains('select:c1'));
      expect(find.text('Votre espace est prêt'), findsOneWidget);
      expect(find.text('Revenir aux espaces'), findsNothing);
      await finish(tester);
    });

    testWidgets('accès Web uniquement, aucun espace, réseau, échec', (
      tester,
    ) async {
      final auth = FakeAuth()
        ..token = true
        ..list = const ContextList(contexts: [], webOnlyCount: 2);
      await pumpApp(tester, auth, AuthRoutes.spaces);
      expect(find.text('Votre espace est sur le Web'), findsOneWidget);
      await shot(tester, 'acc06-web-only');
      await finish(tester);

      auth
        ..list = const ContextList(contexts: [], webOnlyCount: 0)
        ..requests = [_request(MembershipStatus.suspended)];
      await pumpApp(tester, auth, AuthRoutes.spaces);
      expect(find.text('Aucun espace disponible'), findsOneWidget);
      await shot(tester, 'acc06-empty');
      await finish(tester);

      auth.contextsError = networkError;
      await pumpApp(tester, auth, AuthRoutes.spaces);
      expect(find.text('Connexion indisponible'), findsOneWidget);
      await shot(tester, 'acc06-offline');
      auth.contextsError = const ApiException(ApiErrorKind.server, status: 500);
      await tester.tap(find.text('Réessayer'));
      await settle(tester);
      expect(find.text('Vérification impossible'), findsOneWidget);
      await shot(tester, 'acc06-error');
      auth
        ..contextsError = null
        ..list = threeSpaces;
      await tester.tap(find.text('Réessayer'));
      await settle(tester);
      expect(find.text('Choisissez votre espace'), findsOneWidget);
      await finish(tester);
    });
  });

  group('ACC-06 Rattachement possible', () {
    testWidgets('aucun espace ni rattachement → demander un rattachement', (
      tester,
    ) async {
      final auth = FakeAuth()..token = true;
      await pumpApp(tester, auth, AuthRoutes.spaces);
      expect(find.text('Rejoindre votre établissement'), findsOneWidget);
      await shot(tester, 'acc06-eligible');
      await tester.tap(find.text('Demander un rattachement'));
      await settle(tester);
      expect(find.text('ÉTAPE 1 SUR 4'), findsOneWidget);
      expect(find.text('Votre identité'), findsOneWidget);
      await finish(tester);
    });
  });

  group('ACC-07 Demande de rattachement', () {
    testWidgets(
      '« Se rattacher » sans session : création du compte (option C)',
      (tester) async {
        final auth = FakeAuth();
        await pumpApp(tester, auth, AuthRoutes.login);
        await tester.tap(find.text('Se rattacher'));
        await settle(tester);
        expect(find.text('Votre identité'), findsOneWidget);
        expect(find.text('Votre nom et prénom'), findsOneWidget);
        await shot(tester, 'acc07-guest-empty');

        // Saisie incomplète : nom seul, adresse invalide → messages, bouton inactif.
        await tester.tap(find.byType(TextField).at(0));
        await tester.enterText(find.byType(TextField).at(0), 'Awa');
        await tester.tap(find.byType(TextField).at(1));
        await tester.enterText(find.byType(TextField).at(1), 'awa@');
        await settle(tester);
        await tester.tap(find.text('Confirmer mon adresse'));
        await settle(tester);
        expect(
          find.text('Renseignez votre nom et votre prénom.'),
          findsOneWidget,
        );
        expect(
          find.text('Renseignez une adresse e-mail valide.'),
          findsOneWidget,
        );
        expect(auth.calls.where((c) => c.startsWith('register')), isEmpty);
        await shot(tester, 'acc07-guest-error');

        await tester.enterText(find.byType(TextField).at(0), 'Awa  Koné');
        await tester.enterText(
          find.byType(TextField).at(1),
          'awa.kone@exemple.test',
        );
        await settle(tester);
        await tester.tap(find.text('Confirmer mon adresse'));
        await settle(tester);
        expect(auth.calls, contains('register:Awa|Koné|awa.kone@exemple.test'));
        expect(find.text('Vérifiez votre e-mail'), findsOneWidget);
        expect(find.textContaining('awa.kone@exemple.test'), findsOneWidget);
        await tester.tap(find.text('Renvoyer le lien'));
        await settle(tester);
        expect(auth.calls.where((c) => c.startsWith('register')).length, 2);
        expect(find.text('Nouveau lien demandé'), findsOneWidget);

        // Lien ouvert sur le Web (ACC-05) : la connexion ouvre la session, puis ACC-07 reprend.
        await tester.tap(find.text('J’ai confirmé mon adresse'));
        await settle(tester);
        expect(
          find.text('Connectez-vous pour demander votre rattachement.'),
          findsOneWidget,
        );
        await tester.enterText(find.byType(TextField).at(0), 'a@exemple.test');
        await tester.enterText(find.byType(TextField).at(1), 'secret');
        await tester.tap(find.text('Se connecter'));
        await settle(tester);
        expect(find.text('Votre identité'), findsOneWidget);
        expect(
          find.text('Votre identité déjà confirmée est réutilisée.'),
          findsOneWidget,
        );
        await finish(tester);
      },
    );

    testWidgets('identité réutilisée, établissement, récapitulatif, envoi', (
      tester,
    ) async {
      final auth = FakeAuth()
        ..token = true
        ..institutions = _institutions;
      await pumpApp(tester, auth, AuthRoutes.join);
      expect(
        find.text('Votre identité déjà confirmée est réutilisée.'),
        findsOneWidget,
      );
      expect(find.text('Compte Test'), findsOneWidget);
      await shot(tester, 'acc07-existing');

      await tester.tap(find.text('Continuer'));
      await settle(tester);
      expect(find.text('ÉTAPE 2 SUR 4'), findsOneWidget);
      await shot(tester, 'acc07-institution');

      await tester.enterText(find.byType(TextField).first, 'Établ');
      await settle(tester, 5);
      expect(find.text('Établissement A'), findsOneWidget);
      expect(find.text('Continuer'), findsNothing);
      await shot(tester, 'acc07-search');

      await tester.tap(find.text('Établissement A'));
      await settle(tester);
      await shot(tester, 'acc07-selected');
      await tester.tap(find.byType(TextField).last);
      await tester.pump();
      FocusManager.instance.primaryFocus?.unfocus();
      await settle(tester, 2);
      expect(find.text('Le matricule est obligatoire.'), findsOneWidget);
      await shot(tester, 'acc07-required');

      await tester.enterText(find.byType(TextField).last, 'M-001');
      await settle(tester, 2);
      await tester.tap(find.text('Continuer'));
      await settle(tester);
      expect(find.text('Récapitulatif'), findsOneWidget);
      expect(find.text('Établissement A · M-001'), findsOneWidget);
      await shot(tester, 'acc07-review-no-proof');

      await tester.tap(find.text('Soumettre ma demande'));
      await settle(tester);
      expect(auth.calls, contains('submit:3:M-001:null'));
      expect(find.text('Votre dossier est transmis'), findsOneWidget);
      await shot(tester, 'acc07-submitted');

      auth.requests = [_request(MembershipStatus.pending)];
      await tester.tap(find.text('Suivre ma demande'));
      await settle(tester);
      expect(find.text('RAT-2026-0042'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('adresse à confirmer : attente, échec, renvoi, confirmée', (
      tester,
    ) async {
      final auth = FakeAuth()
        ..token = true
        ..account = const Account(id: 1, email: 'test@exemple.test');
      await pumpApp(tester, auth, AuthRoutes.join);
      expect(
        find.text('Commencez par vos coordonnées personnelles.'),
        findsOneWidget,
      );
      await shot(tester, 'acc07-identity');
      await tester.tap(find.text('Confirmer mon adresse'));
      await settle(tester);
      expect(auth.calls, contains('verify-email'));
      expect(find.text('Vérifiez votre e-mail'), findsOneWidget);
      await shot(tester, 'acc07-email-wait');
      await tester.tap(find.text('J’ai confirmé mon adresse'));
      await settle(tester);
      expect(find.textContaining('n’est pas encore confirmée'), findsOneWidget);
      await shot(tester, 'acc07-email-failed');
      await tester.tap(find.text('Renvoyer le lien'));
      await settle(tester);
      expect(find.text('Nouveau lien demandé'), findsOneWidget);
      expect(find.text('Renvoyer le lien'), findsNothing);
      await shot(tester, 'acc07-email-resent');
      auth.account = const Account(
        id: 1,
        email: 'test@exemple.test',
        emailVerified: true,
      );
      await tester.tap(find.text('J’ai confirmé mon adresse'));
      await settle(tester);
      expect(find.text('Adresse e-mail confirmée'), findsOneWidget);
      await shot(tester, 'acc07-email-confirmed');
      await tester.tap(find.text('Continuer'));
      await settle(tester);
      expect(find.text('Votre établissement'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('recherche vide, réseau, échec d’envoi, demande à examiner', (
      tester,
    ) async {
      final auth = FakeAuth()
        ..token = true
        ..institutions = _institutions;
      await pumpApp(tester, auth, AuthRoutes.join);
      await tester.tap(find.text('Continuer'));
      await settle(tester);
      await tester.enterText(find.byType(TextField).first, 'Inconnu');
      await settle(tester, 5);
      expect(
        find.text('Aucun établissement trouvé. Modifiez votre recherche.'),
        findsOneWidget,
      );
      await shot(tester, 'acc07-search-empty');
      await tester.tap(find.text('Modifier la recherche'));
      await settle(tester, 2);
      expect(find.text('Matricule local *'), findsOneWidget);

      await tester.enterText(find.byType(TextField).first, 'Établ');
      await settle(tester, 5);
      await tester.tap(find.text('Établissement A'));
      await settle(tester, 2);
      await tester.enterText(find.byType(TextField).last, 'M-001');
      await settle(tester, 2);
      await tester.tap(find.text('Continuer'));
      await settle(tester);

      auth.submitError = networkError;
      await tester.tap(find.text('Soumettre ma demande'));
      await settle(tester);
      expect(
        find.text(
          'Connexion indisponible. Vos informations restent affichées.',
        ),
        findsOneWidget,
      );
      await shot(tester, 'acc07-offline');
      auth.submitError = const ApiException(ApiErrorKind.server, status: 500);
      await tester.tap(find.text('Réessayer'));
      await settle(tester);
      expect(
        find.text('Envoi impossible. Réessayez sans ressaisir le dossier.'),
        findsOneWidget,
      );
      await shot(tester, 'acc07-send-error');
      auth.submitError = const ApiException(
        ApiErrorKind.server,
        status: 409,
        code: 'REQUEST_PENDING',
      );
      await tester.tap(find.text('Réessayer'));
      await settle(tester);
      expect(
        find.text('La scolarité doit examiner votre demande'),
        findsOneWidget,
      );
      await shot(tester, 'acc07-duplicate');
      await finish(tester);
    });

    testWidgets('justificatif exigé : refusé, ajouté, transmis', (
      tester,
    ) async {
      final auth = FakeAuth()
        ..token = true
        ..institutions = const [
          InstitutionOption(
            id: 5,
            name: 'Établissement B',
            evidenceRequired: true,
          ),
        ];
      await pumpApp(tester, auth, AuthRoutes.join);
      await tester.tap(find.text('Continuer'));
      await settle(tester);
      await tester.enterText(find.byType(TextField).first, 'Établ');
      await settle(tester, 5);
      await tester.tap(find.text('Établissement B'));
      await settle(tester, 2);
      await tester.enterText(find.byType(TextField).last, 'M-002');
      await settle(tester, 2);
      await tester.tap(find.text('Continuer'));
      await settle(tester);
      expect(find.text('Votre justificatif'), findsOneWidget);
      await shot(tester, 'acc07-proof');

      auth.picked = PickedEvidence(
        name: 'trop-lourd.pdf',
        size: evidenceMaxBytes + 1,
        read: () async => const [],
      );
      await tester.tap(find.text('Ajouter un justificatif'));
      await settle(tester);
      expect(
        find.text('Pièce non acceptée. Choisissez un fichier autorisé.'),
        findsOneWidget,
      );
      expect(auth.calls.where((c) => c.startsWith('upload')), isEmpty);
      await shot(tester, 'acc07-proof-rejected');

      auth.picked = PickedEvidence(
        name: 'piece.pdf',
        size: 3,
        read: () async => const [1, 2, 3],
      );
      await tester.tap(find.text('Ajouter un justificatif'));
      await settle(tester);
      expect(find.text('piece.pdf'), findsOneWidget);
      expect(find.text('Pièce sélectionnée'), findsOneWidget);
      await shot(tester, 'acc07-proof-added');
      await tester.tap(find.text('Continuer'));
      await settle(tester);
      expect(find.text('Justificatif'), findsOneWidget);
      await shot(tester, 'acc07-review');
      await tester.tap(find.text('Soumettre ma demande'));
      await settle(tester);
      expect(auth.calls, contains('submit:5:M-002:7'));
      await finish(tester);
    });

    testWidgets('invitation : ouvrir le lien reçu', (tester) async {
      final auth = FakeAuth()..token = true;
      await pumpApp(tester, auth, AuthRoutes.join);
      await tester.tap(find.text('J’ai reçu une invitation'));
      await settle(tester);
      expect(find.text('Ouvrez votre lien nominatif reçu.'), findsOneWidget);
      await shot(tester, 'acc07-invitation-info');
      await tester.tap(find.text('Revenir au formulaire'));
      await settle(tester);
      expect(find.text('Votre identité'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('demande déjà en attente → suivi', (tester) async {
      final auth = FakeAuth()
        ..token = true
        ..requests = [_request(MembershipStatus.pending)];
      await pumpApp(tester, auth, AuthRoutes.join);
      expect(find.text('Historique de la demande'), findsOneWidget);
      await finish(tester);
    });
  });

  group('ACC-08 Suivi du rattachement', () {
    testWidgets('en attente puis actualisé', (tester) async {
      final auth = FakeAuth()
        ..token = true
        ..requests = [_request(MembershipStatus.pending)];
      await pumpApp(tester, auth, AuthRoutes.joinTracking(42));
      expect(find.text('En attente'), findsOneWidget);
      expect(find.text('Non prononcée'), findsOneWidget);
      expect(find.text('Mis à jour le 04 déc. 2026 · 09:42'), findsOneWidget);
      await shot(tester, 'acc08-pending');
      await tester.tap(find.text('Actualiser le statut'));
      await settle(tester);
      expect(find.textContaining('Statut vérifié le'), findsOneWidget);
      await shot(tester, 'acc08-updated');
      await finish(tester);
    });

    testWidgets('refusé avec motif', (tester) async {
      final auth = FakeAuth()
        ..token = true
        ..requests = [
          _request(MembershipStatus.refused, reason: 'pièce illisible.'),
        ];
      await pumpApp(tester, auth, AuthRoutes.joinTracking(42));
      expect(find.text('Refusé'), findsOneWidget);
      expect(find.text('Motif : pièce illisible.'), findsOneWidget);
      expect(find.text('Aide et assistance'), findsNothing);
      await shot(tester, 'acc08-refused');
      await finish(tester);
    });

    testWidgets('actif : contrôle des accès, échec puis espaces', (
      tester,
    ) async {
      final auth = FakeAuth()
        ..token = true
        ..requests = [_request(MembershipStatus.active)];
      await pumpApp(tester, auth, AuthRoutes.joinTracking(42));
      expect(find.text('Actif'), findsOneWidget);
      expect(find.text('Rattachement activé'), findsOneWidget);
      await shot(tester, 'acc08-active');
      await tester.tap(find.text('Ouvrir mon espace'));
      await settle(tester);
      expect(
        find.textContaining('Le contrôle des habilitations a échoué'),
        findsOneWidget,
      );
      await shot(tester, 'acc08-access-error');
      auth.list = threeSpaces;
      await tester.tap(find.text('Réessayer'));
      await settle(tester);
      expect(find.text('Choisissez votre espace'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('réseau, indisponible, session expirée', (tester) async {
      final auth = FakeAuth()
        ..token = true
        ..requestsError = networkError;
      await pumpApp(tester, auth, AuthRoutes.joinTracking(42));
      expect(find.text('Connexion indisponible'), findsOneWidget);
      await shot(tester, 'acc08-offline');
      auth.requestsError = const ApiException(ApiErrorKind.server, status: 500);
      await tester.tap(find.text('Réessayer'));
      await settle(tester);
      expect(find.text('Suivi indisponible'), findsOneWidget);
      await shot(tester, 'acc08-unavailable');
      auth.requestsError = const ApiException(
        ApiErrorKind.unauthenticated,
        status: 401,
      );
      await tester.tap(find.text('Réessayer'));
      await settle(tester);
      expect(
        find.text('Connectez-vous pour demander votre rattachement.'),
        findsOneWidget,
      );
      await finish(tester);
    });
  });
}

/// Double dont la vérification de session ne se termine pas (capture de l'état de chargement).
class _PendingAuth extends FakeAuth {
  _PendingAuth() {
    token = true;
  }

  @override
  Future<Account> me() => Completer<Account>().future;
}

const _institutions = [
  InstitutionOption(id: 3, name: 'Établissement A'),
  InstitutionOption(id: 4, name: 'Institut C'),
];

MembershipRequest _request(MembershipStatus status, {String? reason}) =>
    MembershipRequest(
      id: 42,
      reference: 'RAT-2026-0042',
      status: status,
      institutionName: 'Établissement A',
      requestedAt: DateTime(2026, 12, 4, 9, 42),
      decidedAt: status == MembershipStatus.pending
          ? null
          : DateTime(2026, 12, 5, 11),
      reason: reason,
      updatedAt: DateTime(2026, 12, 4, 9, 42),
    );
