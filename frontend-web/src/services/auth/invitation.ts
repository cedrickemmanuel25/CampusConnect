/**
 * Invitation nominative reçue par e-mail (lien /invitation?institution=…&token=…, construit par le
 * serveur). Le jeton est retiré de l'URL dès l'ouverture et conservé UNIQUEMENT en mémoire de l'onglet,
 * le temps d'une éventuelle connexion ; il est effacé après acceptation ou refus par le serveur.
 */
export interface PendingInvitation {
  institutionId: number
  token: string
}

let pending: PendingInvitation | null = null

export function setPendingInvitation(value: PendingInvitation): void {
  pending = value
}

export function getPendingInvitation(): PendingInvitation | null {
  return pending
}

export function clearPendingInvitation(): void {
  pending = null
}

/** Lit les paramètres d'un lien d'invitation ; null s'ils sont absents ou mal formés. */
export function parseInvitation(params: URLSearchParams): PendingInvitation | null {
  const institutionId = Number(params.get('institution'))
  const token = params.get('token') ?? ''
  if (!Number.isInteger(institutionId) || institutionId <= 0) return null
  if (!/^[A-Za-z0-9._~-]{16,128}$/.test(token)) return null
  return { institutionId, token }
}
