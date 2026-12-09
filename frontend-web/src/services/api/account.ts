import { ensureCsrfCookie, http } from '@/services/http/client'
import { uploadEvidence } from '@/services/api/membership'

/**
 * Compte connecté : ACC-09 Profil et sécurité, ACC-10 Appareils et sessions.
 *
 * Routes secondaires /me/profile, /me/avatar et /me/memberships : docs/setup/KNOWN_ISSUES.md §H1.
 * Mêmes règles que l'application mobile (mobile/lib/features/account/data/account_models.dart).
 */

export interface Profile {
  id: number
  email: string
  email_verified: boolean
  first_name: string | null
  last_name: string | null
  phone: string | null
  /** URL signée temporaire, absente sans photo. */
  avatar: { url: string } | null
}

export function fullName(profile: Profile): string {
  return [profile.first_name, profile.last_name]
    .filter((s): s is string => !!s && s.trim() !== '')
    .join(' ')
}

/** Initiales de l'avatar (« AD »), à défaut la première lettre de l'adresse. */
export function initials(profile: Profile): string {
  const parts = [profile.first_name, profile.last_name]
    .map((s) => s?.trim() ?? '')
    .filter((s) => s !== '')
  if (parts.length > 0)
    return parts
      .map((s) => s[0])
      .join('')
      .toUpperCase()
  return profile.email ? profile.email[0].toUpperCase() : ''
}

export async function getProfile(): Promise<Profile> {
  const { data } = await http.get<{ profile: Profile }>('/me/profile')
  return data.profile
}

/** Seuls l'adresse e-mail et le téléphone sont modifiables. */
export async function updateProfile(input: {
  email: string
  phone: string | null
}): Promise<{ profile: Profile; verificationSent: boolean }> {
  await ensureCsrfCookie()
  const { data } = await http.patch<{ profile: Profile; email_verification_sent?: boolean }>(
    '/me/profile',
    input,
  )
  return { profile: data.profile, verificationSent: data.email_verification_sent ?? false }
}

/** Formats acceptés pour la photo (analyse et contrôle de taille côté serveur). */
export const AVATAR_ACCEPT = '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp'

/** Dépose l'image (POST /me/files) puis l'associe au compte (PUT /me/avatar). */
export async function changeAvatar(file: File): Promise<Profile> {
  const uploaded = await uploadEvidence(file)
  await ensureCsrfCookie()
  const { data } = await http.put<{ profile: Profile }>('/me/avatar', {
    file_id: uploaded.file_id,
  })
  return data.profile
}

export type MembershipKind = 'student' | 'teacher' | 'member'

/** Rattachement actif, en lecture seule (GET /me/memberships). */
export interface InstitutionMembership {
  institution: { id: number; name: string | null }
  kind: MembershipKind
  /** Référence masquée « •••• 2026 ». */
  reference: string | null
  /** « Licence 2 · Informatique » (étudiant inscrit). */
  program: string | null
  speciality: string | null
  roles: string[]
}

export async function listMemberships(): Promise<InstitutionMembership[]> {
  const { data } = await http.get<{ items: InstitutionMembership[] }>('/me/memberships')
  return data.items
}

/** Correction administrative : ticket de support, catégorie `other` (KNOWN_ISSUES §H2). */
export async function requestCorrection(input: {
  field: string
  description: string
  institutionId?: number
}): Promise<void> {
  await ensureCsrfCookie()
  await http.post('/support/tickets', {
    ...(input.institutionId ? { institution_id: input.institutionId } : {}),
    category: 'other',
    subject: `Correction administrative · ${input.field}`,
    body: input.description,
  })
}

/** Préférence serveur : un type d'événement sur un canal. */
export interface NotificationPreference {
  kind: string
  channel: 'push' | 'email'
  enabled: boolean
}

export async function getPreferences(): Promise<NotificationPreference[]> {
  const { data } = await http.get<{ preferences: NotificationPreference[] }>(
    '/me/notification-preferences',
  )
  return data.preferences
}

export async function savePreferences(preferences: NotificationPreference[]): Promise<void> {
  await ensureCsrfCookie()
  await http.put('/me/notification-preferences', { preferences })
}

/**
 * Catégories facultatives de la maquette. Le serveur ne connaît que des types d'événement :
 * regroupement à valider, identique à l'application mobile (KNOWN_ISSUES §H2).
 */
export const ALERT_CATEGORIES = [
  {
    id: 'activities',
    label: 'Activités et échéances',
    description: 'Mises à jour des activités autorisées',
    kinds: [
      'resource.published',
      'grades.published',
      'grades.corrected',
      'attendance.record_changed',
      'jury.published',
      'study_contract.approved',
      'enrollment.transition',
    ],
  },
  {
    id: 'requests',
    label: 'Suivi des demandes',
    description: 'Évolutions et rappels des dossiers autorisés',
    kinds: [
      'membership.decided',
      'service_request.updated',
      'support.reply',
      'support.assigned',
      'attendance.justification_decided',
      'document.revoked',
      'application.received',
    ],
  },
  {
    id: 'announcements',
    label: 'Annonces institutionnelles',
    description: 'Communications de votre établissement',
    kinds: [
      'announcement.published',
      'event.published',
      'event.cancelled',
      'community.post',
      'message.received',
    ],
  },
] as const

export type AlertCategoryId = (typeof ALERT_CATEGORIES)[number]['id']

/**
 * Matrice de la maquette Web : colonne « Dans l'application » = canal push du serveur (la
 * notification interne reste toujours conservée), colonne « E-mail » par catégorie, et canal e-mail
 * global (KNOWN_ISSUES §H2).
 */
export interface AlertMatrix {
  email: boolean
  inApp: Record<AlertCategoryId, boolean>
  byEmail: Record<AlertCategoryId, boolean>
}

export function matrixFromPreferences(prefs: NotificationPreference[]): AlertMatrix {
  // Valeurs par défaut du serveur : push actif, e-mail inactif.
  const value = (kind: string, channel: 'push' | 'email') =>
    prefs.find((p) => p.kind === kind && p.channel === channel)?.enabled ?? channel === 'push'
  const inApp = {} as Record<AlertCategoryId, boolean>
  const byEmail = {} as Record<AlertCategoryId, boolean>
  for (const c of ALERT_CATEGORIES) {
    inApp[c.id] = c.kinds.every((k) => value(k, 'push'))
    byEmail[c.id] = c.kinds.some((k) => value(k, 'email'))
  }
  return { email: Object.values(byEmail).some(Boolean), inApp, byEmail }
}

export function matrixToPreferences(matrix: AlertMatrix): NotificationPreference[] {
  return ALERT_CATEGORIES.flatMap((c) =>
    c.kinds.flatMap((kind) => [
      { kind, channel: 'push' as const, enabled: matrix.inApp[c.id] },
      { kind, channel: 'email' as const, enabled: matrix.email && matrix.byEmail[c.id] },
    ]),
  )
}

/** Session ou appareil connecté (GET /auth/sessions). Aucun jeton n'est transmis. */
export interface AccountSession {
  id: string
  kind: 'native' | 'web'
  /** Nom de l'appareil ou agent utilisateur du navigateur. */
  label: string | null
  last_activity_at: string | null
  created_at: string | null
  current: boolean
}

export async function listSessions(): Promise<AccountSession[]> {
  const { data } = await http.get<{ sessions: AccountSession[] }>('/auth/sessions')
  return data.sessions
}

export async function revokeSession(id: string): Promise<void> {
  await ensureCsrfCookie()
  await http.delete(`/auth/sessions/${encodeURIComponent(id)}`)
}

/** Agent utilisateur → « Navigateur · Système » (ex. « Chrome · Windows »). */
export function describeUserAgent(ua: string): string {
  const browser = ua.includes('Edg/')
    ? 'Edge'
    : ua.includes('OPR/') || ua.includes('Opera')
      ? 'Opera'
      : ua.includes('Firefox/')
        ? 'Firefox'
        : ua.includes('Chrome/') || ua.includes('CriOS/')
          ? 'Chrome'
          : ua.includes('Safari/')
            ? 'Safari'
            : null
  const system = ua.includes('Windows')
    ? 'Windows'
    : ua.includes('Android')
      ? 'Android'
      : ua.includes('iPhone') || ua.includes('iPad')
        ? 'iOS'
        : ua.includes('Mac OS X') || ua.includes('Macintosh')
          ? 'macOS'
          : ua.includes('CrOS')
            ? 'ChromeOS'
            : ua.includes('Linux')
              ? 'Linux'
              : null
  const parts = [browser, system].filter((s): s is string => s !== null)
  return parts.length === 0 ? 'Navigateur Web' : parts.join(' · ')
}

export function sessionName(session: AccountSession): string {
  const label = (session.label ?? '').trim()
  if (session.kind === 'web') return describeUserAgent(label)
  return label === '' || label === 'application mobile' ? 'Appareil mobile' : label
}

const MONTHS = [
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
]

/** « 04 déc. 2026 à 18:42 », ou « maintenant » pour la session actuelle (même règle que le mobile). */
export function formatActivity(at: string | null, current: boolean, now = new Date()): string {
  const date = at ? new Date(at) : null
  if (current || !date || Number.isNaN(date.getTime())) return 'maintenant'
  if (Math.abs(now.getTime() - date.getTime()) < 60_000) return 'maintenant'
  const two = (v: number) => String(v).padStart(2, '0')
  return `${two(date.getDate())} ${MONTHS[date.getMonth()]} ${date.getFullYear()} à ${two(date.getHours())}:${two(date.getMinutes())}`
}
