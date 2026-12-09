import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_svg/flutter_svg.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../auth/presentation/widgets/auth_ui.dart';

/// Composants des écrans ACC-13 mobiles (maquettes « Mobile/Commun/ACC-13/* », 54632:5523).
/// Coordonnées Figma − 42 px de barre système.
abstract final class NotificationAssets {
  static const back = 'assets/notifications/retour.svg';
  static const lock = 'assets/notifications/cadenas.svg';
  static const upToDate = 'assets/notifications/a-jour.svg';
}

/// Page ACC-13 : retour (44 px, Porcelain), « MON COMPTE », action facultative à droite du titre,
/// titre Sora, signature Solar 30 × 3, chapô ; contenu défilant puis pied fixé en bas.
class NotificationsPage extends StatelessWidget {
  const NotificationsPage({
    super.key,
    required this.title,
    required this.lead,
    required this.onBack,
    required this.children,
    this.titleSize = 29,
    this.titleLineHeight = 36.5,
    this.aside,
    this.footer,
    this.footerBottom = 52,
  });

  final String title;
  final String lead;
  final VoidCallback onBack;
  final List<Widget> children;
  final double titleSize;
  final double titleLineHeight;

  /// Bouton texte à droite (« Préférences » 134 × 42, y 99).
  final Widget? aside;
  final Widget? footer;

  /// Distance du pied au bas du cadre 844.
  final double footerBottom;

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
                padding: EdgeInsets.fromLTRB(24, padding.top + 8, 24, 16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    SizedBox(
                      height: 44,
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          _BackButton(onTap: onBack),
                          const Spacer(),
                          Padding(
                            padding: const EdgeInsets.only(top: 15),
                            child: Text(
                              'MON COMPTE',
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
                    SizedBox(
                      // Titre à +13, signature à +60, chapô à +78 (y 107, 154, 172).
                      height: 78,
                      child: Stack(
                        clipBehavior: Clip.none,
                        children: [
                          Positioned(
                            left: 0,
                            right: aside == null ? 0 : 142,
                            top: 13,
                            child: Semantics(
                              header: true,
                              child: Text(
                                title,
                                maxLines: 1,
                                style: ccText(
                                  titleSize,
                                  titleLineHeight,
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
                          if (aside != null)
                            Positioned(right: 0, top: 5, child: aside!),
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
  const _BackButton({required this.onTap});
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: 'Retour à mon compte',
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
            child: SvgPicture.asset(
              NotificationAssets.back,
              width: 22,
              height: 22,
              colorFilter: const ColorFilter.mode(
                NexusColors.textPrimary,
                BlendMode.srcIn,
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

/// Bouton texte Cobalt 12.5/15.8 (« Préférences », « Marquer lue », « Réglages »…), rayon 10.
class TextAction extends StatelessWidget {
  const TextAction({
    super.key,
    required this.label,
    required this.onTap,
    required this.width,
    required this.height,
    this.semanticsLabel,
  });

  final String label;
  final VoidCallback? onTap;
  final double width;
  final double height;
  final String? semanticsLabel;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    enabled: onTap != null,
    label: semanticsLabel ?? label,
    excludeSemantics: true,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(10),
      child: SizedBox(
        width: width,
        height: height,
        child: Center(
          child: Text(
            label,
            textAlign: TextAlign.center,
            style: ccText(
              12.5,
              15.8,
              weight: FontWeight.w700,
              color: onTap == null
                  ? NexusColors.textSecondary
                  : NexusColors.brandCobalt,
            ),
          ),
        ),
      ),
    ),
  );
}

enum NotifButtonKind { primary, outline, plain }

/// Bouton pleine largeur 342, rayon 10 : primaire Cobalt, contour (filet Subtle) ou texte seul.
class NotifButton extends StatelessWidget {
  const NotifButton({
    super.key,
    required this.label,
    required this.onTap,
    this.kind = NotifButtonKind.primary,
    this.height = 48,
    this.busy = false,
  });

  final String label;
  final VoidCallback? onTap;
  final NotifButtonKind kind;
  final double height;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final primary = kind == NotifButtonKind.primary;
    final enabled = onTap != null && !busy;
    final foreground = primary
        ? NexusColors.surfaceWhite
        : NexusColors.brandCobalt;
    return Semantics(
      button: true,
      enabled: enabled,
      child: Material(
        color: primary
            ? (onTap == null
                  ? NexusColors.borderSubtle
                  : NexusColors.brandCobalt)
            : kind == NotifButtonKind.outline
            ? NexusColors.surfaceWhite
            : Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(10),
          side: kind == NotifButtonKind.outline
              ? const BorderSide(color: NexusColors.borderSubtle)
              : BorderSide.none,
        ),
        child: InkWell(
          onTap: enabled ? onTap : null,
          borderRadius: BorderRadius.circular(10),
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
                        12.5,
                        15.8,
                        weight: FontWeight.w700,
                        color: primary && onTap == null
                            ? NexusColors.textSecondary
                            : foreground,
                      ),
                    ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Intitulé en capitales 11/13.9 (« AUJOURD'HUI », « CANAUX DE RÉCEPTION »…).
class NotifLabel extends StatelessWidget {
  const NotifLabel(this.text, {super.key});
  final String text;

  @override
  Widget build(BuildContext context) => Semantics(
    header: true,
    child: Text(
      text,
      style: ccText(
        11,
        13.9,
        weight: FontWeight.w700,
        color: NexusColors.textSecondary,
      ),
    ),
  );
}

/// Panneau « ACC-13 / Overlay / … » (390 px, rayon 22, filet Subtle) : poignée, titre Sora 20 aligné
/// à gauche, texte 13/16.4, actions à [actionsTop] du haut du panneau, [height] au total.
Future<T?> showNotificationSheet<T>(
  BuildContext context, {
  required String title,
  required String text,
  required List<Widget> Function(BuildContext sheet) actions,
  required double actionsTop,
  required double height,
}) => showModalBottomSheet<T>(
  context: context,
  backgroundColor: Colors.transparent,
  barrierColor: Colors.transparent,
  elevation: 0,
  isScrollControlled: true,
  builder: (sheet) {
    final bottom = MediaQuery.paddingOf(sheet).bottom;
    return Container(
      width: double.infinity,
      constraints: BoxConstraints(minHeight: height + bottom),
      padding: EdgeInsets.fromLTRB(24, 12, 24, bottom),
      decoration: BoxDecoration(
        color: NexusColors.surfaceWhite,
        border: Border.all(color: NexusColors.borderSubtle),
        borderRadius: BorderRadius.circular(22),
        boxShadow: NexusShadows.overlay,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Center(
            child: Container(
              width: 46,
              height: 5,
              decoration: BoxDecoration(
                color: NexusColors.borderSubtle,
                borderRadius: BorderRadius.circular(3),
              ),
            ),
          ),
          const SizedBox(height: 21),
          Semantics(
            header: true,
            child: Text(
              title,
              style: ccText(20, 25.2, weight: FontWeight.w700, display: true),
            ),
          ),
          const SizedBox(height: 19),
          ConstrainedBox(
            constraints: BoxConstraints(minHeight: actionsTop - 82),
            child: Text(
              text,
              style: ccText(
                13,
                16.4,
                weight: FontWeight.w500,
                color: NexusColors.textSecondary,
              ),
            ),
          ),
          ...actions(sheet),
        ],
      ),
    );
  },
);
