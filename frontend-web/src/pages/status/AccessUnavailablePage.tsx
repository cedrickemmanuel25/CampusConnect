import { useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import shieldIcon from '@/assets/access/icone-bouclier.svg'
import shield from '@/assets/access/pictogramme-bouclier.svg'
import lock from '@/assets/access/pictogramme-cadenas.svg'
import signOut from '@/assets/access/pictogramme-deconnexion.svg'
import { authRoutes } from '@/components/navigation/authRoutes'
import { logout } from '@/services/api/auth'
import { StatusPage } from './StatusPage'
import styles from './StatusPage.module.css'

type AccessReason = 'revoked' | 'suspended' | 'expired' | 'none'

const CONTENT: Record<
  AccessReason,
  { picto: string; marker: string; title: string; description: string; note: string }
> = {
  revoked: {
    picto: shield,
    marker: 'ACCÈS MODIFIÉ',
    title: 'Cet accès n’est plus disponible',
    description:
      'Vos droits d’accès à cet espace ont changé. Vous pouvez sélectionner un autre espace autorisé.',
    note: 'Les données de l’ancien espace ne sont plus accessibles.',
  },
  suspended: {
    picto: lock,
    marker: 'CONTEXTE INDISPONIBLE',
    title: 'Espace indisponible',
    description:
      'Ce contexte est actuellement suspendu. Vous pouvez choisir un autre espace si vous y êtes autorisé.',
    note: 'Aucune information privée de l’espace concerné n’est affichée.',
  },
  expired: {
    picto: signOut,
    marker: 'SESSION EXPIRÉE',
    title: 'Votre accès a expiré',
    description: 'Pour continuer en toute sécurité, reconnectez-vous à CAMPUS CONNECT.',
    note: 'Votre ancien contexte ne peut plus être utilisé.',
  },
  none: {
    picto: lock,
    marker: 'ACCÈS INDISPONIBLE',
    title: 'Aucun espace accessible',
    description: 'Aucun autre espace n’est disponible pour votre compte sur ce canal.',
    note: 'Seuls les espaces autorisés par le serveur peuvent être ouverts.',
  },
}

function accessReason(value: string | null): AccessReason {
  return value === 'revoked' || value === 'suspended' || value === 'expired' ? value : 'none'
}

/**
 * ACC-14 Accès indisponible — Web (Figma 54655:13033 : revoked, suspended, expired, none ; pas d'état
 * « web-only » sur le Web). Route /acces-indisponible?motif=… ; aucun contenu privé n'est affiché.
 * Atteint par : CONTEXT_REVOKED / CONTEXT_SUSPENDED (intercepteur HTTP), session expirée sur une page
 * authentifiée, aucun espace autorisé (KNOWN_ISSUES §I).
 */
export function AccessUnavailablePage() {
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const reason = accessReason(params.get('motif'))
  const content = CONTENT[reason]
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    document.title = `${content.title} · CAMPUS CONNECT`
  }, [content.title])

  /** « Retour à la connexion » : la session encore ouverte est fermée avant ACC-02. */
  async function backToLogin() {
    setBusy(true)
    try {
      await logout()
    } catch {
      /* Session déjà fermée : retour à la connexion quand même. */
    }
    navigate(authRoutes.login, { replace: true })
  }

  const loginButton = (primary: boolean) => (
    <button
      type="button"
      className={primary ? styles.button : styles.secondary}
      onClick={backToLogin}
      disabled={busy}
    >
      Retour à la connexion
    </button>
  )

  return (
    <StatusPage
      variant="access"
      picto={content.picto}
      marker={content.marker}
      title={content.title}
      description={content.description}
      box={
        <div className={styles.secure}>
          <img src={shieldIcon} alt="" width={22} height={22} />
          <p>{content.note}</p>
        </div>
      }
      actions={
        reason === 'expired' ? (
          <Link className={styles.button} to={authRoutes.login} replace>
            Se reconnecter
          </Link>
        ) : reason === 'none' ? (
          loginButton(true)
        ) : (
          <>
            <Link className={styles.button} to={authRoutes.spaces} replace>
              Revenir aux espaces disponibles
            </Link>
            {loginButton(false)}
          </>
        )
      }
      footer="CAMPUS CONNECT · Accès sécurisé"
    />
  )
}
