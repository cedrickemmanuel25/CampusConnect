import 'dart:math';

import 'package:file_picker/file_picker.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/providers.dart';
import '../../auth/data/auth_models.dart';
import '../../auth/data/auth_repository.dart';

/// ACC-12 Mes tickets et nouvelle demande d'aide (F-SUP-01). Routes : `/support/tickets` (liste,
/// création, détail, événements). Le demandeur répond publiquement ou confirme la clôture ; aucune
/// note interne n'est renvoyée par le serveur. Libellés identiques au Web (KNOWN_ISSUES §L).
enum TicketStatus {
  open,
  pending,
  escalated,
  resolved,
  closed;

  static TicketStatus parse(String? value) => TicketStatus.values.firstWhere(
    (s) => s.name == value,
    orElse: () => TicketStatus.open,
  );
}

class Ticket {
  const Ticket({
    required this.id,
    required this.reference,
    required this.category,
    required this.subject,
    required this.status,
    required this.updatedAt,
    this.institutionName,
  });

  factory Ticket.fromJson(Map<String, dynamic> json) => Ticket(
    id: (json['id'] as num).toInt(),
    reference: json['reference'] as String? ?? '',
    institutionName: json['institution_name'] as String?,
    category: json['category'] as String? ?? 'other',
    subject: json['subject'] as String? ?? '',
    status: TicketStatus.parse(json['status'] as String?),
    updatedAt: _date(json['updated_at']),
  );

  final int id;
  final String reference;
  final String? institutionName;
  final String category;
  final String subject;
  final TicketStatus status;
  final DateTime updatedAt;
}

class TicketEvent {
  const TicketEvent({
    required this.id,
    required this.body,
    required this.createdAt,
    required this.mine,
  });

  factory TicketEvent.fromJson(Map<String, dynamic> json) => TicketEvent(
    id: (json['id'] as num).toInt(),
    body: json['body'] as String? ?? '',
    createdAt: _date(json['created_at']),
    mine: json['mine'] as bool? ?? false,
  );

  final int id;
  final String body;
  final DateTime createdAt;

  /// Message de l'utilisateur connecté (« Vous »).
  final bool mine;
}

class TicketDetail {
  const TicketDetail(this.ticket, this.events);

  factory TicketDetail.fromJson(Map<String, dynamic> json) => TicketDetail(
    Ticket.fromJson(json),
    (json['events'] as List? ?? const [])
        .cast<Map<String, dynamic>>()
        .map(TicketEvent.fromJson)
        .toList(),
  );

  final Ticket ticket;
  final List<TicketEvent> events;
}

class TicketPage {
  const TicketPage(this.items, this.nextCursor);
  final List<Ticket> items;
  final String? nextCursor;
}

/// Espace actif : établissement affiché en « Contexte » et rattaché au ticket.
class SupportContext {
  const SupportContext({required this.label, this.institutionId});
  final String label;
  final int? institutionId;
}

class CreatedTicket {
  const CreatedTicket(this.id, this.reference);
  final int id;
  final String reference;
}

DateTime _date(Object? value) =>
    DateTime.tryParse(value as String? ?? '')?.toLocal() ?? DateTime.now();

/// Filtres de la maquette : Tous, Ouverts, En cours, Clôturés (KNOWN_ISSUES §L2).
enum TicketFilter {
  all('Tous', null, []),
  open('Ouverts', 'ouverts', [TicketStatus.open]),
  progress('En cours', 'en-cours', [
    TicketStatus.pending,
    TicketStatus.escalated,
    TicketStatus.resolved,
  ]),
  closed('Clôturés', 'clotures', [TicketStatus.closed]);

  const TicketFilter(this.label, this.param, this.statuses);
  final String label;

  /// Valeur de `?filtre=` (conservée au retour depuis un ticket).
  final String? param;
  final List<TicketStatus> statuses;

  static TicketFilter parse(String? value) => TicketFilter.values.firstWhere(
    (f) => f.param != null && f.param == value,
    orElse: () => TicketFilter.all,
  );
}

/// Statut affiché : Ouvert, En cours (pris en charge, escaladé ou résolu à confirmer), Clôturé.
TicketFilter ticketTone(TicketStatus status) => switch (status) {
  TicketStatus.open => TicketFilter.open,
  TicketStatus.closed => TicketFilter.closed,
  _ => TicketFilter.progress,
};

String ticketStatusLabel(TicketStatus status) => switch (ticketTone(status)) {
  TicketFilter.open => 'Ouvert',
  TicketFilter.closed => 'Clôturé',
  _ => 'En cours',
};

/// Libellés des catégories serveur ; deux viennent de la maquette, les autres sont à valider (§L3).
const ticketCategories = <(String, String)>[
  ('access', 'Compte et connexion'),
  ('technical', 'Assistance technique'),
  ('functional', 'Utilisation de la plateforme'),
  ('security', 'Sécurité du compte'),
  ('other', 'Autre demande'),
];

String categoryLabel(String id) => ticketCategories
    .firstWhere((c) => c.$1 == id, orElse: () => ticketCategories.last)
    .$2;

/// Contexte du ticket : établissement, à défaut « CAMPUS CONNECT » (§L5).
String ticketContext(Ticket t) => (t.institutionName?.isNotEmpty ?? false)
    ? t.institutionName!
    : 'CAMPUS CONNECT';

const _months = [
  'janv.',
  'févr.',
  'mars',
  'avr.',
  'mai',
  'juin',
  'juil.',
  'août',
  'sept.',
  'oct.',
  'nov.',
  'déc.',
];

/// « 5 déc. 2026 · 10:20 ».
String formatTicketDate(DateTime d) {
  String two(int v) => v.toString().padLeft(2, '0');
  return '${d.day} ${_months[d.month - 1]} ${d.year} · ${two(d.hour)}:${two(d.minute)}';
}

/// Types acceptés par le serveur (config campus.files.mimes) ; 20 Mio au plus.
const attachmentExtensions = [
  'pdf',
  'jpg',
  'jpeg',
  'png',
  'webp',
  'docx',
  'xlsx',
  'pptx',
  'txt',
  'csv',
];
const attachmentMaxBytes = 20 * 1024 * 1024;

/// Clé d'idempotence de la création : la même à chaque nouvel essai (pas de doublon).
String newIdempotencyKey() {
  final random = Random.secure();
  final hex = List.generate(
    16,
    (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0'),
  ).join();
  return 'acc12-$hex';
}

class SupportRepository {
  SupportRepository(this._api);
  final ApiClient _api;

  Future<TicketPage> list({
    TicketFilter filter = TicketFilter.all,
    String? cursor,
  }) async {
    final data = await _api.getJson(
      '/support/tickets',
      query: {
        if (filter.statuses.isNotEmpty)
          'status': filter.statuses.map((s) => s.name).join(','),
        'cursor': ?cursor,
      },
    );
    return TicketPage(
      (data['tickets'] as List? ?? const [])
          .cast<Map<String, dynamic>>()
          .map(Ticket.fromJson)
          .toList(),
      data['next_cursor'] as String?,
    );
  }

  Future<TicketDetail> get(int id) async =>
      TicketDetail.fromJson(await _api.getJson('/support/tickets/$id'));

  /// Réponse publique : le statut courant est conservé.
  Future<void> reply(Ticket ticket, String body) => _api.postJson(
    '/support/tickets/${ticket.id}/events',
    data: {'body': body, 'status': ticket.status.name, 'visibility': 'public'},
  );

  /// Clôture confirmée par le demandeur, sans message (§L1).
  Future<void> close(int id) => _api.postJson(
    '/support/tickets/$id/events',
    data: {'status': 'closed', 'visibility': 'public'},
  );

  Future<CreatedTicket> create({
    required String idempotencyKey,
    required String category,
    required String subject,
    required String body,
    int? institutionId,
    int? fileId,
  }) async {
    final data = await _api.postJson(
      '/support/tickets',
      headers: {'Idempotency-Key': idempotencyKey},
      data: {
        'institution_id': ?institutionId,
        'category': category,
        'subject': subject,
        'body': body,
        'file_id': ?fileId,
      },
    );
    return CreatedTicket(
      (data['ticket_id'] as num).toInt(),
      data['reference'] as String? ?? '',
    );
  }

  /// Pièce jointe déposée dans l'espace du compte (POST /me/files, analyse côté serveur).
  Future<UploadedFile> upload(String filename, List<int> bytes) async =>
      UploadedFile.fromJson(
        await _api.postFile(
          '/me/files',
          field: 'file',
          filename: filename,
          bytes: bytes,
        ),
      );

  /// Espace actif (GET /auth/me) : « Établissement — Rôle » → « Établissement ».
  Future<SupportContext> context() async {
    final data = await _api.getJson('/auth/me');
    final ctx = data['context'] as Map<String, dynamic>?;
    final label = (ctx?['label'] as String? ?? '').split(' — ').first;
    return SupportContext(
      label: label.isEmpty ? 'CAMPUS CONNECT' : label,
      institutionId: (ctx?['institution_id'] as num?)?.toInt(),
    );
  }
}

final supportRepositoryProvider = Provider<SupportRepository>(
  (ref) => SupportRepository(ref.watch(apiClientProvider)),
);

/// Sélecteur natif de la pièce jointe (remplacé dans les tests de widgets).
final attachmentPickerProvider = Provider<EvidencePicker>((ref) => _pick);

Future<PickedEvidence?> _pick() async {
  final file = await FilePicker.pickFile(
    type: FileType.custom,
    allowedExtensions: attachmentExtensions,
  );
  if (file == null) return null;
  return PickedEvidence(
    name: file.name,
    size: file.lengthSync() ?? await file.length() ?? 0,
    read: file.readAsBytes,
  );
}

/// Message affiché quand la pièce jointe est refusée (taille, format ou échec du dépôt).
String attachmentRefusal(Object error) {
  if (error == 'size') return 'Fichier refusé : taille supérieure à 20 Mo.';
  if (error is ApiException) {
    if (error.code == 'FILE_TYPE_REFUSED' || error.code == 'FILE_REJECTED') {
      return 'Fichier refusé : format non autorisé.';
    }
    if (error.kind == ApiErrorKind.validation) {
      return 'Fichier refusé : taille ou format non autorisé.';
    }
  }
  return 'Échec du téléversement. Réessayez.';
}
