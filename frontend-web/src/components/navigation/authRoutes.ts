/**
 * Routes des écrans d'accès Web (docs/design/NAVIGATION.md §2).
 * ACC-01 n'a pas de version Web (pas de splash : le contrôle de session est intégré à ACC-02).
 */
export const authRoutes = {
  /** ACC-02 Connexion */
  login: '/connexion',
  /** ACC-03 Vérification supplémentaire */
  verification: '/verification',
  /** ACC-04 Récupération de compte */
  recovery: '/mot-de-passe/oublie',
  /** ACC-05 Nouveau mot de passe (lien reçu par e-mail : ?token=…) */
  reset: '/mot-de-passe/reinitialiser',
  /** ACC-06 Choix de l'établissement et du rôle */
  spaces: '/espaces',
  /** ACC-07 Demande de rattachement étudiant (création du compte à l'étape 1 si personne n'est connecté) */
  join: '/rattachement',
  /** ACC-07, invitation nominative reçue par e-mail (?institution=…&token=…, URL construite par l'API) */
  invitation: '/invitation',
  /** Lien de confirmation d'adresse reçu par e-mail (?token=…, URL construite par l'API) */
  confirmEmail: '/confirmer-email',
  /** Lien d'activation d'un compte créé depuis ACC-07 (?token=…, URL construite par l'API) : écran ACC-05 */
  activate: '/activer-compte',
  /** ACC-14 Accès indisponible (?motif=revoked|suspended|expired|none) */
  accessUnavailable: (motif: 'revoked' | 'suspended' | 'expired' | 'none') =>
    `/acces-indisponible?motif=${motif}`,
  /** ACC-15 Maintenance, réseau et reprise (?motif=maintenance|outage|offline&retour=chemin) */
  maintenance: (motif: 'maintenance' | 'outage' | 'offline', retour?: string) =>
    `/maintenance?motif=${motif}${retour ? `&retour=${encodeURIComponent(retour)}` : ''}`,
  /** ACC-08 Suivi du rattachement */
  joinTracking: (id: number) => `/rattachement/${id}`,
  /** « Aide et assistance » : ACC-11 Centre d'aide (mode public sans session). */
  joinHelp: '/aide',
  /** « Aide » d'ACC-15 : ACC-11 Centre d'aide. */
  help: '/aide',
} as const
