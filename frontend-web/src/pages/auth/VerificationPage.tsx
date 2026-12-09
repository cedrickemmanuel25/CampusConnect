import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Navigate, useNavigate } from 'react-router'
import seal from '@/assets/auth/sceau-verification.svg'
import { authRoutes } from '@/components/navigation/authRoutes'
import { useCountdown } from '@/hooks/useCountdown'
import { login } from '@/services/api/auth'
import {
  clearPendingChallenge,
  getPendingChallenge,
  maskEmail,
  MFA_REQUIRED_CODE,
} from '@/services/auth/pendingChallenge'
import { takeReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import { AuthCard, BackLink, Intro, Marker, PrimaryButton, TextAction, Title } from './ui'
import { formatCountdown } from './format'
import styles from './VerificationPage.module.css'

const CODE_LENGTH = 6
/**
 * Délais de renvoi du prototype (fiche ACC-03 : « délais de test 3 s / 5 s, méthode et délais réels à
 * arbitrer », décision D05). Un délai fourni par le serveur (Retry-After) est toujours prioritaire.
 */
const RESEND_WAIT_SECONDS = 3
const RESEND_LIMIT_WAIT_SECONDS = 5

type Feedback = null | 'required' | 'invalid' | 'expired' | 'resent' | 'limited' | 'unavailable'
type View = 'form' | 'assistance' | 'success'

/**
 * ACC-03 Vérification supplémentaire — Web (Figma 46:980, états 46:1034, animation 52:2050).
 * Affiché seulement si le serveur exige un second facteur ; aucun accès avant validation serveur.
 */
export function VerificationPage() {
  const navigate = useNavigate()
  const [challenge] = useState(getPendingChallenge)
  const [code, setCode] = useState('')
  const [focused, setFocused] = useState(false)
  const [busy, setBusy] = useState(false)
  const [feedback, setFeedback] = useState<Feedback>(null)
  const [view, setView] = useState<View>('form')
  const [wait, startWait] = useCountdown()
  const inputRef = useRef<HTMLInputElement>(null)

  useEffect(() => {
    document.title = 'Vérification · CAMPUS CONNECT'
    startWait(RESEND_WAIT_SECONDS)
    return () => clearPendingChallenge()
  }, [startWait])

  // Après le sceau de confirmation : contrôle des espaces autorisés (ACC-06).
  useEffect(() => {
    if (view !== 'success') return
    const timer = window.setTimeout(
      () => navigate(takeReturnTo() ?? authRoutes.spaces, { replace: true }),
      1600,
    )
    return () => window.clearTimeout(timer)
  }, [view, navigate])

  if (!challenge) return <Navigate to={authRoutes.login} replace />

  async function verify(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy || !challenge) return
    if (code.length !== CODE_LENGTH) {
      setFeedback('required')
      inputRef.current?.focus()
      return
    }
    setBusy(true)
    setFeedback(null)
    try {
      await login({ ...challenge, codeMfa: code })
      clearPendingChallenge()
      setView('success')
    } catch (error) {
      const err = toApiError(error)
      if (err.kind === 'validation' && /EXPIRED/.test(err.code ?? '')) setFeedback('expired')
      else if (err.kind === 'validation' || err.kind === 'unauthenticated') setFeedback('invalid')
      else setFeedback('unavailable')
    } finally {
      setBusy(false)
    }
  }

  async function resend() {
    if (wait > 0 || busy || !challenge) return
    setFeedback(null)
    try {
      await login(challenge)
      // Réponse inattendue sans second facteur : la session est ouverte, on poursuit vers ACC-06.
      setView('success')
    } catch (error) {
      const err = toApiError(error)
      if (err.code === MFA_REQUIRED_CODE) {
        setFeedback('resent')
        startWait(err.retryAfter ?? RESEND_WAIT_SECONDS)
      } else if (err.kind === 'rate-limited') {
        setFeedback('limited')
        startWait(err.retryAfter ?? RESEND_LIMIT_WAIT_SECONDS)
      } else {
        setFeedback('unavailable')
      }
    }
  }

  if (view === 'success') {
    return (
      <AuthCard>
        <BackLink to={authRoutes.login}>Retour à la connexion</BackLink>
        <div className={styles.success} role="status">
          <img className={styles.seal} src={seal} alt="" width={186} height={186} />
          <p className={styles.successMarker}>IDENTITÉ CONFIRMÉE</p>
          <h1 className={styles.successTitle}>Identité vérifiée</h1>
          <p className={styles.successText}>
            Votre vérification a réussi. Nous contrôlons maintenant les espaces auxquels vous avez
            accès.
          </p>
          <hr className={styles.rule} />
          <p className={styles.nextStep}>Contrôle des droits d’accès</p>
          <p className={styles.finalNote}>Aucun accès avant autorisation du serveur.</p>
        </div>
      </AuthCard>
    )
  }

  if (view === 'assistance') {
    return (
      <AuthCard>
        <BackLink onClick={() => setView('form')}>Revenir à la vérification</BackLink>
        <Marker />
        <Title>Besoin d’aide ?</Title>
        <Intro>Nous vous aidons à sécuriser votre accès.</Intro>
        <div className={styles.assistance}>
          <h2>Vous ne recevez pas votre code ?</h2>
          <p>
            Vérifiez l’accès à l’adresse e-mail masquée. Si le problème persiste, contactez
            l’assistance de votre établissement.
          </p>
          <p className={styles.assistanceStrong}>Ne communiquez jamais votre code.</p>
        </div>
      </AuthCard>
    )
  }

  const digits = Array.from({ length: CODE_LENGTH }, (_, i) => code[i] ?? '')
  const activeIndex = Math.min(code.length, CODE_LENGTH - 1)
  const error =
    feedback === 'required' ||
    feedback === 'invalid' ||
    feedback === 'expired' ||
    feedback === 'unavailable'
  const message = busy
    ? 'Vérification en cours…'
    : feedback === 'required'
      ? 'Saisissez les 6 chiffres du code.'
      : feedback === 'invalid'
        ? 'Code incorrect. Vérifiez-le puis réessayez.'
        : feedback === 'expired'
          ? 'Ce code a expiré. Demandez un nouveau code.'
          : feedback === 'resent'
            ? 'Un nouveau code a été demandé.'
            : feedback === 'limited'
              ? 'Limite de renvoi atteinte. Patientez.'
              : feedback === 'unavailable'
                ? 'Vérification indisponible. Réessayez.'
                : '6 chiffres · saisie ou collage du code'
  const messageTone = error
    ? styles.messageDanger
    : feedback === 'limited'
      ? styles.messageWarning
      : ''

  return (
    <AuthCard>
      <BackLink to={authRoutes.login}>Retour à la connexion</BackLink>
      <Marker>ACCÈS SÉCURISÉ</Marker>
      <Title id="verification-titre">Vérifiez votre identité</Title>
      <Intro>Saisissez le code envoyé à votre adresse e-mail.</Intro>
      <div className={styles.channel}>
        <span className={styles.channelLabel}>CODE ENVOYÉ À</span>
        <span className={styles.channelValue}>{maskEmail(challenge.email)}</span>
      </div>

      <form
        className={styles.form}
        onSubmit={verify}
        noValidate
        aria-labelledby="verification-titre"
      >
        <label htmlFor="code-verification" className={styles.label}>
          Code de vérification
        </label>
        <div className={styles.otp}>
          <input
            ref={inputRef}
            id="code-verification"
            className={styles.otpInput}
            value={code}
            onChange={(e) => {
              setCode(e.target.value.replace(/\D/g, '').slice(0, CODE_LENGTH))
              if (feedback !== 'resent' && feedback !== 'limited') setFeedback(null)
            }}
            onFocus={() => setFocused(true)}
            onBlur={() => setFocused(false)}
            inputMode="numeric"
            autoComplete="one-time-code"
            pattern="[0-9]*"
            maxLength={CODE_LENGTH}
            aria-invalid={error || undefined}
            aria-describedby="code-verification-message"
            disabled={busy}
            autoFocus
          />
          {digits.map((digit, i) => (
            <span
              key={i}
              aria-hidden="true"
              className={[
                styles.box,
                digit && styles.boxFilled,
                error && feedback !== 'required' && digit && styles.boxError,
                focused && i === activeIndex && !error && styles.boxActive,
              ]
                .filter(Boolean)
                .join(' ')}
            >
              {digit || '–'}
            </span>
          ))}
        </div>
        <p
          id="code-verification-message"
          className={[styles.message, messageTone].join(' ')}
          aria-live="polite"
        >
          {message}
        </p>
        <PrimaryButton className={styles.submit} busy={busy} disabled={busy}>
          {busy ? 'Vérification…' : feedback === 'unavailable' ? 'Réessayer' : 'Valider le code'}
        </PrimaryButton>
      </form>

      <TextAction
        tone={wait > 0 || busy ? 'muted' : 'brand'}
        onClick={resend}
        disabled={wait > 0 || busy}
      >
        {busy
          ? 'Renvoi momentanément indisponible'
          : wait > 0
            ? `Renvoyer dans ${formatCountdown(wait)}`
            : 'Renvoyer le code'}
      </TextAction>
      <TextAction
        tone={feedback === 'unavailable' ? 'brand' : 'muted'}
        onClick={() => setView('assistance')}
      >
        {feedback === 'unavailable' ? 'Consulter les options d’assistance' : 'Besoin d’aide ?'}
      </TextAction>
    </AuthCard>
  )
}
