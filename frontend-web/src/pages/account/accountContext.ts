import { useOutletContext } from 'react-router'
import type { InstitutionMembership, Profile } from '@/services/api/account'

export interface AccountContext {
  profile: Profile
  setProfile: (profile: Profile) => void
  memberships: InstitutionMembership[]
  /** Saisie non enregistrée : toute navigation passe par le dialogue d'abandon. */
  setDirty: (dirty: boolean) => void
  /** Session expirée (401) : retour à la connexion, l'écran est rouvert ensuite. */
  sessionLost: () => void
}

export function useAccount(): AccountContext {
  return useOutletContext<AccountContext>()
}
