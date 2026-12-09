// Tests de widgets d'ACC-13 Notifications (maquettes « Mobile/Commun/ACC-13/* », 54632:5523).
//
// Dépôts et autorisation système remplacés par des doubles : aucun appel réseau, aucune donnée
// en base. Captures : flutter test --dart-define=SHOT_DIR=<dossier> test/notifications_test.dart
import 'package:campus_connect/app/router.dart';
import 'package:campus_connect/core/network/api_exception.dart';
import 'package:campus_connect/core/theme/nexus_theme.dart';
import 'package:campus_connect/features/account/data/account_models.dart';
import 'package:campus_connect/features/account/data/account_repository.dart';
import 'package:campus_connect/features/account/presentation/account_routes.dart';
import 'package:campus_connect/features/auth/data/auth_repository.dart';
import 'package:campus_connect/features/notifications/data/notifications_repository.dart';
import 'package:flutter/material.dart';

import 'dart:ui' show Tristate;

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

class _FakeNotifications implements NotificationsRepository {
  _FakeNotifications(this.pages);

  /// Pages successives par curseur (`null` : première page).
  final Map<String?, List<AppNotification>> pages;
  final Map<String?, String?> next = {};
  final calls = <String>[];
  final read = <int>{};
  ApiException? listError;
  ApiException? markError;

  List<AppNotification> _state(List<AppNotification> items) => [
    for (final n in items) read.contains(n.id) ? n.markedRead() : n,
  ];

  int get _unread =>
      pages.values.expand((p) => _state(p)).where((n) => n.unread).length;

  @override
  Future<NotificationPage> list({bool unread = false, String? cursor}) async {
    calls.add('list:${unread ? 'unread' : 'all'}:${cursor ?? '-'}');
    if (listError != null) throw listError!;
    final items = _state(pages[cursor] ?? const [])
        .where((n) => !unread || n.unread)
        .toList();
    return NotificationPage(items, next[cursor], _unread);
  }

  @override
  Future<void> markRead(int id) async {
    calls.add('read:$id');
    if (markError != null) throw markError!;
    read.add(id);
  }

  @override
  Future<void> markAllRead() async {
    calls.add('read-all');
    if (markError != null) throw markError!;
    read.addAll(pages.values.expand((p) => p).map((n) => n.id));
  }
}

class _FakePush implements PushPermissions {
  _FakePush(this.current);
  PushAuthorization current;
  final PushAuthorization onRequest = PushAuthorization.granted;
  final calls = <String>[];

  @override
  Future<PushAuthorization> status() async => current;

  @override
  Future<PushAuthorization> request() async {
    calls.add('request');
    return current = onRequest;
  }

  @override
  Future<void> openSettings() async => calls.add('settings');
}

/// Ligne de notification par son libellé accessible (« Titre. Extrait date, lue »).
Finder _row(String title) =>
    find.bySemanticsLabel(RegExp('^${RegExp.escape(title)}[.]'));

DateTime _today(int h, int m) {
  final now = DateTime.now();
  return DateTime(now.year, now.month, now.day, h, m);
}

/// Contenu des exemples de la maquette all-0 (deux non lues aujourd'hui, une lue antérieure).
List<AppNotification> _sample() => [
  AppNotification(
    id: 1,
    kind: 'support.reply',
    targetType: 'membership',
    targetId: 7,
    createdAt: _today(10, 45),
  ),
  AppNotification(
    id: 2,
    kind: 'resource.published',
    createdAt: _today(9, 10),
    available: false,
  ),
  AppNotification(
    id: 3,
    kind: 'announcement.published',
    createdAt: DateTime(2026, 12, 4, 17, 20),
    readAt: DateTime(2026, 12, 4, 18),
  ),
];

Future<void> _pump(
  WidgetTester tester,
  String location, {
  _FakeNotifications? notifications,
  FakeAccount? account,
  _FakePush? push,
  FakeAuth? auth,
}) async {
  tester.view.devicePixelRatio = 2;
  tester.view.physicalSize = const Size(780, 1688);
  tester.view.padding = const FakeViewPadding(top: 84, bottom: 0);
  tester.view.viewPadding = const FakeViewPadding(top: 84, bottom: 0);
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        authRepositoryProvider.overrideWithValue(
          auth ?? (FakeAuth()..token = true),
        ),
        accountRepositoryProvider.overrideWithValue(account ?? FakeAccount()),
        notificationsRepositoryProvider.overrideWithValue(
          notifications ?? _FakeNotifications({null: _sample()}),
        ),
        pushPermissionsProvider.overrideWithValue(
          push ?? _FakePush(PushAuthorization.granted),
        ),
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

  testWidgets('all-0 : groupes, non lues, marquer lue puis tout marquer', (
    tester,
  ) async {
    final repo = _FakeNotifications({null: _sample()});
    await _pump(tester, AccountRoutes.notifications, notifications: repo);
    await shot(tester, 'acc13-all-0');

    expect(find.text('Notifications'), findsOneWidget);
    expect(find.text('AUJOURD’HUI'), findsOneWidget);
    expect(find.text('ANTÉRIEURES'), findsOneWidget);
    expect(find.text('Non lues (2)'), findsOneWidget);
    expect(find.text('Réponse à votre ticket'), findsOneWidget);
    expect(find.text('10:45'), findsOneWidget);
    expect(find.text('4 déc. · 17:20'), findsOneWidget);
    expect(find.text('Lue'), findsOneWidget);
    expect(find.text('Marquer lue'), findsNWidgets(2));

    await tester.tap(find.text('Marquer lue').first);
    await settle(tester);
    expect(repo.calls, contains('read:1'));
    expect(find.text('Non lues (1)'), findsOneWidget);
    expect(find.text('Lue'), findsNWidgets(2));
    await shot(tester, 'acc13-all-1');

    await tester.tap(find.text('Tout marquer comme lu'));
    await settle(tester);
    expect(repo.calls, contains('read-all'));
    expect(find.text('Non lues'), findsOneWidget);
    expect(find.text('Tout marquer comme lu'), findsNothing);
    expect(find.text('Marquer lue'), findsNothing);
    await finish(tester);
  });

  testWidgets('unread-3 : onglet Non lues vide, retour à Toutes', (
    tester,
  ) async {
    final repo = _FakeNotifications({null: _sample()})..read.addAll([1, 2]);
    await _pump(
      tester,
      '${AccountRoutes.notifications}?filtre=non-lues',
      notifications: repo,
    );
    await shot(tester, 'acc13-unread-3');
    expect(find.text('Vous êtes à jour'), findsOneWidget);
    expect(find.text('Aucune notification non lue.'), findsOneWidget);

    await tester.tap(find.text('Voir toutes les notifications'));
    await settle(tester);
    expect(repo.calls.last, 'list:all:-');
    expect(find.text('ANTÉRIEURES'), findsOneWidget);
    await finish(tester);
  });

  testWidgets('Non lues : la notification marquée quitte la liste', (
    tester,
  ) async {
    final repo = _FakeNotifications({null: _sample()});
    await _pump(tester, AccountRoutes.notifications, notifications: repo);
    await tester.tap(find.text('Non lues (2)'));
    await settle(tester);
    expect(repo.calls.last, 'list:unread:-');
    expect(find.text('ANTÉRIEURES'), findsNothing);

    await tester.tap(find.text('Marquer lue').first);
    await settle(tester);
    expect(find.text('Réponse à votre ticket'), findsNothing);
    expect(find.text('Non lues (1)'), findsOneWidget);
    await finish(tester);
  });

  testWidgets(
    'cible retirée : « Ressource indisponible », cible ouverte sinon',
    (tester) async {
      final repo = _FakeNotifications({null: _sample()});
      await _pump(tester, AccountRoutes.notifications, notifications: repo);

      await tester.tap(_row('Nouvelle ressource disponible'));
      await settle(tester);
      await shot(tester, 'acc13-unavailable');
      expect(find.text('Ressource indisponible'), findsOneWidget);
      expect(repo.calls, isNot(contains('read:2')));
      await tester.tap(find.text('Fermer'));
      await settle(tester);
      expect(find.text('Ressource indisponible'), findsNothing);

      // Ligne sans écran client (annonce) : aucune action.
      await tester.tap(_row('Nouvelle annonce'));
      await settle(tester);
      expect(find.text('Notifications'), findsOneWidget);

      // Cible « membership » : suivi du rattachement (ACC-08), notification marquée lue.
      await tester.tap(_row('Réponse à votre ticket'));
      await settle(tester);
      expect(repo.calls, contains('read:1'));
      expect(find.text('Notifications'), findsNothing);
      await finish(tester);
    },
  );

  testWidgets('notifications antérieures chargées par curseur', (tester) async {
    final repo = _FakeNotifications({
      null: _sample(),
      'c2': [
        AppNotification(
          id: 4,
          kind: 'event.published',
          createdAt: DateTime(2026, 12, 1, 8, 5),
          readAt: DateTime(2026, 12, 1, 9),
        ),
      ],
    })..next[null] = 'c2';
    await _pump(tester, AccountRoutes.notifications, notifications: repo);
    expect(find.text('Charger les notifications antérieures'), findsOneWidget);

    await tester.tap(find.text('Charger les notifications antérieures'));
    await settle(tester);
    expect(repo.calls.last, 'list:all:c2');
    expect(find.text('Nouvel événement'), findsOneWidget);
    expect(find.text('Charger les notifications antérieures'), findsNothing);
    await finish(tester);
  });

  testWidgets('échecs : chargement (Réessayer) et action non enregistrée', (
    tester,
  ) async {
    final repo = _FakeNotifications({null: _sample()})
      ..listError = const ApiException(ApiErrorKind.network);
    await _pump(tester, AccountRoutes.notifications, notifications: repo);
    expect(find.text('Connexion indisponible'), findsOneWidget);

    repo.listError = null;
    await tester.tap(find.text('Réessayer'));
    await settle(tester);
    expect(find.text('AUJOURD’HUI'), findsOneWidget);

    repo.markError = const ApiException(ApiErrorKind.network);
    await tester.tap(find.text('Marquer lue').first);
    await settle(tester);
    expect(find.text('Action non enregistrée. Réessayez.'), findsOneWidget);
    expect(find.text('Non lues (2)'), findsOneWidget);
    await finish(tester);
  });

  testWidgets('session expirée : ACC-14 « Votre accès a expiré »', (
    tester,
  ) async {
    final repo = _FakeNotifications({null: _sample()})
      ..listError = const ApiException(ApiErrorKind.unauthenticated);
    await _pump(tester, AccountRoutes.notifications, notifications: repo);
    expect(find.text('Votre accès a expiré'), findsOneWidget);
    await finish(tester);
  });

  testWidgets('prefs : canaux par catégorie, enregistrement', (tester) async {
    final account = FakeAccount()
      ..prefs = [
        for (final k in AlertCategory.activities.kinds)
          NotificationPreference(k, 'email', false),
        for (final k in AlertCategory.requests.kinds)
          NotificationPreference(k, 'email', true),
      ];
    await _pump(
      tester,
      AccountRoutes.notificationPreferences,
      account: account,
    );
    await shot(tester, 'acc13-prefs');
    expect(find.text('CANAUX DE RÉCEPTION'), findsOneWidget);
    expect(find.text('Gérer l’autorisation de cet appareil'), findsOneWidget);
    expect(find.text('Planning, ressources et rappels'), findsOneWidget);

    final email = find.bySemanticsLabel('E-mail · Activités et échéances');
    expect(
      tester.getSemantics(email).flagsCollection.isToggled,
      Tristate.isFalse,
    );
    await tester.tap(email);
    await settle(tester);
    await tester.tap(
      find.bySemanticsLabel('Push · Annonces institutionnelles'),
    );
    await settle(tester);

    await tester.tap(find.text('Enregistrer les préférences'));
    await settle(tester);
    await shot(tester, 'acc13-saved');
    expect(find.text('Préférences enregistrées'), findsOneWidget);
    bool saved(String kind, String channel) => account.prefs
        .firstWhere((p) => p.kind == kind && p.channel == channel)
        .enabled;
    expect(saved('resource.published', 'email'), isTrue);
    expect(saved('announcement.published', 'push'), isFalse);
    expect(saved('support.reply', 'email'), isTrue);

    await tester.tap(find.text('Terminer'));
    await settle(tester);
    expect(find.text('Préférences enregistrées'), findsNothing);
    await finish(tester);
  });

  testWidgets('prefs : autorisation demandée au système', (tester) async {
    final push = _FakePush(PushAuthorization.requestable);
    await _pump(tester, AccountRoutes.notificationPreferences, push: push);
    await tester.tap(find.text('Réglages'));
    await settle(tester);
    await shot(tester, 'acc13-permission');
    expect(find.text('Autorisation système'), findsOneWidget);

    await tester.tap(find.text('Demander l’autorisation'));
    await settle(tester);
    expect(push.calls, ['request']);
    expect(find.text('Autorisation système'), findsNothing);
    await finish(tester);
  });

  testWidgets('prefsBlocked : push verrouillé, réglages de l’appareil', (
    tester,
  ) async {
    final push = _FakePush(PushAuthorization.denied);
    await _pump(tester, AccountRoutes.notificationPreferences, push: push);
    await shot(tester, 'acc13-prefsBlocked');
    expect(find.text('Autorisation système refusée'), findsOneWidget);
    expect(
      find.bySemanticsLabel('Push · Suivi des demandes : autorisation refusée'),
      findsOneWidget,
    );

    await tester.tap(find.text('Réglages'));
    await settle(tester);
    await tester.tap(find.text('Ouvrir les réglages de l’appareil'));
    await settle(tester);
    expect(push.calls, ['settings']);

    await tester.tap(find.text('Réglages'));
    await settle(tester);
    await tester.tap(find.text('Annuler'));
    await settle(tester);
    expect(find.text('Autorisation système'), findsNothing);
    await finish(tester);
  });
}
