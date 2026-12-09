// Tests de widgets d'ACC-12 Mes tickets et nouvelle demande (maquettes « Mobile/Commun/ACC-12/* »,
// 54624:5240).
//
// Dépôt et sélecteur de fichiers remplacés par des doubles : aucun appel réseau, aucune donnée en
// base. Captures : flutter test --dart-define=SHOT_DIR=<dossier> test/tickets_test.dart
import 'package:campus_connect/app/router.dart';
import 'package:campus_connect/core/network/api_exception.dart';
import 'package:campus_connect/core/theme/nexus_theme.dart';
import 'package:campus_connect/features/account/data/account_repository.dart';
import 'package:campus_connect/features/account/presentation/account_routes.dart';
import 'package:campus_connect/features/auth/data/auth_models.dart';
import 'package:campus_connect/features/auth/data/auth_repository.dart';
import 'package:campus_connect/features/support/data/support_repository.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import 'support/harness.dart';

DateTime _at(int day, int h, int m) => DateTime(2026, 12, day, h, m);

Ticket _ticket(
  int id,
  String subject,
  String category,
  TicketStatus status,
  DateTime at,
) => Ticket(
  id: id,
  reference: 'SUP-2026-${id.toString().padLeft(4, '0')}',
  institutionName: 'Établissement Démo',
  category: category,
  subject: subject,
  status: status,
  updatedAt: at,
);

class _FakeSupport implements SupportRepository {
  _FakeSupport() {
    tickets = [
      _ticket(
        42,
        'Document inaccessible',
        'technical',
        TicketStatus.pending,
        _at(5, 10, 20),
      ),
      _ticket(
        38,
        'Question sur mon rattachement',
        'access',
        TicketStatus.open,
        _at(3, 9, 15),
      ),
      _ticket(
        29,
        'Accès au compte rétabli',
        'access',
        TicketStatus.closed,
        _at(1, 16, 45),
      ),
    ];
    events = {
      42: [
        TicketEvent(
          id: 1,
          body: 'Je ne parviens pas à ouvrir un document depuis mon espace.',
          createdAt: _at(5, 10, 20),
          mine: true,
        ),
        TicketEvent(
          id: 2,
          body: 'Nous avons reçu votre demande. Pouvez-vous préciser le message d’erreur ?',
          createdAt: _at(5, 10, 45),
          mine: false,
        ),
      ],
      38: [
        TicketEvent(
          id: 3,
          body: 'Je souhaite vérifier le suivi de ma demande de rattachement.',
          createdAt: _at(3, 9, 15),
          mine: true,
        ),
      ],
      29: [
        TicketEvent(
          id: 4,
          body: 'Je ne parvenais plus à accéder à mon compte.',
          createdAt: _at(1, 16, 45),
          mine: true,
        ),
        TicketEvent(
          id: 5,
          body: 'Votre accès a été rétabli.',
          createdAt: _at(1, 17, 10),
          mine: false,
        ),
        TicketEvent(id: 6, body: '', createdAt: _at(1, 17, 30), mine: true),
      ],
    };
  }

  late List<Ticket> tickets;
  late Map<int, List<TicketEvent>> events;
  final calls = <String>[];
  final keys = <String>[];
  Map<String, Object?>? created;
  ApiException? listError;
  int replyFailures = 0;
  int createFailures = 0;
  bool refuseNextUpload = false;

  Ticket _find(int id) => tickets.firstWhere((t) => t.id == id);

  void _set(int id, TicketStatus status) {
    final t = _find(id);
    tickets = [
      for (final x in tickets)
        x.id == id
            ? Ticket(
                id: t.id,
                reference: t.reference,
                institutionName: t.institutionName,
                category: t.category,
                subject: t.subject,
                status: status,
                updatedAt: t.updatedAt,
              )
            : x,
    ];
  }

  @override
  Future<TicketPage> list({
    TicketFilter filter = TicketFilter.all,
    String? cursor,
  }) async {
    calls.add('list:${filter.name}');
    if (listError != null) throw listError!;
    return TicketPage(
      tickets
          .where(
            (t) =>
                filter.statuses.isEmpty || filter.statuses.contains(t.status),
          )
          .toList(),
      null,
    );
  }

  @override
  Future<TicketDetail> get(int id) async {
    calls.add('get:$id');
    if (!tickets.any((t) => t.id == id)) {
      throw const ApiException(ApiErrorKind.unknown, status: 404);
    }
    return TicketDetail(_find(id), [...events[id]!]);
  }

  @override
  Future<void> reply(Ticket ticket, String body) async {
    calls.add('reply:${ticket.id}:${ticket.status.name}:$body');
    if (replyFailures > 0) {
      replyFailures--;
      throw const ApiException(ApiErrorKind.network);
    }
    events[ticket.id]!.add(
      TicketEvent(id: 100, body: body, createdAt: _at(5, 11, 30), mine: true),
    );
  }

  @override
  Future<void> close(int id) async {
    calls.add('close:$id');
    _set(id, TicketStatus.closed);
    events[id]!.add(
      TicketEvent(id: 101, body: '', createdAt: _at(5, 11, 40), mine: true),
    );
  }

  @override
  Future<CreatedTicket> create({
    required String idempotencyKey,
    required String category,
    required String subject,
    required String body,
    int? institutionId,
    int? fileId,
  }) async {
    keys.add(idempotencyKey);
    if (createFailures > 0) {
      createFailures--;
      throw const ApiException(ApiErrorKind.network);
    }
    created = {
      'institution_id': institutionId,
      'category': category,
      'subject': subject,
      'body': body,
      'file_id': fileId,
    };
    tickets = [
      _ticket(43, subject, category, TicketStatus.open, _at(8, 11, 0)),
      ...tickets,
    ];
    events[43] = [
      TicketEvent(id: 9, body: body, createdAt: _at(8, 11, 0), mine: true),
    ];
    return const CreatedTicket(43, 'SUP-2026-0043');
  }

  @override
  Future<UploadedFile> upload(String filename, List<int> bytes) async {
    calls.add('upload:$filename');
    if (refuseNextUpload) {
      refuseNextUpload = false;
      throw const ApiException(
        ApiErrorKind.validation,
        status: 422,
        code: 'FILE_TYPE_REFUSED',
      );
    }
    return UploadedFile(id: 77, name: filename);
  }

  @override
  Future<SupportContext> context() async =>
      const SupportContext(label: 'Établissement Démo', institutionId: 7);
}

PickedEvidence _picked(String name, {int size = 1200}) =>
    PickedEvidence(name: name, size: size, read: () async => [1, 2, 3]);

Future<void> _pump(
  WidgetTester tester,
  String location,
  _FakeSupport support, {
  List<PickedEvidence?> picks = const [],
}) async {
  tester.view.devicePixelRatio = 2;
  tester.view.physicalSize = const Size(780, 1688);
  tester.view.padding = const FakeViewPadding(top: 84, bottom: 0);
  tester.view.viewPadding = const FakeViewPadding(top: 84, bottom: 0);
  addTearDown(tester.view.reset);
  final queue = [...picks];
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        authRepositoryProvider.overrideWithValue(FakeAuth()..token = true),
        accountRepositoryProvider.overrideWithValue(FakeAccount()),
        supportRepositoryProvider.overrideWithValue(support),
        attachmentPickerProvider.overrideWithValue(
          () async => queue.isEmpty ? null : queue.removeAt(0),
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

String _location(WidgetTester tester) =>
    GoRouter.of(tester.element(find.byType(Scaffold).last))
        .routerDelegate
        .currentConfiguration
        .uri
        .toString();

Finder _row(String subject) =>
    find.bySemanticsLabel(RegExp('^${RegExp.escape(subject)},'));

Finder _button(String label) => find.bySemanticsLabel(label);

void main() {
  setUpAll(loadFonts);

  testWidgets('all : lignes, filtre En cours conservé au retour du ticket', (
    tester,
  ) async {
    final support = _FakeSupport();
    await _pump(tester, AccountRoutes.tickets, support);
    await shot(tester, 'acc12-all');

    expect(find.text('Mes tickets'), findsOneWidget);
    expect(find.text('SUP-2026-0042'), findsOneWidget);
    expect(find.text('Assistance technique'), findsOneWidget);
    expect(find.text('5 déc. 2026 · 10:20'), findsOneWidget);
    expect(find.text('En cours'), findsNWidgets(2)); // onglet + badge
    expect(find.text('Ouvert'), findsOneWidget);
    expect(find.text('Clôturé'), findsOneWidget);

    await tester.tap(_button('En cours'));
    await settle(tester);
    expect(support.calls, contains('list:progress'));
    expect(_location(tester), '${AccountRoutes.tickets}?filtre=en-cours');
    expect(find.text('Question sur mon rattachement'), findsNothing);

    await tester.tap(_row('Document inaccessible'));
    await settle(tester);
    expect(find.text('Assistance CAMPUS CONNECT'), findsOneWidget);
    await tester.tap(_button('Retour à mes tickets'));
    await settle(tester);
    expect(_location(tester), '${AccountRoutes.tickets}?filtre=en-cours');
    await finish(tester);
  });

  testWidgets('detail-0 : réponse en échec conservée, envoyée, puis clôture', (
    tester,
  ) async {
    final support = _FakeSupport()..replyFailures = 1;
    await _pump(tester, AccountRoutes.ticket(42), support);
    await shot(tester, 'acc12-detail-0');

    expect(find.text('Document inaccessible'), findsOneWidget);
    expect(
      find.text('Assistance technique · Établissement Démo'),
      findsOneWidget,
    );
    expect(find.text('Vous'), findsOneWidget);
    expect(find.text('Envoyer une réponse'), findsOneWidget);

    // Champ vide : le bouton amène à la saisie.
    await tester.tap(_button('Envoyer une réponse'));
    await settle(tester);
    expect(support.calls.where((c) => c.startsWith('reply')), isEmpty);
    expect(tester.testTextInput.isVisible, isTrue);

    await tester.enterText(
      find.byType(TextField),
      'Le message indique : document indisponible.',
    );
    await settle(tester);
    await tester.tap(_button('Envoyer la réponse'));
    await settle(tester);
    expect(
      find.text('Échec d’envoi. Votre réponse est conservée.'),
      findsOneWidget,
    );
    expect(
      find.text('Le message indique : document indisponible.'),
      findsOneWidget,
    );
    FocusManager.instance.primaryFocus?.unfocus();
    await settle(tester);
    await shot(tester, 'acc12-replyError');

    await tester.tap(_button('Envoyer la réponse'));
    await settle(tester);
    expect(
      support.calls,
      contains('reply:42:pending:Le message indique : document indisponible.'),
    );
    expect(
      find.text('Échec d’envoi. Votre réponse est conservée.'),
      findsNothing,
    );
    expect(find.text('Vous'), findsNWidgets(2));
    await shot(tester, 'acc12-sent');

    await tester.tap(_button('Clôturer le ticket'));
    await settle(tester);
    expect(find.text('Clôturer ce ticket ?'), findsOneWidget);
    await shot(tester, 'acc12-close');
    await tester.tap(_button('Confirmer la clôture'));
    await settle(tester);
    expect(support.calls, contains('close:42'));
    // Maquette allAfterClose : retour à la liste, le ticket y est « Clôturé ».
    expect(_location(tester), AccountRoutes.tickets);
    expect(find.text('Clôturé'), findsNWidgets(2));
    await shot(tester, 'acc12-allAfterClose');
    await finish(tester);
  });

  testWidgets('detail-2 : ticket clôturé en lecture seule', (tester) async {
    final support = _FakeSupport();
    await _pump(tester, AccountRoutes.ticket(29), support);
    await shot(tester, 'acc12-detail-2');
    expect(find.text('Ce ticket est clôturé.'), findsOneWidget);
    expect(find.text('Les échanges restent consultables.'), findsOneWidget);
    expect(find.byType(TextField), findsNothing);
    expect(find.text('Clôturer le ticket'), findsNothing);
    // L'événement de clôture sans texte n'est pas affiché.
    expect(find.text('Vous'), findsOneWidget);
    await tester.tap(_button('Retour à mes tickets').last);
    await settle(tester);
    expect(_location(tester), AccountRoutes.tickets);
    await finish(tester);
  });

  testWidgets('new : validation, catégorie, fichier refusé puis joint, envoi '
      'en échec, abandon refusé, réessai (même clé), confirmation', (
    tester,
  ) async {
    final support = _FakeSupport()
      ..createFailures = 1
      ..refuseNextUpload = true;
    await _pump(
      tester,
      AccountRoutes.newTicket,
      support,
      picks: [_picked('refuse.exe'), _picked('capture-document.png')],
    );
    await shot(tester, 'acc12-new');
    expect(find.text('Contexte  ·  Établissement Démo'), findsOneWidget);

    await tester.tap(_button('Envoyer la demande'));
    await settle(tester);
    expect(find.text('Renseignez les champs obligatoires.'), findsOneWidget);
    await shot(tester, 'acc12-validation');

    await tester.tap(find.text('Sélectionner une catégorie'));
    await settle(tester);
    expect(find.text('Choisir une catégorie'), findsOneWidget);
    expect(find.text('Utilisation de la plateforme'), findsOneWidget);
    await shot(tester, 'acc12-category');
    await tester.tap(_button('Assistance technique'));
    await settle(tester);
    expect(find.text('Renseignez les champs obligatoires.'), findsNothing);

    await tester.enterText(
      find.byType(TextField).at(0),
      'Problème de téléchargement',
    );
    await tester.enterText(
      find.byType(TextField).at(1),
      'Le fichier ne se télécharge pas depuis mon espace. Merci de vérifier.',
    );
    FocusManager.instance.primaryFocus?.unfocus();
    await settle(tester);

    await tester.tap(find.text('Ajouter un fichier autorisé'));
    await settle(tester);
    expect(find.text('Fichier refusé : format non autorisé.'), findsOneWidget);
    await shot(tester, 'acc12-fileError');

    await tester.tap(find.text('Ajouter un fichier autorisé'));
    await settle(tester);
    expect(find.text('capture-document.png · '), findsOneWidget);
    await shot(tester, 'acc12-attached');

    await tester.tap(_button('Envoyer la demande'));
    await settle(tester);
    expect(
      find.text('Échec d’envoi. Votre texte est conservé.'),
      findsOneWidget,
    );
    expect(find.text('Réessayer'), findsOneWidget);
    await shot(tester, 'acc12-sendError');

    await tester.tap(_button('Retour à mes tickets'));
    await settle(tester);
    expect(find.text('Abandonner la demande ?'), findsOneWidget);
    await shot(tester, 'acc12-discard');
    await tester.tap(_button('Continuer la saisie'));
    await settle(tester);
    expect(find.text('Nouvelle demande'), findsOneWidget);

    await tester.tap(_button('Réessayer'));
    await settle(tester);
    expect(find.text('Votre demande a été envoyée'), findsOneWidget);
    expect(find.text('Référence : SUP-2026-0043'), findsOneWidget);
    expect(support.keys, hasLength(2));
    expect(support.keys.toSet(), hasLength(1));
    expect(support.created, {
      'institution_id': 7,
      'category': 'technical',
      'subject': 'Problème de téléchargement',
      'body': 'Le fichier ne se télécharge pas depuis mon espace. Merci de vérifier.',
      'file_id': 77,
    });
    await shot(tester, 'acc12-success');

    await tester.tap(_button('Consulter mon ticket'));
    await settle(tester);
    expect(_location(tester), AccountRoutes.ticket(43));
    expect(find.text('Problème de téléchargement'), findsOneWidget);
    await finish(tester);
  });

  testWidgets('new : abandon confirmé, retour à la liste', (tester) async {
    final support = _FakeSupport();
    await _pump(tester, AccountRoutes.newTicket, support);
    await tester.enterText(find.byType(TextField).at(0), 'Brouillon');
    await settle(tester);
    await tester.tap(_button('Annuler'));
    await settle(tester);
    await tester.tap(_button('Abandonner'));
    await settle(tester);
    expect(_location(tester), AccountRoutes.tickets);
    expect(support.created, isNull);
    await finish(tester);
  });

  testWidgets('échecs : liste indisponible puis réessai ; ticket introuvable', (
    tester,
  ) async {
    final support = _FakeSupport()
      ..listError = const ApiException(ApiErrorKind.network);
    await _pump(tester, AccountRoutes.tickets, support);
    expect(find.text('Connexion indisponible'), findsOneWidget);
    support.listError = null;
    await tester.tap(_button('Réessayer'));
    await settle(tester);
    expect(find.text('Document inaccessible'), findsOneWidget);
    await finish(tester);

    await _pump(tester, AccountRoutes.ticket(999), _FakeSupport());
    expect(find.text('Ticket introuvable'), findsOneWidget);
    await finish(tester);
  });

  testWidgets('session expirée : ACC-14 « Votre accès a expiré »', (
    tester,
  ) async {
    final support = _FakeSupport()
      ..listError = const ApiException(ApiErrorKind.unauthenticated);
    await _pump(tester, AccountRoutes.tickets, support);
    expect(find.text('Votre accès a expiré'), findsOneWidget);
    await finish(tester);
  });
}
