// Tests de widgets d'ACC-09 Profil et sécurité du compte (maquettes mobiles 390 × 844).
//
// Dépôts remplacés par des doubles de test (test/support/harness.dart) : aucune donnée en base.
// Captures : flutter test --dart-define=SHOT_DIR=<dossier> test/account_screens_test.dart
import 'package:campus_connect/core/network/api_exception.dart';
import 'package:campus_connect/features/account/data/account_models.dart';
import 'package:campus_connect/features/account/presentation/account_routes.dart';
import 'package:campus_connect/features/auth/data/auth_repository.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

const _unauthenticated = ApiException(
  ApiErrorKind.unauthenticated,
  status: 401,
);

FakeAuth _signedIn() => FakeAuth()..token = true;

void main() {
  setUpAll(loadFonts);

  group('ACC-09 Profil', () {
    testWidgets('identité, réglages et initiales', (tester) async {
      final account = FakeAccount();
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.profile,
        account: account,
      );
      expect(find.text('Mon profil'), findsOneWidget);
      expect(find.text('CT'), findsOneWidget);
      expect(find.text('Compte Test'), findsOneWidget);
      expect(find.text('test@exemple.test'), findsOneWidget);
      for (final label in [
        'Informations personnelles',
        'Sécurité du compte',
        'Préférences',
        'Rattachement institutionnel',
      ]) {
        expect(find.text(label), findsOneWidget);
      }
      await shot(tester, 'acc09-profil');
      await finish(tester);
    });

    testWidgets('déconnexion confirmée → révocation puis connexion', (
      tester,
    ) async {
      final auth = _signedIn();
      await pumpApp(tester, auth, AccountRoutes.profile);
      await tester.tap(find.text('Se déconnecter'));
      await settle(tester);
      expect(find.text('Se déconnecter ?'), findsOneWidget);
      await shot(tester, 'acc09-overlay-deconnexion');
      await tester.tap(find.text('Confirmer la déconnexion'));
      await settle(tester);
      expect(auth.calls, contains('logout'));
      expect(find.text('Connexion'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('« Rester connecté » ferme le panneau', (tester) async {
      final auth = _signedIn();
      await pumpApp(tester, auth, AccountRoutes.profile);
      await tester.tap(find.text('Se déconnecter'));
      await settle(tester);
      await tester.tap(find.text('Rester connecté'));
      await settle(tester);
      expect(find.text('Se déconnecter ?'), findsNothing);
      expect(auth.calls, isNot(contains('logout')));
      await finish(tester);
    });

    testWidgets('photo choisie → dépôt puis confirmation', (tester) async {
      final account = FakeAccount()
        ..picked = PickedEvidence(
          name: 'portrait.png',
          size: 1200,
          read: () async => [1, 2, 3],
        );
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.profile,
        account: account,
      );
      await tester.tap(find.bySemanticsLabel('Modifier la photo'));
      await settle(tester);
      expect(find.text('Photo de profil'), findsOneWidget);
      await shot(tester, 'acc09-overlay-photo');
      await tester.tap(find.text('Choisir une photo'));
      await settle(tester);
      expect(account.calls, contains('avatar:portrait.png'));
      expect(find.text('Photo sélectionnée'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('photo d’un autre type → refus sans dépôt', (tester) async {
      final account = FakeAccount()
        ..picked = PickedEvidence(
          name: 'notes.pdf',
          size: 1200,
          read: () async => [1],
        );
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.profile,
        account: account,
      );
      await tester.tap(find.bySemanticsLabel('Modifier la photo'));
      await settle(tester);
      await tester.tap(find.text('Choisir une photo'));
      await settle(tester);
      expect(
        find.text('Choisissez une image JPEG, PNG ou WebP de 20 Mo au plus.'),
        findsOneWidget,
      );
      expect(account.calls.where((c) => c.startsWith('avatar')), isEmpty);
      await finish(tester);
    });

    testWidgets('jeton refusé → purge locale puis ACC-14 expiré', (
      tester,
    ) async {
      final auth = _signedIn();
      final account = FakeAccount()..loadError = _unauthenticated;
      await pumpApp(tester, auth, AccountRoutes.profile, account: account);
      expect(auth.calls, contains('clear'));
      expect(find.text('Votre accès a expiré'), findsOneWidget);
      await tester.tap(find.text('Se reconnecter'));
      await settle(tester);
      expect(find.text('Connexion'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('chargement impossible → nouvel essai', (tester) async {
      final account = FakeAccount()
        ..loadError = const ApiException(ApiErrorKind.network);
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.profile,
        account: account,
      );
      expect(find.text('Connexion indisponible'), findsOneWidget);
      account.loadError = null;
      await tester.tap(find.text('Réessayer'));
      await settle(tester);
      expect(find.text('Compte Test'), findsOneWidget);
      await finish(tester);
    });
  });

  group('ACC-09 Informations personnelles', () {
    testWidgets('nom verrouillé, seuls e-mail et téléphone envoyés', (
      tester,
    ) async {
      final account = FakeAccount();
      await pumpApp(tester, _signedIn(), AccountRoutes.edit, account: account);
      expect(find.text('Informations personnelles'), findsOneWidget);
      expect(find.text('Nom complet'), findsOneWidget);
      expect(find.text('Informations protégées'), findsOneWidget);
      await shot(tester, 'acc09-modifier');
      await tester.tap(find.text('Enregistrer les modifications'));
      await settle(tester);
      expect(account.calls, contains('update:test@exemple.test:null'));
      expect(
        find.text('Vos coordonnées ont été mises à jour.'),
        findsOneWidget,
      );
      await finish(tester);
    });

    testWidgets('adresse invalide → message sous le champ', (tester) async {
      final account = FakeAccount();
      await pumpApp(tester, _signedIn(), AccountRoutes.edit, account: account);
      await tester.enterText(find.byType(TextField).first, 'compte@');
      await tester.pump();
      await tester.tap(find.text('Enregistrer les modifications'));
      await settle(tester);
      expect(
        find.text('Veuillez saisir une adresse e-mail valide.'),
        findsOneWidget,
      );
      expect(account.calls.where((c) => c.startsWith('update')), isEmpty);
      await shot(tester, 'acc09-modifier-erreur');
      await finish(tester);
    });

    testWidgets('nouvelle adresse → enregistrement et confirmation demandée', (
      tester,
    ) async {
      final account = FakeAccount()..verificationSent = true;
      await pumpApp(tester, _signedIn(), AccountRoutes.edit, account: account);
      await tester.enterText(
        find.byType(TextField).first,
        'nouvelle@exemple.test',
      );
      await tester.enterText(find.byType(TextField).last, '07 01 02 03 04');
      await tester.pump();
      await tester.tap(find.text('Enregistrer les modifications'));
      await settle(tester);
      expect(
        account.calls,
        contains('update:nouvelle@exemple.test:+225 07 01 02 03 04'),
      );
      expect(find.text('Modifications enregistrées'), findsOneWidget);
      expect(
        find.text(
          'Confirmez votre nouvelle adresse avec le lien reçu par e-mail.',
        ),
        findsOneWidget,
      );
      await shot(tester, 'acc09-overlay-enregistrement');
      await tester.tap(find.text('Retour au profil'));
      await settle(tester);
      expect(find.text('Mon profil'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('serveur injoignable → saisie conservée', (tester) async {
      final account = FakeAccount()
        ..saveError = const ApiException(ApiErrorKind.network);
      await pumpApp(tester, _signedIn(), AccountRoutes.edit, account: account);
      await tester.enterText(find.byType(TextField).last, '07 01 02 03 04');
      await tester.pump();
      await tester.tap(find.text('Enregistrer les modifications'));
      await settle(tester);
      expect(find.text('Enregistrement impossible'), findsOneWidget);
      await shot(tester, 'acc09-overlay-erreur');
      await tester.tap(find.text('Revenir au formulaire'));
      await settle(tester);
      expect(find.text('07 01 02 03 04'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('retour avec modification → abandon à confirmer', (
      tester,
    ) async {
      await pumpApp(tester, _signedIn(), AccountRoutes.edit);
      await tester.enterText(find.byType(TextField).last, '07 01 02 03 04');
      await tester.pump();
      await tester.tap(find.text('Annuler'));
      await settle(tester);
      expect(find.text('Quitter sans enregistrer ?'), findsOneWidget);
      await shot(tester, 'acc09-overlay-abandon');
      await tester.tap(find.text('Abandonner les modifications'));
      await settle(tester);
      expect(find.text('Mon profil'), findsOneWidget);
      await finish(tester);
    });
  });

  group('ACC-09 Rattachement institutionnel', () {
    testWidgets('étudiant : matricule masqué et formation', (tester) async {
      final account = FakeAccount()
        ..items = const [
          InstitutionMembership(
            institutionId: 7,
            institutionName: 'Établissement de test',
            kind: MembershipKind.student,
            reference: '•••• 0042',
            program: 'Niveau test · Filière test',
          ),
        ];
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.institution,
        account: account,
      );
      expect(
        find.text('Informations protégées · Lecture seule'),
        findsOneWidget,
      );
      expect(find.text('Matricule'), findsOneWidget);
      expect(find.text('•••• 0042'), findsOneWidget);
      expect(find.text('Niveau test · Filière test'), findsOneWidget);
      await shot(tester, 'acc09-institution');
      await finish(tester);
    });

    testWidgets('enseignant : référence professionnelle et rôle', (
      tester,
    ) async {
      final account = FakeAccount()
        ..items = const [
          InstitutionMembership(
            institutionId: 7,
            institutionName: 'Établissement de test',
            kind: MembershipKind.teacher,
            reference: '•••• 0184',
            roles: ['Enseignant'],
          ),
        ];
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.institution,
        account: account,
      );
      expect(find.text('Référence professionnelle'), findsOneWidget);
      expect(find.text('Enseignant'), findsOneWidget);
      await finish(tester);
    });
  });

  group('ACC-09 Correction administrative', () {
    testWidgets('envoi possible une fois l’information et la description '
        'renseignées', (tester) async {
      final account = FakeAccount()
        ..items = const [
          InstitutionMembership(
            institutionId: 7,
            institutionName: 'Établissement de test',
            kind: MembershipKind.member,
          ),
        ];
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.correction,
        account: account,
      );
      await shot(tester, 'acc09-correction');
      await tester.tap(find.text('Envoyer la demande'));
      await settle(tester);
      expect(account.calls.where((c) => c.startsWith('correction')), isEmpty);

      await tester.tap(find.text('Sélectionner une information'));
      await settle(tester);
      await tester.tap(find.text('Référence institutionnelle'));
      await settle(tester);
      await tester.enterText(find.byType(TextField), 'Référence à vérifier.');
      await tester.pump();
      await shot(tester, 'acc09-correction-renseignee');
      await tester.tap(find.text('Envoyer la demande'));
      await settle(tester);
      expect(
        account.calls,
        contains(
          'correction:Référence institutionnelle:Référence à vérifier.:7',
        ),
      );
      expect(find.text('Demande de correction'), findsOneWidget);
      await finish(tester);
    });
  });

  group('ACC-09 Sécurité', () {
    testWidgets('mot de passe, sessions et déconnexion', (tester) async {
      await pumpApp(tester, _signedIn(), AccountRoutes.security);
      expect(find.text('Protégez votre compte'), findsOneWidget);
      expect(find.text('Mot de passe'), findsOneWidget);
      expect(find.text('Appareils et sessions'), findsOneWidget);
      expect(find.text('Se déconnecter de cet appareil'), findsOneWidget);
      await shot(tester, 'acc09-securite');
      await finish(tester);
    });
  });

  group('ACC-09 Préférences', () {
    testWidgets('valeurs du serveur, puis enregistrement des catégories', (
      tester,
    ) async {
      final account = FakeAccount();
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.preferences,
        account: account,
      );
      expect(find.text('Obligatoire'), findsNWidgets(2));
      await shot(tester, 'acc09-preferences');
      await tester.tap(
        find.bySemanticsLabel('Annonces institutionnelles').last,
      );
      await tester.pump();
      await tester.tap(find.text('Enregistrer les préférences'));
      await settle(tester);
      expect(account.calls, contains('savePreferences:38'));
      final announcements = account.prefs.where(
        (p) => p.kind == 'announcement.published',
      );
      expect(announcements.every((p) => !p.enabled), isTrue);
      expect(find.text('Préférences enregistrées'), findsOneWidget);
      await finish(tester);
    });
  });

  group('ACC-10 Appareils et sessions', () {
    const chromeWindows =
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
        '(KHTML, like Gecko) Chrome/131.0 Safari/537.36';
    const safariMac =
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_2) AppleWebKit/605.1.15 '
        '(KHTML, like Gecko) Version/17.2 Safari/605.1.15';

    FakeAccount withSessions() => FakeAccount()
      ..sessionList = [
        AccountSession(
          id: 'web_b',
          kind: SessionKind.web,
          label: safariMac,
          lastActivity: DateTime(2026, 12, 2, 9, 15),
        ),
        AccountSession(
          id: 'tok_1',
          kind: SessionKind.native,
          label: 'Appareil de test',
          lastActivity: DateTime(2026, 12, 8, 10),
          current: true,
        ),
        AccountSession(
          id: 'web_a',
          kind: SessionKind.web,
          label: chromeWindows,
          lastActivity: DateTime(2026, 12, 4, 18, 42),
        ),
      ];

    testWidgets('session actuelle en tête, sessions Web lisibles', (
      tester,
    ) async {
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.sessions,
        account: withSessions(),
      );
      expect(find.text('Appareils et sessions'), findsOneWidget);
      expect(find.text('Appareil de test'), findsOneWidget);
      expect(find.text('Session actuelle'), findsOneWidget);
      expect(find.text('Chrome · Windows'), findsOneWidget);
      expect(find.text('Safari · macOS'), findsOneWidget);
      expect(
        find.text('Dernière activité : 04 déc. 2026 à 18:42'),
        findsOneWidget,
      );
      expect(find.text('Fermer'), findsNWidgets(2));
      await shot(tester, 'acc10-liste');
      await finish(tester);
    });

    testWidgets('révocation individuelle, puis plus aucune autre session', (
      tester,
    ) async {
      final account = withSessions();
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.sessions,
        account: account,
      );
      await tester.tap(find.text('Fermer').first);
      await settle(tester);
      expect(find.text('Révoquer cette session ?'), findsOneWidget);
      expect(
        find.text(
          'La session sur Chrome · Windows sera fermée. Cet appareil devra se reconnecter.',
        ),
        findsOneWidget,
      );
      await shot(tester, 'acc10-overlay-revoquer');
      await tester.tap(find.text('Révoquer la session'));
      await settle(tester);
      expect(account.calls, contains('revoke:web_a'));
      expect(find.text('Session révoquée.'), findsOneWidget);
      await shot(tester, 'acc10-sans-a');
      await tester.tap(find.text('Fermer'));
      await settle(tester);
      await tester.tap(find.text('Révoquer la session'));
      await settle(tester);
      expect(find.text('Aucune autre session active'), findsOneWidget);
      await shot(tester, 'acc10-aucune-autre');
      await finish(tester);
    });

    testWidgets('échec distant → révocation non confirmée', (tester) async {
      final account = withSessions()..failingRevocations = {'web_a'};
      await pumpApp(
        tester,
        _signedIn(),
        AccountRoutes.sessions,
        account: account,
      );
      await tester.tap(find.text('Fermer').first);
      await settle(tester);
      await tester.tap(find.text('Révoquer la session'));
      await settle(tester);
      expect(find.text('Révocation non confirmée'), findsOneWidget);
      expect(find.text('Chrome · Windows'), findsOneWidget);
      await shot(tester, 'acc10-overlay-erreur');
      await finish(tester);
    });

    testWidgets('déconnexion locale, révocation distante échouée', (
      tester,
    ) async {
      final auth = _signedIn()..remoteLogout = false;
      await pumpApp(
        tester,
        auth,
        AccountRoutes.sessions,
        account: withSessions(),
      );
      await tester.tap(find.text('Déconnecter cet appareil'));
      await settle(tester);
      expect(find.text('Déconnecter cet appareil ?'), findsOneWidget);
      await tester.tap(find.text('Se déconnecter'));
      await settle(tester);
      expect(auth.calls, contains('logout'));
      expect(find.text('Déconnexion locale uniquement'), findsOneWidget);
      await shot(tester, 'acc10-overlay-local');
      await tester.tap(find.text('Revenir à la connexion'));
      await settle(tester);
      expect(find.text('Connexion'), findsOneWidget);
      await finish(tester);
    });

    testWidgets('révocation globale → toutes les sessions puis connexion', (
      tester,
    ) async {
      final auth = _signedIn();
      final account = withSessions();
      await pumpApp(tester, auth, AccountRoutes.sessions, account: account);
      await tester.tap(find.text('Déconnecter toutes les sessions'));
      await settle(tester);
      expect(find.text('Déconnecter toutes\nles sessions ?'), findsOneWidget);
      await shot(tester, 'acc10-overlay-global');
      await tester.tap(find.text('Déconnecter toutes les sessions').last);
      await settle(tester);
      expect(account.calls, containsAll(['revoke:web_a', 'revoke:web_b']));
      expect(auth.calls, contains('logout'));
      expect(find.text('Connexion'), findsOneWidget);
      await finish(tester);
    });
  });
}
