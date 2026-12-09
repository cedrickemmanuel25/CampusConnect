import { useEffect, useState, type FormEvent } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import { authRoutes } from '@/components/navigation/authRoutes'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { useCountdown } from '@/hooks/useCountdown'
import { login, me } from '@/services/api/auth'
import { MFA_REQUIRED_CODE, setPendingChallenge } from '@/services/auth/pendingChallenge'
import { takeReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import {
  ArrowUpRightIcon,
  AuthCard,
  CardLogo,
  InfoIcon,
  Notice,
  PasswordField,
  PrimaryButton,
  ProgressTrack,
  TextField,
  Title,
} from './ui'
import { formatCountdown } from './format'
import styles from './LoginPage.module.css'

type Phase = 'session' | 'form' | 'busy'
type Feedback = null | 'required' | 'invalid' | 'limited' | 'offline'

/**
 * ACC-02 Connexion — Web W02-A « Architectural Portal » (Figma 37:185, états 39:524).
 * États : session (contrôle d'une session existante), filled, visible, busy, invalid, limited, offline, required.
 * Règles (fiche ACC-02) : aucun choix d'établissement ni de rôle avant authentification, erreur générique,
 * délai fourni par le serveur, double soumission empêchée. Succès → ACC-06 ; second facteur → ACC-03.
 */
export function LoginPage() {
  const navigate = useNavigate()
  // Arrivée depuis ACC-07 / ACC-08 sans session : la suite du rattachement exige un compte connecté.
  const joinNotice = (useLocation().state as { notice?: string } | null)?.notice === 'join'
  const [phase, setPhase] = useState<Phase>('session')
  const [feedback, setFeedback] = useState<Feedback>(null)
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [wait, startWait] = useCountdown()

  useEffect(() => {
    document.title = 'Connexion · CAMPUS CONNECT'
  }, [])

  // État « session » : une session Web encore valide mène directement au choix de l'espace.
  useEffect(() => {
    let active = true
    me()
      .then(() => active && navigate(takeReturnTo() ?? authRoutes.spaces, { replace: true }))
      .catch(() => active && setPhase('form'))
    return () => {
      active = false
    }
  }, [navigate])

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (phase === 'busy' || (feedback === 'limited' && wait > 0)) return
    if (!email.trim() || !password) {
      setFeedback('required')
      return
    }
    setPhase('busy')
    setFeedback(null)
    try {
      await login({ email: email.trim(), password })
      navigate(takeReturnTo() ?? authRoutes.spaces, { replace: true })
    } catch (error) {
      const err = toApiError(error)
      setPhase('form')
      if (err.code === MFA_REQUIRED_CODE) {
        setPendingChallenge({ email: email.trim(), password })
        navigate(authRoutes.verification)
        return
      }
      if (err.kind === 'rate-limited') {
        startWait(err.retryAfter ?? 60)
        setFeedback('limited')
      } else if (
        err.kind === 'validation' ||
        err.kind === 'forbidden' ||
        err.kind === 'unauthenticated'
      ) {
        // Message générique : ne révèle ni l'existence du compte ni la cause (F-AUTH-02).
        setFeedback('invalid')
      } else {
        setFeedback('offline')
      }
    }
  }

  if (phase === 'session') {
    return (
      <AuthCard>
        <div className={styles.top}>
          <CardLogo />
        </div>
        <div className={styles.session} role="status">
          <h1 className={styles.sessionTitle}>Vérification de session</h1>
          <p className={styles.sessionText}>Nous vérifions votre accès…</p>
          <ProgressTrack label="Vérification de session" />
        </div>
      </AuthCard>
    )
  }

  const busy = phase === 'busy'
  // Fin de la limitation temporaire : le formulaire redevient disponible sans message.
  const limited = feedback === 'limited' && wait > 0
  const buttonLabel = busy
    ? 'Connexion en cours…'
    : limited
      ? `Réessayer dans ${formatCountdown(wait)}`
      : feedback === 'offline'
        ? 'Réessayer'
        : 'Se connecter'

  return (
    <AuthCard>
      <div className={styles.top}>
        <CardLogo />
      </div>
      <Title size="login" id="connexion-titre">
        Connexion
      </Title>
      <p className={styles.intro}>Accédez à votre espace universitaire.</p>

      <form className={styles.form} onSubmit={submit} noValidate aria-labelledby="connexion-titre">
        <TextField
          label="Identifiant"
          name="email"
          type="email"
          inputMode="email"
          autoComplete="username"
          placeholder="Votre identifiant"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          invalid={feedback === 'required' && !email.trim()}
          disabled={busy}
        />
        <PasswordField
          label="Mot de passe"
          name="password"
          autoComplete="current-password"
          placeholder="Votre mot de passe"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          invalid={feedback === 'required' && !password}
          disabled={busy}
        />
        <Link to={authRoutes.recovery} className={styles.forgot}>
          Mot de passe oublié ?
        </Link>
        {joinNotice && !feedback ? (
          <Notice tone="warning">Connectez-vous pour demander votre rattachement.</Notice>
        ) : null}
        {feedback === 'required' ? (
          <Notice tone="danger">Renseignez votre identifiant et votre mot de passe.</Notice>
        ) : null}
        {feedback === 'invalid' ? (
          <Notice tone="danger">Identifiant ou mot de passe incorrect.</Notice>
        ) : null}
        {limited ? (
          <Notice tone="warning">
            Trop de tentatives. Réessayez dans {formatCountdown(wait)}.
          </Notice>
        ) : null}
        {feedback === 'offline' ? (
          <Notice tone="warning">Réseau indisponible. Vérifiez votre connexion.</Notice>
        ) : null}
        <PrimaryButton className={styles.submit} busy={busy} disabled={busy || limited}>
          {buttonLabel}
        </PrimaryButton>
      </form>

      <p className={styles.join}>
        <span>Nouvel étudiant ?</span>
        <Link to={publicRoutes.join} className={styles.joinLink}>
          Demander un rattachement
          <ArrowUpRightIcon />
        </Link>
      </p>
      <Link to={authRoutes.help} className={styles.help}>
        <InfoIcon />
        Besoin d’aide ?
      </Link>
    </AuthCard>
  )
}
