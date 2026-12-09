import { ensureCsrfCookie, http } from '@/services/http/client'
import { ticketRoute } from '@/components/navigation/accountRoutes'
import { ALERT_CATEGORIES, type AlertCategoryId, type NotificationPreference } from './account'

/**
 * ACC-13 Notifications (F-NTF-01 / F-NTF-02). Une notification ne contient que son type et sa
 * cible : titre et extrait sont des libellés génériques par type, sans contenu privé (cahier :
 * « pas de détail de note »). Libellés rédigés à partir des exemples de la maquette, à valider
 * (KNOWN_ISSUES §K).
 */
export interface AppNotification {
  id: number
  kind: string
  institution_id: number | null
  target_type: string | null
  target_id: number | null
  read_at: string | null
  created_at: string
  /** false : établissement sans rattachement actif (droit retiré) → « Ressource indisponible ». */
  available: boolean
}

export interface NotificationPage {
  items: AppNotification[]
  next_cursor: string | null
  unread_count: number
}

export async function listNotifications(input: {
  unread?: boolean
  cursor?: string | null
}): Promise<NotificationPage> {
  const { data } = await http.get<NotificationPage>('/me/notifications', {
    params: {
      ...(input.unread ? { unread: 1 } : {}),
      ...(input.cursor ? { cursor: input.cursor } : {}),
    },
  })
  return data
}

export async function markNotificationRead(id: number): Promise<void> {
  await ensureCsrfCookie()
  await http.post(`/me/notifications/${id}/read`)
}

export async function markAllNotificationsRead(): Promise<void> {
  await ensureCsrfCookie()
  await http.post('/me/notifications/read-all')
}

export type NotificationIcon = 'message' | 'book' | 'shield' | 'bell'

const LABELS: Record<string, [title: string, text: string, icon: NotificationIcon]> = {
  'support.reply': ['Réponse à votre ticket', 'L’assistance a répondu à votre demande.', 'message'],
  'support.assigned': ['Ticket attribué', 'Un ticket d’assistance vous a été attribué.', 'message'],
  'resource.published': [
    'Nouvelle ressource disponible',
    'Une ressource a été publiée dans votre espace.',
    'book',
  ],
  'grades.published': ['Notes publiées', 'De nouvelles notes sont disponibles.', 'book'],
  'grades.corrected': ['Note corrigée', 'Une note a été corrigée.', 'book'],
  'attendance.record_changed': [
    'Présence mise à jour',
    'Un relevé de présence a été modifié.',
    'book',
  ],
  'attendance.justification_decided': [
    'Justificatif traité',
    'Une décision a été rendue sur votre justificatif.',
    'message',
  ],
  'jury.published': [
    'Décisions de jury publiées',
    'Les décisions de jury sont disponibles.',
    'book',
  ],
  'study_contract.approved': [
    'Contrat pédagogique validé',
    'Votre contrat pédagogique a été validé.',
    'book',
  ],
  'enrollment.transition': ['Inscription mise à jour', 'Votre inscription a évolué.', 'book'],
  'schedule.published': ['Planning publié', 'Un planning a été publié dans votre espace.', 'book'],
  'schedule.changed': ['Planning modifié', 'Une séance de votre planning a changé.', 'book'],
  'schedule.cancelled': ['Séance annulée', 'Une séance de votre planning a été annulée.', 'book'],
  'membership.decided': [
    'Rattachement traité',
    'Une décision a été rendue sur votre demande de rattachement.',
    'message',
  ],
  'service_request.updated': [
    'Demande mise à jour',
    'Votre demande administrative a évolué.',
    'message',
  ],
  'document.issued': ['Document disponible', 'Un document a été délivré.', 'book'],
  'document.replaced': ['Document remplacé', 'Un document a été remplacé.', 'book'],
  'document.revoked': ['Document révoqué', 'Un document a été révoqué.', 'book'],
  'application.received': ['Candidature reçue', 'Une candidature a été reçue.', 'message'],
  'announcement.published': [
    'Nouvelle annonce',
    'Une annonce a été publiée par votre établissement.',
    'bell',
  ],
  'event.published': ['Nouvel événement', 'Un événement a été publié.', 'bell'],
  'event.cancelled': ['Événement annulé', 'Un événement a été annulé.', 'bell'],
  'community.post': ['Nouvelle publication', 'Une publication a été partagée.', 'bell'],
  'message.received': ['Nouveau message', 'Vous avez reçu un message.', 'message'],
  'moderation.assigned': ['Signalement attribué', 'Un signalement vous a été attribué.', 'shield'],
  'moderation.decided': [
    'Signalement traité',
    'Une décision a été rendue sur un signalement.',
    'shield',
  ],
  'incident.assigned': ['Incident attribué', 'Un incident vous a été attribué.', 'shield'],
  'institution.activated': ['Établissement activé', 'Un établissement a été activé.', 'bell'],
  'entitlements.limited': [
    'Droits limités',
    'Les modules d’un établissement ont été limités.',
    'shield',
  ],
}

/** Titre, extrait et icône d'un type de notification (préfixes : application.*, company.*). */
export function describeNotification(kind: string): {
  title: string
  text: string
  icon: NotificationIcon
} {
  const label =
    LABELS[kind] ??
    (kind.startsWith('application.')
      ? (['Candidature mise à jour', 'Une candidature a évolué.', 'message'] as const)
      : kind.startsWith('company.')
        ? (['Entreprise mise à jour', 'Le statut d’une entreprise a évolué.', 'bell'] as const)
        : (['Notification', 'Une nouvelle information est disponible.', 'bell'] as const))
  return { title: label[0], text: label[1], icon: label[2] }
}

/**
 * Écran de la cible, quand il existe côté client : ticket (ACC-12), rattachement (ACC-08). Les autres
 * cibles relèvent des espaces des rôles, pas encore réalisés (ligne non ouvrable, KNOWN_ISSUES §K).
 */
export function notificationTarget(n: AppNotification): string | null {
  if (n.target_id === null) return null
  if (n.target_type === 'support_ticket') return ticketRoute(n.target_id)
  if (n.target_type === 'membership') return `/rattachement/${n.target_id}`
  return null
}

const TIME = new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' })
const DAY = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' })

export function isToday(iso: string, now = new Date()): boolean {
  const d = new Date(iso)
  return (
    d.getFullYear() === now.getFullYear() &&
    d.getMonth() === now.getMonth() &&
    d.getDate() === now.getDate()
  )
}

/** « 10:45 » aujourd'hui, « 4 déc. · 17:20 » avant. */
export function formatNotificationDate(iso: string, now = new Date()): string {
  const d = new Date(iso)
  return isToday(iso, now) ? TIME.format(d) : `${DAY.format(d)} · ${TIME.format(d)}`
}

/** Catégories d'ACC-13 (libellés de la maquette), mêmes types que l'aperçu d'ACC-09. */
export const NOTIFICATION_CATEGORIES: {
  id: AlertCategoryId
  label: string
  description: string
  kinds: readonly string[]
}[] = ALERT_CATEGORIES.map((c) => ({
  id: c.id,
  label: c.label,
  description: {
    activities: 'Planning, ressources et rappels',
    requests: 'Assistance et démarches',
    announcements: 'Informations et événements',
  }[c.id],
  kinds: c.kinds,
}))

export type CategoryChannels = Record<AlertCategoryId, { push: boolean; email: boolean }>

export function channelsFromPreferences(prefs: NotificationPreference[]): CategoryChannels {
  // Valeurs par défaut du serveur : push actif, e-mail inactif.
  const value = (kind: string, channel: 'push' | 'email') =>
    prefs.find((p) => p.kind === kind && p.channel === channel)?.enabled ?? channel === 'push'
  const out = {} as CategoryChannels
  for (const c of NOTIFICATION_CATEGORIES) {
    out[c.id] = {
      push: c.kinds.every((k) => value(k, 'push')),
      email: c.kinds.some((k) => value(k, 'email')),
    }
  }
  return out
}

export function channelsToPreferences(channels: CategoryChannels): NotificationPreference[] {
  return NOTIFICATION_CATEGORIES.flatMap((c) =>
    c.kinds.flatMap((kind) => [
      { kind, channel: 'push' as const, enabled: channels[c.id].push },
      { kind, channel: 'email' as const, enabled: channels[c.id].email },
    ]),
  )
}
