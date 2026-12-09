/// Routes natives du compte (préfixe `/m/`, Web : `/compte`). Voir docs/design/NAVIGATION.md.
abstract final class AccountRoutes {
  /// ACC-09 Profil.
  static const profile = '/m/compte';

  /// ACC-09 Informations personnelles (modification des coordonnées).
  static const edit = '/m/compte/informations';

  /// ACC-09 Sécurité du compte.
  static const security = '/m/compte/securite';

  /// ACC-09 Rattachement institutionnel (lecture seule).
  static const institution = '/m/compte/etablissement';

  /// ACC-09 Correction administrative.
  static const correction = '/m/compte/etablissement/correction';

  /// ACC-09 Aperçu des préférences (gestion complète : ACC-13).
  static const preferences = '/m/compte/preferences';

  /// ACC-10 Appareils et sessions.
  static const sessions = '/m/compte/sessions';

  /// ACC-13 Notifications (Web : `/notifications`).
  static const notifications = '/m/notifications';

  /// ACC-13 Préférences de notification.
  static const notificationPreferences = '/m/notifications/preferences';

  /// ACC-11 Centre d'aide (Web : `/aide`).
  static const help = '/m/aide';

  /// ACC-12 Mes tickets.
  static const tickets = '/m/aide/tickets';

  /// ACC-12 Nouveau ticket.
  static const newTicket = '/m/aide/tickets/nouveau';

  /// ACC-12 Détail d'un ticket.
  static const ticketPattern = '/m/aide/tickets/:id';
  static String ticket(int id) => '/m/aide/tickets/$id';
}
