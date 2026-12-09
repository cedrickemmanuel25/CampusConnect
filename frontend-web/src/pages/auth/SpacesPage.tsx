import { useEffect, useRef, useState, type ReactNode } from 'react'
import { useNavigate } from 'react-router'
import seal from '@/assets/illustrations/acc-03-sceau-securite.svg'
import emptyIllustration from '@/assets/illustrations/acc-06-aucun-espace.svg'
import errorIllustration from '@/assets/illustrations/acc-06-controle-interrompu.svg'
import { authRoutes } from '@/components/navigation/authRoutes'
import {
  accountName,
  listContexts,
  logout,
  me,
  selectContext,
  type AuthContext,
} from '@/services/api/auth'
import { listMyRequests } from '@/services/api/membership'
import { toApiError } from '@/services/http/client'
import { toSpaceView, type SpaceView } from './spaces'
import { CardLogo, PrimaryButton, ProgressTrack, TextAction } from './ui'
import styles from './SpacesPage.module.css'

type Phase =
  | 'checking'
  | 'choose'
  | 'loading'
  | 'single'
  | 'ready'
  | 'error'
  | 'offline'
  | 'empty'
  | 'eligible'

/**
 * ACC-06 Choix de l'établissement et du rôle — Web (Figma 69:4589, états 69:4676).
 * Liste serveur des habilitations actives pour le canal Web ; choix explicite s'il y a plusieurs espaces,
 * ouverture directe après contrôle s'il n'y en a qu'un. Autorisation expirée : la liste est actualisée.
 * Aucun tableau de bord n'est encore maquetté : l'état « Votre espace est prêt » est la destination finale.
 */
export function SpacesPage() {
  const navigate = useNavigate()
  const [phase, setPhase] = useState<Phase>('checking')
  const [account, setAccount] = useState('')
  const [spaces, setSpaces] = useState<SpaceView[]>([])
  const [selected, setSelected] = useState<string | null>(null)
  const [active, setActive] = useState<SpaceView | null>(null)
  const [revoked, setRevoked] = useState(false)
  const [reloadKey, setReloadKey] = useState(0)
  const retry = useRef<() => void>(() => undefined)
  // Réponse réseau tardive : seule la dernière requête est prise en compte.
  const sequence = useRef(0)

  /** Recharge la liste des espaces autorisés (déclenché depuis un gestionnaire d'événement). */
  function reload() {
    setPhase('checking')
    setSelected(null)
    setReloadKey((k) => k + 1)
  }

  function fail(error: unknown, again: () => void) {
    const err = toApiError(error)
    if (err.kind === 'unauthenticated') {
      navigate(authRoutes.login, { replace: true })
      return
    }
    retry.current = again
    setPhase(err.kind === 'network' ? 'offline' : 'error')
  }

  async function open(space: SpaceView, single: boolean) {
    const ticket = ++sequence.current
    setPhase(single ? 'single' : 'loading')
    try {
      await selectContext(space.id)
      if (ticket !== sequence.current) return
      setActive(space)
      setPhase('ready')
    } catch (error) {
      if (ticket !== sequence.current) return
      const err = toApiError(error)
      if (err.kind === 'forbidden' || err.kind === 'validation') {
        // L'habilitation n'est plus valable : la liste est actualisée et l'écart signalé.
        setRevoked(true)
        reload()
        return
      }
      fail(error, () => void open(space, single))
    }
  }

  // Chargement (et rechargement) de la liste serveur des habilitations actives pour le canal Web.
  useEffect(() => {
    document.title = 'Choisissez votre espace · CAMPUS CONNECT'
    const ticket = ++sequence.current
    Promise.all([me(), listContexts()])
      .then(async ([profile, list]) => {
        if (ticket !== sequence.current) return
        setAccount(accountName(profile.account))
        const views = list.contexts.map((c: AuthContext) => toSpaceView(c))
        setSpaces(views)
        if (views.length === 0) {
          // Aucun espace : rattachement étudiant possible (état « eligible », 69:5752), sauf rattachement
          // suspendu (état « empty »). Une demande en cours est reprise par ACC-07 → ACC-08.
          const requests = await listMyRequests().catch(() => [])
          if (ticket !== sequence.current) return
          setPhase(requests.some((r) => r.status === 'suspended') ? 'empty' : 'eligible')
        } else if (views.length > 1) setPhase('choose')
        else {
          // Un seul espace : ouverture directe après contrôle du serveur.
          setPhase('single')
          try {
            await selectContext(views[0].id)
            if (ticket !== sequence.current) return
            setActive(views[0])
            setPhase('ready')
          } catch (error) {
            if (ticket !== sequence.current) return
            const err = toApiError(error)
            if (err.kind === 'unauthenticated') navigate(authRoutes.login, { replace: true })
            else {
              retry.current = () => {
                setPhase('checking')
                setReloadKey((k) => k + 1)
              }
              setPhase(err.kind === 'network' ? 'offline' : 'error')
            }
          }
        }
      })
      .catch((error: unknown) => {
        if (ticket !== sequence.current) return
        const err = toApiError(error)
        if (err.kind === 'unauthenticated') {
          navigate(authRoutes.login, { replace: true })
          return
        }
        retry.current = () => {
          setPhase('checking')
          setReloadKey((k) => k + 1)
        }
        setPhase(err.kind === 'network' ? 'offline' : 'error')
      })
  }, [reloadKey, navigate])

  async function backToLogin() {
    sequence.current++
    try {
      await logout()
    } catch {
      /* La session est peut-être déjà fermée : on revient quand même à la connexion. */
    }
    navigate(authRoutes.login, { replace: true })
  }

  const chosen = spaces.find((s) => s.id === selected) ?? null

  let title = 'Choisissez votre espace'
  let intro = revoked
    ? 'Une autorisation a expiré. La liste a été actualisée.'
    : 'Sélectionnez un établissement et un rôle autorisés.'
  let body: ReactNode = null

  switch (phase) {
    case 'checking':
      title = 'Vérification des accès'
      intro = 'Vos accès sont contrôlés par CAMPUS CONNECT.'
      body = (
        <Panel>
          <span className={styles.halo} aria-hidden="true">
            …
          </span>
          <p className={styles.panelMarker}>CONTRÔLE EN COURS</p>
          <p className={styles.panelText}>Chargement de vos espaces autorisés.</p>
          <span className={styles.track}>
            <ProgressTrack label="Chargement de vos espaces autorisés" accent={false} />
          </span>
        </Panel>
      )
      break
    case 'loading':
    case 'single':
      title = 'Ouverture de votre espace'
      intro = 'Vos accès sont contrôlés par CAMPUS CONNECT.'
      body = (
        <Panel>
          <span className={styles.halo} aria-hidden="true">
            …
          </span>
          <p className={styles.panelMarker}>CONTRÔLE EN COURS</p>
          <p className={styles.panelText}>
            {phase === 'single'
              ? 'Un seul espace est autorisé. Nous vérifions vos droits avant de l’ouvrir.'
              : 'Nous vérifions les habilitations et préparons le contexte.'}
          </p>
          <span className={styles.track}>
            <ProgressTrack label="Ouverture de votre espace" accent={false} />
          </span>
        </Panel>
      )
      break
    case 'ready':
      title = 'Votre espace est prêt'
      intro = 'Vos accès sont contrôlés par CAMPUS CONNECT.'
      body = active ? (
        <Panel>
          <span className={styles.readyPhoto}>
            <img src={active.photo} alt="" width={480} height={358} />
            <img className={styles.readySeal} src={seal} alt="" width={50} height={50} />
          </span>
          <p className={styles.panelMarker}>ACCÈS AUTORISÉ</p>
          <p className={styles.panelText}>
            {active.organization} · {active.role}
            {active.perimeter ? (
              <>
                <br />
                {active.perimeter}
              </>
            ) : null}
          </p>
          {spaces.length > 1 ? (
            <PrimaryButton
              type="button"
              className={styles.panelButton}
              onClick={() => setPhase('choose')}
            >
              Revenir aux espaces
            </PrimaryButton>
          ) : null}
        </Panel>
      ) : null
      break
    case 'error':
      title = 'Vérification impossible'
      intro = 'Vos accès sont contrôlés par CAMPUS CONNECT.'
      body = (
        <Panel>
          <img
            className={styles.illustration}
            src={errorIllustration}
            alt=""
            width={304}
            height={209}
          />
          <p className={[styles.panelMarker, styles.markerWarning].join(' ')}>
            CONTRÔLE INTERROMPU
          </p>
          <p className={styles.panelText}>
            Vos droits n’ont pas pu être contrôlés. Aucun nouvel espace n’est ouvert.
          </p>
          <PrimaryButton
            type="button"
            className={styles.panelButton}
            onClick={() => retry.current()}
          >
            Réessayer
          </PrimaryButton>
        </Panel>
      )
      break
    case 'offline':
      title = 'Connexion indisponible'
      intro = 'Vos accès sont contrôlés par CAMPUS CONNECT.'
      body = (
        <Panel>
          <span className={[styles.halo, styles.haloInfo].join(' ')} aria-hidden="true">
            !
          </span>
          <p className={styles.panelMarker}>INFORMATION</p>
          <p className={styles.panelText}>Vérifiez votre connexion Internet puis réessayez.</p>
          <PrimaryButton
            type="button"
            className={styles.panelButton}
            onClick={() => retry.current()}
          >
            Réessayer
          </PrimaryButton>
        </Panel>
      )
      break
    case 'eligible':
      title = 'Rejoindre votre établissement'
      intro = 'Vos accès sont contrôlés par CAMPUS CONNECT.'
      body = (
        <Panel>
          <span className={[styles.halo, styles.haloInfo].join(' ')} aria-hidden="true">
            !
          </span>
          <p className={styles.panelMarker}>INFORMATION</p>
          <p className={styles.panelText}>
            Aucun rattachement actif. Vous pouvez demander à rejoindre votre établissement.
          </p>
          <PrimaryButton
            type="button"
            className={styles.panelButton}
            onClick={() => navigate(authRoutes.join)}
          >
            Demander un rattachement
          </PrimaryButton>
        </Panel>
      )
      break
    case 'empty':
      title = 'Aucun espace disponible'
      intro = 'Vos accès sont contrôlés par CAMPUS CONNECT.'
      body = (
        <Panel>
          <img
            className={styles.illustration}
            src={emptyIllustration}
            alt=""
            width={304}
            height={209}
          />
          <p className={styles.panelMarker}>AUCUNE HABILITATION</p>
          <p className={styles.panelText}>
            Aucune habilitation active sur ce canal. Contactez votre établissement.
          </p>
          <PrimaryButton type="button" className={styles.panelButton} onClick={reload}>
            Actualiser mes accès
          </PrimaryButton>
        </Panel>
      )
      break
    case 'choose':
      body = (
        <>
          <div className={styles.grid} role="radiogroup" aria-labelledby="espaces-titre">
            {spaces.map((space) => {
              const isSelected = space.id === selected
              return (
                <label
                  key={space.id}
                  className={[styles.space, isSelected && styles.spaceSelected]
                    .filter(Boolean)
                    .join(' ')}
                >
                  <input
                    type="radio"
                    name="espace"
                    value={space.id}
                    checked={isSelected}
                    onChange={() => {
                      setSelected(space.id)
                      setRevoked(false)
                    }}
                    className={styles.radioInput}
                  />
                  <span className={styles.spacePhoto}>
                    <img src={space.photo} alt="" width={480} height={358} loading="lazy" />
                    <span className={styles.radio} aria-hidden="true" />
                  </span>
                  <span className={styles.spaceRole}>{space.role}</span>
                  <span className={styles.spaceOrganization}>{space.organization}</span>
                  {space.perimeter ? (
                    <span className={styles.spacePerimeter}>{space.perimeter}</span>
                  ) : null}
                </label>
              )
            })}
          </div>
          <PrimaryButton
            type="button"
            className={styles.continue}
            disabled={!chosen}
            onClick={() => chosen && void open(chosen, false)}
          >
            Continuer
          </PrimaryButton>
        </>
      )
      break
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <CardLogo compact />
        {account ? <p className={styles.account}>{account}</p> : null}
      </header>
      <div className={styles.content}>
        <p className={styles.marker}>
          <span className={styles.markerBar} aria-hidden="true" />
          VOS ESPACES
        </p>
        <h1 id="espaces-titre" className={styles.title}>
          {title}
        </h1>
        <p className={styles.intro} role={revoked && phase === 'choose' ? 'status' : undefined}>
          {intro}
        </p>
        <div aria-live="polite" className={styles.body}>
          {body}
        </div>
        <TextAction onClick={() => void backToLogin()}>Retour à la connexion</TextAction>
      </div>
    </div>
  )
}

function Panel({ children }: { children: ReactNode }) {
  return <div className={styles.panel}>{children}</div>
}
