import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../data/auth_repository.dart';
import 'auth_routes.dart';
import 'widgets/auth_ui.dart';

/// Motifs d'ACC-14 « Accès indisponible » (maquettes « Mobile/Commun/ACC-14/* », 54655:5739).
enum AccessMotif {
  /// `web-only` : rôle réservé au Web (réponse API `WEB_ONLY`).
  web,

  /// `revoked` : droits modifiés (`CONTEXT_REVOKED`).
  revoked,

  /// `suspended` : espace suspendu (`CONTEXT_SUSPENDED`).
  suspended,

  /// `expired` : jeton refusé en cours d'utilisation (401).
  expired,

  /// `none` : aucun espace accessible sur ce canal.
  none;

  static AccessMotif parse(String? value) => switch (value) {
    'web' => web,
    'revoked' => revoked,
    'suspended' => suspended,
    'expired' => expired,
    _ => none,
  };

  /// Motif correspondant à un code d'erreur de l'API, ou `null` si le code n'en relève pas.
  static AccessMotif? fromApiCode(String? code) => switch (code) {
    'WEB_ONLY' => web,
    'CONTEXT_REVOKED' => revoked,
    'CONTEXT_SUSPENDED' => suspended,
    _ => null,
  };
}

/// ACC-14 Accès indisponible : état neutre, aucune donnée de l'espace concerné n'est affichée.
class AccessUnavailableScreen extends ConsumerStatefulWidget {
  const AccessUnavailableScreen({super.key, required this.motif});
  final AccessMotif motif;

  @override
  ConsumerState<AccessUnavailableScreen> createState() =>
      _AccessUnavailableScreenState();
}

class _AccessUnavailableScreenState
    extends ConsumerState<AccessUnavailableScreen> {
  bool _leaving = false;

  Future<void> _backToLogin() async {
    if (_leaving) return;
    setState(() => _leaving = true);
    final auth = ref.read(authRepositoryProvider);
    // Session déjà purgée (expirée) : rien à révoquer côté serveur.
    if (widget.motif == AccessMotif.expired) {
      await auth.clearLocalSession();
    } else {
      await auth.logout();
    }
    if (mounted) context.go(AuthRoutes.login);
  }

  void _toSpaces() => context.go(AuthRoutes.spaces);

  void _openWeb() => openWebPlatform(WebPaths.home);

  @override
  Widget build(BuildContext context) {
    final m = widget.motif;
    final (picto, marker, title, description, box) = switch (m) {
      AccessMotif.web => (
        'pictogramme-web',
        'CANAL WEB',
        'Disponible sur le Web',
        'Votre rôle est accessible uniquement depuis la plateforme Web. Continuez dans votre navigateur pour accéder à votre espace.',
        'Vous devrez vous authentifier séparément sur le Web. Aucune donnée privée n’est transférée.',
      ),
      AccessMotif.revoked => (
        'pictogramme-bouclier',
        'ACCÈS MODIFIÉ',
        'Cet accès n’est plus disponible',
        'Vos droits d’accès à cet espace ont changé. Vous pouvez sélectionner un autre espace autorisé.',
        'Les données de l’ancien espace ne sont plus accessibles.',
      ),
      AccessMotif.suspended => (
        'pictogramme-cadenas',
        'CONTEXTE INDISPONIBLE',
        'Espace indisponible',
        'Ce contexte est actuellement suspendu. Vous pouvez choisir un autre espace si vous y êtes autorisé.',
        'Aucune information privée de l’espace concerné n’est affichée.',
      ),
      AccessMotif.expired => (
        'pictogramme-deconnexion',
        'SESSION EXPIRÉE',
        'Votre accès a expiré',
        'Pour continuer en toute sécurité, reconnectez-vous à CAMPUS CONNECT.',
        'Votre ancien contexte ne peut plus être utilisé.',
      ),
      AccessMotif.none => (
        'pictogramme-cadenas',
        'ACCÈS INDISPONIBLE',
        'Aucun espace accessible',
        'Aucun autre espace n’est disponible pour votre compte sur ce canal.',
        'Seuls les espaces autorisés par le serveur peuvent être ouverts.',
      ),
    };
    final login = _AccessButton(
      label: m == AccessMotif.expired
          ? 'Se reconnecter'
          : 'Retour à la connexion',
      onTap: _leaving ? null : _backToLogin,
    );
    final actions = switch (m) {
      AccessMotif.web => [
        _AccessButton(label: 'Ouvrir CAMPUS CONNECT Web', onTap: _openWeb),
        login.secondary(),
      ],
      AccessMotif.revoked || AccessMotif.suspended => [
        _AccessButton(
          label: 'Revenir aux espaces disponibles',
          onTap: _leaving ? null : _toSpaces,
        ),
        login.secondary(),
      ],
      AccessMotif.expired => [login],
      AccessMotif.none => [
        login,
        _AccessButton(
          label: 'Ouvrir CAMPUS CONNECT Web',
          onTap: _openWeb,
        ).secondary(),
      ],
    };

    // Les positions de la maquette supposent une barre système de 42 px.
    final top = MediaQuery.paddingOf(context).top;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.dark.copyWith(
        statusBarColor: Colors.transparent,
      ),
      child: Scaffold(
        backgroundColor: NexusColors.surfaceWhite,
        body: SingleChildScrollView(
          padding: EdgeInsets.fromLTRB(24, top + 28, 24, 24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Center(child: BrandLogo(width: 155)),
              const SizedBox(height: 42.9),
              Center(
                child: SvgPicture.asset(
                  'assets/access/$picto.svg',
                  width: 96,
                  height: 96,
                  excludeFromSemantics: true,
                ),
              ),
              const SizedBox(height: 19),
              ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 234),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      marker,
                      textAlign: TextAlign.center,
                      style: ccText(
                        11,
                        13.9,
                        weight: FontWeight.w700,
                        color: NexusColors.brandCobalt,
                      ),
                    ),
                    const SizedBox(height: 16),
                    Semantics(
                      header: true,
                      child: Text(
                        title,
                        textAlign: TextAlign.center,
                        style: ccText(
                          27,
                          34,
                          weight: FontWeight.w700,
                          display: true,
                        ),
                      ),
                    ),
                    const SizedBox(height: 18),
                    Center(
                      child: Container(
                        width: 32,
                        height: 3,
                        decoration: BoxDecoration(
                          color: NexusColors.brandSolar,
                          borderRadius: BorderRadius.circular(2),
                        ),
                      ),
                    ),
                    const SizedBox(height: 21),
                    Text(
                      description,
                      textAlign: TextAlign.center,
                      style: ccText(
                        14,
                        17.6,
                        weight: FontWeight.w500,
                        color: NexusColors.textSecondary,
                      ),
                    ),
                  ],
                ),
              ),
              Container(
                constraints: const BoxConstraints(minHeight: 88),
                padding: const EdgeInsets.fromLTRB(14, 13, 14, 13),
                decoration: BoxDecoration(
                  color: NexusColors.surfacePorcelain,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Padding(
                      padding: const EdgeInsets.only(top: 3),
                      child: SvgPicture.asset(
                        'assets/access/icone-bouclier.svg',
                        width: 22,
                        height: 22,
                        excludeFromSemantics: true,
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Text(
                        box,
                        style: ccText(
                          12,
                          15.1,
                          weight: FontWeight.w500,
                          color: NexusColors.textSecondary,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 36),
              for (var i = 0; i < actions.length; i++) ...[
                if (i > 0) const SizedBox(height: 13),
                actions[i],
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// Bouton 342 × 52, rayon 12 : plein cobalt (principal) ou blanc bordé (secondaire).
class _AccessButton extends StatelessWidget {
  const _AccessButton({
    required this.label,
    required this.onTap,
    this.isSecondary = false,
  });
  final String label;
  final VoidCallback? onTap;
  final bool isSecondary;

  _AccessButton secondary() =>
      _AccessButton(label: label, onTap: onTap, isSecondary: true);

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(12);
    return Semantics(
      button: true,
      enabled: onTap != null,
      label: label,
      excludeSemantics: true,
      child: Material(
        color: isSecondary ? NexusColors.surfaceWhite : NexusColors.brandCobalt,
        shape: RoundedRectangleBorder(
          borderRadius: radius,
          side: isSecondary
              ? const BorderSide(color: NexusColors.borderSubtle)
              : BorderSide.none,
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          highlightColor: isSecondary
              ? null
              : NexusColors.interactionCobaltPressed,
          child: SizedBox(
            height: 52,
            child: Center(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 12),
                child: Text(
                  label,
                  textAlign: TextAlign.center,
                  style: ccText(
                    14,
                    17.6,
                    weight: FontWeight.w700,
                    color: isSecondary
                        ? NexusColors.brandCobalt
                        : NexusColors.textOnBrand,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
