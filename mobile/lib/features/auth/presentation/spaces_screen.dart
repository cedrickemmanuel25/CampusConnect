import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../data/auth_models.dart';
import '../data/auth_repository.dart';
import 'auth_routes.dart';
import 'widgets/auth_ui.dart';

enum _Phase {
  checking,
  choose,
  loading,
  single,
  ready,
  error,
  offline,
  empty,
  eligible,
  webOnly,
}

/// Présentation d'un espace autorisé (carte « Access / Contexte / Mobile »).
///
/// Les photos de la maquette (Figma 74:2654, portraits fictifs) sont associées au type d'espace :
/// étudiant, enseignant, autres rôles locaux, central, entreprise. Le serveur ne fournit pas de
/// campus : la ligne « Périmètre » de la maquette (« Campus Nord »…) n'est pas affichée
/// (docs/setup/KNOWN_ISSUES.md §F).
class _Space {
  _Space(AuthContext c)
    : id = c.id,
      role = c.roleLabel,
      organization = c.organization,
      photo = switch ((c.scope, c.roleCode)) {
        ('central', _) => 'assets/auth/espaces/central.jpg',
        ('company', _) => 'assets/auth/espaces/company.jpg',
        (_, 'student') => 'assets/auth/espaces/student.jpg',
        (_, 'teacher') => 'assets/auth/espaces/teacher.jpg',
        _ => 'assets/auth/espaces/admin.jpg',
      };

  final String id;
  final String role;
  final String organization;
  final String photo;
}

/// ACC-06 Choix de l'établissement et du rôle — mobile (Figma 69:1949, états 69:2017).
///
/// Liste serveur des habilitations actives du canal natif ; choix explicite si plusieurs espaces,
/// ouverture directe après contrôle s'il n'y en a qu'un ; autorisation expirée → liste actualisée ;
/// profil sans espace natif → « Votre espace est sur le Web ».
class SpacesScreen extends ConsumerStatefulWidget {
  const SpacesScreen({super.key});

  @override
  ConsumerState<SpacesScreen> createState() => _SpacesScreenState();
}

class _SpacesScreenState extends ConsumerState<SpacesScreen> {
  _Phase _phase = _Phase.checking;
  String _account = '';
  List<_Space> _spaces = const [];
  String? _selected;
  _Space? _active;
  bool _revoked = false;

  /// Ignore les réponses tardives (état « Réponse réseau tardive »).
  int _sequence = 0;
  late VoidCallback _retry = _load;

  @override
  void initState() {
    super.initState();
    _load();
  }

  void _goLogin() {
    if (mounted) context.go(AuthRoutes.login);
  }

  Future<void> _load() async {
    final ticket = ++_sequence;
    setState(() {
      _phase = _Phase.checking;
      _selected = null;
    });
    final auth = ref.read(authRepositoryProvider);
    try {
      final results = await Future.wait([auth.me(), auth.contexts()]);
      if (!mounted || ticket != _sequence) return;
      final account = results[0] as Account;
      final list = results[1] as ContextList;
      final spaces = list.contexts.map(_Space.new).toList();
      // Aucun espace : un rattachement étudiant peut être demandé (état « eligible »), sauf si
      // un rattachement suspendu existe déjà (état « empty », contact de l'établissement).
      var eligible = false;
      if (spaces.isEmpty && list.webOnlyCount == 0) {
        final requests = await auth.myRequests().catchError(
          (Object _) => const <MembershipRequest>[],
        );
        if (!mounted || ticket != _sequence) return;
        eligible = !requests.any((r) => r.status == MembershipStatus.suspended);
      }
      setState(() {
        _account = account.displayName;
        _spaces = spaces;
        _phase = spaces.isEmpty
            ? (list.webOnlyCount > 0
                  ? _Phase.webOnly
                  : eligible
                  ? _Phase.eligible
                  : _Phase.empty)
            : spaces.length > 1
            ? _Phase.choose
            : _Phase.single;
      });
      if (spaces.length == 1) await _open(spaces.first, single: true);
    } on ApiException catch (e) {
      if (!mounted || ticket != _sequence) return;
      _fail(e, _load);
    }
  }

  void _fail(ApiException e, VoidCallback again) {
    if (e.kind == ApiErrorKind.unauthenticated) {
      ref.read(authRepositoryProvider).clearLocalSession();
      _goLogin();
      return;
    }
    _retry = again;
    setState(
      () => _phase = e.kind == ApiErrorKind.network
          ? _Phase.offline
          : _Phase.error,
    );
  }

  Future<void> _open(_Space space, {bool single = false}) async {
    final ticket = ++_sequence;
    setState(() {
      _phase = single ? _Phase.single : _Phase.loading;
      _active = space;
    });
    try {
      await ref.read(authRepositoryProvider).selectContext(space.id);
      if (!mounted || ticket != _sequence) return;
      setState(() => _phase = _Phase.ready);
    } on ApiException catch (e) {
      if (!mounted || ticket != _sequence) return;
      if (!single &&
          (e.kind == ApiErrorKind.forbidden ||
              e.kind == ApiErrorKind.validation)) {
        // L'habilitation n'est plus valable : la liste est actualisée et l'écart signalé.
        _revoked = true;
        await _load();
        return;
      }
      _fail(e, single ? _load : () => _open(space));
    }
  }

  Future<void> _backToLogin() async {
    _sequence++;
    await ref.read(authRepositoryProvider).logout();
    _goLogin();
  }

  void _backToSpaces() => setState(() {
    _sequence++;
    _phase = _Phase.choose;
    _selected = _active?.id;
  });

  @override
  Widget build(BuildContext context) {
    final top = MediaQuery.paddingOf(context).top;
    final bottom = MediaQuery.paddingOf(context).bottom;
    final (title, intro) = switch (_phase) {
      _Phase.checking => (
        'Vérification des accès',
        'Vos accès sont contrôlés par CAMPUS CONNECT.',
      ),
      _Phase.loading || _Phase.single => (
        'Ouverture de votre espace',
        'Vos accès sont contrôlés par CAMPUS CONNECT.',
      ),
      _Phase.ready => (
        'Votre espace est prêt',
        'Vos accès sont contrôlés par CAMPUS CONNECT.',
      ),
      _Phase.error => (
        'Vérification impossible',
        'Vos accès sont contrôlés par CAMPUS CONNECT.',
      ),
      _Phase.offline => (
        'Connexion indisponible',
        'Vos accès sont contrôlés par CAMPUS CONNECT.',
      ),
      _Phase.empty => (
        'Aucun espace disponible',
        'Vos accès sont contrôlés par CAMPUS CONNECT.',
      ),
      _Phase.eligible => (
        'Rejoindre votre établissement',
        'Vos accès sont contrôlés par CAMPUS CONNECT.',
      ),
      _Phase.webOnly => (
        'Votre espace est sur le Web',
        'Vos accès sont contrôlés par CAMPUS CONNECT.',
      ),
      _Phase.choose => (
        'Choisissez votre espace',
        _revoked
            ? 'Une autorisation a expiré. La liste a été actualisée.'
            : 'Sélectionnez un établissement et un rôle autorisés.',
      ),
    };

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light.copyWith(
        statusBarColor: Colors.transparent,
      ),
      child: Scaffold(
        backgroundColor: NexusColors.brandCobalt,
        body: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _Header(top: top, account: _account, title: title),
            Expanded(
              child: Container(
                decoration: const BoxDecoration(
                  color: NexusColors.surfaceWhite,
                  borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
                ),
                child: _phase == _Phase.choose
                    ? _chooseBody(intro, bottom)
                    : _panelBody(intro, bottom),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _introText(String intro) => Semantics(
    liveRegion: _revoked && _phase == _Phase.choose,
    child: Text(
      intro,
      style: ccText(13, 16.4, color: NexusColors.textTertiary),
    ),
  );

  Widget _chooseBody(String intro, double bottom) {
    final chosen = _spaces.where((s) => s.id == _selected).firstOrNull;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(22, 28, 22, 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 2),
                  child: _introText(intro),
                ),
                const SizedBox(height: 29),
                Semantics(
                  label: 'Vos espaces autorisés',
                  child: Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      for (final space in _spaces)
                        _SpaceCard(
                          space: space,
                          selected: space.id == _selected,
                          onTap: () => setState(() {
                            _selected = space.id;
                            _revoked = false;
                          }),
                        ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 24),
          child: Container(height: 1, color: NexusColors.borderSubtle),
        ),
        const SizedBox(height: 22),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 25),
          child: AuthPrimaryButton(
            label: 'Continuer',
            onPressed: chosen == null ? null : () => _open(chosen),
          ),
        ),
        const SizedBox(height: 6),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 24),
          child: AuthTextAction(
            label: 'Accéder à la plateforme Web',
            onTap: () => openWebPlatform(WebPaths.home),
          ),
        ),
        const SizedBox(height: 2),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 24),
          child: AuthTextAction(
            label: 'Retour à la connexion',
            onTap: _backToLogin,
          ),
        ),
        SizedBox(height: 16 + bottom),
      ],
    );
  }

  Widget _panelBody(String intro, double bottom) {
    final space = _active;
    final (panel, link) = switch (_phase) {
      _Phase.checking => (
        _Panel(
          children: [
            const _Halo(symbol: '…'),
            const SizedBox(height: 18),
            const _PanelStatus('CONTRÔLE EN COURS'),
            const SizedBox(height: 18),
            const _PanelText('Chargement de vos espaces autorisés.'),
            const SizedBox(height: 79),
            const ProgressTrack(label: 'Chargement de vos espaces autorisés'),
          ],
        ),
        _backLink(),
      ),
      _Phase.loading || _Phase.single => (
        _Panel(
          children: [
            if (space != null) _Photo(space.photo),
            const SizedBox(height: 16),
            const _PanelStatus('CONTRÔLE EN COURS'),
            const SizedBox(height: 13),
            _PanelText(
              _phase == _Phase.single
                  ? 'Un seul espace est autorisé. Nous vérifions vos droits avant de l’ouvrir.'
                  : 'Nous vérifions les habilitations et préparons le contexte.',
            ),
            const SizedBox(height: 56),
            const ProgressTrack(label: 'Ouverture de votre espace'),
          ],
        ),
        _backLink(),
      ),
      _Phase.ready => (
        _Panel(
          children: [
            if (space != null)
              Stack(
                children: [
                  _Photo(space.photo),
                  Positioned(
                    top: 8,
                    right: 8,
                    child: SvgPicture.asset(
                      'assets/illustrations/acc-03-sceau-securite.svg',
                      width: 44,
                      height: 44,
                    ),
                  ),
                ],
              ),
            const SizedBox(height: 16),
            const _PanelStatus('ACCÈS AUTORISÉ'),
            const SizedBox(height: 13),
            if (space != null)
              _PanelText('${space.organization} · ${space.role}'),
            if (_spaces.length > 1) ...[
              const SizedBox(height: 50),
              AuthPrimaryButton(
                label: 'Revenir aux espaces',
                width: 310,
                onPressed: _backToSpaces,
              ),
            ],
          ],
        ),
        _backLink(),
      ),
      _Phase.offline => (
        _Panel(
          children: [
            const _Halo(symbol: '!'),
            const SizedBox(height: 18),
            const _PanelStatus('INFORMATION'),
            const SizedBox(height: 18),
            const _PanelText(
              'Vérifiez votre connexion Internet puis réessayez.',
            ),
            const SizedBox(height: 40),
            AuthPrimaryButton(label: 'Réessayer', onPressed: () => _retry()),
          ],
        ),
        _backLink(),
      ),
      _Phase.error => (
        _illustrationPanel(
          asset: 'assets/illustrations/acc-06-controle-interrompu.svg',
          status: 'CONTRÔLE INTERROMPU',
          statusColor: NexusColors.textOnSolar,
          text: 'Vos droits n’ont pas pu être contrôlés. Aucun nouvel espace n’est ouvert.',
          action: 'Réessayer',
          onAction: () => _retry(),
        ),
        _backLink(),
      ),
      _Phase.empty => (
        _illustrationPanel(
          asset: 'assets/illustrations/acc-06-aucun-espace.svg',
          status: 'AUCUNE HABILITATION',
          text: 'Aucune habilitation active sur ce canal. Contactez votre établissement.',
          action: 'Actualiser mes accès',
          onAction: _load,
        ),
        _backLink(),
      ),
      _Phase.eligible => (
        _Panel(
          children: [
            const _Halo(symbol: '!'),
            const SizedBox(height: 18),
            const _PanelStatus('INFORMATION'),
            const SizedBox(height: 18),
            const _PanelText(
              'Aucun rattachement actif. Vous pouvez demander à rejoindre votre établissement.',
            ),
            const SizedBox(height: 69),
            AuthPrimaryButton(
              label: 'Demander un rattachement',
              onPressed: () => context.go(AuthRoutes.join),
            ),
            const SizedBox(height: 10),
          ],
        ),
        _backLink(),
      ),
      _Phase.webOnly => (
        _illustrationPanel(
          asset: 'assets/illustrations/acc-06-continuite-web.svg',
          status: 'ACCÈS SUR NAVIGATEUR',
          text: 'Ce profil ne dispose pas d’espace natif. Connectez-vous à la plateforme Web.',
          action: 'Retour à la connexion',
          onAction: _backToLogin,
        ),
        null,
      ),
      _Phase.choose => (const SizedBox.shrink(), null),
    };

    return SingleChildScrollView(
      padding: EdgeInsets.fromLTRB(24, 28, 24, 16 + bottom),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _introText(intro),
          const SizedBox(height: 20),
          Semantics(liveRegion: true, child: panel),
          if (link != null) ...[const SizedBox(height: 18), link],
        ],
      ),
    );
  }

  Widget _backLink() =>
      AuthTextAction(label: 'Retour à la connexion', onTap: _backToLogin);

  Widget _illustrationPanel({
    required String asset,
    required String status,
    Color statusColor = NexusColors.brandCobalt,
    required String text,
    required String action,
    required VoidCallback onAction,
  }) => _Panel(
    radius: 22,
    children: [
      ExcludeSemantics(child: SvgPicture.asset(asset, width: 272, height: 187)),
      const SizedBox(height: 14),
      _PanelStatus(status, color: statusColor),
      const SizedBox(height: 15),
      _PanelText(text, size: 14, lineHeight: 17.6),
      const SizedBox(height: 64),
      AuthPrimaryButton(label: action, width: 310, onPressed: onAction),
    ],
  );
}

class _Header extends StatelessWidget {
  const _Header({
    required this.top,
    required this.account,
    required this.title,
  });
  final double top;
  final String account;
  final String title;

  @override
  Widget build(BuildContext context) => SizedBox(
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
          left: 196,
          right: 24,
          top: top + 34,
          child: Text(
            account,
            textAlign: TextAlign.right,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: ccText(
              13,
              16.4,
              weight: FontWeight.w700,
              color: NexusColors.textOnBrand,
            ),
          ),
        ),
        Positioned(
          left: 24,
          top: top + 89,
          child: Text(
            'VOS ESPACES',
            style: ccText(
              11,
              13.9,
              weight: FontWeight.w700,
              color: NexusColors.textOnBrand,
            ),
          ),
        ),
        Positioned(
          left: 24,
          right: 24 + 103 + 7 + 5 + 20,
          top: top + 112,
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
      ],
    ),
  );
}

/// Carte « Access / Contexte / Mobile » : 110 × 224, photo 98 × 108, bouton radio.
class _SpaceCard extends StatelessWidget {
  const _SpaceCard({
    required this.space,
    required this.selected,
    required this.onTap,
  });
  final _Space space;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final description = '${space.role}, ${space.organization}';
    return Semantics(
      inMutuallyExclusiveGroup: true,
      checked: selected,
      button: true,
      label: description,
      excludeSemantics: true,
      child: GestureDetector(
        onTap: onTap,
        child: AnimatedContainer(
          duration: NexusDurations.base,
          width: 110,
          height: 224,
          padding: const EdgeInsets.all(6),
          decoration: BoxDecoration(
            color: selected
                ? NexusColors.surfaceBlueSoft
                : NexusColors.surfaceWhite,
            borderRadius: BorderRadius.circular(17),
            border: Border.all(
              color: selected
                  ? NexusColors.brandCobalt
                  : NexusColors.borderSubtle,
              width: selected ? 2 : 1,
            ),
            boxShadow: selected ? NexusShadows.xsStrong : NexusShadows.xs,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Stack(
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(12),
                    child: Image.asset(
                      space.photo,
                      width: 98,
                      height: 108,
                      fit: BoxFit.cover,
                    ),
                  ),
                  Positioned(
                    top: 6,
                    right: 4,
                    child: _Radio(selected: selected),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              SizedBox(
                height: 28,
                child: Text(
                  space.role,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: ccText(
                    11,
                    13.9,
                    weight: FontWeight.w700,
                    color: selected
                        ? NexusColors.interactionCobaltPressed
                        : NexusColors.textPrimary,
                  ),
                ),
              ),
              const SizedBox(height: 10),
              Padding(
                padding: const EdgeInsets.only(left: 2),
                child: Text(
                  space.organization,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: ccText(
                    11,
                    13.9,
                    weight: FontWeight.w500,
                    color: NexusColors.textTertiary,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Radio extends StatelessWidget {
  const _Radio({required this.selected});
  final bool selected;

  @override
  Widget build(BuildContext context) => Container(
    width: 20,
    height: 20,
    decoration: BoxDecoration(
      color: NexusColors.surfaceWhite,
      shape: BoxShape.circle,
      border: Border.all(
        color: selected ? NexusColors.brandCobalt : NexusColors.borderControl,
        width: 1.5,
      ),
    ),
    alignment: Alignment.center,
    child: AnimatedOpacity(
      opacity: selected ? 1 : 0,
      duration: NexusDurations.fast,
      child: Container(
        width: 10,
        height: 10,
        decoration: const BoxDecoration(
          color: NexusColors.brandCobalt,
          shape: BoxShape.circle,
        ),
      ),
    ),
  );
}

/// « Panneau / État » : 342 px, rayon 20 (22 pour les illustrations), contenu centré.
class _Panel extends StatelessWidget {
  const _Panel({required this.children, this.radius = 20});
  final List<Widget> children;
  final double radius;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.fromLTRB(15, 16, 15, 24),
    decoration: BoxDecoration(
      color: NexusColors.surfaceWhite,
      borderRadius: BorderRadius.circular(radius),
      border: Border.all(color: NexusColors.borderSubtle),
    ),
    child: Column(children: children),
  );
}

class _Photo extends StatelessWidget {
  const _Photo(this.asset);
  final String asset;

  @override
  Widget build(BuildContext context) => ClipRRect(
    borderRadius: BorderRadius.circular(16),
    child: Image.asset(
      asset,
      width: 310,
      height: 165,
      fit: BoxFit.cover,
      excludeFromSemantics: true,
    ),
  );
}

class _Halo extends StatelessWidget {
  const _Halo({required this.symbol});
  final String symbol;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 8),
    child: StatusBadge(symbol: symbol, size: 100),
  );
}

class _PanelStatus extends StatelessWidget {
  const _PanelStatus(this.text, {this.color = NexusColors.brandCobalt});
  final String text;
  final Color color;

  @override
  Widget build(BuildContext context) => Text(
    text,
    textAlign: TextAlign.center,
    style: ccText(11, 13.9, weight: FontWeight.w700, color: color),
  );
}

class _PanelText extends StatelessWidget {
  const _PanelText(this.text, {this.size = 15, this.lineHeight = 18.9});
  final String text;
  final double size;
  final double lineHeight;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(horizontal: 9),
    child: Text(
      text,
      textAlign: TextAlign.center,
      style: ccText(size, lineHeight, weight: FontWeight.w500),
    ),
  );
}
