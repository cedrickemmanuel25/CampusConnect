import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../auth/data/auth_repository.dart';
import '../../auth/presentation/auth_routes.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import 'account_routes.dart';
import 'widgets/account_ui.dart';

/// ACC-09 « securite » (maquette 134:6216) : mot de passe (ACC-04), appareils et sessions
/// (ACC-10), déconnexion de l'appareil.
class SecurityScreen extends ConsumerWidget {
  const SecurityScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    void logout() => showAccountSheet<void>(
      context,
      icon: AccountIcons.sheetLogout,
      title: 'Se déconnecter ?',
      text: 'Votre session sera fermée sur cet appareil.',
      actionLabel: 'Confirmer la déconnexion',
      actionKind: AccountButtonKind.danger,
      onAction: (sheet) async {
        Navigator.of(sheet).pop();
        await ref.read(authRepositoryProvider).logout();
        if (context.mounted) context.go(AuthRoutes.login);
      },
      linkLabel: 'Rester connecté',
    );

    final caption = ccText(
      11.5,
      14.5,
      weight: FontWeight.w500,
      color: NexusColors.textSecondary,
    );
    return AccountPage(
      title: 'Sécurité',
      subtitle: 'Gardez le contrôle sur vos accès.',
      onBack: () => context.go(AccountRoutes.profile),
      bottomGap: 120,
      actions: [
        const Align(
          alignment: Alignment.centerLeft,
          child: AccountSectionLabel('SESSION ACTUELLE'),
        ),
        const SizedBox(height: 8),
        AccountButton(
          label: 'Se déconnecter de cet appareil',
          kind: AccountButtonKind.danger,
          onTap: logout,
        ),
      ],
      children: [
        const SizedBox(height: 12),
        Center(
          child: SvgPicture.asset(
            AccountIcons.protection,
            width: 112,
            height: 112,
            excludeFromSemantics: true,
          ),
        ),
        const SizedBox(height: 16),
        SizedBox(
          width: double.infinity,
          child: Text(
            'Protégez votre compte',
            textAlign: TextAlign.center,
            style: ccText(18, 22.7, weight: FontWeight.w700, display: true),
          ),
        ),
        const SizedBox(height: 5),
        SizedBox(
          width: double.infinity,
          child: Text(
            'Vos identifiants restent personnels.',
            textAlign: TextAlign.center,
            style: caption,
          ),
        ),
        const SizedBox(height: 32),
        const AccountSectionLabel('IDENTIFIANTS'),
        const SizedBox(height: 5),
        LinkRow(
          label: 'Mot de passe',
          description: 'Réinitialiser mon mot de passe',
          onTap: () => context.push(AuthRoutes.recovery),
        ),
        const SizedBox(height: 28),
        const AccountSectionLabel('CONNEXIONS'),
        const SizedBox(height: 5),
        LinkRow(
          label: 'Appareils et sessions',
          description: 'Consulter et gérer mes connexions',
          onTap: () => context.push(AccountRoutes.sessions),
        ),
      ],
    );
  }
}
