import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../data/account_models.dart';
import '../data/account_repository.dart';
import 'account_routes.dart';
import 'account_session.dart';
import 'widgets/account_ui.dart';

/// ACC-09 « preferences » (maquette 144:7498) : aperçu des préférences de notification ; la
/// gestion complète relève d'ACC-13. Regroupement des types en catégories : KNOWN_ISSUES §H2.
class PreferencesScreen extends ConsumerStatefulWidget {
  const PreferencesScreen({super.key});

  @override
  ConsumerState<PreferencesScreen> createState() => _PreferencesScreenState();
}

class _PreferencesScreenState extends ConsumerState<PreferencesScreen> {
  AlertPreview? _initial;
  AlertPreview? _preview;
  bool _failed = false;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    try {
      final prefs = await ref.read(accountRepositoryProvider).preferences();
      if (!mounted) return;
      final preview = AlertPreview.fromPreferences(prefs);
      setState(() => _initial = _preview = preview);
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() => _failed = true);
    }
  }

  bool get _dirty {
    final a = _initial, b = _preview;
    if (a == null || b == null) return false;
    return a.email != b.email ||
        AlertCategory.values.any((c) => a.categories[c] != b.categories[c]);
  }

  void _leave() => context.go(AccountRoutes.profile);

  void _back() => _dirty ? confirmAbandon(context, _leave) : _leave();

  Future<void> _save() async {
    final preview = _preview!;
    setState(() => _saving = true);
    try {
      await ref
          .read(accountRepositoryProvider)
          .savePreferences(preview.toPreferences());
      if (!mounted) return;
      setState(() {
        _saving = false;
        _initial = preview;
      });
      showAccountSheet<void>(
        context,
        icon: AccountIcons.sheetDone,
        title: 'Préférences enregistrées',
        text: 'Vos choix ont été enregistrés. La gestion complète est prévue dans ACC-13.',
        actionLabel: 'Retour au profil',
        onAction: (sheet) {
          Navigator.of(sheet).pop();
          _leave();
        },
      );
    } catch (e) {
      if (!mounted) return;
      setState(() => _saving = false);
      if (sessionLost(context, ref, e)) return;
      showSaveFailed(context, onRetry: _save);
    }
  }

  @override
  Widget build(BuildContext context) {
    final preview = _preview;
    return PopScope(
      canPop: !_dirty,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _back();
      },
      child: AccountPage(
        title: 'Préférences',
        subtitle: 'Personnalisez votre expérience.',
        onBack: _back,
        bottomGap: 71,
        actions: [
          Align(
            alignment: Alignment.centerLeft,
            child: Text(
              'Aperçu · La gestion complète relève d’ACC-13.',
              style: ccText(
                11,
                13.9,
                weight: FontWeight.w500,
                color: NexusColors.textSecondary,
              ),
            ),
          ),
          const SizedBox(height: 18),
          AccountButton(
            label: 'Enregistrer les préférences',
            busy: _saving,
            onTap: preview != null ? _save : null,
          ),
        ],
        children: [
          if (preview == null && _failed)
            AccountLoadError(onRetry: _load)
          else if (preview == null)
            const Padding(
              padding: EdgeInsets.only(top: 64),
              child: Center(
                child: CircularProgressIndicator(
                  color: NexusColors.brandCobalt,
                ),
              ),
            )
          else ...[
            const SizedBox(height: 30),
            const AccountSectionLabel('CANAUX DE NOTIFICATION'),
            const SizedBox(height: 11),
            const _PrefRow(
              label: 'Dans l’application',
              description: 'Notifications internes',
            ),
            _PrefRow(
              label: 'Par e-mail',
              description: 'Alertes facultatives',
              value: preview.email,
              onChanged: (v) =>
                  setState(() => _preview = preview.copyWith(email: v)),
            ),
            const SizedBox(height: 34),
            const AccountSectionLabel('CATÉGORIES D’ALERTES'),
            const SizedBox(height: 11),
            const _PrefRow(
              label: 'Sécurité du compte',
              description: 'Alertes obligatoires',
            ),
            for (final c in AlertCategory.values)
              _PrefRow(
                label: c.label,
                description: c.description,
                value: preview.categories[c]!,
                onChanged: (v) => setState(
                  () => _preview = preview.copyWith(
                    categories: {...preview.categories, c: v},
                  ),
                ),
              ),
          ],
        ],
      ),
    );
  }
}

/// Ligne de préférence (64 px, filet haut) : interrupteur, ou badge « Obligatoire » sans
/// [onChanged].
class _PrefRow extends StatelessWidget {
  const _PrefRow({
    required this.label,
    required this.description,
    this.value = true,
    this.onChanged,
  });

  final String label;
  final String description;
  final bool value;
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) => Container(
    height: 64,
    decoration: const BoxDecoration(
      border: Border(top: BorderSide(color: NexusColors.borderSubtle)),
    ),
    child: Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const SizedBox(height: 9),
              Text(label, style: ccText(13, 16.4, weight: FontWeight.w700)),
              const SizedBox(height: 6),
              Text(
                description,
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
        if (onChanged != null)
          Padding(
            padding: const EdgeInsets.only(right: 0),
            child: AccountSwitch(
              value: value,
              onChanged: onChanged!,
              label: label,
            ),
          )
        else
          Semantics(
            label: '$label : obligatoire',
            excludeSemantics: true,
            child: Container(
              width: 68,
              height: 26,
              alignment: Alignment.center,
              decoration: BoxDecoration(
                color: NexusColors.surfacePorcelain,
                borderRadius: BorderRadius.circular(6),
              ),
              child: Text(
                'Obligatoire',
                style: ccText(
                  9,
                  11.3,
                  weight: FontWeight.w700,
                  color: NexusColors.textSecondary,
                ),
              ),
            ),
          ),
      ],
    ),
  );
}
