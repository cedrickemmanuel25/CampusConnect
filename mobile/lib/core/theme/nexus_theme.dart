import 'package:flutter/material.dart';

import 'nexus_tokens.g.dart';

/// Thème Flutter NEXUS construit exclusivement à partir des tokens générés
/// (design-tokens/tokens.json → nexus_tokens.g.dart).
///
/// Décisions ouvertes (non résolues ici) : typographie V2, bleu universitaire V3,
/// tailles de texte E4 — voir design-tokens/tokens.json ($meta.openDecisions).
abstract final class NexusTheme {
  static ThemeData light() {
    final scheme =
        ColorScheme.fromSeed(
          seedColor: NexusColors.brandCobalt,
          brightness: Brightness.light,
        ).copyWith(
          primary: NexusColors.brandCobalt,
          onPrimary: NexusColors.textOnBrand,
          secondary: NexusColors.brandSolar,
          onSecondary: NexusColors.textOnSolar,
          surface: NexusColors.surfaceWhite,
          onSurface: NexusColors.textPrimary,
          onSurfaceVariant: NexusColors.textSecondary,
          outline: NexusColors.borderSubtle,
          outlineVariant: NexusColors.borderSubtle,
          error: NexusColors.statusDanger,
        );

    return ThemeData(
      useMaterial3: true,
      colorScheme: scheme,
      scaffoldBackgroundColor: NexusColors.surfacePorcelain,
      fontFamily: NexusFonts.body,
      textTheme:
          const TextTheme(
            displayLarge: NexusTextStyles.display,
            headlineMedium: NexusTextStyles.heading,
            bodyLarge: NexusTextStyles.body,
            bodyMedium: NexusTextStyles.body,
            labelLarge: NexusTextStyles.label,
            bodySmall: NexusTextStyles.caption,
          ).apply(
            bodyColor: NexusColors.textPrimary,
            displayColor: NexusColors.textPrimary,
          ),
      materialTapTargetSize: MaterialTapTargetSize.padded,
    );
  }
}
