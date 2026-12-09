// GÉNÉRÉ par scripts/generate-tokens.mjs depuis design-tokens/tokens.json — ne pas modifier à la main.
// ignore_for_file: constant_identifier_names
import 'package:flutter/widgets.dart';

/// Couleurs NEXUS (statut de chaque valeur : voir design-tokens/tokens.json).
abstract final class NexusColors {
  /// figma-variable — Figma Brand/Cobalt
  static const brandCobalt = Color(0xFF2563EB);

  /// figma-variable — Figma Brand/Solar
  static const brandSolar = Color(0xFFF59E0B);

  /// observed — Bleu universitaire du cahier ; décision V3
  static const brandUniversity = Color(0xFF123C70);

  /// figma-variable — Figma Surface/Porcelain
  static const surfacePorcelain = Color(0xFFF5F7FB);

  /// figma-variable — Figma Surface/White
  static const surfaceWhite = Color(0xFFFFFFFF);

  /// figma-variable — Figma Surface/Blue Soft
  static const surfaceBlueSoft = Color(0xFFEAF1FF);

  /// observed
  static const surfaceBlueTint = Color(0xFFDCE8FF);

  /// observed
  static const surfaceSolarSoft = Color(0xFFFFF4DD);

  /// observed
  static const surfaceDangerSoft = Color(0xFFFFF1F2);

  /// observed
  static const surfaceSuccessSoft = Color(0xFFE9F7EE);

  /// observed — Badge de statut « En attente » / « Correction demandée » (ACC-08)
  static const surfaceStatusPending = Color(0xFFFFF3DC);

  /// observed — Badge de statut « Refusé » (ACC-08)
  static const surfaceStatusRefused = Color(0xFFFDEBEC);

  /// observed — Badge de statut « Actif » (ACC-08)
  static const surfaceStatusActive = Color(0xFFE8F1FF);

  /// observed — Fond du bouton « Danger » (Se déconnecter) des maquettes ACC-09
  static const surfaceDangerAction = Color(0xFFFFF5F5);

  /// observed — Badge « Session actuelle » (ACC-10)
  static const surfaceSuccessBadge = Color(0xFFEAF8EF);

  /// observed — Bandeau « Session révoquée. » (ACC-10)
  static const surfaceSuccessBanner = Color(0xFFF0FDF4);

  /// observed — Pictogramme d'alerte des panneaux d'échec (ACC-10)
  static const surfaceWarningIcon = Color(0xFFFFF7ED);

  /// observed — Fond du statut « En cours » des tickets (ACC-12, Web et mobile)
  static const surfaceProgressSoft = Color(0xFFE8EFFF);

  /// figma-variable — Figma Text/Primary (Graphite)
  static const textPrimary = Color(0xFF172033);

  /// figma-variable — Figma Text/Secondary
  static const textSecondary = Color(0xFF647084);

  /// observed
  static const textInk = Color(0xFF172B44);

  /// observed
  static const textTertiary = Color(0xFF52657B);

  /// observed
  static const textMuted = Color(0xFF8B9BB0);

  /// observed
  static const textOnBrand = Color(0xFFFFFFFF);

  /// observed — Texte sombre sur orange (cahier §12.4)
  static const textOnSolar = Color(0xFF854D0E);

  /// figma-variable — Figma Border/Subtle
  static const borderSubtle = Color(0xFFDDE5EF);

  /// observed — Filets du pied de page public sur fond cobalt (PUB)
  static const borderOnBrand = Color(0xFFB8CDFA);

  /// observed — Contour des boutons radio des cartes de contexte (ACC-06, composant Access / Contexte)
  static const borderControl = Color(0xFFA5B5C9);

  /// observed — Halo extérieur des sceaux et cercles d'état (ACC-03, ACC-04, ACC-05)
  static const borderBrandHalo = Color(0xFFC8D9FC);

  /// observed — Séparateur au-dessus de la zone d'actions du parcours mobile de rattachement (ACC-07)
  static const borderActionsDivider = Color(0xFFE2E8F0);

  /// observed — Bordure d'un champ en erreur (composant « ACC-09 / Champ e-mail », état error)
  static const borderFieldError = Color(0xFFDC2626);

  /// observed — Anneau intérieur de l'avatar et du pictogramme de sécurité (ACC-09)
  static const borderAvatarRing = Color(0xFFD9E4FE);

  /// observed — Bordure des panneaux de confirmation natifs (overlays ACC-09)
  static const borderSheet = Color(0xFFD9E3F0);

  /// observed — Bordure des actions de révocation « Fermer » et « Déconnecter toutes les sessions » (ACC-10)
  static const borderDangerAction = Color(0xFFFECACA);

  /// observed — Bordure des bandeaux de réussite Web « Vos modifications ont été enregistrées. » (ACC-09 Web)
  static const borderSuccessBanner = Color(0xFFBBF7D0);

  /// observed — Piste des interrupteurs désactivés (ACC-13 Préférences, Web et mobile)
  static const borderToggleOff = Color(0xFF9CAABD);

  /// observed — Séparateur, carte et bouton de la zone « Déconnexion » (ACC-09 Web, Sécurité du compte)
  static const borderDangerZone = Color(0xFFE6B4B4);

  /// observed — Anneau et point d'une étape non réalisée de la chronologie (ACC-08)
  static const borderTimelineIdle = Color(0xFFCBD5E1);

  /// observed — Contour de la zone « Ajouter un justificatif » (ACC-07)
  static const borderUpload = Color(0xFFA8C4FF);

  /// observed — Contour des champs mobiles ACC-07 (composant Access / ACC-07 / Champ Mobile)
  static const borderFieldSoft = Color(0xFFD6E0EF);

  /// observed — Segments à venir de la progression sur fond cobalt (ACC-07 mobile)
  static const borderProgressOnBrand = Color(0xFF6691F4);

  /// observed — Trait des icônes de la bibliothèque (Icône / shield, message, user, school…)
  static const iconDefault = Color(0xFF1E1E1E);

  /// observed
  static const interactionCobaltHover = Color(0xFF1D4FB9);

  /// observed
  static const interactionCobaltPressed = Color(0xFF1D4ED8);

  /// observed
  static const interactionSolarStrong = Color(0xFFC78109);

  /// observed — Toujours accompagné d'un libellé (cahier §12.4)
  static const statusDanger = Color(0xFFB42318);

  /// observed
  static const statusDangerStrong = Color(0xFF9B2118);

  /// observed — Toujours accompagné d'un libellé (cahier §12.4)
  static const statusSuccess = Color(0xFF166534);

  /// observed
  static const statusSuccessAlt = Color(0xFF17643A);

  /// observed — Titre « Demande envoyée » (PUB-04)
  static const statusSuccessStrong = Color(0xFF087443);

  /// observed
  static const statusWarningText = Color(0xFF92400E);

  /// observed — Texte du statut « En cours » des tickets (ACC-12, Web et mobile)
  static const statusProgressText = Color(0xFF1D4ED8);
}

abstract final class NexusFonts {
  static const display = 'Sora';
  static const body = 'Plus Jakarta Sans';
}

/// Styles de texte déclarés dans Figma (5 styles).
abstract final class NexusTextStyles {
  static const display = TextStyle(
    fontFamily: NexusFonts.display,
    fontSize: 44,
    fontWeight: FontWeight.w700,
    fontVariations: [FontVariation('wght', 700)],
    letterSpacing: 0,
  );
  static const heading = TextStyle(
    fontFamily: NexusFonts.display,
    fontSize: 28,
    fontWeight: FontWeight.w700,
    fontVariations: [FontVariation('wght', 700)],
    letterSpacing: 0,
  );
  static const body = TextStyle(
    fontFamily: NexusFonts.body,
    fontSize: 16,
    fontWeight: FontWeight.w400,
    fontVariations: [FontVariation('wght', 400)],
    letterSpacing: 0,
  );
  static const label = TextStyle(
    fontFamily: NexusFonts.body,
    fontSize: 14,
    fontWeight: FontWeight.w500,
    fontVariations: [FontVariation('wght', 500)],
    letterSpacing: 0,
  );
  static const caption = TextStyle(
    fontFamily: NexusFonts.body,
    fontSize: 12,
    fontWeight: FontWeight.w400,
    fontVariations: [FontVariation('wght', 400)],
    letterSpacing: 0,
  );
}

/// Tailles de police mesurées (statut observed, maquettes PUB Web).
abstract final class NexusFontSizes {
  static const double s9 = 9;
  static const double s10 = 10;
  static const double s11 = 11;
  static const double s12 = 12;
  static const double s13 = 13;
  static const double s14 = 14;
  static const double s15 = 15;
  static const double s16 = 16;
  static const double s17 = 17;
  static const double s18 = 18;
  static const double s19 = 19;
  static const double s20 = 20;
  static const double s21 = 21;
  static const double s22 = 22;
  static const double s23 = 23;
  static const double s24 = 24;
  static const double s25 = 25;
  static const double s26 = 26;
  static const double s27 = 27;
  static const double s28 = 28;
  static const double s29 = 29;
  static const double s30 = 30;
  static const double s31 = 31;
  static const double s32 = 32;
  static const double s33 = 33;
  static const double s34 = 34;
  static const double s35 = 35;
  static const double s36 = 36;
  static const double s37 = 37;
  static const double s38 = 38;
  static const double s39 = 39;
  static const double s40 = 40;
  static const double s42 = 42;
  static const double s43 = 43;
  static const double s44 = 44;
  static const double s45 = 45;
  static const double s46 = 46;
  static const double s47 = 47;
  static const double s48 = 48;
  static const double s49 = 49;
  static const double s52 = 52;
  static const double s54 = 54;
  static const double s55 = 55;
  static const double s56 = 56;
  static const double s57 = 57;
  static const double s60 = 60;
  static const double s65 = 65;
  static const double s68 = 68;
  static const double s94 = 94;
  static const double s10_5 = 10.5;
  static const double s11_5 = 11.5;
  static const double s12_5 = 12.5;

  /// Interligne relatif (observed).
  static const double lineHeightAuto = 1.26;
}

abstract final class NexusSpace {
  static const double s1 = 4;
  static const double s2 = 8;
  static const double s3 = 12;
  static const double s4 = 16;
  static const double s6 = 24;
  static const double s8 = 32;
  static const double s5 = 20;
  static const double s7 = 28;
  static const double s9 = 36;
  static const double s10 = 40;
  static const double s11 = 44;
  static const double s12 = 48;
  static const double s14 = 56;
  static const double s16 = 64;
  static const double s18 = 72;
  static const double s20 = 80;
  static const double s22 = 88;
  static const double s0_5 = 2;
  static const double s1_5 = 6;
  static const double s2_5 = 10;
  static const double s3_5 = 14;
  static const double s10_5 = 42;
}

abstract final class NexusRadius {
  static const double sm = 8;
  static const double md = 12;
  static const double lg = 16;
  static const double xl = 24;
  static const double pill = 999;
  static const double r2 = 2;
  static const double r5 = 5;
  static const double r6 = 6;
  static const double r7 = 7;
  static const double r9 = 9;
  static const double r10 = 10;
  static const double r14 = 14;
  static const double r18 = 18;
  static const double r20 = 20;
}

abstract final class NexusShadows {
  static const xs = [
    BoxShadow(
      color: Color(0x0D172B47),
      offset: Offset(0, 3),
      blurRadius: 12,
      spreadRadius: 0,
    ),
  ];
  static const xsStrong = [
    BoxShadow(
      color: Color(0x1A172B47),
      offset: Offset(0, 3),
      blurRadius: 12,
      spreadRadius: 0,
    ),
  ];
  static const md = [
    BoxShadow(
      color: Color(0x121A3054),
      offset: Offset(0, 7),
      blurRadius: 30,
      spreadRadius: 0,
    ),
  ];
  static const mdSoft = [
    BoxShadow(
      color: Color(0x0A172133),
      offset: Offset(0, 8),
      blurRadius: 32,
      spreadRadius: 0,
    ),
  ];
  static const lg = [
    BoxShadow(
      color: Color(0x14172645),
      offset: Offset(0, 10),
      blurRadius: 28,
      spreadRadius: 0,
    ),
  ];
  static const overlay = [
    BoxShadow(
      color: Color(0x380F1729),
      offset: Offset(0, 8),
      blurRadius: 28,
      spreadRadius: 0,
    ),
  ];
}

abstract final class NexusDurations {
  static const fast = Duration(milliseconds: 150);
  static const base = Duration(milliseconds: 180);
  static const medium = Duration(milliseconds: 220);
  static const emphasis = Duration(milliseconds: 280);
  static const slow = Duration(milliseconds: 450);
  static const signature = Duration(milliseconds: 680);
}

abstract final class NexusCurves {
  static const out = Cubic(0, 0, 0.58, 1);
  static const inOut = Cubic(0.42, 0, 0.58, 1);
}

abstract final class NexusLayout {
  static const double frameWidth = 390;
  static const double contentWidth = 342;
  static const double margin = 24;
  static const double bottomBarHeight = 94;
  static const double touchTargetAndroid = 48;
  static const double touchTargetIos = 44;
}
