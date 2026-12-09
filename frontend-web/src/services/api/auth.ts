import { ensureCsrfCookie, http } from '@/services/http/client'

/**
 * Authentification Web (F-AUTH-02, F-AUTH-03) : session Sanctum HTTP-only + CSRF, aucun jeton
 * stocké dans le navigateur (cahier §11.2). Routes : docs/setup/API.md, « Authentification et compte ».
 */

export interface Account {
  id: number
  email: string
  first_name: string | null
  last_name: string | null
  email_verified: boolean
  status: string
}

/** Espace autorisé (habilitation active) tel que renvoyé par l'API — jamais un rôle choisi librement. */
export interface AuthContext {
  context_id: string
  scope: 'local' | 'central' | 'company'
  /** « Établissement — Rôle » (construit par le serveur). */
  label: string
  role: { code: string; label: string }
  channel: 'web' | 'native'
  institution_id: number | null
  company_id: number | null
}

export interface LoginResponse {
  account: Account
  channel: 'web' | 'native'
  contexts: AuthContext[]
  web_only_count: number
  active_context: AuthContext | null
  context_revision: number | null
}

export interface MeResponse {
  account: Account
  channel: 'web' | 'native'
  context: AuthContext | null
  context_revision: number | null
}

export interface ContextsResponse {
  contexts: AuthContext[]
  web_only_count: number
  active_context_id: string | null
}

export interface SelectContextResponse {
  active_context: AuthContext
  context_revision: number
}

export async function login(input: {
  email: string
  password: string
  codeMfa?: string
}): Promise<LoginResponse> {
  await ensureCsrfCookie()
  const { data } = await http.post<LoginResponse>('/auth/login', {
    email: input.email,
    password: input.password,
    ...(input.codeMfa ? { code_mfa: input.codeMfa } : {}),
  })
  return data
}

export async function me(): Promise<MeResponse> {
  const { data } = await http.get<MeResponse>('/auth/me')
  return data
}

export async function listContexts(): Promise<ContextsResponse> {
  const { data } = await http.get<ContextsResponse>('/auth/contexts')
  return data
}

export async function selectContext(contextId: string): Promise<SelectContextResponse> {
  const { data } = await http.post<SelectContextResponse>('/auth/context', {
    context_id: contextId,
  })
  return data
}

export async function logout(): Promise<void> {
  await http.post('/auth/logout')
}

/** Réponse neutre, que le compte existe ou non (F-AUTH-03). */
export async function requestPasswordReset(email: string): Promise<void> {
  await ensureCsrfCookie()
  await http.post('/auth/password/reset-requests', { email })
}

export async function resetPassword(input: { token: string; password: string }): Promise<void> {
  await ensureCsrfCookie()
  await http.post('/auth/password/reset', {
    token: input.token,
    password: input.password,
    password_confirmation: input.password,
  })
}

/**
 * Création de compte depuis ACC-07 étape 1 (option C, KNOWN_ISSUES §G1). Réponse neutre : un lien
 * d'activation est envoyé à l'adresse (ou, si un compte existe déjà, un message invitant à se connecter).
 */
export async function register(input: {
  firstName: string
  lastName: string
  email: string
}): Promise<void> {
  await ensureCsrfCookie()
  await http.post('/auth/register', {
    first_name: input.firstName,
    last_name: input.lastName,
    email: input.email,
  })
}

/** Lien d'activation (/activer-compte?token=…) : adresse confirmée, mot de passe choisi, session ouverte. */
export async function activateAccount(input: {
  token: string
  password: string
}): Promise<LoginResponse> {
  await ensureCsrfCookie()
  const { data } = await http.post<LoginResponse>('/auth/activate', {
    token: input.token,
    password: input.password,
    password_confirmation: input.password,
  })
  return data
}

export interface InvitationPreview {
  institution: { id: number; name: string }
  email: string
  role: string
  account_exists: boolean
  expires_at: string
}

/** Ce que le lien d'invitation permet d'afficher (POST : le jeton ne figure dans aucune URL de l'API). */
export async function previewInvitation(input: {
  institutionId: number
  token: string
}): Promise<InvitationPreview> {
  await ensureCsrfCookie()
  const { data } = await http.post<InvitationPreview>('/auth/invitations/preview', {
    institution_id: input.institutionId,
    token: input.token,
  })
  return data
}

/** Personne invitée sans compte : compte créé, invitation acceptée et session ouverte en une opération. */
export async function activateInvitation(input: {
  institutionId: number
  token: string
  firstName: string
  lastName: string
  password: string
}): Promise<LoginResponse> {
  await ensureCsrfCookie()
  const { data } = await http.post<LoginResponse>('/auth/invitations/activate', {
    institution_id: input.institutionId,
    token: input.token,
    first_name: input.firstName,
    last_name: input.lastName,
    password: input.password,
    password_confirmation: input.password,
  })
  return data
}

/**
 * Champ unique « Nom et prénom » d'ACC-07 → prénom + nom attendus par l'API. La maquette affiche le
 * prénom puis le nom (« Amani Démo ») : premier mot = prénom, reste = nom. null s'il manque l'un des deux.
 */
export function splitFullName(value: string): { firstName: string; lastName: string } | null {
  const words = value.trim().split(/\s+/).filter(Boolean)
  if (words.length < 2) return null
  return { firstName: words[0], lastName: words.slice(1).join(' ') }
}

/** Nom affiché dans l'en-tête d'ACC-06 (« Compte Démo » dans la maquette). */
export function accountName(account: Account | null | undefined): string {
  if (!account) return ''
  const name = [account.first_name, account.last_name].filter(Boolean).join(' ').trim()
  return name || account.email
}
