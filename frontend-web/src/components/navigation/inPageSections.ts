import { publicRoutes } from './publicRoutes'

/**
 * Sur certaines pages, les liens « Fonctionnalités », « Établissements » et « Aide » de l'en-tête et du pied de page
 * défilent vers une section de la page courante (SCROLL_TO des prototypes) au lieu de changer de page.
 * « À propos » mène toujours à la page `/a-propos` (demande du porteur, 2026-12-08, KNOWN_ISSUES E13) : les
 * SCROLL_TO « about » de PUB-01 et PUB-02 ne sont plus appliqués.
 * Clés : identifiant (id HTML) de la section visée.
 */
type Targets = {
  headerFeatures?: string
  footerFeatures?: string
  institutions?: string
  help?: string
}

const IN_PAGE: Record<string, Targets> = {
  // PUB-02 : NAV|features et ENDGO|pub2 → « Explorer par profil » (refonte du porteur, KNOWN_ISSUES E14).
  [publicRoutes.features]: { headerFeatures: 'profils', footerFeatures: 'profils' },
  // PUB-03 : NAV|directory et ENDGO|pub3 → « Annuaire interactif ».
  [publicRoutes.institutions]: { institutions: 'annuaire' },
  // PUB-05 : NAV|help, ENDGO|pub5 et ENDGO|faq → « Recherche interactive P05-H ».
  [publicRoutes.help]: { help: 'aide' },
}

export function inPageTarget(pathname: string, key: keyof Targets): string | undefined {
  return IN_PAGE[pathname]?.[key]
}

export function scrollToSection(id: string) {
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}
