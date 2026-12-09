import { useCallback, useEffect, useId, useRef, useState } from 'react'
import { useNavigate } from 'react-router'
import alertIcon from '@/assets/account/panneau-session-alerte.svg'
import sheetIcon from '@/assets/account/panneau-session.svg'
import backIcon from '@/assets/account/retour.svg'
import shieldIcon from '@/assets/account/icone-bouclier.svg'
import mobileIcon from '@/assets/account/session-mobile.svg'
import desktopIcon from '@/assets/account/session-ordinateur.svg'
import checkIcon from '@/assets/account/icone-valide.svg'
import { accountRoutes } from '@/components/navigation/accountRoutes'
import { authRoutes } from '@/components/navigation/authRoutes'
import {
  formatActivity,
  listSessions,
  revokeSession,
  sessionName,
  type AccountSession,
} from '@/services/api/account'
import { logout } from '@/services/api/auth'
import { setReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import s from './SessionsPage.module.css'

type Sheet = {
  icon: 'session' | 'alert'
  title: string
  text: string
  action: string
  tone: 'danger' | 'primary'
  onAction: () => void | Promise<void>
  /** Lien « Annuler » sous l'action (absent quand la seule issue est la connexion). */
  cancel: boolean
}

/**
 * ACC-10 Appareils et sessions, Web (maquettes 134:15833, 7782:10285, 7782:10322, 7782:10359 et
 * overlays 7781:10216 → 10274) : liste, révocation individuelle, déconnexion de cet appareil,
 * déconnexion globale (aucune route globale côté serveur : KNOWN_ISSUES §H5).
 */
export function SessionsPage() {
  const navigate = useNavigate()
  const [sessions, setSessions] = useState<AccountSession[] | null>(null)
  const [phase, setPhase] = useState<'loading' | 'ready' | 'offline'>('loading')
  const [revoked, setRevoked] = useState(false)
  const [sheet, setSheet] = useState<Sheet | null>(null)
  const [busy, setBusy] = useState(false)

  // Session perdue : avant le premier affichage, simple connexion ; ensuite ACC-14 « Votre accès a expiré ».
  const shown = useRef(false)
  const sessionLost = useCallback(() => {
    setReturnTo(accountRoutes.sessions)
    navigate(shown.current ? authRoutes.accessUnavailable('expired') : authRoutes.login, {
      replace: true,
    })
  }, [navigate])

  const fetchSessions = useCallback(
    (alive: () => boolean) =>
      listSessions()
        .then((items) => {
          if (!alive()) return
          // Session actuelle en tête, puis activité la plus récente.
          items.sort(
            (a, b) =>
              Number(b.current) - Number(a.current) ||
              (b.last_activity_at ?? '').localeCompare(a.last_activity_at ?? ''),
          )
          setSessions(items)
          setPhase('ready')
          shown.current = true
        })
        .catch((error: unknown) => {
          if (!alive()) return
          if (toApiError(error).kind === 'unauthenticated') sessionLost()
          else setPhase('offline')
        }),
    [sessionLost],
  )

  useEffect(() => {
    document.title = 'Appareils et sessions · CAMPUS CONNECT'
    let alive = true
    void fetchSessions(() => alive)
    return () => {
      alive = false
    }
  }, [fetchSessions])

  function retry() {
    setPhase('loading')
    void fetchSessions(() => true)
  }

  const others = sessions?.filter((x) => !x.current) ?? []

  function failure(title: string, text: string, toLogin: boolean): Sheet {
    return {
      icon: 'alert',
      title,
      text,
      action: toLogin ? 'Revenir à la connexion' : 'Revenir à la liste',
      tone: 'primary',
      onAction: toLogin
        ? () => navigate(authRoutes.login, { replace: true })
        : () => setSheet(null),
      cancel: !toLogin,
    }
  }

  const revokeFailed = failure(
    'Révocation non confirmée',
    'La connexion au serveur a échoué. La session distante peut rester active. Réessayez après rétablissement du réseau.',
    false,
  )

  function askRevoke(session: AccountSession) {
    setSheet({
      icon: 'session',
      title: 'Révoquer cette session ?',
      text: `La session sur ${sessionName(session)} sera fermée. Cet appareil devra se reconnecter.`,
      action: 'Révoquer la session',
      tone: 'danger',
      cancel: true,
      onAction: async () => {
        try {
          await revokeSession(session.id)
          setSessions((list) => list?.filter((x) => x.id !== session.id) ?? null)
          setRevoked(true)
          setSheet(null)
        } catch (error) {
          if (toApiError(error).kind === 'unauthenticated') return sessionLost()
          setSheet(revokeFailed)
        }
      },
    })
  }

  /** Fermeture de la session Web actuelle ; une session déjà close côté serveur suffit. */
  async function closeCurrent(): Promise<boolean> {
    try {
      await logout()
      return true
    } catch (error) {
      return toApiError(error).kind === 'unauthenticated'
    }
  }

  function askCurrent() {
    setSheet({
      icon: 'session',
      title: 'Déconnecter cet appareil ?',
      text: 'Votre session actuelle sera fermée et les secrets locaux seront effacés.',
      action: 'Se déconnecter',
      tone: 'danger',
      cancel: true,
      onAction: async () => {
        if (await closeCurrent()) navigate(authRoutes.login, { replace: true })
        else setSheet(revokeFailed)
      },
    })
  }

  function askGlobal() {
    setSheet({
      icon: 'session',
      title: 'Déconnecter toutes les sessions ?',
      text: 'Toutes vos sessions, y compris celle-ci, seront révoquées. Vous devrez vous reconnecter.',
      action: 'Déconnecter toutes les sessions',
      tone: 'danger',
      cancel: true,
      onAction: async () => {
        // Aucune route de révocation globale : chaque session distante, puis la session actuelle.
        let remoteConfirmed = true
        for (const other of others) {
          try {
            await revokeSession(other.id)
          } catch {
            remoteConfirmed = false
          }
        }
        if (!(await closeCurrent())) {
          setSheet(revokeFailed)
          return
        }
        if (remoteConfirmed) {
          navigate(authRoutes.login, { replace: true })
          return
        }
        setSheet(
          failure(
            'Déconnexion locale uniquement',
            'Les secrets locaux sont effacés. La révocation distante a échoué ; une autre session peut encore être valide.',
            true,
          ),
        )
      },
    })
  }

  async function runAction() {
    if (!sheet) return
    setBusy(true)
    try {
      await sheet.onAction()
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className={s.page}>
      <div className={s.inner}>
        <button type="button" className={s.back} onClick={() => navigate(accountRoutes.security)}>
          <img src={backIcon} width={22} height={22} alt="" />
          <span>Retour à la sécurité</span>
        </button>
        <p className={s.crumbs}>Mon compte / Sécurité / Appareils et sessions</p>
        <h1 className={s.title}>Appareils et sessions</h1>
        <span className={s.mark} aria-hidden="true" />
        <p className={s.lead}>
          Consultez les connexions à votre compte et révoquez les sessions que vous ne reconnaissez
          pas.
        </p>

        <h2 className={s.listTitle}>Sessions actives</h2>
        <div className={s.listArea}>
          {sessions ? (
            <>
              <ul className={s.list}>
                {sessions.map((session) => (
                  <li className={s.row} key={session.id}>
                    <img
                      src={session.kind === 'native' ? mobileIcon : desktopIcon}
                      width={44}
                      height={44}
                      alt=""
                    />
                    <div>
                      <h3>{sessionName(session)}</h3>
                      <p className={s.activity}>
                        Dernière activité :{' '}
                        {formatActivity(session.last_activity_at, session.current)}
                      </p>
                      <p className={s.context}>
                        {session.kind === 'web' ? 'Plateforme Web' : 'Application mobile'}
                      </p>
                    </div>
                    <div className={s.rowSide}>
                      {session.current ? (
                        <>
                          <span className={s.badge}>Session actuelle</span>
                          <button
                            type="button"
                            className={`${s.button} ${s.secondary}`}
                            onClick={askCurrent}
                          >
                            Se déconnecter
                          </button>
                        </>
                      ) : (
                        <button
                          type="button"
                          className={`${s.button} ${s.revoke}`}
                          onClick={() => askRevoke(session)}
                          aria-label={`Révoquer la session ${sessionName(session)}`}
                        >
                          Révoquer
                        </button>
                      )}
                    </div>
                  </li>
                ))}
              </ul>
              {others.length === 0 && (
                <div className={s.alone}>
                  <img src={shieldIcon} width={24} height={24} alt="" />
                  <div>
                    <strong>Aucune autre session active</strong>
                    <span>Seul cet appareil reste connecté.</span>
                  </div>
                </div>
              )}
              {revoked && (
                <div className={s.success} role="status">
                  <img src={checkIcon} width={22} height={22} alt="" />
                  Session révoquée.
                </div>
              )}
            </>
          ) : phase === 'offline' ? (
            <>
              <p className={s.status} role="alert">
                Connexion indisponible. Vérifiez votre connexion, puis réessayez.
              </p>
              <button
                type="button"
                className={`${s.button} ${s.secondary} ${s.retry}`}
                onClick={retry}
              >
                Réessayer
              </button>
            </>
          ) : (
            <p className={s.status} role="status">
              Chargement des sessions…
            </p>
          )}
        </div>

        <section className={s.global} aria-labelledby="sessions-global">
          <div>
            <h2 id="sessions-global">Déconnexion globale</h2>
            <p>
              Ferme toutes vos sessions, y compris celle de cet appareil. Vous devrez vous
              reconnecter.
            </p>
          </div>
          <button
            type="button"
            className={`${s.button} ${s.revoke} ${s.globalButton}`}
            onClick={askGlobal}
            disabled={!sessions}
          >
            Déconnecter toutes les sessions
          </button>
        </section>
      </div>

      {sheet && (
        <SessionSheet
          sheet={sheet}
          busy={busy}
          onAction={() => void runAction()}
          onClose={() => setSheet(null)}
        />
      )}
    </main>
  )
}

/** Overlay 560 × 320 centré (overlays natifs de la maquette, sans voile). */
function SessionSheet({
  sheet,
  busy,
  onAction,
  onClose,
}: {
  sheet: Sheet
  busy: boolean
  onAction: () => void
  onClose: () => void
}) {
  const titleId = useId()
  const textId = useId()
  const ref = useRef<HTMLDivElement>(null)

  useEffect(() => {
    const opener = document.activeElement as HTMLElement | null
    ref.current?.querySelector<HTMLElement>('button')?.focus()
    return () => opener?.focus?.()
  }, [sheet.title])

  useEffect(() => {
    function onKey(event: KeyboardEvent) {
      if (event.key === 'Escape' && sheet.cancel && !busy) onClose()
      if (event.key !== 'Tab' || !ref.current) return
      const items = [...ref.current.querySelectorAll<HTMLElement>('button:not(:disabled)')]
      if (items.length === 0) return
      const first = items[0]
      const last = items[items.length - 1]
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
      }
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [sheet.cancel, busy, onClose])

  return (
    <div className={s.layer}>
      <div
        ref={ref}
        className={s.sheet}
        role="alertdialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={textId}
      >
        <img src={sheet.icon === 'alert' ? alertIcon : sheetIcon} width={48} height={48} alt="" />
        <h2 id={titleId}>{sheet.title}</h2>
        <p id={textId}>{sheet.text}</p>
        <button
          type="button"
          className={`${s.button} ${s.sheetAction} ${sheet.tone === 'danger' ? s.sheetDanger : s.sheetPrimary}`}
          onClick={onAction}
          disabled={busy}
          aria-busy={busy || undefined}
        >
          {sheet.action}
        </button>
        {sheet.cancel && (
          <button type="button" className={s.sheetLink} onClick={onClose} disabled={busy}>
            Annuler
          </button>
        )}
      </div>
    </div>
  )
}
