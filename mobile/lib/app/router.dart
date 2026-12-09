import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/theme/nexus_tokens.g.dart';
import '../dev/dev_status_screen.dart';
import '../features/account/presentation/account_routes.dart';
import '../features/account/presentation/correction_screen.dart';
import '../features/account/presentation/institution_screen.dart';
import '../features/account/presentation/preferences_screen.dart';
import '../features/account/presentation/profile_edit_screen.dart';
import '../features/account/presentation/profile_screen.dart';
import '../features/account/presentation/security_screen.dart';
import '../features/account/presentation/sessions_screen.dart';
import '../features/auth/presentation/access_unavailable_screen.dart';
import '../features/auth/presentation/auth_routes.dart';
import '../features/auth/presentation/join_screen.dart';
import '../features/auth/presentation/login_screen.dart';
import '../features/auth/presentation/recovery_screen.dart';
import '../features/auth/presentation/reset_password_screen.dart';
import '../features/auth/presentation/service_unavailable_screen.dart';
import '../features/auth/presentation/spaces_screen.dart';
import '../features/auth/presentation/splash_screen.dart';
import '../features/auth/presentation/tracking_screen.dart';
import '../features/auth/presentation/verification_screen.dart';
import '../features/notifications/presentation/notification_preferences_screen.dart';
import '../features/notifications/presentation/notifications_screen.dart';
import '../features/help/data/help_content.dart';
import '../features/help/presentation/help_screens.dart';
import '../features/support/data/support_repository.dart';
import '../features/support/presentation/new_ticket_screen.dart';
import '../features/support/presentation/ticket_screen.dart';
import '../features/support/presentation/tickets_screen.dart';

/// Routeur go_router de l'application.
///
/// Écrans d'accès réalisés (maquettes mobiles validées, docs/design/NAVIGATION.md) :
/// ACC-01 /m/demarrage, ACC-02 /m/connexion, ACC-03 /m/verification,
/// ACC-04 /m/mot-de-passe/oublie, ACC-05 /m/mot-de-passe/reinitialiser?token=, ACC-06 /m/espaces,
/// ACC-07 /m/rattachement, ACC-08 /m/rattachement/:id, ACC-09 /m/compte (+ informations,
/// securite, etablissement, etablissement/correction, preferences), ACC-10 /m/compte/sessions,
/// ACC-11 /m/aide (+ recherche?q=, themes/:theme, articles/:article, contact ; mode connecté ou
/// public selon la session), ACC-12 /m/aide/tickets…,
/// ACC-14 /m/acces-indisponible?motif=, ACC-15 /m/maintenance?motif=&retour=.
/// Les shells /m/etudiant/…, /m/enseignant/… (tableaux de bord) ne sont pas encore réalisés.
///
/// La route '/' affiche un écran TECHNIQUE de vérification de l'environnement (hors maquettes).
final routerProvider = Provider<GoRouter>((ref) => createRouter());

/// Routeur de l'application (exposé pour les tests de widgets).
GoRouter createRouter({String initialLocation = AuthRoutes.start}) {
  return GoRouter(
    initialLocation: initialLocation,
    routes: [
      GoRoute(path: '/', builder: (context, state) => const DevStatusScreen()),
      _route(AuthRoutes.start, (_) => const SplashScreen()),
      _route(AuthRoutes.login, (_) => const LoginScreen()),
      _route(AuthRoutes.verification, (_) => const VerificationScreen()),
      _route(AuthRoutes.recovery, (_) => const RecoveryScreen()),
      _route(
        AuthRoutes.reset,
        (state) =>
            ResetPasswordScreen(token: state.uri.queryParameters['token']),
      ),
      _route(AuthRoutes.spaces, (_) => const SpacesScreen()),
      _route(AuthRoutes.join, (_) => const JoinScreen()),
      _route(
        AuthRoutes.joinTrackingPattern,
        (state) => TrackingScreen(
          requestId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
        ),
      ),
      _route(AccountRoutes.profile, (_) => const ProfileScreen()),
      _route(AccountRoutes.edit, (_) => const ProfileEditScreen()),
      _route(AccountRoutes.security, (_) => const SecurityScreen()),
      _route(AccountRoutes.institution, (_) => const InstitutionScreen()),
      _route(AccountRoutes.correction, (_) => const CorrectionScreen()),
      _route(AccountRoutes.preferences, (_) => const PreferencesScreen()),
      _route(AccountRoutes.sessions, (_) => const SessionsScreen()),
      _route(
        AccountRoutes.notifications,
        (state) => NotificationsScreen(
          unread: state.uri.queryParameters['filtre'] == 'non-lues',
        ),
      ),
      _route(
        AccountRoutes.notificationPreferences,
        (_) => const NotificationPreferencesScreen(),
      ),
      _route(AccountRoutes.help, (_) => const HelpScreen()),
      _route(
        HelpRoutes.searchPath,
        (state) =>
            HelpSearchScreen(query: state.uri.queryParameters['q'] ?? ''),
      ),
      _route(
        HelpRoutes.themePattern,
        (state) => HelpThemeScreen(slug: state.pathParameters['theme']),
      ),
      _route(
        HelpRoutes.articlePattern,
        (state) => HelpArticleScreen(slug: state.pathParameters['article']),
      ),
      _route(HelpRoutes.contact, (_) => const HelpContactScreen()),
      _route(
        AccountRoutes.tickets,
        (state) => TicketsScreen(
          filter: TicketFilter.parse(state.uri.queryParameters['filtre']),
        ),
      ),
      _route(AccountRoutes.newTicket, (_) => const NewTicketScreen()),
      _route(
        AccountRoutes.ticketPattern,
        (state) => TicketScreen(
          ticketId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          filter: state.extra is TicketFilter
              ? state.extra! as TicketFilter
              : TicketFilter.all,
        ),
      ),
      _route(
        AuthRoutes.accessUnavailablePath,
        (state) => AccessUnavailableScreen(
          motif: AccessMotif.parse(state.uri.queryParameters['motif']),
        ),
      ),
      _route(
        AuthRoutes.maintenancePath,
        (state) => ServiceUnavailableScreen(
          motif: state.uri.queryParameters['motif'],
          retour: state.uri.queryParameters['retour'],
        ),
      ),
    ],
  );
}

/// Transition « Dissolve » des maquettes (180 ms, ease-out).
GoRoute _route(String path, Widget Function(GoRouterState state) build) =>
    GoRoute(
      path: path,
      pageBuilder: (context, state) => CustomTransitionPage<void>(
        key: state.pageKey,
        child: build(state),
        transitionDuration: NexusDurations.base,
        reverseTransitionDuration: NexusDurations.base,
        transitionsBuilder: (context, animation, _, child) => FadeTransition(
          opacity: CurvedAnimation(parent: animation, curve: NexusCurves.out),
          child: child,
        ),
      ),
    );
