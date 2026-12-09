import { useApiHealth } from '@/hooks/useApiHealth'
import { env } from '@/config/env'

/**
 * Écran TECHNIQUE de développement (hors maquettes) : vérifie la communication avec l'API Laravel.
 * Volontairement non stylé selon NEXUS : ce n'est pas une interface du produit.
 */
export function DevStatus() {
  const health = useApiHealth()

  return (
    <main className="dev-status">
      <h1>CAMPUS CONNECT — environnement de développement</h1>
      <p>Front Web initialisé. Aucune page fonctionnelle n’est développée à ce stade.</p>
      <dl>
        <dt>API</dt>
        <dd>
          {env.apiBaseUrl}
          {env.apiPrefix}
        </dd>
        <dt>Statut</dt>
        <dd data-testid="api-status" aria-live="polite">
          {health.state === 'loading' && 'Vérification…'}
          {health.state === 'ok' && `Connectée (base de données : ${health.data.database})`}
          {health.state === 'error' && `Injoignable — ${health.message}`}
        </dd>
      </dl>
    </main>
  )
}
