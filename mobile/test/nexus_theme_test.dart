import 'package:campus_connect/core/theme/nexus_theme.dart';
import 'package:campus_connect/core/theme/nexus_tokens.g.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test(
    'Le thème NEXUS utilise les tokens Figma (Cobalt, Porcelain, Graphite)',
    () {
      final theme = NexusTheme.light();
      expect(theme.colorScheme.primary, NexusColors.brandCobalt);
      expect(theme.scaffoldBackgroundColor, NexusColors.surfacePorcelain);
      expect(theme.colorScheme.onSurface, NexusColors.textPrimary);
    },
  );

  test('Les tokens Figma sont reproduits à l’identique', () {
    expect(NexusColors.brandCobalt.toARGB32(), 0xFF2563EB);
    expect(NexusColors.brandSolar.toARGB32(), 0xFFF59E0B);
    expect(NexusColors.surfacePorcelain.toARGB32(), 0xFFF5F7FB);
    expect(NexusColors.textPrimary.toARGB32(), 0xFF172033);
  });
}
