import { accountRoutes } from '@/components/navigation/accountRoutes'
import { ensureCsrfCookie, http } from '@/services/http/client'

/**
 * ACC-12 Mes tickets et nouvelle demande d'aide (F-SUP-01). Routes : `/support/tickets` (liste, création,
 * détail, événements). Le demandeur répond publiquement ou confirme la clôture ; aucune note interne
 * n'est renvoyée par le serveur (T-SUP-01).
 */
export type TicketStatus = 'open' | 'pending' | 'escalated' | 'resolved' | 'closed'
export type TicketCategory = 'access' | 'technical' | 'functional' | 'security' | 'other'

export interface Ticket {
  id: number
  reference: string
  institution_id: number | null
  institution_name: string | null
  category: TicketCategory
  priority: string
  subject: string
  status: TicketStatus
  created_at: string
  updated_at: string
}

export interface TicketEvent {
  id: number
  body: string
  status: TicketStatus
  created_at: string
  /** Message de l'utilisateur connecté (« Vous »). */
  mine: boolean
}

export interface TicketDetail extends Ticket {
  events: TicketEvent[]
}

/** Filtres de la maquette : Tous, Ouverts, En cours, Clôturés (KNOWN_ISSUES §L2). */
export type TicketFilter = 'all' | 'open' | 'progress' | 'closed'

export const TICKET_FILTERS: { id: TicketFilter; label: string; param: string | null }[] = [
  { id: 'all', label: 'Tous', param: null },
  { id: 'open', label: 'Ouverts', param: 'ouverts' },
  { id: 'progress', label: 'En cours', param: 'en-cours' },
  { id: 'closed', label: 'Clôturés', param: 'clotures' },
]

/** Filtre de l'adresse (`?filtre=ouverts|en-cours|clotures`) : le retour à la liste le conserve. */
export function filterFromParam(value: string | null): TicketFilter {
  return TICKET_FILTERS.find((f) => f.param !== null && f.param === value)?.id ?? 'all'
}

export function ticketsLocation(filter: TicketFilter): string {
  const param = TICKET_FILTERS.find((f) => f.id === filter)?.param
  return param ? `${accountRoutes.tickets}?filtre=${param}` : accountRoutes.tickets
}

const FILTER_STATUSES: Record<TicketFilter, TicketStatus[]> = {
  all: [],
  open: ['open'],
  progress: ['pending', 'escalated', 'resolved'],
  closed: ['closed'],
}

/** Statut affiché : Ouvert, En cours (pris en charge, escaladé ou résolu à confirmer), Clôturé. */
export function ticketStatus(status: TicketStatus): { label: string; tone: TicketFilter } {
  if (status === 'open') return { label: 'Ouvert', tone: 'open' }
  if (status === 'closed') return { label: 'Clôturé', tone: 'closed' }
  return { label: 'En cours', tone: 'progress' }
}

/** Libellés des catégories serveur ; deux viennent de la maquette, les autres sont à valider (§L3). */
export const TICKET_CATEGORIES: { id: TicketCategory; label: string }[] = [
  { id: 'access', label: 'Compte et connexion' },
  { id: 'technical', label: 'Assistance technique' },
  { id: 'functional', label: 'Utilisation de la plateforme' },
  { id: 'security', label: 'Sécurité du compte' },
  { id: 'other', label: 'Autre demande' },
]

export function categoryLabel(category: TicketCategory): string {
  return TICKET_CATEGORIES.find((c) => c.id === category)?.label ?? 'Autre demande'
}

/** Contexte du ticket : établissement, sinon la plateforme (demande hors établissement). */
export function ticketContext(ticket: Ticket): string {
  return ticket.institution_name ?? 'CAMPUS CONNECT'
}

export async function listTickets(input: {
  filter: TicketFilter
  cursor?: string | null
}): Promise<{ tickets: Ticket[]; next_cursor: string | null }> {
  const statuses = FILTER_STATUSES[input.filter]
  const { data } = await http.get<{ tickets: Ticket[]; next_cursor: string | null }>(
    '/support/tickets',
    {
      params: {
        ...(statuses.length ? { status: statuses.join(',') } : {}),
        ...(input.cursor ? { cursor: input.cursor } : {}),
      },
    },
  )
  return data
}

export async function getTicket(id: number): Promise<TicketDetail> {
  const { data } = await http.get<TicketDetail>(`/support/tickets/${id}`)
  return data
}

export async function createTicket(input: {
  institutionId: number | null
  category: TicketCategory
  subject: string
  body: string
  fileId?: number
  /** Même clé pour chaque nouvel essai : pas de doublon après une panne d'envoi. */
  idempotencyKey: string
}): Promise<{ reference: string; ticket_id: number }> {
  await ensureCsrfCookie()
  const { data } = await http.post<{ reference: string; ticket_id: number }>(
    '/support/tickets',
    {
      ...(input.institutionId ? { institution_id: input.institutionId } : {}),
      category: input.category,
      subject: input.subject,
      body: input.body,
      ...(input.fileId ? { file_id: input.fileId } : {}),
    },
    { headers: { 'Idempotency-Key': input.idempotencyKey } },
  )
  return data
}

/** Réponse publique du demandeur : le statut reste inchangé. */
export async function replyToTicket(ticket: Ticket, body: string): Promise<void> {
  await ensureCsrfCookie()
  await http.post(`/support/tickets/${ticket.id}/events`, {
    body,
    status: ticket.status,
    visibility: 'public',
  })
}

/** Clôture confirmée par le demandeur (sans message). */
export async function closeTicket(id: number): Promise<void> {
  await ensureCsrfCookie()
  await http.post(`/support/tickets/${id}/events`, { status: 'closed', visibility: 'public' })
}

/** Pièce jointe : formats acceptés par le serveur (config `campus.files.mimes`), 20 Mo au plus. */
export const ATTACHMENT_ACCEPT = '.pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx,.pptx,.txt,.csv'
export const ATTACHMENT_MAX_BYTES = 20 * 1024 * 1024

/** Motif du refus d'un fichier (maquette : « Fichier refusé : format non autorisé. »). */
export function attachmentRefusal(error: { code?: string; kind: string } | 'size'): string {
  if (error === 'size') return 'Fichier refusé : taille supérieure à 20 Mo.'
  if (error.code === 'FILE_TYPE_REFUSED' || error.code === 'FILE_REJECTED')
    return 'Fichier refusé : format non autorisé.'
  if (error.kind === 'validation') return 'Fichier refusé : taille ou format non autorisé.'
  return 'Échec du téléversement. Réessayez.'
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

/** « 5 déc. 2026 · 10:20 ». */
export function formatTicketDate(iso: string): string {
  const d = new Date(iso)
  const two = (v: number) => String(v).padStart(2, '0')
  return `${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()} · ${two(d.getHours())}:${two(d.getMinutes())}`
}
