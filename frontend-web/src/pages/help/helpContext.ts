import { useOutletContext } from 'react-router'

/** Mode du centre d'aide ACC-11 : connecté (contenu complet) ou public (maquettes « public* »). */
export interface HelpContext {
  isPublic: boolean
  /** Mémorise l'écran courant avant d'ouvrir la connexion (« Se connecter »). */
  rememberPage: () => void
}

export function useHelp(): HelpContext {
  return useOutletContext<HelpContext>()
}
