/**
 * Routes du site public et des parcours ACC atteints depuis lui (docs/design/NAVIGATION.md).
 * /connexion (ACC-02) et /rattachement (ACC-07, compte connecté) sont construits : voir KNOWN_ISSUES §F et §G.
 */
export const publicRoutes = {
  home: '/',
  about: '/a-propos',
  features: '/fonctionnalites',
  institutions: '/etablissements',
  contact: '/contact',
  help: '/faq',
  legalNotice: '/legal/mentions-legales',
  privacy: '/legal/confidentialite',
  terms: '/legal/conditions',
  cookies: '/legal/cookies',
  login: '/connexion',
  join: '/rattachement',
} as const
