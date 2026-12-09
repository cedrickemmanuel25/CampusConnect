import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import lockIcon from '@/assets/notifications/cadenas.svg'
import { accountRoutes } from '@/components/navigation/accountRoutes'
import { authRoutes } from '@/components/navigation/authRoutes'
import { getPreferences, savePreferences, type AlertCategoryId } from '@/services/api/account'
import {
  channelsFromPreferences,
  channelsToPreferences,
  NOTIFICATION_CATEGORIES,
  type CategoryChannels,
} from '@/services/api/notifications'
import { setReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import s from './notifications.module.css'
import { NotificationDialog, NotificationsHeader } from './ui'

type Permission = NotificationPermission | 'unsupported'

function browserPermission(): Permission {
  return typeof window !== 'undefined' && 'Notification' in window
    ? Notification.permission
    : 'unsupported'
}

/**
 * ACC-13 Préférences, Web (Figma 54632:14012 et prefsBlocked 54632:14080) : canal interne toujours
 * actif, push et e-mail par catégorie (types d'événement du serveur regroupés, KNOWN_ISSUES §K),
 * autorisation du navigateur (Notification API), alertes obligatoires.
 */
export function NotificationPreferencesPage() {
  const navigate = useNavigate()
  const [channels, setChannels] = useState<CategoryChannels | null>(null)
  const [phase, setPhase] = useState<'loading' | 'ready' | 'offline'>('loading')
  const [permission, setPermission] = useState<Permission>(browserPermission)
  const [dialog, setDialog] = useState<'permission' | 'saved' | null>(null)
  const [saving, setSaving] = useState(false)
  const [saveFailed, setSaveFailed] = useState(false)

  const shown = useRef(false)
  const sessionLost = useCallback(() => {
    setReturnTo(accountRoutes.notificationPreferences)
    navigate(shown.current ? authRoutes.accessUnavailable('expired') : authRoutes.login, {
      replace: true,
    })
  }, [navigate])

  const load = useCallback(
    (alive: () => boolean) =>
      getPreferences()
        .then((prefs) => {
          if (!alive()) return
          setChannels(channelsFromPreferences(prefs))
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
    document.title = 'Préférences de notification · CAMPUS CONNECT'
    let alive = true
    void load(() => alive)
    return () => {
      alive = false
    }
  }, [load])

  const blocked = permission === 'denied' || permission === 'unsupported'

  function toggle(id: AlertCategoryId, channel: 'push' | 'email') {
    setSaveFailed(false)
    setChannels((current) =>
      current
        ? { ...current, [id]: { ...current[id], [channel]: !current[id][channel] } }
        : current,
    )
  }

  async function save() {
    if (!channels) return
    setSaving(true)
    setSaveFailed(false)
    try {
      await savePreferences(channelsToPreferences(channels))
      setDialog('saved')
    } catch (error) {
      if (toApiError(error).kind === 'unauthenticated') sessionLost()
      else setSaveFailed(true)
    } finally {
      setSaving(false)
    }
  }

  async function askPermission() {
    if (permission !== 'default') return
    const result = await Notification.requestPermission()
    setPermission(result)
    setDialog(null)
  }

  const pushText =
    permission === 'unsupported'
      ? 'Push : non pris en charge par ce navigateur'
      : permission === 'denied'
        ? 'Push : autorisation du navigateur refusée'
        : 'Push : autorisation du navigateur disponible'

  return (
    <div className={s.page}>
      <main className={s.inner}>
        <NotificationsHeader
          back={{ to: accountRoutes.notifications, label: 'Retour aux notifications' }}
          title="Préférences"
          lead="Choisissez les canaux de réception autorisés."
        />

        <section className={s.channels} aria-labelledby="canaux">
          <h2 id="canaux">Canaux de réception</h2>
          <p className={s.channelText}>Interne : toujours consultable</p>
          <img src={lockIcon} alt="Toujours actif" width={18} height={18} />
          <p className={`${s.channelText} ${blocked ? s.refused : ''}`}>{pushText}</p>
          <button
            type="button"
            className={`${s.outline} ${s.permission}`}
            onClick={() => setDialog('permission')}
          >
            Gérer l’autorisation
          </button>
        </section>

        <h2 className={s.sectionTitle}>Préférences par catégorie</h2>
        {phase === 'loading' ? (
          <p className={s.status}>Chargement des préférences…</p>
        ) : phase === 'offline' || !channels ? (
          <div className={s.empty}>
            <p className={s.emptyTitle}>Connexion indisponible</p>
            <p className={s.emptyText}>
              Vos préférences n’ont pas pu être chargées. Réessayez dans un instant.
            </p>
            <button
              type="button"
              className={`${s.outline} ${s.seeAll}`}
              onClick={() => {
                setPhase('loading')
                void load(() => true)
              }}
            >
              Réessayer
            </button>
          </div>
        ) : (
          <table className={s.matrix}>
            <thead>
              <tr>
                <th className={s.colCategory} scope="col">
                  Catégorie
                </th>
                <th className={s.colChannel} scope="col">
                  Interne
                </th>
                <th className={s.colChannel} scope="col">
                  Push
                </th>
                <th className={s.colChannel} scope="col">
                  E-mail
                </th>
              </tr>
            </thead>
            <tbody>
              {NOTIFICATION_CATEGORIES.map((c) => (
                <tr key={c.id}>
                  <th scope="row">
                    <span className={s.category}>{c.label}</span>
                    <span className={s.categoryText}>{c.description}</span>
                  </th>
                  <td>
                    <img src={lockIcon} alt="Interne toujours actif" width={20} height={20} />
                  </td>
                  <td>
                    {blocked ? (
                      <span className={s.switchLocked} role="img" aria-label="Push indisponible">
                        <img src={lockIcon} alt="" width={15} height={15} />
                      </span>
                    ) : (
                      <button
                        type="button"
                        role="switch"
                        className={s.switch}
                        aria-checked={channels[c.id].push}
                        aria-label={`Push : ${c.label}`}
                        onClick={() => toggle(c.id, 'push')}
                      />
                    )}
                  </td>
                  <td>
                    <button
                      type="button"
                      role="switch"
                      className={s.switch}
                      aria-checked={channels[c.id].email}
                      aria-label={`E-mail : ${c.label}`}
                      onClick={() => toggle(c.id, 'email')}
                    />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}

        <div className={s.mandatory}>
          <img src={lockIcon} alt="" width={22} height={22} />
          <div>
            <strong>Alertes obligatoires</strong>
            <span>
              Les messages de sécurité et obligations de service restent actifs selon la politique
              validée.
            </span>
          </div>
        </div>

        <div className={s.prefsActions}>
          <button
            type="button"
            className={`${s.primary} ${s.save}`}
            onClick={save}
            disabled={phase !== 'ready' || saving}
            aria-busy={saving || undefined}
          >
            Enregistrer les préférences
          </button>
          <Link className={`${s.action} ${s.backToList}`} to={accountRoutes.notifications}>
            Retour aux notifications
          </Link>
        </div>
        {saveFailed ? (
          <p className={s.formError} role="alert">
            Enregistrement impossible. Vérifiez votre connexion ; vos choix sont conservés.
          </p>
        ) : null}
      </main>

      {dialog === 'permission' ? (
        <NotificationDialog
          title="Autorisation du navigateur"
          text={
            permission === 'denied'
              ? 'Le push dépend de l’autorisation de cet appareil. Les notifications internes restent disponibles. L’autorisation se modifie dans les réglages du navigateur.'
              : 'Le push dépend de l’autorisation de cet appareil. Les notifications internes restent disponibles.'
          }
          onClose={() => setDialog(null)}
        >
          {permission === 'default' ? (
            <button type="button" className={s.primary} onClick={askPermission}>
              Demander l’autorisation
            </button>
          ) : null}
          <button type="button" className={s.action} onClick={() => setDialog(null)}>
            Annuler
          </button>
        </NotificationDialog>
      ) : null}
      {dialog === 'saved' ? (
        <NotificationDialog
          title="Préférences enregistrées"
          text="Les notifications obligatoires restent actives selon la politique."
          onClose={() => setDialog(null)}
        >
          <button type="button" className={s.primary} onClick={() => setDialog(null)}>
            Terminer
          </button>
        </NotificationDialog>
      ) : null}
    </div>
  )
}
