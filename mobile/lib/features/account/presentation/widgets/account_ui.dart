import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_svg/flutter_svg.dart';

import '../../../../core/theme/nexus_tokens.g.dart';
import '../../../auth/presentation/widgets/auth_ui.dart';

/// Composants des écrans ACC-09 mobiles (section Figma 134:6027, « ACC-09 V3 · Composants
/// réutilisables »). Pages blanches 390 × 844 : coordonnées Figma − 42 px de barre système.

abstract final class AccountIcons {
  static const back = 'assets/account/retour.svg';
  static const photoButton = 'assets/account/photo-bouton.svg';
  static const chevron = 'assets/account/chevron.svg';
  static const user = 'assets/account/icone-utilisateur.svg';
  static const lock = 'assets/account/icone-cadenas.svg';
  static const bell = 'assets/account/icone-cloche.svg';
  static const school = 'assets/account/icone-etablissement.svg';
  static const alert = 'assets/account/icone-alerte.svg';
  static const protection = 'assets/account/protection.svg';
  static const sheetLogout = 'assets/account/panneau-deconnexion.svg';
  static const sheetAlert = 'assets/account/panneau-alerte.svg';
  static const sheetDone = 'assets/account/panneau-valide.svg';
  static const sheetPhoto = 'assets/account/panneau-photo.svg';
}

/// Page « MON COMPTE » : bouton retour, titre Sora, signature Solar, sous-titre, contenu
/// défilant, puis actions fixées en bas ([bottomGap] = distance au bas du cadre 844).
class AccountPage extends StatelessWidget {
  const AccountPage({
    super.key,
    required this.title,
    required this.onBack,
    required this.children,
    this.titleSize = 28,
    this.titleLineHeight = 35.3,
    this.titleGap = 8,
    this.titleTop = 16,
    this.subtitle,
    this.subtitleGap = 15,
    this.actions = const [],
    this.bottomGap = 28,
  });

  final String title;
  final VoidCallback onBack;
  final List<Widget> children;
  final double titleSize;
  final double titleLineHeight;
  final double titleGap;

  /// Écart entre le bouton retour et le titre (16 px ; 18 px sur ACC-10).
  final double titleTop;
  final String? subtitle;
  final double subtitleGap;
  final List<Widget> actions;
  final double bottomGap;

  @override
  Widget build(BuildContext context) {
    final padding = MediaQuery.paddingOf(context);
    final bottom = padding.bottom > bottomGap ? padding.bottom + 8 : bottomGap;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.dark,
      child: Scaffold(
        backgroundColor: NexusColors.surfaceWhite,
        body: Column(
          children: [
            Expanded(
              child: SingleChildScrollView(
                padding: EdgeInsets.fromLTRB(24, padding.top + 10, 24, 16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    SizedBox(
                      height: 38,
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          AccountBackButton(onTap: onBack),
                          const Spacer(),
                          Padding(
                            padding: const EdgeInsets.only(top: 11),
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
                    SizedBox(height: titleTop),
                    ConstrainedBox(
                      constraints: const BoxConstraints(minHeight: 35),
                      child: Semantics(
                        header: true,
                        child: Text(
                          title,
                          style: ccText(
                            titleSize,
                            titleLineHeight,
                            weight: FontWeight.w700,
                            display: true,
                          ),
                        ),
                      ),
                    ),
                    SizedBox(height: titleGap),
                    const SolarMark(),
                    if (subtitle != null) ...[
                      SizedBox(height: subtitleGap),
                      Text(
                        subtitle!,
                        style: ccText(
                          12,
                          15.1,
                          weight: FontWeight.w500,
                          color: NexusColors.textSecondary,
                        ),
                      ),
                    ],
                    ...children,
                  ],
                ),
              ),
            ),
            if (actions.isNotEmpty)
              Padding(
                padding: EdgeInsets.fromLTRB(24, 0, 24, bottom),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: actions,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class SolarMark extends StatelessWidget {
  const SolarMark({super.key});

  @override
  Widget build(BuildContext context) => Container(
    width: 28,
    height: 3,
    decoration: BoxDecoration(
      color: NexusColors.brandSolar,
      borderRadius: BorderRadius.circular(2),
    ),
  );
}

class AccountBackButton extends StatelessWidget {
  const AccountBackButton({super.key, required this.onTap});
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: 'Retour',
    child: InkResponse(
      onTap: onTap,
      radius: 22,
      child: SizedBox(
        width: 44,
        height: 44,
        child: Align(
          alignment: Alignment.topLeft,
          child: SvgPicture.asset(AccountIcons.back, width: 38, height: 38),
        ),
      ),
    ),
  );
}

enum AccountButtonKind { primary, secondary, danger }

/// Bouton 342 × 52, rayon 12 (composant « ACC-09 / Bouton »). Sans [onTap] : « Désactivé ».
class AccountButton extends StatelessWidget {
  const AccountButton({
    super.key,
    required this.label,
    required this.onTap,
    this.kind = AccountButtonKind.primary,
    this.busy = false,
  });

  final String label;
  final VoidCallback? onTap;
  final AccountButtonKind kind;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final enabled = onTap != null && !busy;
    final (background, foreground) = onTap == null
        ? (NexusColors.borderSubtle, NexusColors.textSecondary)
        : switch (kind) {
            AccountButtonKind.primary => (
              NexusColors.brandCobalt,
              NexusColors.surfaceWhite,
            ),
            AccountButtonKind.secondary => (
              NexusColors.surfacePorcelain,
              NexusColors.textPrimary,
            ),
            AccountButtonKind.danger => (
              NexusColors.surfaceDangerAction,
              NexusColors.statusDanger,
            ),
          };
    return Semantics(
      button: true,
      enabled: enabled,
      child: Material(
        color: background,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          onTap: enabled ? onTap : null,
          borderRadius: BorderRadius.circular(12),
          child: SizedBox(
            height: 52,
            width: double.infinity,
            child: Center(
              child: busy
                  ? SizedBox(
                      width: 20,
                      height: 20,
                      child: CircularProgressIndicator(
                        strokeWidth: 2.4,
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

/// Lien texte centré, zone de 40 px (« Annuler », « Retour au profil »…).
class AccountLink extends StatelessWidget {
  const AccountLink({super.key, required this.label, required this.onTap});
  final String label;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(8),
      child: SizedBox(
        height: 40,
        width: double.infinity,
        child: Center(
          child: Text(
            label,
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

/// Intitulé de section en capitales (« PARAMÈTRES PERSONNELS », « IDENTIFIANTS »…).
class AccountSectionLabel extends StatelessWidget {
  const AccountSectionLabel(this.text, {super.key});
  final String text;

  @override
  Widget build(BuildContext context) => Text(
    text,
    style: ccText(
      11,
      13.9,
      weight: FontWeight.w700,
      color: NexusColors.textSecondary,
    ),
  );
}

/// « ACC-09 / Ligne de réglage » : pictogramme 42 px, libellé, description, chevron (73 px).
class SettingRow extends StatelessWidget {
  const SettingRow({
    super.key,
    required this.icon,
    required this.label,
    required this.description,
    required this.onTap,
  });

  final String icon;
  final String label;
  final String description;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    child: InkWell(
      onTap: onTap,
      child: SizedBox(
        height: 73,
        child: Stack(
          children: [
            Positioned(
              left: 0,
              top: 9,
              child: Container(
                width: 42,
                height: 42,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: NexusColors.surfaceBlueSoft,
                  borderRadius: BorderRadius.circular(13),
                ),
                child: SvgPicture.asset(icon, width: 22, height: 22),
              ),
            ),
            Positioned(
              left: 55,
              top: 10,
              right: 30,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label, style: ccText(14, 17.6, weight: FontWeight.w700)),
                  const SizedBox(height: 3),
                  Text(
                    description,
                    style: ccText(
                      11.5,
                      14.5,
                      weight: FontWeight.w500,
                      color: NexusColors.textSecondary,
                    ),
                  ),
                ],
              ),
            ),
            Positioned(
              right: 1,
              top: 21,
              child: SvgPicture.asset(
                AccountIcons.chevron,
                width: 20,
                height: 20,
              ),
            ),
            const Positioned(
              left: 55,
              right: 0,
              top: 67,
              child: SizedBox(
                height: 1,
                child: ColoredBox(color: NexusColors.borderSubtle),
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

/// Ligne de la page Sécurité (68 px, filets haut et bas, chevron).
class LinkRow extends StatelessWidget {
  const LinkRow({
    super.key,
    required this.label,
    required this.description,
    required this.onTap,
  });

  final String label;
  final String description;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    child: InkWell(
      onTap: onTap,
      child: Container(
        height: 68,
        decoration: const BoxDecoration(
          border: Border(
            top: BorderSide(color: NexusColors.borderSubtle),
            bottom: BorderSide(color: NexusColors.borderSubtle),
          ),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(
              child: Padding(
                padding: const EdgeInsets.only(top: 14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      label,
                      style: ccText(14, 17.6, weight: FontWeight.w700),
                    ),
                    const SizedBox(height: 3),
                    Text(
                      description,
                      style: ccText(
                        11.5,
                        14.5,
                        weight: FontWeight.w500,
                        color: NexusColors.textSecondary,
                      ),
                    ),
                  ],
                ),
              ),
            ),
            Padding(
              padding: const EdgeInsets.only(top: 19, right: 2),
              child: SvgPicture.asset(
                AccountIcons.chevron,
                width: 20,
                height: 20,
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

/// Encadré bleu « Informations protégées » (342 × 72, rayon 10).
class AccountNote extends StatelessWidget {
  const AccountNote({super.key, required this.title, required this.text});
  final String title;
  final String text;

  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    constraints: const BoxConstraints(minHeight: 72),
    padding: const EdgeInsets.fromLTRB(14, 11, 14, 12),
    decoration: BoxDecoration(
      color: NexusColors.surfaceBlueSoft,
      borderRadius: BorderRadius.circular(10),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            SvgPicture.asset(AccountIcons.alert, width: 20, height: 20),
            const SizedBox(width: 9),
            Expanded(
              child: Text(
                title,
                style: ccText(12, 15.1, weight: FontWeight.w700),
              ),
            ),
          ],
        ),
        const SizedBox(height: 5),
        Text(
          text,
          style: ccText(
            11.5,
            14.5,
            weight: FontWeight.w500,
            color: NexusColors.textSecondary,
          ),
        ),
      ],
    ),
  );
}

/// Libellé de champ (12/15.1, gras) suivi d'une boîte de 49 px.
class AccountFieldLabel extends StatelessWidget {
  const AccountFieldLabel(this.text, {super.key});
  final String text;

  @override
  Widget build(BuildContext context) =>
      Text(text, style: ccText(12, 15.1, weight: FontWeight.w700));
}

/// Champ verrouillé (« Nom complet ») : fond porcelaine, texte secondaire, cadenas.
class LockedField extends StatelessWidget {
  const LockedField({super.key, required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Semantics(
    label: '$label, non modifiable',
    value: value,
    readOnly: true,
    excludeSemantics: true,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        AccountFieldLabel(label),
        const SizedBox(height: 5),
        Container(
          height: 49,
          padding: const EdgeInsets.only(left: 14, right: 12),
          decoration: BoxDecoration(
            color: NexusColors.surfacePorcelain,
            border: Border.all(color: NexusColors.borderSubtle),
            borderRadius: BorderRadius.circular(10),
          ),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  value,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: ccText(
                    13,
                    16.4,
                    weight: FontWeight.w500,
                    color: NexusColors.textSecondary,
                  ),
                ),
              ),
              SvgPicture.asset(AccountIcons.lock, width: 20, height: 20),
            ],
          ),
        ),
      ],
    ),
  );
}

/// Champ saisissable (« ACC-09 / Champ e-mail » et « Champ téléphone ») : défaut, focus
/// (bordure cobalt 1,6 px) et erreur (bordure rouge 1,6 px, message sous le champ).
class AccountInput extends StatefulWidget {
  const AccountInput({
    super.key,
    required this.label,
    required this.controller,
    this.error,
    this.prefix,
    this.keyboardType,
    this.autofillHints,
    this.onChanged,
    this.minLines = 1,
    this.height = 49,
    this.hint,
    this.textInputAction,
    this.labelGap = 5,
  });

  final String label;
  final double labelGap;
  final TextEditingController controller;
  final String? error;

  /// Indicatif affiché à gauche (« +225 »), séparé par un filet.
  final String? prefix;
  final TextInputType? keyboardType;
  final Iterable<String>? autofillHints;
  final ValueChanged<String>? onChanged;
  final int minLines;
  final double height;
  final String? hint;
  final TextInputAction? textInputAction;

  @override
  State<AccountInput> createState() => _AccountInputState();
}

class _AccountInputState extends State<AccountInput> {
  final _focus = FocusNode();

  @override
  void initState() {
    super.initState();
    _focus.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
    _focus.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final invalid = widget.error != null;
    final multiline = widget.minLines > 1;
    final border = invalid
        ? Border.all(color: NexusColors.borderFieldError, width: 1.6)
        : _focus.hasFocus
        ? Border.all(color: NexusColors.brandCobalt, width: 1.6)
        : Border.all(color: NexusColors.borderSubtle);
    final style = ccText(13, 16.4, weight: FontWeight.w500);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        AccountFieldLabel(widget.label),
        SizedBox(height: widget.labelGap),
        GestureDetector(
          onTap: _focus.requestFocus,
          child: Container(
            height: widget.height,
            padding: EdgeInsets.fromLTRB(14, multiline ? 14 : 0, 12, 0),
            decoration: BoxDecoration(
              color: NexusColors.surfaceWhite,
              border: border,
              borderRadius: BorderRadius.circular(10),
            ),
            child: Row(
              crossAxisAlignment: multiline
                  ? CrossAxisAlignment.start
                  : CrossAxisAlignment.center,
              children: [
                if (widget.prefix != null) ...[
                  SizedBox(
                    width: 60,
                    child: Text(
                      widget.prefix!,
                      style: ccText(13, 16.4, weight: FontWeight.w700),
                    ),
                  ),
                  const SizedBox(
                    width: 1,
                    height: 27,
                    child: ColoredBox(color: NexusColors.borderSubtle),
                  ),
                  const SizedBox(width: 12),
                ],
                Expanded(
                  child: TextField(
                    controller: widget.controller,
                    focusNode: _focus,
                    keyboardType: widget.keyboardType,
                    autofillHints: widget.autofillHints,
                    textInputAction: widget.textInputAction,
                    onChanged: widget.onChanged,
                    minLines: widget.minLines,
                    maxLines: multiline ? null : 1,
                    style: style,
                    cursorColor: NexusColors.brandCobalt,
                    decoration: InputDecoration(
                      isCollapsed: true,
                      border: InputBorder.none,
                      hintText: widget.hint,
                      hintStyle: style.copyWith(
                        color: NexusColors.textSecondary,
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
        if (invalid) ...[
          const SizedBox(height: 5),
          Semantics(
            liveRegion: true,
            child: Text(
              widget.error!,
              style: ccText(
                10.5,
                13.2,
                weight: FontWeight.w500,
                color: NexusColors.statusDanger,
              ),
            ),
          ),
        ],
      ],
    );
  }
}

/// Bloc de lecture seule « Libellé / Valeur » suivi d'un filet (composant « Données
/// institutionnelles », 75 px par ligne).
class InfoRow extends StatelessWidget {
  const InfoRow({
    super.key,
    required this.label,
    required this.value,
    this.locked = false,
  });

  final String label;
  final String value;
  final bool locked;

  @override
  Widget build(BuildContext context) => Semantics(
    label: label,
    value: value,
    excludeSemantics: true,
    child: Padding(
      padding: const EdgeInsets.only(bottom: 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Stack(
            clipBehavior: Clip.none,
            children: [
              Padding(
                padding: const EdgeInsets.only(right: 32),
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
              if (locked)
                Positioned(
                  right: 4,
                  top: -2,
                  child: SvgPicture.asset(
                    AccountIcons.lock,
                    width: 20,
                    height: 20,
                  ),
                ),
            ],
          ),
          SizedBox(height: locked ? 8 : 9),
          Text(value, style: ccText(15, 18.9, weight: FontWeight.w700)),
          SizedBox(height: locked ? 12 : 13),
          const SizedBox(
            height: 1,
            width: double.infinity,
            child: ColoredBox(color: NexusColors.borderSubtle),
          ),
        ],
      ),
    ),
  );
}

/// Interrupteur 46 × 26 (« ACC-09 / Interrupteur »).
class AccountSwitch extends StatelessWidget {
  const AccountSwitch({
    super.key,
    required this.value,
    required this.onChanged,
    required this.label,
  });

  final bool value;
  final ValueChanged<bool> onChanged;
  final String label;

  @override
  Widget build(BuildContext context) => Semantics(
    toggled: value,
    label: label,
    button: true,
    excludeSemantics: true,
    child: GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => onChanged(!value),
      child: SizedBox(
        width: 48,
        height: 48,
        child: Center(
          child: AnimatedContainer(
            duration: reduceMotion(context)
                ? Duration.zero
                : NexusDurations.fast,
            curve: NexusCurves.out,
            width: 46,
            height: 26,
            padding: const EdgeInsets.all(3),
            alignment: value ? Alignment.centerRight : Alignment.centerLeft,
            decoration: BoxDecoration(
              color: value ? NexusColors.brandCobalt : NexusColors.borderSubtle,
              borderRadius: BorderRadius.circular(13),
            ),
            child: Container(
              width: 20,
              height: 20,
              decoration: BoxDecoration(
                color: NexusColors.surfaceWhite,
                borderRadius: BorderRadius.circular(10),
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

/// Panneau de confirmation natif (« ACC-09 / Overlay / … ») : poignée, pictogramme 64 px,
/// titre Sora 20, texte, action principale et lien facultatif.
Future<T?> showAccountSheet<T>(
  BuildContext context, {
  required String icon,
  required String title,
  required String text,
  required String actionLabel,
  required void Function(BuildContext sheet) onAction,
  AccountButtonKind actionKind = AccountButtonKind.primary,
  String? linkLabel,
  void Function(BuildContext sheet)? onLink,
}) => showModalBottomSheet<T>(
  context: context,
  backgroundColor: Colors.transparent,
  barrierColor: Colors.transparent,
  elevation: 0,
  isScrollControlled: true,
  builder: (sheet) => AccountSheet(
    icon: icon,
    title: title,
    text: text,
    action: AccountButton(
      label: actionLabel,
      kind: actionKind,
      onTap: () => onAction(sheet),
    ),
    link: linkLabel == null
        ? null
        : AccountLink(
            label: linkLabel,
            onTap: () => (onLink ?? Navigator.of(sheet).pop)(sheet),
          ),
  ),
);

class AccountSheet extends StatelessWidget {
  const AccountSheet({
    super.key,
    required this.icon,
    required this.title,
    required this.text,
    required this.action,
    this.link,
  });

  final String icon;
  final String title;
  final String text;
  final Widget action;
  final Widget? link;

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.paddingOf(context).bottom;
    return Container(
      width: double.infinity,
      padding: EdgeInsets.fromLTRB(
        24,
        14,
        24,
        (link != null ? 40 : 33) + bottom,
      ),
      decoration: BoxDecoration(
        color: NexusColors.surfaceWhite,
        border: Border.all(color: NexusColors.borderSheet),
        borderRadius: BorderRadius.circular(24),
        boxShadow: NexusShadows.overlay,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 46,
            height: 5,
            decoration: BoxDecoration(
              color: NexusColors.borderSubtle,
              borderRadius: BorderRadius.circular(3),
            ),
          ),
          const SizedBox(height: 17),
          SvgPicture.asset(icon, width: 64, height: 64),
          const SizedBox(height: 17),
          Semantics(
            header: true,
            child: Text(
              title,
              textAlign: TextAlign.center,
              style: ccText(20, 25.2, weight: FontWeight.w700, display: true),
            ),
          ),
          const SizedBox(height: 11),
          ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 30),
            child: Text(
              text,
              textAlign: TextAlign.center,
              style: ccText(
                12,
                15.1,
                weight: FontWeight.w500,
                color: NexusColors.textSecondary,
              ),
            ),
          ),
          const SizedBox(height: 22),
          action,
          if (link != null) ...[const SizedBox(height: 7), link!],
        ],
      ),
    );
  }
}
