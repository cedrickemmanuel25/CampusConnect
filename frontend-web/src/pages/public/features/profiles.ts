import administration from '@/assets/public/photos/campus-chapters-administration.jpg'
import apprendre from '@/assets/public/photos/living-campus-apprendre.jpg'
import construire from '@/assets/public/photos/living-campus-construire.jpg'
import partager from '@/assets/public/photos/living-campus-partager.jpg'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import type { IconName } from '@/components/ui/Icon'

/**
 * Contenu de l'« Explorateur de profils » de PUB-02 (« PUB-02 / Explorateur / desktop »,
 * 54849:14903, variantes Profil=…). Textes repris tels quels des maquettes ; « À venir »
 * correspond au champ « Disponibilité » des cartes.
 */
export type Feature = {
  title: string
  description: string
  channel: string
  /** Pictogramme de la bibliothèque d'icônes Figma (choix de mise en page, KNOWN_ISSUES E14). */
  icon: IconName
  upcoming?: boolean
}

export type Profile = {
  key: string
  tab: string
  photo: string
  title: string
  presentation: string
  condition: string
  cta: { label: string; to: string }
  features: Feature[]
}

export const PROFILES: Profile[] = [
  {
    key: 'etudiants',
    tab: 'Étudiants',
    photo: partager,
    title: 'Vivez pleinement vos études.',
    presentation: 'Un quotidien universitaire plus simple, des cours aux démarches.',
    condition: 'Rejoignez votre établissement pour accéder à vos services.',
    cta: { label: 'Rejoindre mon établissement', to: publicRoutes.join },
    features: [
      {
        title: 'Cours et ressources',
        icon: 'book',
        description: 'Retrouvez vos supports autorisés.',
        channel: 'Mobile + Web',
      },
      {
        title: 'Agenda et examens',
        icon: 'calendar',
        description: 'Consultez les séances et examens publiés.',
        channel: 'Mobile + Web',
      },
      {
        title: 'Résultats et assiduité',
        icon: 'award',
        description: 'Suivez vos résultats validés et présences.',
        channel: 'Mobile + Web',
      },
      {
        title: 'Communauté et bibliothèque',
        icon: 'users',
        description: 'Échangez dans les groupes et consultez les ressources.',
        channel: 'Mobile + Web',
        upcoming: true,
      },
      {
        title: 'Démarches et documents',
        icon: 'file',
        description: 'Suivez vos demandes administratives.',
        channel: 'Mobile + Web',
        upcoming: true,
      },
      {
        title: 'Stages et emplois',
        icon: 'brief',
        description: 'Découvrez les offres et suivez vos candidatures.',
        channel: 'Mobile + Web',
        upcoming: true,
      },
    ],
  },
  {
    key: 'enseignants',
    tab: 'Enseignants',
    photo: apprendre,
    title: 'Enseignez avec plus de sérénité.',
    presentation: 'Organisez vos enseignements et accompagnez vos étudiants.',
    condition: 'Connectez-vous avec le compte attribué par votre établissement.',
    cta: { label: 'Se connecter', to: publicRoutes.login },
    features: [
      {
        title: 'Agenda et groupes',
        icon: 'calendar',
        description: 'Retrouvez vos séances et affectations.',
        channel: 'Mobile + Web',
      },
      {
        title: 'Cours et supports',
        icon: 'book',
        description: 'Publiez les ressources des groupes affectés.',
        channel: 'Mobile + Web',
      },
      {
        title: 'Présences',
        icon: 'check',
        description: 'Enregistrez l’appel et proposez les corrections.',
        channel: 'Mobile + Web',
      },
      {
        title: 'Notes et évaluations',
        icon: 'award',
        description: 'Préparez les notes et transmettez-les pour validation sur le Web.',
        channel: 'Web + brouillon mobile',
      },
      {
        title: 'Annonces ciblées',
        icon: 'message',
        description: 'Informez les groupes concernés.',
        channel: 'Mobile + Web',
      },
      {
        title: 'Quiz et devoirs',
        icon: 'file',
        description: 'Préparez les évaluations prévues.',
        channel: 'Web',
        upcoming: true,
      },
    ],
  },
  {
    key: 'etablissements',
    tab: 'Établissements',
    photo: administration,
    title: 'Faites avancer votre établissement.',
    presentation: 'Coordonnez vos équipes, vos formations et la scolarité.',
    condition: 'Contactez-nous pour découvrir les services réservés à votre établissement.',
    cta: { label: 'Demander une démonstration', to: publicRoutes.contact },
    features: [
      {
        title: 'Parcours et inscriptions',
        icon: 'users',
        description: 'Gérez les dossiers et inscriptions.',
        channel: 'Web + suivi mobile',
      },
      {
        title: 'Organisation académique',
        icon: 'grid',
        description: 'Structurez formations, campus et plannings.',
        channel: 'Web + suivi mobile',
      },
      {
        title: 'Assiduité et jurys LMD',
        icon: 'award',
        description: 'Contrôlez les présences et préparez les décisions.',
        channel: 'Web + suivi mobile',
      },
      {
        title: 'Documents officiels',
        icon: 'file',
        description: 'Émettez des documents sous mandat.',
        channel: 'Web',
        upcoming: true,
      },
      {
        title: 'Bibliothèque et communauté',
        icon: 'library',
        description: 'Gérez les ressources et groupes délégués.',
        channel: 'Web spécialisé',
        upcoming: true,
      },
      {
        title: 'Pilotage et communication',
        icon: 'message',
        description: 'Suivez les indicateurs et annonces locales.',
        channel: 'Web + suivi mobile',
      },
    ],
  },
  {
    key: 'entreprises',
    tab: 'Entreprises',
    photo: construire,
    title: 'Rencontrez les talents de demain.',
    presentation: 'Découvrez les futurs services de recrutement et de suivi des candidatures.',
    condition:
      'Les services de recrutement seront accessibles sur le Web aux entreprises vérifiées.',
    cta: { label: 'Contacter le projet', to: publicRoutes.contact },
    features: [
      {
        title: 'Profil entreprise',
        icon: 'brief',
        description: 'Présentez votre organisation après contrôle.',
        channel: 'Web',
        upcoming: true,
      },
      {
        title: 'Offres de stage',
        icon: 'file',
        description: 'Publiez des stages selon le contrôle prévu.',
        channel: 'Web',
        upcoming: true,
      },
      {
        title: 'Offres d’emploi',
        icon: 'brief',
        description: 'Présentez des opportunités avec une échéance.',
        channel: 'Web',
        upcoming: true,
      },
      {
        title: 'Candidatures reçues',
        icon: 'users',
        description: 'Consultez seulement les dossiers transmis.',
        channel: 'Web',
        upcoming: true,
      },
      {
        title: 'Suivi des candidatures',
        icon: 'check',
        description: 'Actualisez les statuts des candidatures.',
        channel: 'Web',
        upcoming: true,
      },
      {
        title: 'Gestion des offres',
        icon: 'grid',
        description: 'Suivez et clôturez vos offres.',
        channel: 'Web',
        upcoming: true,
      },
    ],
  },
]
