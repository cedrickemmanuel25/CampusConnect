import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../data/account_models.dart';
import '../data/account_repository.dart';
import 'account_routes.dart';
import 'account_session.dart';
import 'widgets/account_ui.dart';

const _missing = 'Non renseigné';

/// ACC-09 « institution » (maquette 7772:5209) : données institutionnelles en lecture seule,
/// variantes Commun / Académique / Professionnel selon le rattachement.
class InstitutionScreen extends ConsumerStatefulWidget {
  const InstitutionScreen({super.key});

  @override
  ConsumerState<InstitutionScreen> createState() => _InstitutionScreenState();
}

class _InstitutionScreenState extends ConsumerState<InstitutionScreen> {
  List<InstitutionMembership>? _items;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    try {
      final items = await ref.read(accountRepositoryProvider).memberships();
      if (mounted) setState(() => _items = items);
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() => _failed = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final items = _items;
    return AccountPage(
      title: 'Rattachement institutionnel',
      titleSize: 24,
      titleLineHeight: 30.2,
      titleGap: 10,
      subtitle: 'Consultez les informations liées à votre compte.',
      subtitleGap: 12,
      onBack: () => context.go(AccountRoutes.profile),
      bottomGap: 46,
      actions: [
        AccountButton(
          label: 'Demander une correction',
          kind: AccountButtonKind.secondary,
          onTap: items == null
              ? null
              : () => context.push(AccountRoutes.correction),
        ),
        const SizedBox(height: 7),
        AccountLink(
          label: 'Retour au profil',
          onTap: () => context.go(AccountRoutes.profile),
        ),
      ],
      children: [
        const SizedBox(height: 17),
        const _ReadOnlyBanner(),
        const SizedBox(height: 20),
        if (items == null && _failed)
          AccountLoadError(onRetry: _load)
        else if (items == null)
          const Padding(
            padding: EdgeInsets.only(top: 48),
            child: Center(
              child: CircularProgressIndicator(color: NexusColors.brandCobalt),
            ),
          )
        else ...[
          if (items.isEmpty)
            const InfoRow(
              label: 'Établissement',
              value: 'Aucun rattachement actif',
            ),
          for (final m in items) ..._rows(m),
          const SizedBox(height: 15),
          const AccountNote(
            title: 'Informations institutionnelles',
            text: 'Ces données sont attribuées et vérifiées par le service habilité.',
          ),
        ],
      ],
    );
  }

  /// Variante « Données institutionnelles » selon le rattachement.
  List<Widget> _rows(InstitutionMembership m) {
    final roles = m.roles.isEmpty ? _missing : m.roles.join(', ');
    return [
      InfoRow(label: 'Établissement', value: m.institutionName),
      ...switch (m.kind) {
        MembershipKind.student => [
          InfoRow(
            label: 'Matricule',
            value: m.reference ?? _missing,
            locked: true,
          ),
          InfoRow(label: 'Formation', value: m.program ?? _missing),
        ],
        MembershipKind.teacher => [
          InfoRow(
            label: 'Référence professionnelle',
            value: m.reference ?? _missing,
            locked: true,
          ),
          InfoRow(label: 'Rôle attribué', value: roles),
        ],
        MembershipKind.member => [
          InfoRow(
            label: 'Référence protégée',
            value: m.reference ?? _missing,
            locked: true,
          ),
          InfoRow(label: 'Rôle attribué', value: roles),
        ],
      },
    ];
  }
}

/// Bandeau « Informations protégées · Lecture seule » (342 × 44, porcelaine).
class _ReadOnlyBanner extends StatelessWidget {
  const _ReadOnlyBanner();

  @override
  Widget build(BuildContext context) => Container(
    height: 44,
    width: double.infinity,
    padding: const EdgeInsets.only(left: 12),
    decoration: BoxDecoration(
      color: NexusColors.surfacePorcelain,
      borderRadius: BorderRadius.circular(9),
    ),
    child: Row(
      children: [
        SvgPicture.asset(AccountIcons.lock, width: 22, height: 22),
        const SizedBox(width: 11),
        Text(
          'Informations protégées · Lecture seule',
          style: ccText(12, 15.1, weight: FontWeight.w700),
        ),
      ],
    ),
  );
}
