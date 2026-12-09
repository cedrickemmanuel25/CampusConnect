import { useState } from 'react'
import { useNavigate } from 'react-router'
import { accountRoutes } from '@/components/navigation/accountRoutes'
import { authRoutes } from '@/components/navigation/authRoutes'
import { logout } from '@/services/api/auth'
import { toApiError } from '@/services/http/client'
import { useAccount } from './accountContext'
import { Banner, ConfirmBody, Dialog } from './ui'
import s from './account.module.css'

/**
 * ACC-09 Web, onglet Sécurité du compte (maquettes « securite » et « deconnexion ») : identifiants,
 * accès à ACC-10 Appareils et sessions, déconnexion de la session actuelle.
 */
export function SecurityTab() {
  const { profile } = useAccount()
  const navigate = useNavigate()
  const [confirm, setConfirm] = useState(false)
  const [busy, setBusy] = useState(false)
  const [failed, setFailed] = useState(false)

  async function signOut() {
    setBusy(true)
    try {
      await logout()
      navigate(authRoutes.login, { replace: true })
    } catch (error) {
      // Session déjà fermée côté serveur : l'objectif est atteint.
      if (toApiError(error).kind === 'unauthenticated') {
        navigate(authRoutes.login, { replace: true })
        return
      }
      setConfirm(false)
      setFailed(true)
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <h2 className={s.sectionTitle}>Sécurité du compte</h2>
      <p className={s.intro}>Gérez vos identifiants et contrôlez les accès à votre compte.</p>

      <section className={s.securityBlock} aria-labelledby="sec-credentials">
        <h3 className={s.blockTitle} id="sec-credentials">
          Identifiants de connexion
        </h3>
        <div className={s.card}>
          <div className={s.cardRow}>
            <div>
              <h3>Adresse e-mail</h3>
              <p>{profile.email}</p>
            </div>
            <button
              type="button"
              className={`${s.button} ${s.secondary}`}
              onClick={() => navigate(accountRoutes.profile)}
            >
              Gérer mon e-mail
            </button>
          </div>
          <div className={s.cardRow}>
            <div>
              <h3>Mot de passe</h3>
              <p>Utilisez un mot de passe unique pour protéger votre compte.</p>
            </div>
            <button
              type="button"
              className={`${s.button} ${s.primary}`}
              style={{ minWidth: 266 }}
              onClick={() => navigate(authRoutes.recovery)}
            >
              Réinitialiser le mot de passe
            </button>
          </div>
        </div>
      </section>

      <section className={s.securityBlock} aria-labelledby="sec-sessions">
        <h3 className={s.blockTitle} id="sec-sessions">
          Appareils et sessions
        </h3>
        <p className={s.blockLead}>
          Consultez les appareils connectés à votre compte et gérez vos sessions.
        </p>
        <div className={s.card} style={{ marginTop: 12 }}>
          <div className={`${s.cardRow} ${s.cardRowCompact}`} style={{ minHeight: 72 }}>
            <div>
              <h3>Sessions de connexion</h3>
              <p>Accéder à la gestion de vos appareils</p>
            </div>
            <button
              type="button"
              className={`${s.button} ${s.secondary}`}
              style={{ minWidth: 185 }}
              onClick={() => navigate(accountRoutes.sessions)}
            >
              Gérer les sessions
            </button>
          </div>
        </div>
      </section>

      <section className={s.securityBlock} aria-labelledby="sec-logout">
        <h3 className={`${s.blockTitle} ${s.blockTitleDanger}`} id="sec-logout">
          Déconnexion
        </h3>
        <div className={`${s.card} ${s.cardDanger}`}>
          <div className={`${s.cardRow} ${s.cardRowCompact}`} style={{ paddingLeft: 20 }}>
            <div>
              <h3>Fermer la session actuelle</h3>
              <p style={{ fontSize: 'var(--cc-font-size-13)', lineHeight: '16.4px', marginTop: 6 }}>
                Cette action concerne uniquement cet appareil.
              </p>
            </div>
            <button
              type="button"
              className={`${s.button} ${s.danger}`}
              onClick={() => setConfirm(true)}
            >
              Se déconnecter
            </button>
          </div>
        </div>
      </section>

      {failed && (
        <Banner tone="danger">
          Déconnexion non confirmée. Vérifiez votre connexion, puis réessayez.
        </Banner>
      )}

      {confirm && (
        <Dialog title="Confirmer la déconnexion" onClose={() => !busy && setConfirm(false)}>
          <ConfirmBody
            icon="logout"
            question="Voulez-vous vous déconnecter ?"
            lines={[
              'Votre session actuelle sera fermée sur cet appareil.',
              'Vous pourrez vous reconnecter à tout moment.',
            ]}
            cancelLabel="Annuler"
            onCancel={() => setConfirm(false)}
            confirmLabel="Se déconnecter"
            onConfirm={() => void signOut()}
            confirmTone="danger"
            busy={busy}
          />
        </Dialog>
      )}
    </>
  )
}
