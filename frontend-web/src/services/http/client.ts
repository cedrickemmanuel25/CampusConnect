import axios, { AxiosError } from 'axios'
import { env } from '@/config/env'
import type { ApiError } from '@/types/api'

/**
 * Client HTTP unique vers l'API Laravel.
 * Authentification Web = Sanctum SPA (cahier §11.2) : cookie de session HTTP-only + jeton CSRF.
 * - withCredentials : envoie le cookie de session ;
 * - withXSRFToken   : recopie le cookie XSRF-TOKEN dans l'en-tête X-XSRF-TOKEN.
 * Aucun jeton n'est stocké dans le navigateur (pas de localStorage).
 */
export const http = axios.create({
  baseURL: `${env.apiBaseUrl}${env.apiPrefix}`,
  withCredentials: true,
  withXSRFToken: true,
  timeout: 15_000,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
})

/**
 * ACC-15 (503) et ACC-14 : un espace retiré (CONTEXT_REVOKED) ou suspendu (CONTEXT_SUSPENDED) en cours de navigation
 * mène à « Accès indisponible », sans afficher le contenu de l'ancien espace (KNOWN_ISSUES §I1).
 */
http.interceptors.response.use(undefined, (error: unknown) => {
  // ACC-15 : une erreur 503 (maintenance ou panne) mène à « Maintenance, réseau et reprise », avec
  // le chemin de la page pour y revenir après la reprise. Sur ACC-15, la vérification gère seule le 503.
  if (
    error instanceof AxiosError &&
    error.response?.status === 503 &&
    window.location.pathname !== '/maintenance'
  ) {
    const code = (error.response.data as { error?: { code?: string } } | undefined)?.error?.code
    const motif = code === 'MAINTENANCE' ? 'maintenance' : 'outage'
    const retour = `${window.location.pathname}${window.location.search}`
    window.location.assign(`/maintenance?motif=${motif}&retour=${encodeURIComponent(retour)}`)
  }
  if (error instanceof AxiosError && error.response?.status === 403) {
    const code = (error.response.data as { error?: { code?: string } } | undefined)?.error?.code
    const motif =
      code === 'CONTEXT_REVOKED' ? 'revoked' : code === 'CONTEXT_SUSPENDED' ? 'suspended' : null
    if (motif && window.location.pathname !== '/acces-indisponible') {
      window.location.assign(`/acces-indisponible?motif=${motif}`)
    }
  }
  return Promise.reject(error)
})

/** À appeler avant la première requête modifiante (connexion, formulaires). */
export async function ensureCsrfCookie(): Promise<void> {
  await axios.get(`${env.apiBaseUrl}/sanctum/csrf-cookie`, { withCredentials: true })
}

/** Normalise toute erreur réseau/API en un objet typé, sans exposer de détail technique à l'UI. */
export function toApiError(error: unknown): ApiError {
  if (error instanceof AxiosError) {
    if (!error.response) return { kind: 'network', status: 0, message: 'Réseau indisponible' }
    const status = error.response.status
    // Format d'erreur de l'API : { error: { code, message, fields } } (anciennes réponses : { message, errors }).
    const raw = error.response.data as {
      message?: string
      errors?: Record<string, string[]>
      error?: { code?: string; message?: string; fields?: Record<string, string[]> }
    }
    const data = {
      message: raw?.error?.message ?? raw?.message,
      errors: raw?.error?.fields ?? raw?.errors,
    }
    const code = raw?.error?.code
    if (status === 422)
      return {
        kind: 'validation',
        status,
        code,
        message: data.message ?? '',
        fields: data.errors ?? {},
      }
    if (status === 401)
      return { kind: 'unauthenticated', status, code, message: data.message ?? '' }
    if (status === 403) return { kind: 'forbidden', status, code, message: data.message ?? '' }
    if (status === 429)
      return {
        kind: 'rate-limited',
        status,
        code,
        message: data.message ?? '',
        retryAfter: Number(error.response.headers['retry-after']) || undefined,
      }
    if (status === 503) return { kind: 'unavailable', status, code, message: data.message ?? '' }
    // 409 (doublon, conflit de révision…) et autres : le code de l'API reste disponible.
    return { kind: 'server', status, code, message: data.message ?? '' }
  }
  return { kind: 'unknown', status: 0, message: String(error) }
}
