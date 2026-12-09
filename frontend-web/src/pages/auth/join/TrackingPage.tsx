import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react'
import { useNavigate, useParams } from 'react-router'
import seal from '@/assets/illustrations/acc-03-sceau-securite.svg'
import interrupted from '@/assets/illustrations/acc-06-controle-interrompu.svg'
import submittedVisual from '@/assets/illustrations/acc-07-dossier-transmis.svg'
import { authRoutes } from '@/components/navigation/authRoutes'
import { listContexts } from '@/services/api/auth'
import { listMyRequests, type MembershipRequest } from '@/services/api/membership'
import { setReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import { PrimaryButton, TextAction } from '../ui'
import { JoinShell } from './JoinShell'
import styles from './TrackingPage.module.css'

type Phase =
  | 'loading'
  | 'ready'
  | 'refreshing'
  | 'updated'
  | 'checking'
  | 'accessError'
  | 'offline'
  | 'unavailable'

const dateFormat = new Intl.DateTimeFormat('fr-FR', {
  day: '2-digit',
  month: 'short',
  year: 'numeric',
})
const shortDate = new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: 'short' })
const timeFormat = new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' })

/** « 04 déc. 2026 · 09:42 » (maquette ACC-08). */
function stamp(iso: string | null): string {
  if (!iso) return ''
  const date = new Date(iso)
  return `${dateFormat.format(date)} · ${timeFormat.format(date)}`
}

/**
 * ACC-08 · Suivi du rattachement (F-AUTH-01), Web — Figma 99:8820 et états 99:8914.
 *
 * Référence et établissement au-dessus d'une chronologie simple, puis l'encadré « À présent ».
 * Données : GET /auth/membership-requests (route secondaire, KNOWN_ISSUES §G2) ; aucune donnée du
 * dossier scolaire. Un échec réseau n'est jamais présenté comme un refus. Accepté → ACC-06.
 */
export function TrackingPage() {
  const navigate = useNavigate()
  const { id } = useParams()
  const [phase, setPhase] = useState<Phase>('loading')
  const [request, setRequest] = useState<MembershipRequest | null>(null)
  const [checkedAt, setCheckedAt] = useState<Date | null>(null)
  const seq = useRef(0)

  // Applique la réponse de l'API (ignorée si un chargement plus récent est parti entre-temps).
  const settle = useCallback(
    (current: number, refresh: boolean) =>
      listMyRequests()
        .then((items) => {
          if (current !== seq.current) return
          const found = items.find((item) => String(item.request_id) === id)
          if (!found) {
            navigate(authRoutes.join, { replace: true })
            return
          }
          setRequest(found)
          if (found.status === 'suspended') {
            setPhase('unavailable')
            return
          }
          setCheckedAt(new Date())
          setPhase(refresh && found.status === 'pending' ? 'updated' : 'ready')
        })
        .catch((error: unknown) => {
          if (current !== seq.current) return
          const err = toApiError(error)
          if (err.kind === 'unauthenticated') {
            setReturnTo(authRoutes.joinTracking(Number(id)))
            navigate(authRoutes.login, { replace: true, state: { notice: 'join' } })
            return
          }
          setPhase(err.kind === 'network' ? 'offline' : 'unavailable')
        }),
    [id, navigate],
  )

  function load(refresh: boolean) {
    setPhase(refresh ? 'refreshing' : 'loading')
    void settle(++seq.current, refresh)
  }

  useEffect(() => {
    document.title = 'Suivi du rattachement · CAMPUS CONNECT'
    const counter = seq
    void settle(++counter.current, false)
    // Une réponse arrivée après le départ de l'écran est ignorée.
    return () => {
      counter.current++
    }
  }, [settle])

  async function openSpace() {
    setPhase('checking')
    try {
      const { contexts } = await listContexts()
      if (contexts.length > 0) navigate(authRoutes.spaces)
      else setPhase('accessError')
    } catch {
      setPhase('accessError')
    }
  }

  const help = (
    <TextAction onClick={() => navigate(authRoutes.joinHelp)}>Aide et assistance</TextAction>
  )

  if (phase === 'offline' || phase === 'unavailable') {
    return (
      <JoinShell
        marker="MON RATTACHEMENT"
        title="Suivi du rattachement"
        actions={
          <>
            <PrimaryButton type="button" onClick={() => load(request !== null)}>
              Réessayer
            </PrimaryButton>
            {help}
          </>
        }
      >
        <div className={styles.state}>
          <img src={interrupted} alt="" width={280} height={193} className={styles.stateVisual} />
          <p className={styles.stateTitle}>
            {phase === 'offline' ? 'Connexion indisponible' : 'Suivi indisponible'}
          </p>
          <p className={styles.stateText}>
            {phase === 'offline'
              ? 'Votre statut n’a pas pu être actualisé. Vérifiez votre connexion Internet, puis réessayez.'
              : 'Le statut de votre demande ne peut pas être consulté pour le moment. Aucun refus n’est confirmé.'}
          </p>
        </div>
      </JoinShell>
    )
  }

  const status = request?.status
  const busy = phase === 'loading' || phase === 'refreshing' || phase === 'checking'

  let now = 'Nous vérifions le dernier statut de votre demande.'
  let visual = { src: submittedVisual, width: 77, height: 46 }
  let primary = (
    <PrimaryButton type="button" busy={busy} disabled={busy} onClick={() => load(true)}>
      {busy ? 'Actualisation…' : 'Actualiser le statut'}
    </PrimaryButton>
  )
  let secondary: ReactNode = help

  if (status === 'pending' && phase === 'ready') {
    now = 'La scolarité examine votre demande. Aucune action n’est nécessaire pour le moment.'
  } else if (status === 'pending' && phase === 'updated' && checkedAt) {
    now = `Statut vérifié le ${shortDate.format(checkedAt)} à ${timeFormat.format(checkedAt)}. Votre demande reste en attente.`
  } else if (status === 'refused') {
    now = `Motif : ${request?.reason ?? ''}`
    visual = { src: interrupted, width: 77, height: 53 }
    primary = (
      <PrimaryButton type="button" onClick={() => navigate(authRoutes.joinHelp)}>
        Consulter l’aide
      </PrimaryButton>
    )
    secondary = null
  } else if (status === 'active') {
    visual =
      phase === 'accessError'
        ? { src: interrupted, width: 77, height: 53 }
        : { src: seal, width: 56, height: 56 }
    now =
      phase === 'checking'
        ? 'Vérification des droits d’accès en cours. Aucun espace n’est encore ouvert.'
        : phase === 'accessError'
          ? 'Le contrôle des habilitations a échoué. Votre rattachement reste actif, mais aucun accès n’est ouvert.'
          : 'Votre rattachement est actif. Vos habilitations seront vérifiées avant l’ouverture de l’espace.'
    primary = (
      <PrimaryButton type="button" busy={busy} disabled={busy} onClick={openSpace}>
        {phase === 'checking'
          ? 'Vérification…'
          : phase === 'accessError'
            ? 'Réessayer'
            : 'Ouvrir mon espace'}
      </PrimaryButton>
    )
    if (phase === 'checking') secondary = null
  }

  const badge =
    status === 'refused'
      ? { label: 'Refusé', tone: styles.badgeRefused }
      : status === 'active'
        ? { label: 'Actif', tone: styles.badgeActive }
        : { label: 'En attente', tone: styles.badgePending }

  const events =
    status === 'refused'
      ? [
          {
            label: 'Demande transmise',
            date: stamp(request?.requested_at ?? null),
            tone: styles.done,
          },
          {
            label: 'Rattachement refusé',
            date: stamp(request?.decided_at ?? null),
            tone: styles.refused,
          },
        ]
      : status === 'active'
        ? [
            {
              label: 'Demande transmise',
              date: stamp(request?.requested_at ?? null),
              tone: styles.done,
            },
            {
              label: 'Rattachement activé',
              date: stamp(request?.decided_at ?? null),
              tone: styles.active,
            },
          ]
        : [
            {
              label: 'Demande transmise',
              date: stamp(request?.requested_at ?? null),
              tone: styles.done,
            },
            {
              label: 'En attente de décision',
              date: stamp(request?.requested_at ?? null),
              tone: styles.current,
            },
            { label: 'Décision de la scolarité', date: 'Non prononcée', tone: styles.idle },
          ]

  return (
    <JoinShell
      layout="flow"
      marker="MON RATTACHEMENT"
      title="Suivi du rattachement"
      actions={
        <>
          {primary}
          {secondary}
        </>
      }
    >
      {request ? (
        <>
          <div className={styles.card}>
            <p className={styles.refLabel}>Référence de la demande</p>
            <p className={styles.ref}>{request.reference}</p>
            <p className={[styles.badge, badge.tone].join(' ')}>{badge.label}</p>
            <p className={styles.institution}>{request.institution.name}</p>
            <p className={styles.updated}>Mis à jour le {stamp(request.updated_at)}</p>
          </div>
          <h2 className={styles.historyTitle}>Historique de la demande</h2>
          <ol className={styles.timeline}>
            {events.map((event) => (
              <li key={event.label} className={[styles.event, event.tone].join(' ')}>
                <span className={styles.ring} aria-hidden="true" />
                <span className={styles.eventLabel}>{event.label}</span>
                <span className={styles.eventDate}>{event.date}</span>
              </li>
            ))}
          </ol>
        </>
      ) : null}
      <div className={styles.now} role="status">
        <p className={styles.nowMarker}>À présent</p>
        <p className={styles.nowText}>{now}</p>
        <img
          src={visual.src}
          alt=""
          width={visual.width}
          height={visual.height}
          className={styles.nowVisual}
        />
      </div>
    </JoinShell>
  )
}
