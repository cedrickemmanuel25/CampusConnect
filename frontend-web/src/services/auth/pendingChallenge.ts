/**
 * Défi de second facteur en attente (ACC-03), conservé UNIQUEMENT en mémoire de l'onglet :
 * jamais dans localStorage, sessionStorage ni l'URL. Il est effacé après usage ou en quittant ACC-03.
 *
 * Le serveur n'exige encore aucun second facteur (décision D02 / D05 ouverte, docs/setup/KNOWN_ISSUES.md
 * §F) : ce défi n'est créé que si l'API répond `MFA_REQUIRED` à la connexion. Le code est alors renvoyé
 * dans `code_mfa`, champ déjà accepté par POST /auth/login.
 */
export interface PendingChallenge {
  email: string
  password: string
}

let pending: PendingChallenge | null = null

export function setPendingChallenge(value: PendingChallenge): void {
  pending = value
}

export function getPendingChallenge(): PendingChallenge | null {
  return pending
}

export function clearPendingChallenge(): void {
  pending = null
}

/** Code d'erreur attendu de l'API lorsque le second facteur est exigé (à confirmer avec D02). */
export const MFA_REQUIRED_CODE = 'MFA_REQUIRED'

/** « a•••••@exemple.test » : premier caractère, cinq puces, domaine. */
export function maskEmail(email: string): string {
  const at = email.indexOf('@')
  if (at < 1) return '•••••'
  return `${email[0]}•••••${email.slice(at)}`
}
