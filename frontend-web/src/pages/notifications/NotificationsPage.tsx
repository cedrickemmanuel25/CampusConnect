import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import upToDate from '@/assets/notifications/a-jour.svg'
import shieldIcon from '@/assets/notifications/bouclier.svg'
import bellIcon from '@/assets/notifications/cloche.svg'
import bookIcon from '@/assets/notifications/livre.svg'
import messageIcon from '@/assets/notifications/message.svg'
import { accountRoutes } from '@/components/navigation/accountRoutes'
import { authRoutes } from '@/components/navigation/authRoutes'
import {
  describeNotification,
  formatNotificationDate,
  isToday,
  listNotifications,
  markAllNotificationsRead,
  markNotificationRead,
  notificationTarget,
  type AppNotification,
  type NotificationIcon,
} from '@/services/api/notifications'
import { setReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import s from './notifications.module.css'
import { NotificationDialog, NotificationsHeader } from './ui'

const ICONS: Record<NotificationIcon, string> = {
  message: messageIcon,
  book: bookIcon,
  shield: shieldIcon,
  bell: bellIcon,
}

type Phase = 'loading' | 'ready' | 'offline'

/**
 * ACC-13 Notifications, Web (Figma 54632:13352) : onglets Toutes / Non lues, groupes « Aujourd'hui » /
 * « Antérieures », marquer lue, tout marquer comme lu, notifications antérieures (curseur), cible
 * ouverte avec les droits actuels ; « Ressource indisponible » si le droit a été retiré.
 */
export function NotificationsPage() {
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const unreadTab = params.get('filtre') === 'non-lues'
  const [items, setItems] = useState<AppNotification[]>([])
  const [cursor, setCursor] = useState<string | null>(null)
  const [unreadCount, setUnreadCount] = useState(0)
  const [phase, setPhase] = useState<Phase>('loading')
  const [more, setMore] = useState(false)
  const [busy, setBusy] = useState<number | 'all' | null>(null)
  const [failed, setFailed] = useState<number | 'all' | null>(null)
  const [unavailable, setUnavailable] = useState(false)

  // Session perdue : avant le premier affichage, connexion ; ensuite ACC-14 « Votre accès a expiré ».
  const shown = useRef(false)
  const sessionLost = useCallback(() => {
    setReturnTo(accountRoutes.notifications)
    navigate(shown.current ? authRoutes.accessUnavailable('expired') : authRoutes.login, {
      replace: true,
    })
  }, [navigate])

  const load = useCallback(
    (alive: () => boolean) =>
      listNotifications({ unread: unreadTab })
        .then((page) => {
          if (!alive()) return
          setItems(page.items)
          setCursor(page.next_cursor)
          setUnreadCount(page.unread_count)
          setPhase('ready')
          shown.current = true
        })
        .catch((error: unknown) => {
          if (!alive()) return
          if (toApiError(error).kind === 'unauthenticated') sessionLost()
          else setPhase('offline')
        }),
    [unreadTab, sessionLost],
  )

  useEffect(() => {
    document.title = 'Notifications · CAMPUS CONNECT'
    let alive = true
    void load(() => alive)
    return () => {
      alive = false
    }
  }, [load])

  function selectTab(unread: boolean) {
    if (unread === unreadTab) return
    setPhase('loading')
    setFailed(null)
    setParams(unread ? { filtre: 'non-lues' } : {}, { replace: true })
  }

  function retry() {
    setPhase('loading')
    void load(() => true)
  }

  async function loadOlder() {
    if (!cursor || more) return
    setMore(true)
    try {
      const page = await listNotifications({ unread: unreadTab, cursor })
      setItems((current) => [
        ...current,
        ...page.items.filter((n) => !current.some((c) => c.id === n.id)),
      ])
      setCursor(page.next_cursor)
      setUnreadCount(page.unread_count)
    } catch (error) {
      if (toApiError(error).kind === 'unauthenticated') sessionLost()
    } finally {
      setMore(false)
    }
  }

  function applyRead(id: number) {
    const target = items.find((n) => n.id === id)
    if (!target || target.read_at) return
    setUnreadCount((count) => Math.max(0, count - 1))
    setItems((current) =>
      unreadTab
        ? current.filter((n) => n.id !== id)
        : current.map((n) => (n.id === id ? { ...n, read_at: new Date().toISOString() } : n)),
    )
  }

  async function markOne(id: number) {
    setBusy(id)
    setFailed(null)
    try {
      await markNotificationRead(id)
      applyRead(id)
    } catch (error) {
      if (toApiError(error).kind === 'unauthenticated') sessionLost()
      else setFailed(id)
    } finally {
      setBusy(null)
    }
  }

  async function markAll() {
    setBusy('all')
    setFailed(null)
    try {
      await markAllNotificationsRead()
      setUnreadCount(0)
      setItems((current) =>
        unreadTab
          ? []
          : current.map((n) => ({ ...n, read_at: n.read_at ?? new Date().toISOString() })),
      )
      if (unreadTab) setCursor(null)
    } catch (error) {
      if (toApiError(error).kind === 'unauthenticated') sessionLost()
      else setFailed('all')
    } finally {
      setBusy(null)
    }
  }

  function open(n: AppNotification) {
    if (!n.available) {
      setUnavailable(true)
      return
    }
    const to = notificationTarget(n)
    if (!to) return
    if (!n.read_at) void markNotificationRead(n.id).catch(() => undefined)
    navigate(to)
  }

  const today = items.filter((n) => isToday(n.created_at))
  const older = items.filter((n) => !isToday(n.created_at))

  function row(n: AppNotification) {
    const { title, text, icon } = describeNotification(n.kind)
    const clickable = !n.available || notificationTarget(n) !== null
    const content = (
      <>
        <span className={s.tile}>
          <img src={ICONS[icon]} alt="" width={22} height={22} />
        </span>
        <span className={s.rowMain}>
          <span className={s.rowTitle}>{title}</span>
          <span className={s.rowText}>{text}</span>
        </span>
        <span className={s.rowDate}>{formatNotificationDate(n.created_at)}</span>
      </>
    )
    return (
      <li key={n.id} className={s.row}>
        {clickable ? (
          <button type="button" className={s.rowLink} onClick={() => open(n)}>
            {content}
          </button>
        ) : (
          <div className={s.rowLink}>{content}</div>
        )}
        {n.read_at ? (
          <span className={s.read}>Lue</span>
        ) : (
          <>
            <span className={s.dot} aria-label="Non lue" role="img" />
            <button
              type="button"
              className={`${s.action} ${s.markOne}`}
              onClick={() => markOne(n.id)}
              disabled={busy !== null}
              aria-label={`Marquer lue : ${title}`}
            >
              Marquer lue
            </button>
          </>
        )}
        {failed === n.id ? (
          <span className={s.rowError} role="alert">
            Action non enregistrée. Réessayez.
          </span>
        ) : null}
      </li>
    )
  }

  return (
    <div className={s.page}>
      <main className={s.inner}>
        <NotificationsHeader
          back={{ to: accountRoutes.profile, label: 'Retour à mon compte' }}
          title="Notifications"
          lead="Retrouvez les alertes de votre espace."
          aside={
            <Link
              className={`${s.outline} ${s.prefsButton}`}
              to={accountRoutes.notificationPreferences}
            >
              Préférences
            </Link>
          }
        />

        <div className={s.toolbar}>
          <div className={s.tabs} role="tablist" aria-label="Filtre des notifications">
            <button
              type="button"
              role="tab"
              className={s.tab}
              aria-selected={!unreadTab}
              onClick={() => selectTab(false)}
            >
              Toutes
            </button>
            <button
              type="button"
              role="tab"
              className={s.tab}
              aria-selected={unreadTab}
              onClick={() => selectTab(true)}
            >
              {unreadCount > 0 ? `Non lues (${unreadCount})` : 'Non lues'}
            </button>
          </div>
          {phase === 'ready' && unreadCount > 0 ? (
            <button
              type="button"
              className={`${s.action} ${s.markAll}`}
              onClick={markAll}
              disabled={busy !== null}
            >
              Tout marquer comme lu
            </button>
          ) : null}
        </div>
        {failed === 'all' ? (
          <p className={s.formError} role="alert">
            Les notifications n’ont pas pu être marquées comme lues. Réessayez.
          </p>
        ) : null}

        <div className={s.list} aria-busy={phase === 'loading'}>
          {phase === 'loading' ? (
            <p className={s.status}>Chargement des notifications…</p>
          ) : phase === 'offline' ? (
            <div className={s.empty}>
              <p className={s.emptyTitle}>Connexion indisponible</p>
              <p className={s.emptyText}>
                Vos notifications n’ont pas pu être chargées. Réessayez dans un instant.
              </p>
              <button type="button" className={`${s.outline} ${s.seeAll}`} onClick={retry}>
                Réessayer
              </button>
            </div>
          ) : items.length === 0 ? (
            <div className={s.empty}>
              <img src={upToDate} alt="" width={64} height={64} />
              <p className={s.emptyTitle}>
                {unreadTab ? 'Vous êtes à jour' : 'Aucune notification'}
              </p>
              <p className={s.emptyText}>
                {unreadTab ? 'Aucune notification non lue.' : 'Vos alertes apparaîtront ici.'}
              </p>
              {unreadTab ? (
                <button
                  type="button"
                  className={`${s.outline} ${s.seeAll}`}
                  onClick={() => selectTab(false)}
                >
                  Voir toutes les notifications
                </button>
              ) : null}
            </div>
          ) : (
            <>
              {today.length > 0 ? (
                <>
                  <h2 className={s.group}>Aujourd’hui</h2>
                  <ul className={s.rows}>{today.map(row)}</ul>
                </>
              ) : null}
              {older.length > 0 ? (
                <>
                  <h2 className={s.group}>Antérieures</h2>
                  <ul className={s.rows}>{older.map(row)}</ul>
                </>
              ) : null}
            </>
          )}
        </div>

        <div className={s.more}>
          {phase === 'ready' && cursor ? (
            <button
              type="button"
              className={`${s.outline} ${s.older}`}
              onClick={loadOlder}
              disabled={more}
              aria-busy={more || undefined}
            >
              Charger les notifications antérieures
            </button>
          ) : null}
        </div>
        <p className={s.note}>Les notifications sont limitées à votre contexte autorisé.</p>
      </main>

      {unavailable ? (
        <NotificationDialog
          title="Ressource indisponible"
          text="Cette ressource n’est plus accessible. Vos droits actuels sont vérifiés à chaque ouverture."
          onClose={() => setUnavailable(false)}
        >
          <button type="button" className={s.primary} onClick={() => setUnavailable(false)}>
            Fermer
          </button>
        </NotificationDialog>
      ) : null}
    </div>
  )
}
