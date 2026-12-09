import { useEffect, useState, type FormEvent } from 'react'
import transmission from '@/assets/auth/transmission-recuperation.svg'
import { authRoutes } from '@/components/navigation/authRoutes'
import { requestPasswordReset } from '@/services/api/auth'
import { toApiError } from '@/services/http/client'
import {
  AuthCard,
  BackLink,
  Intro,
  Marker,
  PrimaryButton,
  PrimaryLink,
  TextAction,
  TextField,
  Title,
} from './ui'
import styles from './RecoveryPage.module.css'

type Feedback = null | 'required' | 'error' | 'offline'
type View = 'form' | 'assistance' | 'success'

/**
 * ACC-04 Récupération de compte — Web (Figma 58:2150, états 59:2962, animation « Nexus Recovery » 59:3350).
 * Réponse identique que le compte existe ou non ; lien temporaire à usage unique vers ACC-05 ;
 * les anciennes sessions ne sont révoquées qu'à la réinitialisation effective.
 */
export function RecoveryPage() {
  const [identifier, setIdentifier] = useState('')
  const [busy, setBusy] = useState(false)
  const [feedback, setFeedback] = useState<Feedback>(null)
  const [view, setView] = useState<View>('form')

  useEffect(() => {
    document.title = 'Récupération de compte · CAMPUS CONNECT'
  }, [])

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy) return
    if (!identifier.trim()) {
      setFeedback('required')
      return
    }
    setBusy(true)
    setFeedback(null)
    try {
      await requestPasswordReset(identifier.trim())
      setView('success')
    } catch (error) {
      setFeedback(toApiError(error).kind === 'network' ? 'offline' : 'error')
    } finally {
      setBusy(false)
    }
  }

  if (view === 'success') {
    return (
      <AuthCard>
        <BackLink to={authRoutes.login}>Retour à la connexion</BackLink>
        <div className={styles.success} role="status">
          <img className={styles.visual} src={transmission} alt="" width={160} height={160} />
          <p className={styles.successMarker}>DEMANDE PRISE EN COMPTE</p>
          <h1 className={styles.successTitle}>Consultez vos messages</h1>
          <p className={styles.successText}>
            Si un compte correspond aux informations fournies et dispose d’un canal de récupération
            confirmé, vous recevrez un lien de réinitialisation.
          </p>
          <p className={styles.successTip}>Vérifiez également vos courriers indésirables.</p>
          <PrimaryLink to={authRoutes.login}>Retour à la connexion</PrimaryLink>
          <TextAction onClick={() => setView('assistance')}>Besoin d’aide ?</TextAction>
        </div>
      </AuthCard>
    )
  }

  if (view === 'assistance') {
    return (
      <AuthCard>
        <BackLink onClick={() => setView('form')}>Revenir à la récupération</BackLink>
        <div className={styles.assistance}>
          <p className={styles.assistanceMarker}>ASSISTANCE SÉCURISÉE</p>
          <h1 className={styles.assistanceTitle}>Accès à votre adresse perdu ?</h1>
          <p className={styles.assistanceText}>
            Si vous n’avez plus accès à votre canal de récupération confirmé, contactez l’assistance
            de votre établissement.
          </p>
          <p className={styles.advice}>
            Votre identité devra être contrôlée avant toute récupération. Ne transmettez jamais
            votre mot de passe ni un lien de réinitialisation.
          </p>
        </div>
      </AuthCard>
    )
  }

  const hint =
    feedback === 'required'
      ? 'Renseignez votre identifiant ou votre adresse e-mail.'
      : feedback === 'error'
        ? 'Impossible d’envoyer la demande. Réessayez.'
        : feedback === 'offline'
          ? 'Réseau indisponible. Vérifiez votre connexion.'
          : 'Utilisez les informations liées à votre compte.'

  return (
    <AuthCard>
      <BackLink to={authRoutes.login}>Retour à la connexion</BackLink>
      <Marker>RÉCUPÉRATION SÉCURISÉE</Marker>
      <Title id="recuperation-titre">Récupération de compte</Title>
      <Intro>
        Renseignez votre identifiant ou votre adresse e-mail pour demander un lien sécurisé.
      </Intro>
      <form
        className={styles.form}
        onSubmit={submit}
        noValidate
        aria-labelledby="recuperation-titre"
      >
        <TextField
          label="Identifiant ou adresse e-mail"
          name="email"
          type="email"
          inputMode="email"
          autoComplete="username"
          placeholder="Votre identifiant ou adresse e-mail"
          value={identifier}
          onChange={(e) => setIdentifier(e.target.value)}
          invalid={feedback === 'required'}
          hint={hint}
          hintTone={
            feedback === 'required' || feedback === 'error'
              ? 'danger'
              : feedback === 'offline'
                ? 'warning'
                : 'neutral'
          }
          disabled={busy}
        />
        <PrimaryButton className={styles.submit} busy={busy} disabled={busy}>
          {busy
            ? 'Envoi en cours…'
            : feedback === 'error' || feedback === 'offline'
              ? 'Réessayer'
              : 'Envoyer la demande'}
        </PrimaryButton>
      </form>
      <p className={styles.note}>Votre demande reste confidentielle.</p>
      <TextAction onClick={() => setView('assistance')}>
        Je n’ai plus accès à mon adresse
      </TextAction>
    </AuthCard>
  )
}
