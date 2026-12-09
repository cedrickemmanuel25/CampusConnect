/**
 * ACC-11 Centre d'aide et contact, Web : contenu STATIQUE repris mot pour mot des maquettes validées
 * (section Figma 7796:10645 : home, cat-*, account, security, attachment, technical, public*).
 * Aucune API d'aide n'existe : les thèmes et articles sont ceux des maquettes, rien n'est ajouté
 * (KNOWN_ISSUES §M). La recherche filtre réellement ce contenu (même principe que PUB-05, §E11).
 */
import bookIcon from '@/assets/help/livre.svg'
import phoneIcon from '@/assets/help/telephone.svg'
import shieldIcon from '@/assets/help/securite.svg'
import themeAccount from '@/assets/help/theme-compte.svg'
import themeAttachment from '@/assets/help/theme-rattachement.svg'
import themeSecurity from '@/assets/help/theme-securite.svg'
import themeTechnical from '@/assets/help/theme-technique.svg'
import userIcon from '@/assets/help/compte.svg'

export type HelpThemeId = 'account' | 'security' | 'attachment' | 'technical'

export interface HelpTheme {
  id: HelpThemeId
  /** Segment d'URL : /aide/themes/:slug */
  slug: string
  title: string
  description: string
  /** Icône 24 de la ligne « Parcourir par thème » (tuile Blue Soft 48) */
  icon: string
  /** Tuile 52 de l'en-tête de la page thème */
  tile: string
  /** Visible sans connexion (maquette « public » : Compte et connexion, Assistance technique) */
  isPublic: boolean
}

export interface HelpStep {
  title: string
  text: string
}

export interface HelpArticle {
  id: HelpThemeId
  /** Segment d'URL : /aide/articles/:slug */
  slug: string
  theme: HelpThemeId
  title: string
  summary: string
  steps: readonly [HelpStep, HelpStep, HelpStep]
}

export const HELP_THEMES: readonly HelpTheme[] = [
  {
    id: 'account',
    slug: 'compte-et-connexion',
    title: 'Compte et connexion',
    description: 'Identifiants et récupération',
    icon: userIcon,
    tile: themeAccount,
    isPublic: true,
  },
  {
    id: 'security',
    slug: 'securite-du-compte',
    title: 'Sécurité du compte',
    description: 'Mot de passe et sessions',
    icon: shieldIcon,
    tile: themeSecurity,
    isPublic: false,
  },
  {
    id: 'attachment',
    slug: 'rattachement-institutionnel',
    title: 'Rattachement institutionnel',
    description: 'Établissement et suivi',
    icon: bookIcon,
    tile: themeAttachment,
    isPublic: false,
  },
  {
    id: 'technical',
    slug: 'assistance-technique',
    title: 'Assistance technique',
    description: 'Incidents et connexion',
    icon: phoneIcon,
    tile: themeTechnical,
    isPublic: true,
  },
]

/** Un article par thème (cat-* : « ARTICLES DISPONIBLES » n'en liste qu'un). */
export const HELP_ARTICLES: readonly HelpArticle[] = [
  {
    id: 'account',
    slug: 'recuperer-mon-mot-de-passe',
    theme: 'account',
    title: 'Comment récupérer mon mot de passe ?',
    summary: 'Retrouvez l’accès à votre compte grâce au parcours sécurisé de récupération.',
    steps: [
      { title: 'Depuis la connexion', text: 'Sélectionnez « Mot de passe oublié ».' },
      {
        title: 'Identifiez votre compte',
        text: 'Renseignez les informations demandées dans le parcours sécurisé.',
      },
      {
        title: 'Nouveau mot de passe',
        text: 'Suivez les instructions de récupération pour retrouver votre accès.',
      },
    ],
  },
  {
    id: 'security',
    slug: 'gerer-mes-appareils-connectes',
    theme: 'security',
    title: 'Comment gérer mes appareils connectés ?',
    summary: 'Gardez le contrôle sur les appareils et les accès de votre compte.',
    steps: [
      { title: 'Ouvrir la sécurité', text: 'Accédez aux paramètres de sécurité du compte.' },
      {
        title: 'Consulter vos sessions',
        text: 'Vérifiez les appareils et leur dernière activité disponible.',
      },
      {
        title: 'Révoquer une session',
        text: 'Fermez une session inconnue. En cas d’échec, suivez le message affiché.',
      },
    ],
  },
  {
    id: 'attachment',
    slug: 'suivre-mon-rattachement',
    theme: 'attachment',
    title: 'Comment suivre mon rattachement ?',
    summary: 'Consultez le suivi de votre demande auprès de l’établissement.',
    steps: [
      { title: 'Consulter le suivi', text: 'Retrouvez le statut de votre demande.' },
      { title: 'Vérification', text: 'Le service habilité vérifie les informations du dossier.' },
      { title: 'Droits d’accès', text: 'Suivez les instructions affichées selon votre statut.' },
    ],
  },
  {
    id: 'technical',
    slug: 'resoudre-un-probleme-de-connexion',
    theme: 'technical',
    title: 'Résoudre un problème de connexion',
    summary: 'Vérifiez le réseau et les informations affichées par le service.',
    steps: [
      { title: 'Vérifier le réseau', text: 'Contrôlez votre connexion Internet.' },
      { title: 'Relancer la page', text: 'Consultez le message d’erreur ou de maintenance.' },
      { title: 'Demander de l’aide', text: 'Utilisez uniquement un canal d’assistance autorisé.' },
    ],
  },
]

/** « Articles populaires » (home) et « SUGGESTIONS » (empty : account puis technical). */
export const POPULAR_ARTICLES: readonly HelpThemeId[] = [
  'account',
  'security',
  'attachment',
  'technical',
]
export const SUGGESTED_ARTICLES: readonly HelpThemeId[] = ['account', 'technical']

export function visibleThemes(isPublic: boolean): HelpTheme[] {
  return HELP_THEMES.filter((t) => !isPublic || t.isPublic)
}

export function visibleArticles(ids: readonly HelpThemeId[], isPublic: boolean): HelpArticle[] {
  return ids
    .map((id) => HELP_ARTICLES.find((a) => a.id === id))
    .filter((a): a is HelpArticle => a !== undefined && (!isPublic || themeOf(a.theme).isPublic))
}

export function themeOf(id: HelpThemeId): HelpTheme {
  return HELP_THEMES.find((t) => t.id === id) ?? HELP_THEMES[0]
}

export function themeBySlug(slug: string | undefined): HelpTheme | undefined {
  return HELP_THEMES.find((t) => t.slug === slug)
}

export function articleBySlug(slug: string | undefined): HelpArticle | undefined {
  return HELP_ARTICLES.find((a) => a.slug === slug)
}

export function articleOfTheme(id: HelpThemeId): HelpArticle {
  return HELP_ARTICLES.find((a) => a.theme === id) ?? HELP_ARTICLES[0]
}

function normalize(text: string): string {
  return text
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[’']/g, ' ')
    .toLowerCase()
}

/**
 * Recherche plein texte : chaque mot saisi doit apparaître dans le titre, le résumé, les étapes, le
 * thème ou sa description. « connexion » donne les deux articles de la maquette results (récupération
 * du mot de passe, problème de connexion).
 */
export function searchArticles(query: string, isPublic: boolean): HelpArticle[] {
  const words = normalize(query)
    .split(/[^a-z0-9]+/)
    .filter(Boolean)
  if (words.length === 0) return []
  return HELP_ARTICLES.filter((article) => {
    const theme = themeOf(article.theme)
    if (isPublic && !theme.isPublic) return false
    const haystack = normalize(
      [
        article.title,
        article.summary,
        ...article.steps.flatMap((s) => [s.title, s.text]),
        theme.title,
        theme.description,
      ].join(' '),
    )
    return words.every((word) => haystack.includes(word))
  })
}

export const helpPaths = {
  home: '/aide',
  search: (q: string) => `/aide/recherche?q=${encodeURIComponent(q)}`,
  theme: (theme: HelpTheme) => `/aide/themes/${theme.slug}`,
  article: (article: HelpArticle) => `/aide/articles/${article.slug}`,
  contact: '/aide/contact',
} as const
