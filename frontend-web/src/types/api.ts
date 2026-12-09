/** Types transverses de l'API (les types métier seront ajoutés avec chaque module). */

export type ApiErrorKind =
  | 'network'
  | 'validation'
  | 'unauthenticated'
  | 'forbidden'
  | 'rate-limited'
  | 'unavailable'
  | 'server'
  | 'unknown'

export interface ApiError {
  kind: ApiErrorKind
  status: number
  message: string
  /** Code métier de l'API (`error.code`, par exemple INVALID_CREDENTIALS), s'il existe. */
  code?: string
  fields?: Record<string, string[]>
  retryAfter?: number
}

export interface HealthResponse {
  status: 'ok' | 'degraded'
  service: string
  api_version: string
  database: 'ok' | 'unavailable'
  time: string
}
