import { http } from '@/services/http/client'

/**
 * Site public (F-PUB-01 à F-PUB-03) — `PublicSiteController`.
 * Projection publique uniquement : fiche publiée d'un établissement actif.
 */
export interface PublicInstitution {
  slug: string
  name: string
  city: string | null
  type: string | null
  description: string | null
  logo_asset_key: string | null
  published_at: string | null
}

interface InstitutionPage {
  public_items: PublicInstitution[]
  next_cursor: string | null
}

/** Nombre maximal de pages lues (100 fiches par page, maximum de l'API). */
const MAX_PAGES = 10

/** GET /public/institutions — toutes les fiches publiées correspondant aux filtres `q` (nom) et `city`. */
export async function fetchPublicInstitutions(
  filters: { q?: string; city?: string },
  signal?: AbortSignal,
): Promise<PublicInstitution[]> {
  const items: PublicInstitution[] = []
  let cursor: string | null = null
  for (let page = 0; page < MAX_PAGES; page++) {
    const params: Record<string, string | number> = { per_page: 100 }
    if (filters.q) params.q = filters.q
    if (filters.city) params.city = filters.city
    if (cursor) params.cursor = cursor
    const { data }: { data: InstitutionPage } = await http.get<InstitutionPage>(
      '/public/institutions',
      {
        params,
        signal,
      },
    )
    items.push(...data.public_items)
    cursor = data.next_cursor
    if (!cursor) break
  }
  return items
}

/** GET /public/institutions/{slug} — 404 si la fiche a été retirée ou l'établissement suspendu. */
export async function fetchPublicInstitution(
  slug: string,
  signal?: AbortSignal,
): Promise<PublicInstitution> {
  const { data } = await http.get<{ public_profile: PublicInstitution }>(
    `/public/institutions/${encodeURIComponent(slug)}`,
    { signal },
  )
  return data.public_profile
}

export type ContactRequestType = 'demo' | 'partnership' | 'information' | 'other'

export interface ContactRequestPayload {
  name: string
  email: string
  type: ContactRequestType
  organisation?: string
  function?: string
  message: string
}

/**
 * POST /public/contact-requests — une demande par clé d'idempotence (8 à 100 caractères).
 * 201 à la création, 200 si la même demande est renvoyée avec la même clé.
 */
export async function sendContactRequest(
  payload: ContactRequestPayload,
  idempotencyKey: string,
): Promise<string> {
  const { data } = await http.post<{ reference: string }>('/public/contact-requests', payload, {
    headers: { 'Idempotency-Key': idempotencyKey },
  })
  return data.reference
}
