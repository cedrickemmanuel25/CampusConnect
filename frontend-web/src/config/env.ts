/** Configuration lue au build (variables VITE_*, publiques par nature : aucun secret ici). */
export const env = {
  apiBaseUrl: import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000',
  apiPrefix: import.meta.env.VITE_API_PREFIX ?? '/api/v1',
  appEnv: import.meta.env.VITE_APP_ENV ?? 'development',
} as const
