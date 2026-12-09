/**
 * Routes du compte connecté, Web (docs/design/NAVIGATION.md) : ACC-09 Profil et sécurité du compte
 * (onglets Profil, Sécurité du compte, Préférences ; correction administrative) et ACC-10 Appareils et
 * sessions. Pas encore de coquille d'espace : point d'entrée direct (KNOWN_ISSUES §H4).
 */
export const accountRoutes = {
  /** ACC-09, onglet Profil */
  profile: '/compte',
  /** ACC-09, onglet Sécurité du compte */
  security: '/compte/securite',
  /** ACC-09, onglet Préférences */
  preferences: '/compte/preferences',
  /** ACC-09, correction administrative */
  correction: '/compte/correction',
  /** ACC-10 Appareils et sessions */
  sessions: '/compte/sessions',
  /** ACC-13 Notifications (cahier : /notifications) */
  notifications: '/notifications',
  /** ACC-13 Préférences (sous-page des notifications) */
  notificationPreferences: '/notifications/preferences',
  /** ACC-11 Centre d'aide et contact */
  help: '/aide',
  /** ACC-12 Mes tickets (`?filtre=ouverts|en-cours|clotures`) */
  tickets: '/aide/tickets',
  /** ACC-12 Nouvelle demande */
  newTicket: '/aide/tickets/nouveau',
} as const

/** ACC-12 Détail d'un ticket. */
export const ticketRoute = (id: number) => `/aide/tickets/${id}`
