/**
 * Illustrations composées de PUB-01 (« CJ / Aperçu réel 1…3 », « Digital Experience / Présentation produit »),
 * exportées en SVG par le plugin local NEXUS Design Exporter (mode « Calques en SVG ») puis copiées dans
 * src/assets/public/illustrations/ sous le nom `<slug>__<id Figma>.svg`.
 * Chaque format (Desktop 1440, Tablette 768, Mobile Web 390) a son propre calque dans Figma : <picture> choisit le bon.
 * Tant qu'un fichier manque, l'illustration n'est pas rendue (aucun visuel de substitution n'est inventé).
 */
const files = import.meta.glob<string>('/src/assets/public/illustrations/*.svg', {
  eager: true,
  query: '?url',
  import: 'default',
})

export function byFigmaId(id: string): string | undefined {
  const suffix = `__${id.replace(/[:;]/g, '-')}.svg`
  const key = Object.keys(files).find((path) => path.endsWith(suffix))
  return key ? files[key] : undefined
}

type Variant = { id: string; width: number; height: number }
export type IllustrationSet = { desktop: Variant; tablet: Variant; mobile: Variant }

export const STEP_PREVIEWS: IllustrationSet[] = [
  {
    desktop: { id: '54697:13499', width: 295, height: 185 },
    tablet: { id: '54697:13750', width: 250, height: 156 },
    mobile: { id: '54697:14001', width: 276, height: 148 },
  },
  {
    desktop: { id: '54697:13507', width: 295, height: 185 },
    tablet: { id: '54697:13758', width: 250, height: 156 },
    mobile: { id: '54697:14009', width: 276, height: 148 },
  },
  {
    desktop: { id: '54697:13515', width: 295, height: 185 },
    tablet: { id: '54697:13766', width: 250, height: 156 },
    mobile: { id: '54697:14017', width: 276, height: 148 },
  },
]

export const APP_PRESENTATION: IllustrationSet = {
  desktop: { id: '54712:14519', width: 720, height: 510 },
  tablet: { id: '54712:14848', width: 688, height: 420 },
  mobile: { id: '54712:15177', width: 342, height: 450 },
}
