import { useEffect, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router'
import { authRoutes } from '@/components/navigation/authRoutes'
import { activateAccount } from '@/services/api/auth'
import { toApiError } from '@/services/http/client'
import { InvalidLinkState, NewPasswordForm, type PasswordFeedback } from './NewPasswordForm'
import { AuthCard, BackLink, PrimaryLink } from './ui'

/** Jeton d'activation signé par le serveur : « compte.expiration.signature ». */
const TOKEN_PATTERN = /^\d+\.\d+\.[a-f0-9]{64}$/

/**
 * Lien d'activation reçu après ACC-07 étape 1 (/activer-compte?token=…) : écran ACC-05 « Nouveau mot de
 * passe ». Confirmer l'adresse et choisir le mot de passe ne font qu'une étape (option C, décision du porteur
 * du 2026-12-08, KNOWN_ISSUES §G1). Succès : session ouverte, retour au parcours ACC-07 (adresse confirmée).
 */
export function ActivationPage() {
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const token = params.get('token') ?? ''
  const [busy, setBusy] = useState(false)
  const [feedback, setFeedback] = useState<PasswordFeedback>(null)
  const [invalid, setInvalid] = useState(() => !TOKEN_PATTERN.test(token))

  useEffect(() => {
    document.title = 'Nouveau mot de passe · CAMPUS CONNECT'
  }, [])

  async function submit(password: string) {
    setBusy(true)
    setFeedback(null)
    try {
      await activateAccount({ token, password })
      navigate(authRoutes.join, { replace: true, state: { confirmed: true } })
    } catch (error) {
      const err = toApiError(error)
      if (err.code === 'ACTIVATION_TOKEN_INVALID') setInvalid(true)
      else setFeedback(err.kind === 'network' ? 'offline' : 'error')
      setBusy(false)
    }
  }

  return (
    <AuthCard>
      <BackLink to={authRoutes.login}>Retour à la connexion</BackLink>
      {invalid ? (
        <InvalidLinkState
          text="Ce lien ne permet pas d’activer le compte. Demandez un nouveau lien."
          action={<PrimaryLink to={authRoutes.join}>Demander un nouveau lien</PrimaryLink>}
        />
      ) : (
        <NewPasswordForm busy={busy} feedback={feedback} onSubmit={submit} />
      )}
    </AuthCard>
  )
}
