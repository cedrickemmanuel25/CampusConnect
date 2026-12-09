import { publicRoutes } from '@/components/navigation/publicRoutes'

/**
 * PUB-05 — questions publiques de la maquette « P05-H / Recherche interactive » (vues Réponse 1 à 10),
 * reprises mot pour mot, avec le lien de chaque réponse (NAV|login, NAV|join, NAV|contact…).
 */
export type HelpTopicId = 'access' | 'join' | 'channels' | 'privacy' | 'support'

export type HelpTopic = {
  id: HelpTopicId
  /** Libellé de la puce « TOPIC|n » (et texte placé dans la saisie). */
  chip: string
  /** Catégorie affichée sur les résultats et les réponses. */
  category: string
}

export const HELP_TOPICS: HelpTopic[] = [
  { id: 'access', chip: 'Connexion', category: 'Accès et connexion' },
  { id: 'join', chip: 'Rattachement', category: 'Rattachement' },
  { id: 'channels', chip: 'Mobile et Web', category: 'Mobile et Web' },
  { id: 'privacy', chip: 'Confidentialité', category: 'Confidentialité' },
  { id: 'support', chip: 'Support', category: 'Support' },
]

export type HelpEntry = {
  id: string
  topic: HelpTopicId
  question: string
  answer: string
  link: { label: string; to: string }
}

export const HELP_ENTRIES: HelpEntry[] = [
  {
    id: 'connexion',
    topic: 'access',
    question: 'Comment me connecter ?',
    answer:
      'Utilisez votre compte actif, puis sélectionnez votre établissement et votre rôle si plusieurs espaces sont disponibles.',
    link: { label: 'Se connecter →', to: publicRoutes.login },
  },
  {
    id: 'mot-de-passe',
    topic: 'access',
    question: 'J’ai oublié mon mot de passe. Que faire ?',
    answer:
      'Depuis la connexion, utilisez la récupération du mot de passe. Le lien de réinitialisation est limité dans le temps.',
    link: { label: 'Accéder à la connexion →', to: publicRoutes.login },
  },
  {
    id: 'rejoindre',
    topic: 'join',
    question: 'Comment rejoindre mon établissement ?',
    answer:
      'Utilisez une invitation ou soumettez une demande de rattachement. Votre scolarité vérifie votre dossier avant d’activer vos accès.',
    link: { label: 'Demander un rattachement →', to: publicRoutes.join },
  },
  {
    id: 'etablissement-absent',
    topic: 'join',
    question: 'Mon établissement ne figure pas dans la liste.',
    answer: 'Contactez le projet pour vous renseigner sur la participation de votre établissement.',
    link: { label: 'Contacter le projet →', to: publicRoutes.contact },
  },
  {
    id: 'services-mobile',
    topic: 'channels',
    question: 'Quels services sont accessibles sur mobile ?',
    answer:
      'Les étudiants, enseignants et équipes universitaires disposent de services adaptés à leur rôle. Certaines opérations de gestion restent réservées au Web.',
    link: { label: 'Découvrir les fonctionnalités →', to: publicRoutes.features },
  },
  {
    id: 'telecharger',
    topic: 'channels',
    question: 'Où télécharger l’application ?',
    answer:
      'Les liens de téléchargement seront proposés lorsque la disponibilité de l’application sera confirmée.',
    link: { label: 'Retour à l’accueil →', to: publicRoutes.home },
  },
  {
    id: 'donnees',
    topic: 'privacy',
    question: 'Qui peut consulter mes données ?',
    answer:
      'Les accès aux informations privées dépendent de votre rôle et de votre rattachement. Les données des établissements sont séparées.',
    link: { label: 'Consulter la politique de confidentialité →', to: publicRoutes.privacy },
  },
  {
    id: 'mot-de-passe-support',
    topic: 'privacy',
    question: 'Dois-je transmettre mon mot de passe au support ?',
    answer:
      'Non. Ne communiquez jamais votre mot de passe ni de documents sensibles dans un message public.',
    link: { label: 'Contacter le projet →', to: publicRoutes.contact },
  },
  {
    id: 'aide',
    topic: 'support',
    question: 'Comment obtenir de l’aide ?',
    answer:
      'Consultez les réponses publiques ou contactez le projet si vous ne pouvez pas accéder à votre compte.',
    link: { label: 'Contacter le projet →', to: publicRoutes.contact },
  },
  {
    id: 'suivi-ticket',
    topic: 'support',
    question: 'Comment suivre une demande de support ?',
    answer:
      'Connectez-vous à votre compte pour consulter vos tickets et leurs réponses. Aucun ticket privé n’est accessible publiquement.',
    link: { label: 'Se connecter →', to: publicRoutes.login },
  },
]

/** « Recherches populaires » de la vue Accueil, dans l'ordre de la maquette. */
export const POPULAR_IDS = ['rejoindre', 'mot-de-passe', 'telecharger']

/**
 * « Suggestions de recherche » de la vue Recherche. Les trois premières ouvrent un sujet
 * (SAMPLE|2-4 → vues Connexion, Rattachement, Mobile et Web) ; « Paiement » est une saisie libre
 * (SAMPLE|7 → vue Aucun résultat).
 */
export const SUGGESTIONS: { label: string; topic?: HelpTopicId }[] = [
  { label: 'Connexion', topic: 'access' },
  { label: 'Rattachement', topic: 'join' },
  { label: 'Application mobile', topic: 'channels' },
  { label: 'Paiement' },
]

export function topicOf(id: HelpTopicId): HelpTopic {
  return HELP_TOPICS.find((t) => t.id === id) ?? HELP_TOPICS[0]
}

function normalize(text: string): string {
  return text.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[’']/g, ' ').toLowerCase()
}

/** Recherche plein texte : chaque mot saisi doit apparaître dans la question, la réponse ou la catégorie. */
export function searchHelp(query: string): HelpEntry[] {
  const words = normalize(query)
    .split(/[^a-z0-9]+/)
    .filter(Boolean)
  if (words.length === 0) return []
  return HELP_ENTRIES.filter((entry) => {
    const haystack = normalize(`${entry.question} ${entry.answer} ${topicOf(entry.topic).category}`)
    return words.every((word) => haystack.includes(word))
  })
}
