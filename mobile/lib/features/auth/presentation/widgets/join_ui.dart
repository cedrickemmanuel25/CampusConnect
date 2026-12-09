import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_svg/flutter_svg.dart';

import '../../../../core/theme/nexus_tokens.g.dart';
import 'auth_ui.dart';

/// Composants du rattachement mobile (ACC-07 Figma 86:2824 / 86:2875, ACC-08 Figma 99:3828).
///
/// En-tête cobalt commun aux deux fiches (cartouche du logo, « Quitter », repère, titre, accent
/// solaire, photo), surface blanche à 210 px. ACC-07 ajoute les 4 barres de progression et une
/// zone d'actions fixe séparée par un filet ; ACC-08 enchaîne ses actions après le contenu.

const _steps = 4;

/// Illustrations des maquettes (fichiers SVG locaux, jamais des captures).
abstract final class JoinVisuals {
  static const envelope =
      'assets/illustrations/acc-04-enveloppe-recuperation.svg';
  static const seal = 'assets/illustrations/acc-03-sceau-securite.svg';
  static const interrupted =
      'assets/illustrations/acc-06-controle-interrompu.svg';
  static const upload = 'assets/illustrations/acc-07-depot-piece.svg';
  static const submitted = 'assets/illustrations/acc-07-dossier-transmis.svg';
}

class JoinScaffold extends StatelessWidget {
  const JoinScaffold({
    super.key,
    this.step,
    this.marker,
    required this.title,
    required this.onQuit,
    required this.children,
    this.primary,
    this.secondary,
    this.pinned = true,
  });

  /// Étape 1 à 4 (ACC-07) ; absente pour le suivi (ACC-08), qui affiche [marker].
  final int? step;
  final String? marker;
  final String title;
  final VoidCallback onQuit;
  final List<Widget> children;

  /// Bouton principal et action secondaire. Absents, leur place reste réservée pour que l'autre
  /// action ne se déplace pas (maquettes « search », « submitted »…).
  final Widget? primary;
  final Widget? secondary;

  /// Zone d'actions fixe en bas d'écran (ACC-07) ou à la suite du contenu (ACC-08).
  final bool pinned;

  @override
  Widget build(BuildContext context) {
    final top = MediaQuery.paddingOf(context).top;
    final bottom = MediaQuery.paddingOf(context).bottom;
    final button = Padding(
      padding: const EdgeInsets.symmetric(horizontal: 1),
      child: SizedBox(height: 54, child: primary),
    );
    final link = SizedBox(height: 44, child: secondary);

    final Widget content = pinned
        ? Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(24, 0, 24, 16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: children,
                  ),
                ),
              ),
              Padding(
                padding: EdgeInsets.fromLTRB(24, 0, 24, bottom + 8),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const ColoredBox(
                      color: NexusColors.borderActionsDivider,
                      child: SizedBox(height: 1),
                    ),
                    const SizedBox(height: 22),
                    button,
                    const SizedBox(height: 7),
                    link,
                  ],
                ),
              ),
            ],
          )
        : SingleChildScrollView(
            padding: EdgeInsets.fromLTRB(24, 0, 24, bottom + 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ...children,
                const SizedBox(height: 14),
                button,
                const SizedBox(height: 13),
                link,
              ],
            ),
          );

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light.copyWith(
        statusBarColor: Colors.transparent,
      ),
      child: Scaffold(
        backgroundColor: NexusColors.brandCobalt,
        body: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            JoinHeader(
              top: top,
              step: step,
              marker: marker,
              title: title,
              onQuit: onQuit,
            ),
            Expanded(
              child: Container(
                decoration: const BoxDecoration(
                  color: NexusColors.surfaceWhite,
                  borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
                ),
                child: content,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class JoinHeader extends StatelessWidget {
  const JoinHeader({
    super.key,
    required this.top,
    this.step,
    this.marker,
    required this.title,
    required this.onQuit,
  });
  final double top;
  final int? step;
  final String? marker;
  final String title;
  final VoidCallback onQuit;

  @override
  Widget build(BuildContext context) {
    final white = ccText(
      11,
      13.9,
      weight: FontWeight.w700,
      color: NexusColors.textOnBrand,
    );
    final current = step;
    return SizedBox(
      height: top + 210,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          Positioned(
            left: 18,
            top: top + 12,
            child: Container(
              width: 164,
              height: 61,
              decoration: BoxDecoration(
                color: NexusColors.surfaceWhite,
                borderRadius: BorderRadius.circular(16),
              ),
              alignment: Alignment.center,
              child: const BrandLogo(width: 160),
            ),
          ),
          Positioned(
            right: 24,
            top: top + 20,
            child: Semantics(
              button: true,
              label: 'Quitter',
              excludeSemantics: true,
              child: InkWell(
                onTap: onQuit,
                borderRadius: BorderRadius.circular(8),
                child: SizedBox(
                  width: 114,
                  height: 48,
                  child: Align(
                    alignment: Alignment.centerRight,
                    child: Text(
                      'Quitter',
                      style: ccText(
                        13,
                        16.4,
                        weight: FontWeight.w700,
                        color: NexusColors.textOnBrand,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
          Positioned(
            left: 24,
            top: top + 89,
            child: Text(
              current != null ? 'ÉTAPE $current SUR $_steps' : marker ?? '',
              style: white,
            ),
          ),
          Positioned(
            left: 24,
            width: 226,
            top: top + (current != null ? 113 : 112),
            child: Semantics(
              header: true,
              liveRegion: true,
              child: Text(
                title,
                style: ccText(
                  24,
                  30.2,
                  weight: FontWeight.w700,
                  color: NexusColors.textOnBrand,
                  display: true,
                ),
              ),
            ),
          ),
          Positioned(
            right: 24 + 103 + 7,
            top: top + 102,
            child: Container(
              width: 5,
              height: 38,
              decoration: BoxDecoration(
                color: NexusColors.brandSolar,
                borderRadius: BorderRadius.circular(3),
              ),
            ),
          ),
          Positioned(
            right: 24,
            top: top + 87,
            child: ClipRRect(
              borderRadius: BorderRadius.circular(20),
              child: Image.asset(
                'assets/auth/espaces/student.jpg',
                width: 103,
                height: 100,
                fit: BoxFit.cover,
                excludeFromSemantics: true,
              ),
            ),
          ),
          if (current != null)
            Positioned(
              left: 24,
              right: 24,
              top: top + 194,
              child: Semantics(
                label: 'Étape $current sur $_steps',
                excludeSemantics: true,
                child: Row(
                  children: [
                    for (var i = 0; i < _steps; i++) ...[
                      if (i > 0) const SizedBox(width: 8),
                      Expanded(
                        child: Container(
                          height: 5,
                          decoration: BoxDecoration(
                            color: i < current - 1
                                ? NexusColors.surfaceWhite
                                : i == current - 1
                                ? NexusColors.brandSolar
                                : NexusColors.borderProgressOnBrand,
                            borderRadius: BorderRadius.circular(3),
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// Introduction sous la courbe de la surface (14/17.6, 29 px sous son bord).
class JoinIntro extends StatelessWidget {
  const JoinIntro(this.text, {super.key});
  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 29),
    child: Text(text, style: ccText(14, 17.6, color: NexusColors.textTertiary)),
  );
}

enum JoinMessageTone { danger, warning, neutral }

/// Message sous un champ ou une liste (12/15.1).
class JoinMessage extends StatelessWidget {
  const JoinMessage(this.text, {super.key, this.tone = JoinMessageTone.danger});
  final String text;
  final JoinMessageTone tone;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: tone != JoinMessageTone.neutral,
    child: Text(
      text,
      style: ccText(
        12,
        15.1,
        weight: FontWeight.w500,
        color: switch (tone) {
          JoinMessageTone.danger => NexusColors.statusDanger,
          JoinMessageTone.warning => NexusColors.textOnSolar,
          JoinMessageTone.neutral => NexusColors.textSecondary,
        },
      ),
    ),
  );
}

/// « Access / ACC-07 / Champ Mobile » : libellé 13/16.4, surface 52 px (rayon 14).
/// Sans [controller], la valeur est affichée en lecture seule (identité du compte).
class JoinField extends StatelessWidget {
  const JoinField({
    super.key,
    required this.label,
    this.value,
    this.controller,
    this.hint = '',
    this.enabled = true,
    this.invalid = false,
    this.focusNode,
    this.onChanged,
    this.onSubmitted,
    this.textInputAction,
    this.keyboardType,
  });
  final String label;
  final String? value;
  final TextEditingController? controller;
  final String hint;
  final bool enabled;
  final bool invalid;
  final FocusNode? focusNode;
  final ValueChanged<String>? onChanged;
  final ValueChanged<String>? onSubmitted;
  final TextInputAction? textInputAction;
  final TextInputType? keyboardType;

  @override
  Widget build(BuildContext context) {
    final style = ccText(14, 17.6, weight: FontWeight.w500);
    final field = controller == null
        ? Semantics(
            label: label,
            value: value,
            readOnly: true,
            excludeSemantics: true,
            child: Text(
              value ?? '',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: style,
            ),
          )
        : TextField(
            controller: controller,
            focusNode: focusNode,
            enabled: enabled,
            onChanged: onChanged,
            onSubmitted: onSubmitted,
            textInputAction: textInputAction,
            keyboardType: keyboardType,
            autocorrect: false,
            enableSuggestions: false,
            style: style,
            cursorColor: NexusColors.brandCobalt,
            decoration: InputDecoration.collapsed(
              hintText: hint,
              hintStyle: style.copyWith(color: NexusColors.textSecondary),
            ),
          );
    return Opacity(
      opacity: enabled ? 1 : 0.4,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ExcludeSemantics(
            excluding: controller == null,
            child: Text(
              label,
              style: ccText(
                13,
                16.4,
                weight: FontWeight.w700,
                color: NexusColors.textInk,
              ),
            ),
          ),
          const SizedBox(height: 6),
          Container(
            height: 52,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            alignment: Alignment.centerLeft,
            decoration: BoxDecoration(
              color: NexusColors.surfacePorcelain,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(
                color: invalid
                    ? NexusColors.statusDanger
                    : NexusColors.borderFieldSoft,
              ),
            ),
            child: field,
          ),
          const SizedBox(height: 2),
        ],
      ),
    );
  }
}

/// État illustré du parcours : pictogramme 112 px (e-mail, invitation) ou grande illustration
/// 240 px (demande transmise, demande à examiner).
class JoinStatus extends StatelessWidget {
  const JoinStatus({
    super.key,
    required this.asset,
    required this.heading,
    required this.text,
    this.large = false,
    this.height = 165,
  });
  final String asset;
  final String heading;
  final String text;
  final bool large;

  /// Hauteur de la grande illustration (144 ou 165 px pour 240 de large).
  final double height;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (large) ...[
          const SizedBox(height: 30),
          ExcludeSemantics(
            child: SizedBox(
              height: 160,
              child: OverflowBox(
                alignment: Alignment.topCenter,
                minHeight: height,
                maxHeight: height,
                child: SvgPicture.asset(asset, width: 240, height: height),
              ),
            ),
          ),
        ] else ...[
          const SizedBox(height: 40),
          ExcludeSemantics(
            child: Center(
              child: SvgPicture.asset(asset, width: 112, height: 112),
            ),
          ),
          const SizedBox(height: 20),
        ],
        Text(
          heading,
          textAlign: TextAlign.center,
          style: large
              ? ccText(20, 25.2, weight: FontWeight.w700)
              : ccText(18, 22.7, weight: FontWeight.w700),
        ),
        SizedBox(height: large ? 14 : 33),
        Text(
          text,
          textAlign: TextAlign.center,
          style: ccText(14, 17.6, color: NexusColors.textSecondary),
        ),
      ],
    ),
  );
}

/// Carte d'un établissement trouvé (342 × 58, rayon 12).
class JoinChoice extends StatelessWidget {
  const JoinChoice({
    super.key,
    required this.name,
    required this.status,
    required this.onTap,
  });
  final String name;
  final String status;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: '$name, $status',
    excludeSemantics: true,
    child: Material(
      color: NexusColors.surfaceWhite,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(12),
        side: const BorderSide(color: NexusColors.borderSubtle),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: SizedBox(
          height: 58,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(14, 10, 14, 0),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: ccText(15, 18.9, weight: FontWeight.w700),
                ),
                const SizedBox(height: 2),
                Text(
                  status,
                  style: ccText(
                    11,
                    13.9,
                    weight: FontWeight.w500,
                    color: NexusColors.textSecondary,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    ),
  );
}

/// Ligne du récapitulatif (342 × 77, rayon 12) avec « Modifier » facultatif.
class JoinSummaryRow extends StatelessWidget {
  const JoinSummaryRow({
    super.key,
    required this.label,
    required this.value,
    this.onEdit,
  });
  final String label;
  final String value;
  final VoidCallback? onEdit;

  @override
  Widget build(BuildContext context) => Container(
    height: 77,
    decoration: BoxDecoration(
      color: NexusColors.surfaceWhite,
      borderRadius: BorderRadius.circular(12),
      border: Border.all(color: NexusColors.borderSubtle),
    ),
    child: Stack(
      children: [
        Positioned(
          left: 14,
          right: 14,
          top: 11,
          child: Semantics(
            label: '$label : $value',
            excludeSemantics: true,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: const EdgeInsets.only(right: 76),
                  child: Text(
                    label,
                    style: ccText(
                      12,
                      15.1,
                      weight: FontWeight.w700,
                      color: NexusColors.textSecondary,
                    ),
                  ),
                ),
                const SizedBox(height: 8),
                Text(
                  value,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: ccText(13, 16.4, weight: FontWeight.w500),
                ),
              ],
            ),
          ),
        ),
        if (onEdit != null)
          Positioned(
            right: 0,
            top: 0,
            child: Semantics(
              button: true,
              label: 'Modifier : $label',
              excludeSemantics: true,
              child: InkWell(
                onTap: onEdit,
                borderRadius: BorderRadius.circular(8),
                child: SizedBox(
                  width: 76,
                  height: 36,
                  child: Padding(
                    padding: const EdgeInsets.only(right: 14, top: 10),
                    child: Text(
                      'Modifier',
                      textAlign: TextAlign.right,
                      style: ccText(
                        11,
                        13.9,
                        weight: FontWeight.w700,
                        color: NexusColors.brandCobalt,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
      ],
    ),
  );
}

/// Zone « Ajouter un justificatif » (342 × 166, rayon 18, contour bleu clair).
class JoinDropzone extends StatelessWidget {
  const JoinDropzone({
    super.key,
    required this.title,
    required this.text,
    required this.onTap,
    this.busy = false,
  });
  final String title;
  final String text;
  final VoidCallback? onTap;
  final bool busy;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: '$title. $text',
    excludeSemantics: true,
    child: Material(
      color: NexusColors.surfacePorcelain,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(18),
        side: const BorderSide(color: NexusColors.borderUpload),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: busy ? null : onTap,
        child: SizedBox(
          height: 166,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Column(
              children: [
                const SizedBox(height: 6),
                SvgPicture.asset(JoinVisuals.upload, width: 130, height: 78),
                const SizedBox(height: 6),
                Text(
                  title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  textAlign: TextAlign.center,
                  style: ccText(16, 20.2, weight: FontWeight.w700),
                ),
                const SizedBox(height: 12),
                Text(
                  text,
                  textAlign: TextAlign.center,
                  style: ccText(12, 15.1, color: NexusColors.textSecondary),
                ),
              ],
            ),
          ),
        ),
      ),
    ),
  );
}
