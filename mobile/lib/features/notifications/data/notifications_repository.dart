import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:permission_handler/permission_handler.dart';

import '../../../core/network/api_client.dart';
import '../../../core/providers.dart';
import '../../account/data/account_models.dart';
import '../../account/presentation/account_routes.dart';
import '../../auth/presentation/auth_routes.dart';

/// ACC-13 Notifications (F-NTF-01 / F-NTF-02). Une notification ne contient que son type et sa
/// cible : titre et extrait sont des libellés génériques par type, sans contenu privé. Libellés
/// identiques au Web, rédigés à partir des exemples de la maquette, à valider (KNOWN_ISSUES §K).
class AppNotification {
  const AppNotification({
    required this.id,
    required this.kind,
    required this.createdAt,
    this.targetType,
    this.targetId,
    this.readAt,
    this.available = true,
  });

  factory AppNotification.fromJson(Map<String, dynamic> json) =>
      AppNotification(
        id: (json['id'] as num).toInt(),
        kind: json['kind'] as String? ?? '',
        targetType: json['target_type'] as String?,
        targetId: (json['target_id'] as num?)?.toInt(),
        readAt: DateTime.tryParse(json['read_at'] as String? ?? '')?.toLocal(),
        createdAt:
            DateTime.tryParse(json['created_at'] as String? ?? '')?.toLocal() ??
            DateTime.now(),
        available: json['available'] as bool? ?? true,
      );

  final int id;
  final String kind;
  final String? targetType;
  final int? targetId;
  final DateTime? readAt;
  final DateTime createdAt;

  /// `false` : établissement sans rattachement actif (droit retiré) → « Ressource indisponible ».
  final bool available;

  bool get unread => readAt == null;

  AppNotification markedRead() => AppNotification(
    id: id,
    kind: kind,
    targetType: targetType,
    targetId: targetId,
    readAt: readAt ?? DateTime.now(),
    createdAt: createdAt,
    available: available,
  );
}

class NotificationPage {
  const NotificationPage(this.items, this.nextCursor, this.unreadCount);
  final List<AppNotification> items;
  final String? nextCursor;
  final int unreadCount;
}

class NotificationsRepository {
  NotificationsRepository(this._api);
  final ApiClient _api;

  Future<NotificationPage> list({bool unread = false, String? cursor}) async {
    final data = await _api.getJson(
      '/me/notifications',
      query: {if (unread) 'unread': 1, 'cursor': ?cursor},
    );
    return NotificationPage(
      (data['items'] as List? ?? const [])
          .cast<Map<String, dynamic>>()
          .map(AppNotification.fromJson)
          .toList(),
      data['next_cursor'] as String?,
      (data['unread_count'] as num?)?.toInt() ?? 0,
    );
  }

  Future<void> markRead(int id) => _api.postJson('/me/notifications/$id/read');

  Future<void> markAllRead() => _api.postJson('/me/notifications/read-all');
}

final notificationsRepositoryProvider = Provider<NotificationsRepository>(
  (ref) => NotificationsRepository(ref.watch(apiClientProvider)),
);

enum NotificationIcon {
  message('assets/notifications/message.svg'),
  book('assets/notifications/livre.svg'),
  shield('assets/notifications/bouclier.svg'),
  bell('assets/notifications/cloche.svg');

  const NotificationIcon(this.asset);
  final String asset;
}

typedef NotificationLabel = ({
  String title,
  String text,
  NotificationIcon icon,
});

const _message = NotificationIcon.message;
const _book = NotificationIcon.book;
const _shield = NotificationIcon.shield;
const _bell = NotificationIcon.bell;

const Map<String, NotificationLabel> _labels = {
  'support.reply': (
    title: 'Réponse à votre ticket',
    text: 'L’assistance a répondu à votre demande.',
    icon: _message,
  ),
  'support.assigned': (
    title: 'Ticket attribué',
    text: 'Un ticket d’assistance vous a été attribué.',
    icon: _message,
  ),
  'resource.published': (
    title: 'Nouvelle ressource disponible',
    text: 'Une ressource a été publiée dans votre espace.',
    icon: _book,
  ),
  'grades.published': (
    title: 'Notes publiées',
    text: 'De nouvelles notes sont disponibles.',
    icon: _book,
  ),
  'grades.corrected': (
    title: 'Note corrigée',
    text: 'Une note a été corrigée.',
    icon: _book,
  ),
  'attendance.record_changed': (
    title: 'Présence mise à jour',
    text: 'Un relevé de présence a été modifié.',
    icon: _book,
  ),
  'attendance.justification_decided': (
    title: 'Justificatif traité',
    text: 'Une décision a été rendue sur votre justificatif.',
    icon: _message,
  ),
  'jury.published': (
    title: 'Décisions de jury publiées',
    text: 'Les décisions de jury sont disponibles.',
    icon: _book,
  ),
  'study_contract.approved': (
    title: 'Contrat pédagogique validé',
    text: 'Votre contrat pédagogique a été validé.',
    icon: _book,
  ),
  'enrollment.transition': (
    title: 'Inscription mise à jour',
    text: 'Votre inscription a évolué.',
    icon: _book,
  ),
  'schedule.published': (
    title: 'Planning publié',
    text: 'Un planning a été publié dans votre espace.',
    icon: _book,
  ),
  'schedule.changed': (
    title: 'Planning modifié',
    text: 'Une séance de votre planning a changé.',
    icon: _book,
  ),
  'schedule.cancelled': (
    title: 'Séance annulée',
    text: 'Une séance de votre planning a été annulée.',
    icon: _book,
  ),
  'membership.decided': (
    title: 'Rattachement traité',
    text: 'Une décision a été rendue sur votre demande de rattachement.',
    icon: _message,
  ),
  'service_request.updated': (
    title: 'Demande mise à jour',
    text: 'Votre demande administrative a évolué.',
    icon: _message,
  ),
  'document.issued': (
    title: 'Document disponible',
    text: 'Un document a été délivré.',
    icon: _book,
  ),
  'document.replaced': (
    title: 'Document remplacé',
    text: 'Un document a été remplacé.',
    icon: _book,
  ),
  'document.revoked': (
    title: 'Document révoqué',
    text: 'Un document a été révoqué.',
    icon: _book,
  ),
  'application.received': (
    title: 'Candidature reçue',
    text: 'Une candidature a été reçue.',
    icon: _message,
  ),
  'announcement.published': (
    title: 'Nouvelle annonce',
    text: 'Une annonce a été publiée par votre établissement.',
    icon: _bell,
  ),
  'event.published': (
    title: 'Nouvel événement',
    text: 'Un événement a été publié.',
    icon: _bell,
  ),
  'event.cancelled': (
    title: 'Événement annulé',
    text: 'Un événement a été annulé.',
    icon: _bell,
  ),
  'community.post': (
    title: 'Nouvelle publication',
    text: 'Une publication a été partagée.',
    icon: _bell,
  ),
  'message.received': (
    title: 'Nouveau message',
    text: 'Vous avez reçu un message.',
    icon: _message,
  ),
  'moderation.assigned': (
    title: 'Signalement attribué',
    text: 'Un signalement vous a été attribué.',
    icon: _shield,
  ),
  'moderation.decided': (
    title: 'Signalement traité',
    text: 'Une décision a été rendue sur un signalement.',
    icon: _shield,
  ),
  'incident.assigned': (
    title: 'Incident attribué',
    text: 'Un incident vous a été attribué.',
    icon: _shield,
  ),
  'institution.activated': (
    title: 'Établissement activé',
    text: 'Un établissement a été activé.',
    icon: _bell,
  ),
  'entitlements.limited': (
    title: 'Droits limités',
    text: 'Les modules d’un établissement ont été limités.',
    icon: _shield,
  ),
};

/// Titre, extrait et icône d'un type de notification (préfixes : application.*, company.*).
NotificationLabel describeNotification(String kind) =>
    _labels[kind] ??
    (kind.startsWith('application.')
        ? (
            title: 'Candidature mise à jour',
            text: 'Une candidature a évolué.',
            icon: _message,
          )
        : kind.startsWith('company.')
        ? (
            title: 'Entreprise mise à jour',
            text: 'Le statut d’une entreprise a évolué.',
            icon: _bell,
          )
        : (
            title: 'Notification',
            text: 'Une nouvelle information est disponible.',
            icon: _bell,
          ));

/// Écran natif de la cible, quand il existe : ticket (ACC-12), rattachement (ACC-08). Les autres
/// cibles relèvent des espaces des rôles, pas encore réalisés (ligne non ouvrable, KNOWN_ISSUES §K).
String? notificationTarget(AppNotification n) {
  final id = n.targetId;
  if (id == null) return null;
  return switch (n.targetType) {
    'support_ticket' => AccountRoutes.ticket(id),
    'membership' => AuthRoutes.joinTracking(id),
    _ => null,
  };
}

bool isToday(DateTime d, [DateTime? now]) {
  final n = now ?? DateTime.now();
  return d.year == n.year && d.month == n.month && d.day == n.day;
}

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

/// « 10:45 » aujourd'hui, « 4 déc. · 17:20 » avant.
String formatNotificationDate(DateTime d, [DateTime? now]) {
  String two(int v) => v.toString().padLeft(2, '0');
  final time = '${two(d.hour)}:${two(d.minute)}';
  return isToday(d, now) ? time : '${d.day} ${_months[d.month - 1]} · $time';
}

/// Description d'ACC-13 de chaque catégorie (mêmes types que l'aperçu d'ACC-09).
String categoryDescription(AlertCategory c) => switch (c) {
  AlertCategory.activities => 'Planning, ressources et rappels',
  AlertCategory.requests => 'Assistance et démarches',
  AlertCategory.announcements => 'Informations et événements',
};

typedef Channels = ({bool push, bool email});

/// Canaux par catégorie. Valeurs par défaut du serveur : push actif, e-mail inactif.
Map<AlertCategory, Channels> channelsFromPreferences(
  List<NotificationPreference> prefs,
) {
  bool value(String kind, String channel) {
    for (final p in prefs) {
      if (p.kind == kind && p.channel == channel) return p.enabled;
    }
    return channel == 'push';
  }

  return {
    for (final c in AlertCategory.values)
      c: (
        push: c.kinds.every((k) => value(k, 'push')),
        email: c.kinds.any((k) => value(k, 'email')),
      ),
  };
}

List<NotificationPreference> channelsToPreferences(
  Map<AlertCategory, Channels> channels,
) => [
  for (final c in AlertCategory.values)
    for (final k in c.kinds) ...[
      NotificationPreference(k, 'push', channels[c]!.push),
      NotificationPreference(k, 'email', channels[c]!.email),
    ],
];

/// Autorisation système des notifications de cet appareil.
enum PushAuthorization {
  /// Accordée.
  granted,

  /// Jamais demandée : la demande système peut s'afficher.
  requestable,

  /// Refusée : seuls les réglages de l'appareil peuvent la rétablir.
  denied,
}

abstract class PushPermissions {
  Future<PushAuthorization> status();
  Future<PushAuthorization> request();

  /// Ouvre les réglages de l'application dans le système.
  Future<void> openSettings();
}

class _SystemPushPermissions implements PushPermissions {
  static PushAuthorization _map(PermissionStatus s) => switch (s) {
    PermissionStatus.granted ||
    PermissionStatus.provisional ||
    PermissionStatus.limited => PushAuthorization.granted,
    PermissionStatus.denied => PushAuthorization.requestable,
    PermissionStatus.permanentlyDenied ||
    PermissionStatus.restricted => PushAuthorization.denied,
  };

  @override
  Future<PushAuthorization> status() async =>
      _map(await Permission.notification.status);

  @override
  Future<PushAuthorization> request() async =>
      _map(await Permission.notification.request());

  @override
  Future<void> openSettings() => openAppSettings();
}

/// Remplacé dans les tests de widgets.
final pushPermissionsProvider = Provider<PushPermissions>(
  (ref) => _SystemPushPermissions(),
);
