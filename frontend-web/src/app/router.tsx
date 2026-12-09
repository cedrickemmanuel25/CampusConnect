import { createBrowserRouter } from 'react-router'
import { AuthLayout } from '@/layouts/AuthLayout'
import { AccountLayout } from '@/pages/account/AccountLayout'
import { CorrectionPage } from '@/pages/account/CorrectionPage'
import { PreferencesTab } from '@/pages/account/PreferencesTab'
import { ProfileTab } from '@/pages/account/ProfileTab'
import { SecurityTab } from '@/pages/account/SecurityTab'
import { SessionsPage } from '@/pages/account/SessionsPage'
import { PublicLayout } from '@/layouts/PublicLayout'
import { ActivationPage } from '@/pages/auth/ActivationPage'
import { JoinPage } from '@/pages/auth/join/JoinPage'
import { TrackingPage } from '@/pages/auth/join/TrackingPage'
import { LoginPage } from '@/pages/auth/LoginPage'
import { RecoveryPage } from '@/pages/auth/RecoveryPage'
import { ResetPasswordPage } from '@/pages/auth/ResetPasswordPage'
import { SpacesPage } from '@/pages/auth/SpacesPage'
import { VerificationPage } from '@/pages/auth/VerificationPage'
import { AboutPage } from '@/pages/public/AboutPage'
import { ContactPage } from '@/pages/public/ContactPage'
import { FeaturesPage } from '@/pages/public/FeaturesPage'
import { HelpPage } from '@/pages/public/HelpPage'
import { HomePage } from '@/pages/public/HomePage'
import { InstitutionsPage } from '@/pages/public/InstitutionsPage'
import { LegalPage } from '@/pages/public/LegalPage'
import { AccessUnavailablePage } from '@/pages/status/AccessUnavailablePage'
import { ServiceUnavailablePage } from '@/pages/status/ServiceUnavailablePage'
import { NotificationPreferencesPage } from '@/pages/notifications/NotificationPreferencesPage'
import { NotificationsPage } from '@/pages/notifications/NotificationsPage'
import { NewTicketPage } from '@/pages/support/NewTicketPage'
import { TicketPage } from '@/pages/support/TicketPage'
import { TicketsPage } from '@/pages/support/TicketsPage'
import { HelpLayout } from '@/pages/help/HelpLayout'
import {
  HelpArticlePage,
  HelpContactPage,
  HelpHomePage,
  HelpSearchPage,
  HelpThemePage,
} from '@/pages/help/HelpPages'
import { DevStatus } from './dev/DevStatus'

/**
 * Routeur du front Web CAMPUS CONNECT.
 *
 * Site public (maquettes validées PUB-01…06, gabarit commun en-tête + pied de page) :
 * - `/` : PUB-01 Accueil ;
 * - `/fonctionnalites` : PUB-02 Fonctionnalités ;
 * - `/etablissements` : PUB-03 Établissements participants ;
 * - `/contact` : PUB-04 Contact et démonstration ;
 * - `/a-propos` : page « À propos » (hors maquette, assemblée à partir des sections validées, KNOWN_ISSUES E13) ;
 * - `/faq` : PUB-05 Aide publique ;
 * - `/legal/mentions-legales`, `/legal/confidentialite`, `/legal/conditions`, `/legal/cookies` :
 *   PUB-06 Informations légales (voir docs/design/NAVIGATION.md).
 *
 * Écrans d'accès (gabarit « Architectural Portal », maquettes ACC Web 1440 × 900) :
 * - `/connexion` : ACC-02 Connexion ;
 * - `/verification` : ACC-03 Vérification supplémentaire (seulement si le serveur exige un second facteur) ;
 * - `/mot-de-passe/oublie` : ACC-04 Récupération de compte ;
 * - `/mot-de-passe/reinitialiser?token=…` : ACC-05 Nouveau mot de passe (lien reçu par e-mail) ;
 * - `/espaces` : ACC-06 Choix de l'établissement et du rôle.
 *
 * Compte connecté (maquettes ACC Web 1440 × 900, sans coquille d'espace pour l'instant, KNOWN_ISSUES §H4) :
 * - `/compte`, `/compte/securite`, `/compte/preferences`, `/compte/correction` : ACC-09 Profil et
 *   sécurité du compte (onglets Profil, Sécurité du compte, Préférences ; correction administrative) ;
 * - `/compte/sessions` : ACC-10 Appareils et sessions.
 *
 * Centre d'aide ACC-11 (connecté ou public selon la session) : `/aide`, `/aide/recherche?q=…`,
 * `/aide/themes/:theme`, `/aide/articles/:article`, `/aide/contact` ; ACC-12 : `/aide/tickets…`.
 *
 * Toute autre adresse affiche encore l'écran TECHNIQUE de vérification de l'environnement (connexion à
 * l'API), qui n'appartient pas aux maquettes et sera retiré quand les écrans ACC et les espaces arriveront.
 */
export const router = createBrowserRouter([
  {
    element: <PublicLayout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'fonctionnalites', element: <FeaturesPage /> },
      { path: 'etablissements', element: <InstitutionsPage /> },
      { path: 'contact', element: <ContactPage /> },
      { path: 'a-propos', element: <AboutPage /> },
      { path: 'faq', element: <HelpPage /> },
      { path: 'legal/mentions-legales', element: <LegalPage doc="legal-notice" /> },
      { path: 'legal/confidentialite', element: <LegalPage doc="privacy" /> },
      { path: 'legal/conditions', element: <LegalPage doc="terms" /> },
      { path: 'legal/cookies', element: <LegalPage doc="cookies" /> },
    ],
  },
  {
    element: <AuthLayout />,
    children: [
      { path: 'connexion', element: <LoginPage /> },
      { path: 'verification', element: <VerificationPage /> },
      { path: 'mot-de-passe/oublie', element: <RecoveryPage /> },
      { path: 'mot-de-passe/reinitialiser', element: <ResetPasswordPage /> },
      { path: 'espaces', element: <SpacesPage /> },
      { path: 'rattachement', element: <JoinPage /> },
      { path: 'rattachement/:id', element: <TrackingPage /> },
      { path: 'invitation', element: <JoinPage mode="invitation" /> },
      { path: 'confirmer-email', element: <JoinPage mode="confirm" /> },
      { path: 'activer-compte', element: <ActivationPage /> },
    ],
  },
  { path: 'compte/sessions', element: <SessionsPage /> },
  { path: 'acces-indisponible', element: <AccessUnavailablePage /> },
  { path: 'maintenance', element: <ServiceUnavailablePage /> },
  { path: 'notifications', element: <NotificationsPage /> },
  { path: 'notifications/preferences', element: <NotificationPreferencesPage /> },
  {
    path: 'aide',
    element: <HelpLayout />,
    children: [
      { index: true, element: <HelpHomePage /> },
      { path: 'recherche', element: <HelpSearchPage /> },
      { path: 'themes/:theme', element: <HelpThemePage /> },
      { path: 'articles/:article', element: <HelpArticlePage /> },
      { path: 'contact', element: <HelpContactPage /> },
    ],
  },
  { path: 'aide/tickets', element: <TicketsPage /> },
  { path: 'aide/tickets/nouveau', element: <NewTicketPage /> },
  { path: 'aide/tickets/:id', element: <TicketPage /> },
  {
    path: 'compte',
    element: <AccountLayout />,
    children: [
      { index: true, element: <ProfileTab /> },
      { path: 'securite', element: <SecurityTab /> },
      { path: 'preferences', element: <PreferencesTab /> },
      { path: 'correction', element: <CorrectionPage /> },
    ],
  },
  {
    path: '*',
    element: <DevStatus />,
  },
])
