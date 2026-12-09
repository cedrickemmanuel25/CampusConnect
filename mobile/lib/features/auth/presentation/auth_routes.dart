/// Routes natives des écrans d'accès (préfixe `/m/`, cahier §25.5 ; décision V8 ouverte).
/// Voir docs/design/NAVIGATION.md.
abstract final class AuthRoutes {
  /// ACC-01 Démarrage.
  static const start = '/m/demarrage';

  /// ACC-02 Connexion.
  static const login = '/m/connexion';

  /// ACC-03 Vérification supplémentaire.
  static const verification = '/m/verification';

  /// ACC-04 Récupération de compte.
  static const recovery = '/m/mot-de-passe/oublie';

  /// ACC-05 Nouveau mot de passe (`?token=`).
  static const reset = '/m/mot-de-passe/reinitialiser';

  /// ACC-06 Choix de l'établissement et du rôle.
  static const spaces = '/m/espaces';

  /// ACC-07 Demande de rattachement étudiant (compte connecté).
  static const join = '/m/rattachement';

  /// ACC-08 Suivi du rattachement.
  static const joinTrackingPattern = '/m/rattachement/:id';
  static String joinTracking(int id) => '/m/rattachement/$id';

  /// ACC-14 Accès indisponible (`?motif=web|revoked|suspended|expired|none`).
  static const accessUnavailablePath = '/m/acces-indisponible';
  static String accessUnavailable(String motif) =>
      '$accessUnavailablePath?motif=$motif';

  /// ACC-15 Maintenance, réseau et reprise
  /// (`?motif=maintenance|outage|offline&retour=chemin`).
  static const maintenancePath = '/m/maintenance';
  static String maintenance(String motif, {String? retour}) => Uri(
    path: maintenancePath,
    queryParameters: {'motif': motif, 'retour': ?retour},
  ).toString();
}
