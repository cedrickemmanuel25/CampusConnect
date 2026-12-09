import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { AxiosError } from 'axios'
import alert from '@/assets/access/pictogramme-alerte.svg'
import monitor from '@/assets/access/pictogramme-moniteur.svg'
import restoredPicto from '@/assets/access/pictogramme-reprise.svg'
import phone from '@/assets/access/pictogramme-telephone.svg'
import { authRoutes } from '@/components/navigation/authRoutes'
import { fetchHealth } from '@/services/api/health'
import { StatusPage } from './StatusPage'
import styles from './StatusPage.module.css'

type ServiceState = 'maintenance' | 'outage' | 'offline' | 'checking' | 'failed' | 'restored'

const CONTENT: Record<
  ServiceState,
  { picto: string; marker: string; title: string; description: string }
> = {
  maintenance: {
    picto: monitor,
    marker: 'MAINTENANCE PROGRAMMÉE',
    title: 'Maintenance en cours',
    description:
      'Une intervention est en cours. Le service sera accessible à nouveau après confirmation de son rétablissement.',
  },
  outage: {
    picto: alert,
    marker: 'SERVICE INDISPONIBLE',
    title: 'Service temporairement indisponible',
    description:
      'Nous ne pouvons pas charger votre page pour le moment. Réessayez dans quelques instants.',
  },
  offline: {
    picto: phone,
    marker: 'CONNEXION INTERROMPUE',
    title: 'Vous êtes hors ligne',
    description:
      'Vérifiez votre connexion Internet. Aucun contenu autorisé n’est disponible localement pour cette page.',
  },
  checking: {
    picto: monitor,
    marker: 'VÉRIFICATION EN COURS',
    title: 'Vérification du service',
    description: 'Vérification de la disponibilité, du contexte et des opérations en attente.',
  },
  failed: {
    picto: alert,
    marker: 'REPRISE NON CONFIRMÉE',
    title: 'Toujours indisponible',
    description:
      'La nouvelle tentative n’a pas abouti. Vous pouvez réessayer manuellement ou consulter l’aide.',
  },
  restored: {
    picto: restoredPicto,
    marker: 'REPRISE CONFIRMÉE',
    title: 'Le service est de nouveau disponible',
    description: 'La connexion a été vérifiée. Vous pouvez revenir à votre page.',
  },
}

/** Encadré « État du service » : intitulé et valeur (le service concerné est la plateforme entière). */
const BOX: Record<Exclude<ServiceState, 'checking'>, [string, string]> = {
  maintenance: ['Service concerné', 'CAMPUS CONNECT · maintenance'],
  outage: ['Service concerné', 'CAMPUS CONNECT · indisponible'],
  offline: ['État du réseau', 'Connexion non disponible'],
  failed: ['État du service', 'CAMPUS CONNECT · indisponible'],
  restored: ['Service concerné', 'CAMPUS CONNECT · disponible'],
}

const DATE_TIME = new Intl.DateTimeFormat('fr-FR', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
})

/** Chemin interne uniquement (pas de redirection ouverte vers un autre site). */
function safeReturn(value: string | null): string {
  return value &&
    value.startsWith('/') &&
    !value.startsWith('//') &&
    !value.startsWith('/maintenance')
    ? value
    : '/'
}

function initialState(value: string | null): ServiceState {
  return value === 'maintenance' || value === 'offline' ? value : 'outage'
}

/**
 * ACC-15 Maintenance, réseau et reprise — Web (Figma 54659:13390). Route
 * /maintenance?motif=maintenance|outage|offline&retour=… ; atteinte par toute réponse 503 de l'API
 * (intercepteur HTTP). « Réessayer » lance une seule vérification (`GET /health`), sans boucle
 * automatique ; la reprise ramène à la page d'origine. États « cached » et « pending » non réalisés :
 * aucune donnée locale ni file d'opérations côté client (KNOWN_ISSUES §J).
 */
export function ServiceUnavailablePage() {
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const retour = safeReturn(params.get('retour'))
  const [state, setState] = useState<ServiceState>(() => initialState(params.get('motif')))
  const [checkedAt, setCheckedAt] = useState(() => new Date())
  const controller = useRef<AbortController | null>(null)
  const content = CONTENT[state]

  useEffect(() => {
    document.title = `${content.title} · CAMPUS CONNECT`
  }, [content.title])

  useEffect(() => () => controller.current?.abort(), [])

  async function retry() {
    if (state === 'checking') return
    setState('checking')
    controller.current = new AbortController()
    let next: ServiceState
    try {
      await fetchHealth(controller.current.signal)
      next = 'restored'
    } catch (error) {
      if (controller.current.signal.aborted) return
      const code =
        error instanceof AxiosError
          ? (error.response?.data as { error?: { code?: string } } | undefined)?.error?.code
          : undefined
      next =
        error instanceof AxiosError && !error.response
          ? 'offline'
          : code === 'MAINTENANCE'
            ? 'maintenance'
            : 'failed'
    }
    setCheckedAt(new Date())
    setState(next)
  }

  const help = (
    <Link className={state === 'checking' ? styles.link : styles.secondary} to={authRoutes.help}>
      Aide
    </Link>
  )

  return (
    <StatusPage
      variant="service"
      picto={content.picto}
      marker={content.marker}
      markerTone={state === 'restored' ? 'success' : 'brand'}
      title={content.title}
      description={content.description}
      progress={
        state === 'checking' ? (
          <div className={styles.progress}>
            <span
              className={styles.progressTrack}
              role="progressbar"
              aria-label="Vérification du service"
            >
              <span className={styles.progressSignal} />
            </span>
            <p className={styles.progressText} aria-live="polite">
              Une seule tentative est en cours.
            </p>
          </div>
        ) : undefined
      }
      box={
        state === 'checking' ? undefined : (
          <div className={styles.serviceBox} aria-live="polite">
            <p className={styles.serviceLabel}>{BOX[state][0]}</p>
            <p className={styles.serviceValue}>{BOX[state][1]}</p>
            <p className={styles.serviceRefresh}>
              Dernière actualisation · {DATE_TIME.format(checkedAt)}
            </p>
          </div>
        )
      }
      actions={
        <>
          {state === 'checking' ? null : state === 'restored' ? (
            <button
              type="button"
              className={styles.button}
              onClick={() => navigate(retour, { replace: true })}
            >
              Revenir à ma page
            </button>
          ) : (
            <button type="button" className={styles.button} onClick={retry}>
              Réessayer
            </button>
          )}
          {help}
        </>
      }
      footer="CAMPUS CONNECT · Disponibilité des services"
    />
  )
}
