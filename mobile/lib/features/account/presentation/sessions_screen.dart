import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../auth/data/auth_repository.dart';
import '../../auth/presentation/auth_routes.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../data/account_models.dart';
import '../data/account_repository.dart';
import 'account_routes.dart';
import 'account_session.dart';
import 'widgets/account_ui.dart';

abstract final class _Icons {
  static const mobile = 'assets/account/session-mobile.svg';
  static const desktop = 'assets/account/session-ordinateur.svg';
  static const sheet = 'assets/account/panneau-session.svg';
  static const sheetAlert = 'assets/account/panneau-session-alerte.svg';
  static const done = 'assets/account/icone-valide.svg';
  static const shield = 'assets/account/icone-bouclier.svg';
}

const _months = [
  'janv.',
  'févr.',
  'mars',
  'avr.',
  'mai',
  'juin',
  'juil.',
  'août',
  'sept.',
  'oct.',
  'nov.',
  'déc.',
];

/// « 04 déc. 2026 à 18:42 » ; « maintenant » pour la session actuelle ou moins d'une minute.
String formatActivity(DateTime? at, {bool current = false, DateTime? now}) {
  if (current || at == null) return 'maintenant';
  final reference = now ?? DateTime.now();
  if (reference.difference(at).inSeconds.abs() < 60) return 'maintenant';
  String two(int v) => v.toString().padLeft(2, '0');
  return '${two(at.day)} ${_months[at.month - 1]} ${at.year} à '
      '${two(at.hour)}:${two(at.minute)}';
}

/// ACC-10 Appareils et sessions (maquette 134:6251) : liste, révocation individuelle,
/// déconnexion locale, révocation globale et échecs distants (overlays 7781:5083 → 5146).
class SessionsScreen extends ConsumerStatefulWidget {
  const SessionsScreen({super.key});

  @override
  ConsumerState<SessionsScreen> createState() => _SessionsScreenState();
}

class _SessionsScreenState extends ConsumerState<SessionsScreen> {
  List<AccountSession>? _sessions;
  bool _failed = false;
  bool _revoked = false;
  String? _busy;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    try {
      final list = await ref.read(accountRepositoryProvider).sessions();
      list.sort((a, b) {
        if (a.current != b.current) return a.current ? -1 : 1;
        final x = a.lastActivity, y = b.lastActivity;
        if (x == null || y == null) return 0;
        return y.compareTo(x);
      });
      if (mounted) setState(() => _sessions = list);
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() => _failed = true);
    }
  }

  void _askRevoke(AccountSession session) => _showSheet(
    icon: _Icons.sheet,
    title: 'Révoquer cette session ?',
    text:
        'La session sur ${session.displayName} sera fermée. Cet appareil devra se reconnecter.',
    actionLabel: 'Révoquer la session',
    danger: true,
    onAction: () => _revoke(session),
    cancel: true,
  );

  Future<void> _revoke(AccountSession session) async {
    setState(() => _busy = session.id);
    try {
      await ref.read(accountRepositoryProvider).revokeSession(session.id);
      if (!mounted) return;
      setState(() {
        _busy = null;
        _revoked = true;
        _sessions = [...?_sessions]..removeWhere((s) => s.id == session.id);
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _busy = null);
      if (sessionLost(context, ref, e)) return;
      _showSheet(
        icon: _Icons.sheetAlert,
        title: 'Révocation non confirmée',
        text: 'La connexion au serveur a échoué. La session distante peut rester active. Réessayez après rétablissement du réseau.',
        actionLabel: 'Revenir à la liste',
        onAction: () {},
        cancel: true,
      );
    }
  }

  void _askLocal() => _showSheet(
    icon: _Icons.sheet,
    title: 'Déconnecter cet appareil ?',
    text: 'Votre session actuelle sera fermée et les secrets locaux seront effacés.',
    actionLabel: 'Se déconnecter',
    danger: true,
    onAction: () async {
      final confirmed = await ref.read(authRepositoryProvider).logout();
      _afterLogout(confirmed);
    },
    cancel: true,
  );

  void _askGlobal() => _showSheet(
    icon: _Icons.sheet,
    title: 'Déconnecter toutes\nles sessions ?',
    text: 'Toutes vos sessions, y compris celle-ci, seront révoquées. Vous devrez vous reconnecter.',
    actionLabel: 'Déconnecter toutes les sessions',
    danger: true,
    onAction: _revokeAll,
    cancel: true,
  );

  /// Révoque chaque session distante, puis la session actuelle (aucune route globale côté
  /// serveur, KNOWN_ISSUES §H5). Les secrets locaux sont effacés dans tous les cas.
  Future<void> _revokeAll() async {
    final repo = ref.read(accountRepositoryProvider);
    var confirmed = true;
    for (final s in [...?_sessions].where((s) => !s.current)) {
      try {
        await repo.revokeSession(s.id);
      } catch (_) {
        confirmed = false;
      }
    }
    final local = await ref.read(authRepositoryProvider).logout();
    _afterLogout(confirmed && local);
  }

  void _afterLogout(bool remoteConfirmed) {
    if (!mounted) return;
    if (remoteConfirmed) {
      context.go(AuthRoutes.login);
      return;
    }
    _showSheet(
      icon: _Icons.sheetAlert,
      title: 'Déconnexion locale uniquement',
      text: 'Les secrets locaux sont effacés. La révocation distante a échoué ; une autre session peut encore être valide.',
      actionLabel: 'Revenir à la connexion',
      onAction: () => context.go(AuthRoutes.login),
      dismissible: false,
    );
  }

  void _showSheet({
    required String icon,
    required String title,
    required String text,
    required String actionLabel,
    required VoidCallback onAction,
    bool danger = false,
    bool cancel = false,
    bool dismissible = true,
  }) => showModalBottomSheet<void>(
    context: context,
    backgroundColor: Colors.transparent,
    barrierColor: Colors.transparent,
    elevation: 0,
    isDismissible: dismissible,
    enableDrag: dismissible,
    isScrollControlled: true,
    builder: (sheet) => _SessionSheet(
      icon: icon,
      title: title,
      text: text,
      action: _SheetButton(
        label: actionLabel,
        danger: danger,
        onTap: () {
          Navigator.of(sheet).pop();
          onAction();
        },
      ),
      cancel: cancel ? () => Navigator.of(sheet).pop() : null,
    ),
  );

  @override
  Widget build(BuildContext context) {
    final sessions = _sessions;
    final others = sessions?.where((s) => !s.current).toList() ?? const [];
    return AccountPage(
      title: 'Appareils et sessions',
      titleSize: 26,
      titleLineHeight: 32.8,
      titleTop: 18,
      subtitle: 'Consultez et gérez vos connexions.',
      onBack: () =>
          context.canPop() ? context.pop() : context.go(AccountRoutes.security),
      bottomGap: 65,
      actions: [
        Align(
          alignment: Alignment.centerLeft,
          child: Text(
            'Vous ne reconnaissez pas une connexion ?',
            style: ccText(13, 16.4, weight: FontWeight.w700),
          ),
        ),
        const SizedBox(height: 9),
        Align(
          alignment: Alignment.centerLeft,
          child: Text(
            'Révoquez-la pour protéger votre compte.',
            style: ccText(
              11.5,
              14.5,
              weight: FontWeight.w500,
              color: NexusColors.textSecondary,
            ),
          ),
        ),
        const SizedBox(height: 18),
        _OutlineButton(
          label: 'Déconnecter cet appareil',
          height: 43,
          onTap: _askLocal,
        ),
        const SizedBox(height: 11),
        _OutlineButton(
          label: 'Déconnecter toutes les sessions',
          height: 52,
          danger: true,
          onTap: sessions == null ? null : _askGlobal,
        ),
      ],
      children: [
        const SizedBox(height: 51),
        const AccountSectionLabel('SESSIONS ACTIVES'),
        const SizedBox(height: 3),
        if (sessions == null && _failed)
          AccountLoadError(onRetry: _load)
        else if (sessions == null)
          const Padding(
            padding: EdgeInsets.only(top: 48),
            child: Center(
              child: CircularProgressIndicator(color: NexusColors.brandCobalt),
            ),
          )
        else ...[
          for (final s in sessions)
            _SessionRow(
              session: s,
              busy: _busy == s.id,
              onRevoke: s.current || _busy != null ? null : () => _askRevoke(s),
            ),
          if (others.isEmpty) const _NoOtherSession(),
          if (_revoked) const _RevokedBanner(),
        ],
      ],
    );
  }
}

/// « ACC-10 / Ligne session · Mobile » (106 px) : pictogramme, nom, activité, contexte,
/// badge « Session actuelle » ou action « Fermer ».
class _SessionRow extends StatelessWidget {
  const _SessionRow({
    required this.session,
    required this.onRevoke,
    this.busy = false,
  });

  final AccountSession session;
  final VoidCallback? onRevoke;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final secondary = NexusColors.textSecondary;
    return Semantics(
      container: true,
      child: SizedBox(
        height: 106,
        child: Stack(
          children: [
            Positioned(
              left: 0,
              top: 16,
              child: SvgPicture.asset(
                session.kind == SessionKind.web
                    ? _Icons.desktop
                    : _Icons.mobile,
                width: 44,
                height: 44,
                excludeFromSemantics: true,
              ),
            ),
            Positioned(
              left: 58,
              top: 14,
              right: 0,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    session.displayName,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: ccText(15, 18.9, weight: FontWeight.w700),
                  ),
                  const SizedBox(height: 5),
                  Text(
                    'Dernière activité : '
                    '${formatActivity(session.lastActivity, current: session.current)}',
                    style: ccText(
                      12,
                      15.1,
                      weight: FontWeight.w500,
                      color: secondary,
                    ),
                  ),
                  const SizedBox(height: 3),
                  Text(
                    session.context,
                    style: ccText(
                      11.5,
                      14.5,
                      weight: FontWeight.w500,
                      color: secondary,
                    ),
                  ),
                  if (session.current) ...[
                    const SizedBox(height: 8),
                    Container(
                      width: 135,
                      height: 20,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: NexusColors.surfaceSuccessBadge,
                        borderRadius: BorderRadius.circular(6),
                      ),
                      child: Text(
                        'Session actuelle',
                        style: ccText(
                          11,
                          13.9,
                          weight: FontWeight.w700,
                          color: NexusColors.statusSuccess,
                        ),
                      ),
                    ),
                  ],
                ],
              ),
            ),
            if (!session.current)
              Positioned(
                right: 0,
                top: 66,
                child: Semantics(
                  button: true,
                  label: 'Fermer la session ${session.displayName}',
                  excludeSemantics: true,
                  child: Material(
                    color: NexusColors.surfaceDangerAction,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(10),
                      side: const BorderSide(
                        color: NexusColors.borderDangerAction,
                      ),
                    ),
                    child: InkWell(
                      onTap: onRevoke,
                      borderRadius: BorderRadius.circular(10),
                      child: SizedBox(
                        width: 87,
                        height: 40,
                        child: Center(
                          child: busy
                              ? const SizedBox(
                                  width: 16,
                                  height: 16,
                                  child: CircularProgressIndicator(
                                    strokeWidth: 2,
                                    color: NexusColors.statusDanger,
                                  ),
                                )
                              : Text(
                                  'Fermer',
                                  style: ccText(
                                    13,
                                    16.4,
                                    weight: FontWeight.w700,
                                    color: NexusColors.statusDanger,
                                  ),
                                ),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            const Positioned(
              left: 0,
              right: 0,
              bottom: 0,
              child: SizedBox(
                height: 1,
                child: ColoredBox(color: NexusColors.borderSubtle),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// « État / Aucune autre session » (342 × 68, porcelaine).
class _NoOtherSession extends StatelessWidget {
  const _NoOtherSession();

  @override
  Widget build(BuildContext context) => Container(
    height: 68,
    width: double.infinity,
    decoration: BoxDecoration(
      color: NexusColors.surfacePorcelain,
      borderRadius: BorderRadius.circular(8),
    ),
    child: Stack(
      children: [
        Positioned(
          left: 10,
          top: 20,
          child: SvgPicture.asset(_Icons.shield, width: 24, height: 24),
        ),
        Positioned(
          left: 46,
          top: 12,
          right: 6,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Aucune autre session active',
                style: ccText(13, 16.4, weight: FontWeight.w700),
              ),
              const SizedBox(height: 6),
              Text(
                'Seul cet appareil reste connecté.',
                style: ccText(
                  12,
                  15.1,
                  weight: FontWeight.w500,
                  color: NexusColors.textSecondary,
                ),
              ),
            ],
          ),
        ),
      ],
    ),
  );
}

/// « État / Succès » : « Session révoquée. » (342 × 40).
class _RevokedBanner extends StatelessWidget {
  const _RevokedBanner();

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Container(
      height: 40,
      width: double.infinity,
      padding: const EdgeInsets.only(left: 10),
      decoration: BoxDecoration(
        color: NexusColors.surfaceSuccessBanner,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        children: [
          SvgPicture.asset(_Icons.done, width: 22, height: 22),
          const SizedBox(width: 10),
          Text(
            'Session révoquée.',
            style: ccText(
              12,
              15.1,
              weight: FontWeight.w700,
              color: NexusColors.statusSuccess,
            ),
          ),
        ],
      ),
    ),
  );
}

/// Boutons bordés de bas de page (« Déconnecter cet appareil », « … toutes les sessions »).
class _OutlineButton extends StatelessWidget {
  const _OutlineButton({
    required this.label,
    required this.height,
    required this.onTap,
    this.danger = false,
  });

  final String label;
  final double height;
  final VoidCallback? onTap;
  final bool danger;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    enabled: onTap != null,
    child: Material(
      color: danger
          ? NexusColors.surfaceDangerAction
          : NexusColors.surfacePorcelain,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(10),
        side: BorderSide(
          color: danger
              ? NexusColors.borderDangerAction
              : NexusColors.borderSubtle,
        ),
      ),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(10),
        child: SizedBox(
          height: height,
          width: double.infinity,
          child: Center(
            child: Text(
              label,
              style: ccText(
                13,
                16.4,
                weight: FontWeight.w700,
                color: danger
                    ? NexusColors.statusDanger
                    : NexusColors.textPrimary,
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

/// Bouton plein 48 px des panneaux ACC-10 (danger ou cobalt).
class _SheetButton extends StatelessWidget {
  const _SheetButton({
    required this.label,
    required this.onTap,
    this.danger = false,
  });

  final String label;
  final VoidCallback onTap;
  final bool danger;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    child: Material(
      color: danger ? NexusColors.statusDanger : NexusColors.brandCobalt,
      borderRadius: BorderRadius.circular(10),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(10),
        child: SizedBox(
          height: 48,
          width: double.infinity,
          child: Center(
            child: Text(
              label,
              style: ccText(
                13,
                16.4,
                weight: FontWeight.w700,
                color: NexusColors.surfaceWhite,
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

/// Panneau natif ACC-10 (390 × 350) : poignée, pictogramme carré 48 px aligné à gauche,
/// titre Sora 20, texte 13 px, action pleine et « Annuler ».
class _SessionSheet extends StatelessWidget {
  const _SessionSheet({
    required this.icon,
    required this.title,
    required this.text,
    required this.action,
    this.cancel,
  });

  final String icon;
  final String title;
  final String text;
  final Widget action;
  final VoidCallback? cancel;

  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    padding: EdgeInsets.fromLTRB(
      24,
      13,
      24,
      (cancel != null ? 44 : 84) + MediaQuery.paddingOf(context).bottom,
    ),
    decoration: BoxDecoration(
      color: NexusColors.surfaceWhite,
      border: Border.all(color: NexusColors.borderSubtle),
      borderRadius: BorderRadius.circular(24),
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
        const SizedBox(height: 20),
        SvgPicture.asset(icon, width: 48, height: 48),
        const SizedBox(height: 16),
        ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 110),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 42),
                child: Semantics(
                  header: true,
                  child: Text(
                    title,
                    style: ccText(
                      20,
                      25.2,
                      weight: FontWeight.w700,
                      display: true,
                    ),
                  ),
                ),
              ),
              const SizedBox(height: 6),
              Text(
                text,
                style: ccText(
                  13,
                  16.4,
                  weight: FontWeight.w500,
                  color: NexusColors.textSecondary,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 6),
        action,
        if (cancel != null) ...[
          const SizedBox(height: 4),
          Semantics(
            button: true,
            child: InkWell(
              onTap: cancel,
              borderRadius: BorderRadius.circular(8),
              child: SizedBox(
                height: 36,
                width: double.infinity,
                child: Center(
                  child: Text(
                    'Annuler',
                    style: ccText(
                      12,
                      15.1,
                      weight: FontWeight.w700,
                      color: NexusColors.brandCobalt,
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ],
    ),
  );
}
