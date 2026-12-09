import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../auth/data/auth_repository.dart';
import '../../auth/presentation/auth_routes.dart';
import 'widgets/account_ui.dart';

/// Jeton refusé (401) en cours d'utilisation : purge locale puis ACC-14 « Votre accès a expiré »
/// (bouton « Se reconnecter »). Renvoie `true` si la session est perdue.
bool sessionLost(BuildContext context, WidgetRef ref, Object error) {
  if (error is! ApiException || error.kind != ApiErrorKind.unauthenticated) {
    return false;
  }
  ref.read(authRepositoryProvider).clearLocalSession();
  if (context.mounted) context.go(AuthRoutes.accessUnavailable('expired'));
  return true;
}

/// Overlay « Abandon des modifications » : [onLeave] seulement si l'utilisateur confirme.
Future<void> confirmAbandon(BuildContext context, VoidCallback onLeave) =>
    showAccountSheet<void>(
      context,
      icon: AccountIcons.sheetAlert,
      title: 'Quitter sans enregistrer ?',
      text: 'Les modifications non enregistrées seront perdues.',
      actionLabel: 'Abandonner les modifications',
      onAction: (sheet) {
        Navigator.of(sheet).pop();
        onLeave();
      },
      linkLabel: 'Continuer la modification',
    );

/// Overlay « Erreur réseau » : la saisie est conservée ; [onRetry] relance l'envoi.
Future<void> showSaveFailed(
  BuildContext context, {
  required VoidCallback onRetry,
  String text =
      'Vérifiez votre connexion. Les informations saisies sont conservées.',
}) => showAccountSheet<void>(
  context,
  icon: AccountIcons.sheetAlert,
  title: 'Enregistrement impossible',
  text: text,
  actionLabel: 'Réessayer',
  onAction: (sheet) {
    Navigator.of(sheet).pop();
    onRetry();
  },
  linkLabel: 'Revenir au formulaire',
);

/// Chargement impossible (aucune maquette dédiée) : message neutre et nouvel essai.
class AccountLoadError extends StatelessWidget {
  const AccountLoadError({super.key, required this.onRetry});
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 32),
    child: Column(
      children: [
        const AccountNote(
          title: 'Connexion indisponible',
          text: 'Vos informations n’ont pas pu être chargées. Réessayez dans un instant.',
        ),
        const SizedBox(height: 16),
        AccountButton(
          label: 'Réessayer',
          kind: AccountButtonKind.secondary,
          onTap: onRetry,
        ),
      ],
    ),
  );
}
