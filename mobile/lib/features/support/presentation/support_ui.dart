import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_svg/flutter_svg.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../data/support_repository.dart';

/// Composants des écrans ACC-12 mobiles (maquettes « Mobile/Commun/ACC-12/* », 54624:5240).
/// Coordonnées Figma − 42 px de barre système. Icônes exportées utilisées telles quelles.
abstract final class SupportAssets {
  static const back = 'assets/support/retour.svg';
  static const arrow = 'assets/support/fleche.svg';
  static const alert = 'assets/support/alerte.svg';
  static const clip = 'assets/support/trombone.svg';
  static const sent = 'assets/support/demande-envoyee.svg';
  static const userAvatar = 'assets/support/avatar-vous.svg';
  static const agentAvatar = 'assets/support/avatar-assistance.svg';
}

/// Page ACC-12 : retour (44 px, Porcelain) à gauche, « ASSISTANCE » à droite ; contenu défilant
/// puis pied fixé en bas, à [footerBottom] du bas du cadre 844.
class SupportScaffold extends StatelessWidget {
  const SupportScaffold({
    super.key,
    required this.onBack,
    required this.backLabel,
    required this.children,
    this.footer,
    this.footerBottom = 46,
    this.scrollBottom = 16,
  });

  final VoidCallback onBack;
  final String backLabel;
  final List<Widget> children;
  final Widget? footer;
  final double footerBottom;

  /// Marge sous le contenu défilant, au-dessus du pied.
  final double scrollBottom;

  @override
  Widget build(BuildContext context) {
    final padding = MediaQuery.paddingOf(context);
    final bottom = padding.bottom > footerBottom
        ? padding.bottom + 8
        : footerBottom;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.dark,
      child: Scaffold(
        backgroundColor: NexusColors.surfaceWhite,
        body: Column(
          children: [
            Expanded(
              child: SingleChildScrollView(
                padding: EdgeInsets.fromLTRB(
                  24,
                  padding.top + 8,
                  24,
                  scrollBottom,
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    SizedBox(
                      height: 44,
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          _BackButton(onTap: onBack, label: backLabel),
                          const Spacer(),
                          Padding(
                            padding: const EdgeInsets.only(top: 15),
                            child: Text(
                              'ASSISTANCE',
                              style: ccText(
                                10,
                                12.6,
                                weight: FontWeight.w700,
                                color: NexusColors.brandCobalt,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                    ...children,
                  ],
                ),
              ),
            ),
            if (footer != null)
              Padding(
                padding: EdgeInsets.fromLTRB(24, 0, 24, bottom),
                child: footer,
              ),
          ],
        ),
      ),
    );
  }
}

class _BackButton extends StatelessWidget {
  const _BackButton({required this.onTap, required this.label});
  final VoidCallback onTap;
  final String label;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: label,
    excludeSemantics: true,
    child: Material(
      color: NexusColors.surfacePorcelain,
      shape: const CircleBorder(),
      child: InkWell(
        onTap: onTap,
        customBorder: const CircleBorder(),
        child: SizedBox(
          width: 44,
          height: 44,
          child: Center(
            child: SvgPicture.asset(SupportAssets.back, width: 22, height: 22),
          ),
        ),
      ),
    ),
  );
}

/// Titre Sora 29, signature Solar 30 × 3 et chapô (y 107, 154, 172).
class SupportHeading extends StatelessWidget {
  const SupportHeading({super.key, required this.title, required this.lead});
  final String title;
  final String lead;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      SizedBox(
        height: 78,
        child: Stack(
          clipBehavior: Clip.none,
          children: [
            Positioned(
              left: 0,
              right: 0,
              top: 13,
              child: Semantics(
                header: true,
                child: Text(
                  title,
                  maxLines: 1,
                  style: ccText(
                    29,
                    36.5,
                    weight: FontWeight.w700,
                    display: true,
                  ),
                ),
              ),
            ),
            Positioned(
              left: 0,
              top: 60,
              child: Container(
                width: 30,
                height: 3,
                decoration: BoxDecoration(
                  color: NexusColors.brandSolar,
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
            ),
          ],
        ),
      ),
      Text(
        lead,
        style: ccText(
          13,
          16.4,
          weight: FontWeight.w500,
          color: NexusColors.textSecondary,
        ),
      ),
    ],
  );
}

enum SupportButtonKind { primary, outline, plain, danger }

/// Bouton pleine largeur 342, rayon 11 : primaire Cobalt, contour, texte seul ou danger (Rose).
class SupportButton extends StatelessWidget {
  const SupportButton({
    super.key,
    required this.label,
    required this.onTap,
    this.kind = SupportButtonKind.primary,
    this.height = 48,
    this.busy = false,
  });

  final String label;
  final VoidCallback? onTap;
  final SupportButtonKind kind;
  final double height;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final enabled = onTap != null && !busy;
    final (background, foreground) = switch (kind) {
      SupportButtonKind.primary => (
        NexusColors.brandCobalt,
        NexusColors.surfaceWhite,
      ),
      SupportButtonKind.outline => (
        NexusColors.surfaceWhite,
        NexusColors.brandCobalt,
      ),
      SupportButtonKind.plain => (Colors.transparent, NexusColors.brandCobalt),
      SupportButtonKind.danger => (
        NexusColors.surfaceDangerSoft,
        NexusColors.statusDanger,
      ),
    };
    return Semantics(
      button: true,
      enabled: enabled,
      label: label,
      excludeSemantics: true,
      child: Material(
        color: background,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(11),
          side: kind == SupportButtonKind.outline
              ? const BorderSide(color: NexusColors.borderSubtle)
              : BorderSide.none,
        ),
        child: InkWell(
          onTap: enabled ? onTap : null,
          borderRadius: BorderRadius.circular(11),
          child: SizedBox(
            height: height,
            width: double.infinity,
            child: Center(
              child: busy
                  ? SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                        strokeWidth: 2.2,
                        color: foreground,
                      ),
                    )
                  : Text(
                      label,
                      textAlign: TextAlign.center,
                      style: ccText(
                        13,
                        16.4,
                        weight: FontWeight.w700,
                        color: foreground,
                      ),
                    ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Badge de statut 27 px de haut, rayon 6 : Ouvert (Solar doux), En cours (bleu), Clôturé (vert).
class TicketStatusBadge extends StatelessWidget {
  const TicketStatusBadge(this.status, {super.key, this.width = 99});
  final TicketStatus status;
  final double width;

  @override
  Widget build(BuildContext context) {
    final (background, foreground) = switch (ticketTone(status)) {
      TicketFilter.open => (
        NexusColors.surfaceSolarSoft,
        NexusColors.statusWarningText,
      ),
      TicketFilter.closed => (
        NexusColors.surfaceSuccessSoft,
        NexusColors.statusSuccess,
      ),
      _ => (NexusColors.surfaceProgressSoft, NexusColors.statusProgressText),
    };
    return Container(
      width: width,
      height: 27,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(6),
      ),
      child: Text(
        ticketStatusLabel(status),
        style: ccText(11, 13.9, weight: FontWeight.w700, color: foreground),
      ),
    );
  }
}

/// Message d'erreur 342 × 48 (Rose, rayon 8) : pictogramme à +11/+13, texte à +41/+10.
class SupportError extends StatelessWidget {
  const SupportError(this.text, {super.key});
  final String text;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Container(
      width: double.infinity,
      constraints: const BoxConstraints(minHeight: 48),
      padding: const EdgeInsets.fromLTRB(11, 10, 12, 10),
      decoration: BoxDecoration(
        color: NexusColors.surfaceDangerSoft,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.only(top: 3),
            child: SvgPicture.asset(SupportAssets.alert, width: 20, height: 20),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              text,
              style: ccText(
                12,
                15.1,
                weight: FontWeight.w700,
                color: NexusColors.statusDanger,
              ),
            ),
          ),
        ],
      ),
    ),
  );
}

/// Champ 13/16.4 (filet Subtle, rayon 9) : objet, description, réponse.
InputDecoration supportFieldDecoration(String hint) => InputDecoration(
  hintText: hint,
  hintStyle: ccText(
    13,
    16.4,
    weight: FontWeight.w500,
    color: NexusColors.textSecondary,
  ),
  isDense: true,
  filled: true,
  fillColor: NexusColors.surfaceWhite,
  // OutlineInputBorder ajoute 4 px de chaque côté : texte à +13 (maquette), 11 à droite (2 px
  // réservés au curseur), ligne de 316 px comme la maquette.
  contentPadding: const EdgeInsets.fromLTRB(9, 13, 7, 13),
  enabledBorder: OutlineInputBorder(
    borderRadius: BorderRadius.circular(9),
    borderSide: const BorderSide(color: NexusColors.borderSubtle),
  ),
  focusedBorder: OutlineInputBorder(
    borderRadius: BorderRadius.circular(9),
    borderSide: const BorderSide(color: NexusColors.brandCobalt, width: 1.5),
  ),
);

TextStyle get supportFieldStyle => ccText(13, 16.4, weight: FontWeight.w500);

/// État sans maquette (liste vide, échec du chargement, ticket introuvable) : gabarit de l'état
/// vide d'ACC-13 (titre Sora 23, texte, action facultative).
class SupportEmpty extends StatelessWidget {
  const SupportEmpty({
    super.key,
    required this.title,
    required this.text,
    this.actionLabel,
    this.onAction,
  });

  final String title;
  final String text;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => Column(
    children: [
      const SizedBox(height: 72),
      Semantics(
        header: true,
        child: Text(
          title,
          textAlign: TextAlign.center,
          style: ccText(23, 29, weight: FontWeight.w700, display: true),
        ),
      ),
      const SizedBox(height: 9),
      Text(
        text,
        textAlign: TextAlign.center,
        style: ccText(
          13,
          16.4,
          weight: FontWeight.w500,
          color: NexusColors.textSecondary,
        ),
      ),
      if (actionLabel != null) ...[
        const SizedBox(height: 32),
        SupportButton(
          label: actionLabel!,
          kind: SupportButtonKind.outline,
          onTap: onAction,
        ),
      ],
    ],
  );
}
