/**
 * Écran à rouvrir après la connexion (ACC-07 / ACC-08 ouverts sans session). Conservé dans
 * sessionStorage (onglet courant) et limité aux chemins du rattachement, du compte, des notifications et de
 * l'aide : jamais une URL externe.
 * Les paramètres de l'invitation (jeton) n'y figurent pas : ils restent en mémoire (invitation.ts).
 */
const KEY = 'cc.returnTo'
// ACC-11, ACC-12 et ACC-13 (2026-12-09) : centre d'aide, tickets et notifications rouverts après connexion.
const ALLOWED =
  /^\/(rattachement(\/\d+)?|invitation|compte(\/(securite|preferences|correction|sessions))?|notifications(\/preferences)?|aide(\/(contact|recherche\?q=[^/#]*|themes\/[a-z-]+|articles\/[a-z-]+|tickets(\/nouveau|\/\d+|\?filtre=[a-z-]+)?))?)$/

export function setReturnTo(path: string): void {
  if (ALLOWED.test(path)) sessionStorage.setItem(KEY, path)
}

export function peekReturnTo(): string | null {
  const value = sessionStorage.getItem(KEY)
  return value && ALLOWED.test(value) ? value : null
}

/** Lit puis efface la destination (usage unique). */
export function takeReturnTo(): string | null {
  const value = peekReturnTo()
  sessionStorage.removeItem(KEY)
  return value
}
