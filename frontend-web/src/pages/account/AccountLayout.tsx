import { useCallback, useEffect, useState } from 'react'
import { NavLink, Outlet, useBlocker, useLocation, useNavigate } from 'react-router'
import { accountRoutes } from '@/components/navigation/accountRoutes'
import { authRoutes } from '@/components/navigation/authRoutes'
import {
  fullName,
  getProfile,
  listMemberships,
  type InstitutionMembership,
  type Profile,
} from '@/services/api/account'
import { setReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import type { AccountContext } from './accountContext'
import { AbandonDialog, Avatar } from './ui'
import s from './account.module.css'

const TABS = [
  { to: accountRoutes.profile, label: 'Profil', width: 94, gap: 12 },
  { to: accountRoutes.security, label: 'Sécurité du compte', width: 191, gap: 14 },
  { to: accountRoutes.preferences, label: 'Préférences', width: 135, gap: 0 },
] as const

/**
 * ACC-09 Profil et sécurité du compte, Web (maquette W09-V4-C, 134:15554) : en-tête du compte et
 * onglets communs aux vues Profil, Sécurité du compte, Préférences et Correction administrative.
 */
export function AccountLayout() {
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const [profile, setProfile] = useState<Profile | null>(null)
  const [memberships, setMemberships] = useState<InstitutionMembership[]>([])
  const [phase, setPhase] = useState<'loading' | 'ready' | 'offline'>('loading')
  const [dirty, setDirty] = useState(false)

  const blocker = useBlocker(
    ({ currentLocation, nextLocation }) =>
      dirty && currentLocation.pathname !== nextLocation.pathname,
  )

  // Session perdue : avant le premier affichage, simple connexion ; en cours d'utilisation, ACC-14
  // « Votre accès a expiré » (« Se reconnecter » ramène ici grâce au chemin de retour).
  const sessionLost = useCallback(() => {
    setReturnTo(pathname)
    navigate(phase === 'ready' ? authRoutes.accessUnavailable('expired') : authRoutes.login, {
      replace: true,
    })
  }, [navigate, pathname, phase])

  // Applique la réponse de l'API ; ignorée si l'écran a été quitté entre-temps.
  const fetchAccount = useCallback(
    (alive: () => boolean) =>
      Promise.all([getProfile(), listMemberships()])
        .then(([p, m]) => {
          if (!alive()) return
          setProfile(p)
          setMemberships(m)
          setPhase('ready')
        })
        .catch((error: unknown) => {
          if (!alive()) return
          if (toApiError(error).kind === 'unauthenticated') sessionLost()
          else setPhase('offline')
        }),
    // Chargement initial seulement : la session perdue est traitée au moment de l'erreur.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [],
  )

  useEffect(() => {
    document.title = 'Mon compte · CAMPUS CONNECT'
    let alive = true
    void fetchAccount(() => alive)
    return () => {
      alive = false
    }
  }, [fetchAccount])

  function retry() {
    setPhase('loading')
    void fetchAccount(() => true)
  }

  // Fermeture de l'onglet ou rechargement avec une saisie en cours : alerte native du navigateur.
  useEffect(() => {
    if (!dirty) return
    const warn = (event: BeforeUnloadEvent) => event.preventDefault()
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [dirty])

  if (!profile) {
    return (
      <main className={s.page}>
        <div className={s.inner}>
          {phase === 'offline' ? (
            <>
              <p className={s.status} role="alert">
                Connexion indisponible. Vérifiez votre connexion, puis réessayez.
              </p>
              <div className={s.actions}>
                <button type="button" className={`${s.button} ${s.secondary}`} onClick={retry}>
                  Réessayer
                </button>
              </div>
            </>
          ) : (
            <p className={s.status} role="status">
              Chargement de votre compte…
            </p>
          )}
        </div>
      </main>
    )
  }

  const context: AccountContext = { profile, setProfile, memberships, setDirty, sessionLost }
  const name = fullName(profile) || profile.email

  return (
    <main className={s.page}>
      <div className={s.inner}>
        <header className={s.header}>
          <Avatar profile={profile} size={64} />
          <div>
            <h1 className={s.name}>{name}</h1>
            <p className={s.lead}>Gérez les paramètres de votre compte.</p>
          </div>
        </header>

        <nav className={s.tabs} aria-label="Paramètres du compte">
          {TABS.map((tab) => (
            <NavLink
              key={tab.to}
              to={tab.to}
              end={tab.to !== accountRoutes.profile}
              className={() => `${s.tab} ${isActive(tab.to, pathname) ? s.tabActive : ''}`}
              aria-current={isActive(tab.to, pathname) ? 'page' : undefined}
              style={{ width: tab.width, marginRight: tab.gap }}
            >
              {tab.label}
            </NavLink>
          ))}
        </nav>

        <Outlet context={context} />
      </div>

      {blocker.state === 'blocked' && (
        <AbandonDialog
          onStay={() => blocker.reset()}
          onLeave={() => {
            setDirty(false)
            blocker.proceed()
          }}
        />
      )}
    </main>
  )
}

/** La correction administrative est rattachée à l'onglet Profil (maquette « correction »). */
function isActive(tab: string, pathname: string): boolean {
  if (tab === accountRoutes.profile)
    return pathname === accountRoutes.profile || pathname === accountRoutes.correction
  return pathname === tab
}
