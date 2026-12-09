import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import sealImage from '@/assets/auth/sceau-reinitialisation.svg'
import { authRoutes } from '@/components/navigation/authRoutes'
import { resetPassword } from '@/services/api/auth'
import { toApiError } from '@/services/http/client'
import { InvalidLinkState, NewPasswordForm, type PasswordFeedback } from './NewPasswordForm'
import { AuthCard, BackLink, PrimaryLink, TextLink } from './ui'
import styles from './ResetPasswordPage.module.css'

/** Jeton à usage unique de 64 caractères généré par le serveur (jamais affiché). */
const TOKEN_PATTERN = /^[A-Za-z0-9]{64}$/

type View = 'form' | 'invalid' | 'success'

/**
 * ACC-05 Nouveau mot de passe — Web (Figma 63:4628, états 63:4714, animation « Secure Reset » 63:5763).
 * Entrée depuis le lien reçu (?token=…). Lien invalide, expiré ou déjà utilisé : formulaire bloqué, ACC-04 proposé.
 * Succès : sessions révoquées par le serveur, retour à ACC-02.
 */
export function ResetPasswordPage() {
  const [params] = useSearchParams()
  const token = params.get('token') ?? ''
  const [busy, setBusy] = useState(false)
  const [feedback, setFeedback] = useState<PasswordFeedback>(null)
  const [view, setView] = useState<View>(() => (TOKEN_PATTERN.test(token) ? 'form' : 'invalid'))

  useEffect(() => {
    document.title = 'Nouveau mot de passe · CAMPUS CONNECT'
  }, [])

  async function submit(password: string) {
    setBusy(true)
    setFeedback(null)
    try {
      await resetPassword({ token, password })
      setView('success')
    } catch (error) {
      const err = toApiError(error)
      if (err.code === 'RESET_TOKEN_INVALID') setView('invalid')
      else setFeedback(err.kind === 'network' ? 'offline' : 'error')
    } finally {
      setBusy(false)
    }
  }

  if (view === 'invalid') {
    // Le serveur ne distingue pas « expiré », « déjà utilisé » et « invalide » (RESET_TOKEN_INVALID).
    return (
      <AuthCard>
        <BackLink to={authRoutes.login}>Retour à la connexion</BackLink>
        <InvalidLinkState
          text="Ce lien ne permet pas de réinitialiser le mot de passe. Demandez un nouveau lien."
          action={<PrimaryLink to={authRoutes.recovery}>Demander un nouveau lien</PrimaryLink>}
        />
      </AuthCard>
    )
  }

  if (view === 'success') {
    return (
      <AuthCard>
        <BackLink to={authRoutes.login}>Retour à la connexion</BackLink>
        <div className={styles.success} role="status">
          <img className={styles.seal} src={sealImage} alt="" width={160} height={160} />
          <p className={styles.successMarker}>ACCÈS SÉCURISÉ</p>
          <h1 className={styles.successTitle}>Mot de passe modifié</h1>
          <p className={styles.successText}>
            Votre nouveau mot de passe est enregistré. Vos anciennes sessions ont été révoquées.
            Reconnectez-vous pour accéder à votre compte.
          </p>
          <PrimaryLink to={authRoutes.login}>Retour à la connexion</PrimaryLink>
        </div>
      </AuthCard>
    )
  }

  return (
    <AuthCard>
      <BackLink to={authRoutes.login}>Retour à la connexion</BackLink>
      <NewPasswordForm busy={busy} feedback={feedback} onSubmit={submit} />
      <TextLink to={authRoutes.recovery}>Demander un nouveau lien</TextLink>
    </AuthCard>
  )
}
