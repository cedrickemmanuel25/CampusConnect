import { useState, type FormEvent, type ReactNode } from 'react'
import { Marker, Notice, PasswordField, PrimaryButton, StatusBadge, StatusBlock, Title } from './ui'
import styles from './ResetPasswordPage.module.css'

/**
 * Longueur minimale affichée par la maquette (« 12 caractères minimum », exemple de politique à arbitrer :
 * décision D05). Le serveur applique aujourd'hui 8 caractères, lettres et chiffres : écart consigné dans
 * docs/setup/KNOWN_ISSUES.md §F. La règle la plus stricte des deux s'applique côté interface.
 */
const MIN_LENGTH = 12

export type PasswordFeedback = null | 'error' | 'offline'

/**
 * Formulaire d'ACC-05 « Nouveau mot de passe » (Figma 63:4628). Partagé par la réinitialisation, l'activation
 * d'un compte créé depuis ACC-07 et l'activation depuis une invitation (option C, KNOWN_ISSUES §G1).
 */
export function NewPasswordForm({
  busy,
  feedback,
  onSubmit,
}: {
  busy: boolean
  feedback: PasswordFeedback
  onSubmit: (password: string) => void
}) {
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')

  const longEnough = password.length >= MIN_LENGTH
  const matches = confirmation.length > 0 && confirmation === password
  const ready = longEnough && matches

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy || !ready) return
    onSubmit(password)
  }

  const firstHint = !password
    ? '12 caractères minimum.'
    : longEnough
      ? '12 caractères minimum · respecté.'
      : 'Le mot de passe est trop court.'
  const confirmHint = !confirmation
    ? undefined
    : matches
      ? 'Les deux mots de passe correspondent.'
      : 'Les deux mots de passe doivent être identiques.'

  return (
    <>
      <Marker>RÉINITIALISATION SÉCURISÉE</Marker>
      <Title id="reinitialisation-titre">Nouveau mot de passe</Title>
      <form
        className={styles.form}
        onSubmit={submit}
        noValidate
        aria-labelledby="reinitialisation-titre"
      >
        <PasswordField
          label="Nouveau mot de passe"
          name="password"
          autoComplete="new-password"
          placeholder="Saisissez votre mot de passe"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          invalid={password.length > 0 && !longEnough}
          hint={firstHint}
          hintTone={!password ? 'neutral' : longEnough ? 'success' : 'danger'}
          disabled={busy}
        />
        <PasswordField
          label="Confirmer le mot de passe"
          name="password_confirmation"
          autoComplete="new-password"
          placeholder="Confirmez le mot de passe"
          value={confirmation}
          onChange={(e) => setConfirmation(e.target.value)}
          invalid={confirmation.length > 0 && !matches}
          hint={confirmHint}
          hintTone={matches ? 'success' : 'danger'}
          disabled={busy}
        />
        {feedback === 'error' ? (
          <Notice tone="danger">Enregistrement impossible. Réessayez.</Notice>
        ) : null}
        {feedback === 'offline' ? (
          <Notice tone="warning">Réseau indisponible. Vérifiez votre connexion.</Notice>
        ) : null}
        <PrimaryButton className={styles.submit} busy={busy} disabled={busy || !ready}>
          {busy ? 'Enregistrement…' : feedback ? 'Réessayer' : 'Valider le mot de passe'}
        </PrimaryButton>
      </form>
    </>
  )
}

/** État « lien non valide » d'ACC-05 (63:5146 → 63:5224), texte adapté à l'usage du lien. */
export function InvalidLinkState({ text, action }: { text: string; action: ReactNode }) {
  return (
    <div className={styles.state}>
      <StatusBlock
        visual={<StatusBadge symbol="!" tone="warning" />}
        marker="LIEN NON VALIDE"
        markerTone="warning"
        title="Lien invalide"
      >
        <p>{text}</p>
      </StatusBlock>
      <div className={styles.stateAction}>{action}</div>
    </div>
  )
}
