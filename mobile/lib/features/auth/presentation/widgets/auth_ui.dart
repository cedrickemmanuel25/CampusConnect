import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../../core/config/app_env.dart';
import '../../../../core/theme/nexus_tokens.g.dart';

/// Composants partagés des écrans ACC mobiles (maquettes « Mobile/Commun/ACC-0x », 390 × 844).
/// Couleurs et ombres : exclusivement `NexusColors` / `NexusShadows` (tokens générés).

/// Style de texte « maquette » : taille et interligne en px Figma, police variable pilotée par `wght`.
TextStyle ccText(
  double size,
  double lineHeight, {
  FontWeight weight = FontWeight.w400,
  Color color = NexusColors.textPrimary,
  bool display = false,
}) => TextStyle(
  fontFamily: display ? NexusFonts.display : NexusFonts.body,
  fontSize: size,
  height: lineHeight / size,
  fontWeight: weight,
  fontVariations: [FontVariation('wght', weight.value.toDouble())],
  letterSpacing: 0,
  color: color,
);

String formatCountdown(int seconds) {
  final s = math.max(0, seconds);
  final mm = (s ~/ 60).toString().padLeft(2, '0');
  final ss = (s % 60).toString().padLeft(2, '0');
  return '$mm:$ss';
}

/// Chemins de la plateforme Web ouverts depuis l'application (navigateur externe).
abstract final class WebPaths {
  static const home = '/';
}

Future<void> openWebPlatform(String path) async {
  final uri = Uri.parse('${AppEnv.webBaseUrl}$path');
  await launchUrl(uri, mode: LaunchMode.externalApplication);
}

bool reduceMotion(BuildContext context) =>
    MediaQuery.maybeDisableAnimationsOf(context) ?? false;

/// Logo officiel (composant « Brand / Logo horizontal », marges comprises).
class BrandLogo extends StatelessWidget {
  const BrandLogo({super.key, required this.width});
  final double width;

  @override
  Widget build(BuildContext context) => SvgPicture.asset(
    'assets/brand/logo-horizontal.svg',
    width: width,
    semanticsLabel: 'CAMPUS CONNECT',
  );
}

/// Mise en page « Nexus Fold » (ACC-02 à ACC-05) : en-tête architectural, signature éditoriale
/// sur deux lignes, carte blanche à 250 px. Les positions de la maquette supposent une barre
/// système de 42 px ; elles suivent ici la hauteur réelle de la barre d'état du téléphone.
class NexusFoldScaffold extends StatelessWidget {
  const NexusFoldScaffold({
    super.key,
    required this.line1,
    required this.line2,
    required this.child,
  });

  final String line1;
  final String line2;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final padding = MediaQuery.paddingOf(context);
    final shift = padding.top - 42;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light.copyWith(
        statusBarColor: Colors.transparent,
      ),
      child: Scaffold(
        backgroundColor: NexusColors.surfacePorcelain,
        body: SingleChildScrollView(
          keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
          child: Stack(
            children: [
              Positioned(
                top: 0,
                left: 0,
                right: 0,
                height: 270 + shift,
                child: ExcludeSemantics(
                  child: SvgPicture.asset(
                    'assets/auth/nexus-fold.svg',
                    fit: BoxFit.cover,
                    alignment: Alignment.bottomCenter,
                  ),
                ),
              ),
              Positioned(
                left: 24,
                top: 47 + shift,
                child: Container(
                  width: 168,
                  height: 58,
                  decoration: BoxDecoration(
                    color: NexusColors.surfaceWhite,
                    borderRadius: BorderRadius.circular(13),
                  ),
                  alignment: Alignment.center,
                  child: const BrandLogo(width: 150),
                ),
              ),
              Positioned(
                left: 24,
                right: 24,
                top: 130 + shift,
                child: Semantics(
                  header: true,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        line1,
                        style: ccText(
                          29,
                          33,
                          weight: FontWeight.w700,
                          color: NexusColors.textOnBrand,
                          display: true,
                        ),
                      ),
                      Text(
                        line2,
                        style: ccText(
                          28,
                          35.3,
                          weight: FontWeight.w700,
                          color: NexusColors.textOnBrand,
                          display: true,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              Padding(
                padding: EdgeInsets.fromLTRB(
                  12,
                  250 + shift,
                  12,
                  36 + padding.bottom,
                ),
                child: AuthCard(child: child),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// « Surface / … » : 366 × 558 min., rayon 25, ombre md, contenu à 13 px des bords.
class AuthCard extends StatelessWidget {
  const AuthCard({super.key, required this.child});
  final Widget child;

  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    constraints: const BoxConstraints(minHeight: 558),
    padding: const EdgeInsets.fromLTRB(13, 0, 13, 24),
    decoration: BoxDecoration(
      color: NexusColors.surfaceWhite,
      borderRadius: BorderRadius.circular(25),
      border: Border.all(color: NexusColors.borderSubtle),
      boxShadow: NexusShadows.md,
    ),
    child: child,
  );
}

/// Repère : accent solaire 21 × 3 + libellé 11 px en capitales.
class AuthMarker extends StatelessWidget {
  const AuthMarker(
    this.label, {
    super.key,
    this.color = NexusColors.textSecondary,
  });
  final String? label;
  final Color color;

  @override
  Widget build(BuildContext context) => SizedBox(
    height: 14,
    child: Row(
      children: [
        Container(
          width: 21,
          height: 3,
          decoration: BoxDecoration(
            color: NexusColors.brandSolar,
            borderRadius: BorderRadius.circular(2),
          ),
        ),
        if (label != null) ...[
          const SizedBox(width: 8),
          Text(
            label!,
            style: ccText(11, 13.9, weight: FontWeight.w700, color: color),
          ),
        ],
      ],
    ),
  );
}

class AuthTitle extends StatelessWidget {
  const AuthTitle(
    this.text, {
    super.key,
    this.size = 25,
    this.lineHeight = 31.5,
    this.align = TextAlign.start,
  });
  final String text;
  final double size;
  final double lineHeight;
  final TextAlign align;

  @override
  Widget build(BuildContext context) => Semantics(
    header: true,
    child: Text(
      text,
      textAlign: align,
      style: ccText(size, lineHeight, weight: FontWeight.w700, display: true),
    ),
  );
}

class AuthIntro extends StatelessWidget {
  const AuthIntro(
    this.text, {
    super.key,
    this.size = 13,
    this.lineHeight = 16.4,
    this.align = TextAlign.start,
  });
  final String text;
  final double size;
  final double lineHeight;
  final TextAlign align;

  @override
  Widget build(BuildContext context) => Text(
    text,
    textAlign: align,
    style: ccText(size, lineHeight, color: NexusColors.textSecondary),
  );
}

/// « ‹  Retour à la connexion » : cible de 44 px, libellé cobalt 13 px gras.
class AuthBackLink extends StatelessWidget {
  const AuthBackLink({super.key, required this.label, required this.onTap});
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: label,
    excludeSemantics: true,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(8),
      child: SizedBox(
        height: 44,
        width: double.infinity,
        child: Align(
          alignment: Alignment.centerLeft,
          child: Text(
            '‹  $label',
            style: ccText(
              13,
              16.4,
              weight: FontWeight.w700,
              color: NexusColors.brandCobalt,
            ),
          ),
        ),
      ),
    ),
  );
}

/// Champ de saisie « Auth / Mobile » : libellé 13 px gras, surface porcelaine rayon 12,
/// icône optionnelle 21 px, bouton œil (cible 48 px) pour les mots de passe.
class AuthField extends StatelessWidget {
  const AuthField({
    super.key,
    required this.label,
    required this.controller,
    required this.hint,
    this.icon,
    this.obscure = false,
    this.onToggleVisibility,
    this.enabled = true,
    this.keyboardType,
    this.autofillHints,
    this.textInputAction,
    this.onSubmitted,
    this.onChanged,
    this.focusNode,
    this.height = 54,
    this.textSize = 15,
    this.textLineHeight = 18.9,
    this.labelGap = 7,
  });

  final String label;
  final TextEditingController controller;
  final String hint;
  final String? icon;
  final bool obscure;

  /// Fourni pour un mot de passe : affiche le bouton « œil ».
  final VoidCallback? onToggleVisibility;
  final bool enabled;
  final TextInputType? keyboardType;
  final Iterable<String>? autofillHints;
  final TextInputAction? textInputAction;
  final ValueChanged<String>? onSubmitted;
  final ValueChanged<String>? onChanged;
  final FocusNode? focusNode;
  final double height;
  final double textSize;
  final double textLineHeight;
  final double labelGap;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(12);
    OutlineInputBorder border(Color color, double width) => OutlineInputBorder(
      borderRadius: radius,
      borderSide: BorderSide(color: color, width: width),
    );
    final isPassword = onToggleVisibility != null;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        ExcludeSemantics(
          child: Text(label, style: ccText(13, 16.4, weight: FontWeight.w700)),
        ),
        SizedBox(height: labelGap),
        Semantics(
          label: label,
          child: TextField(
            controller: controller,
            focusNode: focusNode,
            enabled: enabled,
            obscureText: obscure,
            obscuringCharacter: '•',
            enableSuggestions: !isPassword,
            autocorrect: false,
            keyboardType: keyboardType,
            autofillHints: autofillHints,
            textInputAction: textInputAction,
            onSubmitted: onSubmitted,
            onChanged: onChanged,
            style: ccText(textSize, textLineHeight),
            cursorColor: NexusColors.brandCobalt,
            decoration: InputDecoration(
              isDense: true,
              filled: true,
              fillColor: NexusColors.surfacePorcelain,
              hintText: hint,
              hintStyle: ccText(
                textSize,
                textLineHeight,
                color: NexusColors.textSecondary,
              ),
              contentPadding: EdgeInsets.fromLTRB(
                icon == null ? 14 : 0,
                (height - textLineHeight) / 2,
                isPassword ? 0 : 14,
                (height - textLineHeight) / 2,
              ),
              prefixIcon: icon == null
                  ? null
                  : Padding(
                      padding: const EdgeInsets.only(left: 14, right: 9),
                      child: SvgPicture.asset(icon!, width: 21, height: 21),
                    ),
              prefixIconConstraints: const BoxConstraints(
                minWidth: 44,
                minHeight: 21,
              ),
              suffixIcon: isPassword
                  ? _VisibilityToggle(
                      visible: !obscure,
                      label: label,
                      onTap: enabled ? onToggleVisibility! : null,
                    )
                  : null,
              suffixIconConstraints: const BoxConstraints(
                minWidth: 48,
                minHeight: 48,
              ),
              enabledBorder: border(NexusColors.borderSubtle, 1),
              disabledBorder: border(NexusColors.borderSubtle, 1),
              focusedBorder: border(NexusColors.brandCobalt, 1.5),
            ),
          ),
        ),
      ],
    );
  }
}

class _VisibilityToggle extends StatelessWidget {
  const _VisibilityToggle({
    required this.visible,
    required this.label,
    required this.onTap,
  });
  final bool visible;
  final String label;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    toggled: visible,
    label: visible ? 'Masquer : $label' : 'Afficher : $label',
    excludeSemantics: true,
    child: InkResponse(
      onTap: onTap,
      radius: 24,
      child: SizedBox(
        width: 48,
        height: 48,
        child: Center(
          child: Opacity(
            opacity: visible ? 0.45 : 1,
            child: SvgPicture.asset(
              'assets/auth/icone-oeil.svg',
              width: 21,
              height: 21,
            ),
          ),
        ),
      ),
    ),
  );
}

/// « Auth / Mobile / Bouton principal » : 54 px, pilule cobalt, libellé 16 px gras ;
/// opacité 0,6 quand l'action n'est pas disponible.
class AuthPrimaryButton extends StatelessWidget {
  const AuthPrimaryButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.width = double.infinity,
    this.busy = false,
  });
  final String label;
  final VoidCallback? onPressed;
  final double width;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final enabled = onPressed != null;
    return Semantics(
      button: true,
      enabled: enabled,
      label: label,
      liveRegion: busy,
      excludeSemantics: true,
      child: SizedBox(
        width: width,
        height: 54,
        child: AnimatedOpacity(
          opacity: enabled ? 1 : 0.6,
          duration: NexusDurations.fast,
          child: Material(
            color: NexusColors.brandCobalt,
            shape: const StadiumBorder(),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: onPressed,
              highlightColor: NexusColors.interactionCobaltPressed,
              child: Center(
                child: Text(
                  label,
                  textAlign: TextAlign.center,
                  style: ccText(
                    16,
                    20.2,
                    weight: FontWeight.w700,
                    color: NexusColors.textOnBrand,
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

/// Action textuelle centrée (renvoi, assistance, nouveau lien…).
class AuthTextAction extends StatelessWidget {
  const AuthTextAction({
    super.key,
    required this.label,
    this.onTap,
    this.color = NexusColors.brandCobalt,
    this.weight = FontWeight.w700,
    this.height = 44,
    this.leading,
  });
  final String label;
  final VoidCallback? onTap;
  final Color color;
  final FontWeight weight;
  final double height;
  final Widget? leading;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    enabled: onTap != null,
    label: label,
    excludeSemantics: true,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(8),
      child: SizedBox(
        height: height,
        width: double.infinity,
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            if (leading != null) ...[leading!, const SizedBox(width: 6)],
            Flexible(
              child: Text(
                label,
                textAlign: TextAlign.center,
                style: ccText(13, 16.4, weight: weight, color: color),
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

enum NoticeTone { danger, warning }

/// « Retour / … » : bandeau 36 px, rayon 8 (danger : rouge doux ; avertissement : solaire doux).
class AuthNotice extends StatelessWidget {
  const AuthNotice(this.message, {super.key, required this.tone});
  final String message;
  final NoticeTone tone;

  @override
  Widget build(BuildContext context) {
    final danger = tone == NoticeTone.danger;
    return Semantics(
      liveRegion: true,
      child: Container(
        width: double.infinity,
        constraints: const BoxConstraints(minHeight: 36),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 11),
        decoration: BoxDecoration(
          color: danger
              ? NexusColors.surfaceDangerSoft
              : NexusColors.surfaceSolarSoft,
          borderRadius: BorderRadius.circular(8),
        ),
        child: Text(
          message,
          style: ccText(
            11,
            13.9,
            weight: FontWeight.w500,
            color: danger
                ? NexusColors.statusDangerStrong
                : NexusColors.textOnSolar,
          ),
        ),
      ),
    );
  }
}

/// Indicateur de chargement indéterminé (piste + signal), immobile si les animations sont réduites.
class ProgressTrack extends StatefulWidget {
  const ProgressTrack({
    super.key,
    required this.label,
    this.width = 110,
    this.signalWidth = 44,
    this.trackColor = NexusColors.borderSubtle,
    this.withSolar = false,
  });
  final String label;
  final double width;
  final double signalWidth;
  final Color trackColor;

  /// Variante ACC-01 : signal cobalt suivi d'un point solaire.
  final bool withSolar;

  @override
  State<ProgressTrack> createState() => _ProgressTrackState();
}

class _ProgressTrackState extends State<ProgressTrack>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1100),
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (reduceMotion(context)) {
      _controller.stop();
      _controller.value = 0.3;
    } else if (!_controller.isAnimating) {
      _controller.repeat(reverse: true);
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final group = widget.signalWidth + (widget.withSolar ? 12 : 0);
    final travel = widget.width - group;
    return Semantics(
      label: widget.label,
      child: SizedBox(
        width: widget.width,
        height: 4,
        child: ClipRRect(
          borderRadius: BorderRadius.circular(2),
          child: ColoredBox(
            color: widget.trackColor,
            child: AnimatedBuilder(
              animation: _controller,
              builder: (context, _) {
                final left =
                    travel * NexusCurves.inOut.transform(_controller.value);
                return Stack(
                  children: [
                    Positioned(
                      left: left,
                      top: 0,
                      bottom: 0,
                      width: widget.signalWidth,
                      child: const _Pill(color: NexusColors.brandCobalt),
                    ),
                    if (widget.withSolar)
                      Positioned(
                        left: left + widget.signalWidth + 4,
                        top: 0,
                        bottom: 0,
                        width: 8,
                        child: const _Pill(color: NexusColors.brandSolar),
                      ),
                  ],
                );
              },
            ),
          ),
        ),
      ),
    );
  }
}

class _Pill extends StatelessWidget {
  const _Pill({required this.color});
  final Color color;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: BoxDecoration(
      color: color,
      borderRadius: BorderRadius.circular(2),
    ),
  );
}

/// Sceau animé (« Nexus Seal », « Transmission », « Secure Reset ») : halo extérieur,
/// halo intérieur, anneau cobalt, pictogramme 96 px et six signaux.
class SealHalo extends StatefulWidget {
  const SealHalo({
    super.key,
    required this.asset,
    this.size = 160,
    this.inner = 134,
    this.ring = 104,
    this.dot = 8,
  });
  final String asset;
  final double size;
  final double inner;
  final double ring;
  final double dot;

  @override
  State<SealHalo> createState() => _SealHaloState();
}

class _SealHaloState extends State<SealHalo>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: NexusDurations.slow,
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (reduceMotion(context)) {
      _controller.value = 1;
    } else if (_controller.value == 0 && !_controller.isAnimating) {
      _controller.forward();
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final size = widget.size;
    final radius = size / 2 - widget.dot / 2 - 4;
    final curve = CurvedAnimation(parent: _controller, curve: NexusCurves.out);
    Widget circle(double d, {Color? fill, Color? stroke}) => Container(
      width: d,
      height: d,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: fill,
        border: stroke == null ? null : Border.all(color: stroke, width: 1.5),
      ),
    );
    return ExcludeSemantics(
      child: SizedBox(
        width: size,
        height: size,
        child: AnimatedBuilder(
          animation: curve,
          builder: (context, _) {
            final t = curve.value;
            return Stack(
              alignment: Alignment.center,
              children: [
                Opacity(
                  opacity: t,
                  child: circle(size, stroke: NexusColors.borderBrandHalo),
                ),
                Transform.scale(
                  scale: 0.9 + 0.1 * t,
                  child: circle(
                    widget.inner,
                    fill: NexusColors.surfaceBlueSoft,
                  ),
                ),
                circle(
                  widget.ring,
                  fill: NexusColors.surfaceWhite,
                  stroke: NexusColors.brandCobalt,
                ),
                SvgPicture.asset(widget.asset, width: 96, height: 96),
                for (var i = 0; i < 6; i++)
                  Transform.translate(
                    offset: Offset(
                      radius * math.sin(i * math.pi / 3),
                      -radius * math.cos(i * math.pi / 3),
                    ),
                    child: Opacity(
                      opacity: t,
                      child: circle(
                        widget.dot,
                        fill: i == 0 || i == 3
                            ? NexusColors.brandSolar
                            : NexusColors.brandCobalt,
                      ),
                    ),
                  ),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// Pastille d'état 76 px (« … » contrôle, « ! » lien non valide).
class StatusBadge extends StatelessWidget {
  const StatusBadge({
    super.key,
    required this.symbol,
    this.background = NexusColors.surfaceBlueSoft,
    this.color = NexusColors.brandCobalt,
    this.size = 76,
  });
  final String symbol;
  final Color background;
  final Color color;
  final double size;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Container(
      width: size,
      height: size,
      decoration: BoxDecoration(color: background, shape: BoxShape.circle),
      alignment: Alignment.center,
      child: Text(
        symbol,
        style: ccText(
          32,
          40.3,
          weight: FontWeight.w700,
          color: color,
          display: true,
        ),
      ),
    ),
  );
}
