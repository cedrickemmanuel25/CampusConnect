import { useCallback, useEffect, useMemo, useState } from 'react'
import { Outlet, useLocation } from 'react-router'
import { accountRoutes } from '@/components/navigation/accountRoutes'
import { authRoutes } from '@/components/navigation/authRoutes'
import { me } from '@/services/api/auth'
import { setReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import { SupportShell } from '../support/SupportShell'
import type { HelpContext } from './helpContext'
import { HelpUnavailable } from './HelpPages'
import h from './help.module.css'

type Mode = 'loading' | 'member' | 'public' | 'offline'

/**
 * ACC-11 Centre d'aide et contact, Web (section Figma 7796:10645). La session décide du mode :
 * connecté (« Retour à mon compte », quatre thèmes) ou public (« Se connecter », thèmes publics
 * seulement). Si le serveur ne répond pas, l'état « Centre indisponible » (7796:10659) s'affiche.
 */
export function HelpLayout() {
  const { pathname, search } = useLocation()
  const [mode, setMode] = useState<Mode>('loading')
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    let alive = true
    me()
      .then(() => alive && setMode('member'))
      .catch((error: unknown) => {
        if (alive) setMode(toApiError(error).kind === 'unauthenticated' ? 'public' : 'offline')
      })
    return () => {
      alive = false
    }
  }, [attempt])

  const rememberPage = useCallback(() => setReturnTo(pathname + search), [pathname, search])
  const context = useMemo<HelpContext>(
    () => ({ isPublic: mode === 'public', rememberPage }),
    [mode, rememberPage],
  )

  const retry = () => {
    setMode('loading')
    setAttempt((n) => n + 1)
  }

  const link =
    mode === 'loading'
      ? null
      : mode === 'public'
        ? { to: authRoutes.login, label: 'Se connecter', onClick: rememberPage, narrow: true }
        : { to: accountRoutes.profile, label: 'Retour à mon compte', narrow: true }

  return (
    <SupportShell link={link} footer="CAMPUS CONNECT · Centre d’aide" mainClassName={h.main}>
      {mode === 'loading' ? (
        <div className={h.loading} aria-busy="true" aria-label="Chargement du centre d’aide" />
      ) : mode === 'offline' ? (
        <HelpUnavailable onRetry={retry} />
      ) : (
        <Outlet context={context} />
      )}
    </SupportShell>
  )
}
