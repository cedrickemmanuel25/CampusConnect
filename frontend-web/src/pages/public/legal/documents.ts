import { publicRoutes } from '@/components/navigation/publicRoutes'

/**
 * PUB-06 — documents du centre juridique, repris mot pour mot de la maquette
 * (« Document juridique » des cadres Mentions légales, Confidentialité, Conditions, Cookies).
 * Les textes définitifs (éditeur, hébergeur, durées de conservation…) restent à fournir : voir KNOWN_ISSUES E12.
 */
export type LegalDocumentId = 'legal-notice' | 'privacy' | 'terms' | 'cookies'

export type LegalArticle = { id: string; title: string; body: string }

export type LegalDocument = {
  id: LegalDocumentId
  /** Libellé de l'onglet « DOC|n ». */
  tab: string
  path: string
  title: string
  summary: string
  articles: LegalArticle[]
}

export const LEGAL_DOCUMENTS: LegalDocument[] = [
  {
    id: 'legal-notice',
    tab: 'Mentions légales',
    path: publicRoutes.legalNotice,
    title: 'Mentions légales',
    summary: 'Identifiez le projet, son éditeur et le cadre de publication des informations.',
    articles: [
      {
        id: 'editeur',
        title: '1. Éditeur du site',
        body: 'CAMPUS CONNECT est un projet de plateforme numérique pour l’enseignement supérieur en Côte d’Ivoire. L’identité juridique de l’éditeur, son siège et ses coordonnées ne sont pas encore communiqués.',
      },
      {
        id: 'hebergement',
        title: '2. Hébergement et publication',
        body: 'L’identité de l’hébergeur et les coordonnées du responsable de publication seront précisées avant l’ouverture du service.',
      },
      {
        id: 'responsabilites',
        title: '3. Responsabilités',
        body: 'La plateforme fournit une infrastructure commune. Les inscriptions, décisions pédagogiques et résultats officiels relèvent des personnes habilitées de chaque établissement.',
      },
      {
        id: 'contenus-publics',
        title: '4. Contenus publics',
        body: 'Seules les informations approuvées pour publication sont destinées au site public. Les dossiers scolaires et résultats nominatifs ne sont pas accessibles aux visiteurs.',
      },
      {
        id: 'nous-contacter',
        title: '5. Nous contacter',
        body: 'Pour une question relative au projet ou à la publication d’un contenu, utilisez le formulaire de contact.',
      },
    ],
  },
  {
    id: 'privacy',
    tab: 'Confidentialité',
    path: publicRoutes.privacy,
    title: 'Politique de confidentialité',
    summary: 'Comprendre les données utilisées, leurs finalités et vos droits.',
    articles: [
      {
        id: 'responsable',
        title: '1. Responsable du traitement',
        body: 'Le rôle de CAMPUS CONNECT et celui de chaque établissement doivent être déterminés selon le traitement réel. L’identité et les coordonnées du responsable compétent seront précisées avant toute collecte réelle.',
      },
      {
        id: 'donnees-finalites',
        title: '2. Données et finalités',
        body: 'Les identités, dossiers scolaires, notes, présences et justificatifs servent à la gestion académique autorisée. Les messages et candidatures servent aux échanges et démarches concernés. Les coordonnées du formulaire public servent à traiter la demande.',
      },
      {
        id: 'acces-destinataires',
        title: '3. Accès et destinataires',
        body: 'Les accès sont limités au rôle, au rattachement et à l’objet autorisé. Les établissements disposent de contextes séparés. Un recruteur n’accède qu’aux candidatures explicitement transmises à son offre.',
      },
      {
        id: 'conservation',
        title: '4. Conservation des données',
        body: 'Les durées doivent être définies selon la finalité et les obligations applicables. Les dossiers officiels peuvent nécessiter un archivage institutionnel. Les durées définitives des contacts, CV, messages et journaux restent à arrêter.',
      },
      {
        id: 'securite-transferts',
        title: '5. Sécurité et transferts',
        body: 'Le projet prévoit des contrôles d’accès, la révocation des sessions, le chiffrement des communications et la protection des sauvegardes. Les lieux de stockage, sous-traitants et éventuels transferts seront précisés avant ouverture.',
      },
      {
        id: 'droits',
        title: '6. Vos droits et vos demandes',
        body: 'Vous pourrez adresser vos demandes d’accès ou de rectification et les autres demandes applicables au responsable compétent. En attendant la désignation d’un contact dédié, le formulaire du projet permet de demander une orientation.',
      },
    ],
  },
  {
    id: 'terms',
    tab: 'Conditions',
    path: publicRoutes.terms,
    title: 'Conditions d’utilisation',
    summary: 'Le cadre d’accès et d’utilisation des services de CAMPUS CONNECT.',
    articles: [
      {
        id: 'objet',
        title: '1. Objet des services',
        body: 'CAMPUS CONNECT réunit des services académiques, administratifs, communautaires et professionnels. Les fonctionnalités accessibles dépendent de l’établissement, du rôle et des services activés.',
      },
      {
        id: 'compte-rattachement',
        title: '2. Compte et rattachement',
        body: 'L’accès aux espaces privés nécessite un compte actif et les habilitations correspondantes. Un rattachement non vérifié ne donne pas accès aux dossiers scolaires.',
      },
      {
        id: 'utilisation',
        title: '3. Utilisation du compte',
        body: 'Les identifiants doivent rester confidentiels. Chaque utilisateur doit respecter les droits qui lui sont attribués et ne pas tenter d’accéder aux données d’un autre contexte.',
      },
      {
        id: 'contenus-decisions',
        title: '4. Contenus et décisions académiques',
        body: 'Les informations officielles sont publiées par les personnes habilitées. Les décisions de scolarité, les jurys et les corrections de notes relèvent de l’autorité compétente.',
      },
      {
        id: 'disponibilite',
        title: '5. Disponibilité et assistance',
        body: 'Les services peuvent dépendre du réseau, de la maintenance et de l’activation institutionnelle. Les questions générales sont traitées par l’aide publique et le contact ; les demandes privées nécessitent une connexion.',
      },
      {
        id: 'application',
        title: '6. Application des conditions',
        body: 'Les conditions définitives, leurs modalités de modification et leur date d’application devront être approuvées avant ouverture.',
      },
    ],
  },
  {
    id: 'cookies',
    tab: 'Cookies',
    path: publicRoutes.cookies,
    title: 'Cookies et traceurs',
    summary: 'Des informations transparentes sur les technologies utilisées par le site.',
    articles: [
      {
        id: 'necessaires',
        title: '1. Traceurs nécessaires',
        body: 'Les informations sur les traceurs nécessaires seront précisées après inventaire des technologies réellement utilisées par le site et ses services.',
      },
      {
        id: 'facultatifs',
        title: '2. Traceurs facultatifs',
        body: 'Aucun usage de traceur facultatif n’est confirmé à ce stade. Si de tels traceurs sont utilisés, ils seront décrits et soumis au consentement préalable lorsque requis.',
      },
      {
        id: 'preferences',
        title: '3. Vos préférences',
        body: 'Les choix de consentement et les moyens de les modifier seront disponibles uniquement si des traceurs facultatifs concernés sont effectivement utilisés.',
      },
      {
        id: 'questions',
        title: '4. Questions sur la confidentialité',
        body: 'Pour toute question relative aux données personnelles ou aux technologies du site, contactez l’équipe du projet.',
      },
    ],
  },
]

/** « Date d'application : non fixée » sur les quatre documents. */
export const LEGAL_EFFECTIVE_DATE = 'Date d’application : non fixée'
