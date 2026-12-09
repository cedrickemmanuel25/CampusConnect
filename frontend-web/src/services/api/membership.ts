import { ensureCsrfCookie, http } from '@/services/http/client'

/**
 * Rattachement étudiant (F-AUTH-01) : ACC-07 (demande) et ACC-08 (suivi).
 *
 * Toutes ces routes exigent un compte connecté (choix du porteur, 2026-12-08 : pas de création de
 * compte dans le parcours, voir docs/setup/KNOWN_ISSUES.md §G1). Routes : docs/setup/API.md.
 */

export type MembershipStatus = 'pending' | 'active' | 'refused' | 'suspended'

/** Demande telle que la renvoie GET /auth/membership-requests (route secondaire, KNOWN_ISSUES §G2). */
export interface MembershipRequest {
  request_id: number
  /** Référence affichée (« RAT-2026-0042 »), construite par le serveur. */
  reference: string
  status: MembershipStatus
  institution: { id: number; name: string | null }
  requested_at: string | null
  decided_at: string | null
  /** Motif communiqué à l'étudiant, seulement en cas de refus. */
  reason: string | null
  updated_at: string | null
}

export async function listMyRequests(): Promise<MembershipRequest[]> {
  const { data } = await http.get<{ items: MembershipRequest[] }>('/auth/membership-requests')
  return data.items
}

/** Établissement publié, recherché par son nom (GET /public/institutions?q=). */
export interface InstitutionOption {
  institution_id: number
  name: string
  city: string | null
  /**
   * Justificatif exigé par la scolarité. Champ attendu, pas encore fourni par l'API (KNOWN_ISSUES §G3) :
   * absent = aucune pièce demandée, parcours « sans pièce » de la maquette.
   */
  evidence_required?: boolean
}

export async function searchInstitutions(query: string): Promise<InstitutionOption[]> {
  const { data } = await http.get<{ public_items: InstitutionOption[] }>('/public/institutions', {
    params: { q: query },
  })
  return data.public_items
}

export interface UploadedFile {
  file_id: number
  original_name: string
  mime: string
  size_bytes: number
}

/** Dépôt du justificatif dans l'espace du compte (POST /me/files, analyse côté serveur). */
export async function uploadEvidence(file: File): Promise<UploadedFile> {
  await ensureCsrfCookie()
  const body = new FormData()
  body.append('file', file)
  const { data } = await http.post<UploadedFile>('/me/files', body)
  return data
}

export async function submitMembershipRequest(input: {
  institutionId: number
  email: string
  matricule?: string
  invitationToken?: string
  evidenceFileId?: number
}): Promise<{ request_id: number; status: MembershipStatus }> {
  await ensureCsrfCookie()
  const { data } = await http.post<{ request_id: number; status: MembershipStatus }>(
    '/auth/membership-requests',
    {
      institution_id: input.institutionId,
      email: input.email,
      ...(input.matricule ? { matricule: input.matricule } : {}),
      ...(input.invitationToken ? { invitation_token: input.invitationToken } : {}),
      ...(input.evidenceFileId ? { evidence_file_id: input.evidenceFileId } : {}),
    },
  )
  return data
}

/** Envoie (ou renvoie) le lien de confirmation à l'adresse du compte connecté. */
export async function sendVerificationEmail(): Promise<void> {
  await ensureCsrfCookie()
  await http.post('/auth/email/verification-notification')
}

/** Lien reçu par e-mail : /confirmer-email?token=… (public). */
export async function verifyEmail(token: string): Promise<void> {
  await ensureCsrfCookie()
  await http.post('/auth/email/verify', { token })
}
