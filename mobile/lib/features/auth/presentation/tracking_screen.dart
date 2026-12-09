import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../help/data/help_content.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../data/auth_models.dart';
import '../data/auth_repository.dart';
import 'auth_routes.dart';
import 'widgets/auth_ui.dart';
import 'widgets/join_ui.dart';

enum _Phase {
  loading,
  ready,
  refreshing,
  updated,
  checking,
  accessError,
  offline,
  unavailable,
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

String _two(int n) => n.toString().padLeft(2, '0');
String _day(DateTime d) => '${_two(d.day)} ${_months[d.month - 1]}';
String _time(DateTime d) => '${_two(d.hour)}:${_two(d.minute)}';

/// « 04 déc. 2026 · 09:42 » (maquette ACC-08), heure locale du téléphone.
String _stamp(DateTime? d) =>
    d == null ? '' : '${_day(d)} ${d.year} · ${_time(d)}';

/// ACC-08 Suivi du rattachement — mobile (Figma 99:3828, états 99:3900).
///
/// Référence et établissement au-dessus d'une chronologie simple, puis l'encadré « À présent ».
/// Données : GET /auth/membership-requests (route secondaire, KNOWN_ISSUES §G2) ; aucune donnée du
/// dossier scolaire. Un échec réseau n'est jamais présenté comme un refus. Accepté → ACC-06.
class TrackingScreen extends ConsumerStatefulWidget {
  const TrackingScreen({super.key, required this.requestId});
  final int requestId;

  @override
  ConsumerState<TrackingScreen> createState() => _TrackingScreenState();
}

class _TrackingScreenState extends ConsumerState<TrackingScreen> {
  _Phase _phase = _Phase.loading;
  MembershipRequest? _request;
  DateTime? _checkedAt;

  /// Ignore les réponses arrivées après un chargement plus récent.
  int _sequence = 0;

  AuthRepository get _auth => ref.read(authRepositoryProvider);

  @override
  void initState() {
    super.initState();
    _load(refresh: false);
  }

  void _toLogin() {
    ref.read(returnToProvider).set(AuthRoutes.joinTracking(widget.requestId));
    context.go(AuthRoutes.login);
  }

  Future<void> _load({required bool refresh}) async {
    final ticket = ++_sequence;
    setState(() => _phase = refresh ? _Phase.refreshing : _Phase.loading);
    if (!await _auth.hasToken()) {
      if (mounted) _toLogin();
      return;
    }
    try {
      final items = await _auth.myRequests();
      if (!mounted || ticket != _sequence) return;
      final found = items.where((r) => r.id == widget.requestId).firstOrNull;
      if (found == null) {
        context.go(AuthRoutes.join);
        return;
      }
      setState(() {
        _request = found;
        if (found.status == MembershipStatus.suspended) {
          _phase = _Phase.unavailable;
          return;
        }
        _checkedAt = DateTime.now();
        _phase = refresh && found.status == MembershipStatus.pending
            ? _Phase.updated
            : _Phase.ready;
      });
    } on ApiException catch (e) {
      if (!mounted || ticket != _sequence) return;
      if (e.kind == ApiErrorKind.unauthenticated) {
        await _auth.clearLocalSession();
        if (mounted) _toLogin();
        return;
      }
      setState(
        () => _phase = e.kind == ApiErrorKind.network
            ? _Phase.offline
            : _Phase.unavailable,
      );
    }
  }

  Future<void> _openSpace() async {
    final ticket = ++_sequence;
    setState(() => _phase = _Phase.checking);
    try {
      final list = await _auth.contexts();
      if (!mounted || ticket != _sequence) return;
      if (list.contexts.isNotEmpty) {
        context.go(AuthRoutes.spaces);
      } else {
        setState(() => _phase = _Phase.accessError);
      }
    } on ApiException {
      if (mounted && ticket == _sequence) {
        setState(() => _phase = _Phase.accessError);
      }
    }
  }

  void _help() => context.push(HelpRoutes.home);

  /// « Quitter » : retour au choix d'espace du compte connecté (ACC-06).
  void _quit() => context.go(AuthRoutes.spaces);

  Widget get _helpLink =>
      AuthTextAction(label: 'Aide et assistance', onTap: _help);

  @override
  Widget build(BuildContext context) {
    if (_phase == _Phase.offline || _phase == _Phase.unavailable) {
      final offline = _phase == _Phase.offline;
      return JoinScaffold(
        marker: 'MON RATTACHEMENT',
        title: 'Suivi du rattachement',
        onQuit: _quit,
        pinned: false,
        primary: AuthPrimaryButton(
          label: 'Réessayer',
          onPressed: () => _load(refresh: _request != null),
        ),
        secondary: _helpLink,
        children: [
          // Hauteur fixe : le bouton reste à 678 px quelle que soit la longueur du texte.
          ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 454),
            child: Semantics(
              liveRegion: true,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const SizedBox(height: 50),
                  ExcludeSemantics(
                    child: Center(
                      child: SvgPicture.asset(
                        JoinVisuals.interrupted,
                        width: 250,
                        height: 172,
                      ),
                    ),
                  ),
                  const SizedBox(height: 22),
                  Text(
                    offline ? 'Connexion indisponible' : 'Suivi indisponible',
                    textAlign: TextAlign.center,
                    style: ccText(
                      22,
                      27.7,
                      weight: FontWeight.w700,
                      color: NexusColors.textInk,
                      display: true,
                    ),
                  ),
                  const SizedBox(height: 25),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                    child: Text(
                      offline
                          ? 'Votre statut n’a pas pu être actualisé. Vérifiez votre connexion Internet, puis réessayez.'
                          : 'Le statut de votre demande ne peut pas être consulté pour le moment. Aucun refus n’est confirmé.',
                      textAlign: TextAlign.center,
                      style: ccText(15, 18.9, color: NexusColors.textTertiary),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      );
    }

    final request = _request;
    final status = request?.status;
    final busy =
        _phase == _Phase.loading ||
        _phase == _Phase.refreshing ||
        _phase == _Phase.checking;

    var now = 'Nous vérifions le dernier statut de votre demande.';
    var visual = (asset: JoinVisuals.submitted, width: 77.0, height: 46.2);
    Widget primary = AuthPrimaryButton(
      label: busy ? 'Actualisation…' : 'Actualiser le statut',
      busy: busy,
      onPressed: busy ? null : () => _load(refresh: true),
    );
    Widget? secondary = _helpLink;

    final checked = _checkedAt;
    if (status == MembershipStatus.pending && _phase == _Phase.ready) {
      now = 'La scolarité examine votre demande. Aucune action n’est nécessaire pour le moment.';
    } else if (status == MembershipStatus.pending &&
        _phase == _Phase.updated &&
        checked != null) {
      now =
          'Statut vérifié le ${_day(checked)} à ${_time(checked)}. Votre demande reste en attente.';
    } else if (status == MembershipStatus.refused) {
      now = 'Motif : ${request?.reason ?? ''}';
      visual = (asset: JoinVisuals.interrupted, width: 77, height: 52.9);
      primary = AuthPrimaryButton(label: 'Consulter l’aide', onPressed: _help);
      secondary = null;
    } else if (status == MembershipStatus.active) {
      visual = _phase == _Phase.accessError
          ? (asset: JoinVisuals.interrupted, width: 77, height: 52.9)
          : (asset: JoinVisuals.seal, width: 56, height: 56);
      now = switch (_phase) {
        _Phase.checking => 'Vérification des droits d’accès en cours. Aucun espace n’est encore ouvert.',
        _Phase.accessError => 'Le contrôle des habilitations a échoué. Votre rattachement reste actif, mais aucun accès n’est ouvert.',
        _ => 'Votre rattachement est actif. Vos habilitations seront vérifiées avant l’ouverture de l’espace.',
      };
      primary = AuthPrimaryButton(
        label: switch (_phase) {
          _Phase.checking => 'Vérification…',
          _Phase.accessError => 'Réessayer',
          _ => 'Ouvrir mon espace',
        },
        busy: busy,
        onPressed: busy ? null : _openSpace,
      );
      if (_phase == _Phase.checking) secondary = null;
    }

    final events = switch (status) {
      MembershipStatus.refused => [
        _Event(
          'Demande transmise',
          _stamp(request?.requestedAt),
          NexusColors.brandCobalt,
        ),
        _Event(
          'Rattachement refusé',
          _stamp(request?.decidedAt),
          NexusColors.statusDanger,
        ),
      ],
      MembershipStatus.active => [
        _Event(
          'Demande transmise',
          _stamp(request?.requestedAt),
          NexusColors.brandCobalt,
        ),
        _Event(
          'Rattachement activé',
          _stamp(request?.decidedAt),
          NexusColors.interactionCobaltPressed,
        ),
      ],
      _ => [
        _Event(
          'Demande transmise',
          _stamp(request?.requestedAt),
          NexusColors.brandCobalt,
        ),
        _Event(
          'En attente de décision',
          _stamp(request?.requestedAt),
          NexusColors.brandSolar,
        ),
        const _Event(
          'Décision de la scolarité',
          'Non prononcée',
          NexusColors.borderTimelineIdle,
        ),
      ],
    };

    return JoinScaffold(
      marker: 'MON RATTACHEMENT',
      title: 'Suivi du rattachement',
      onQuit: _quit,
      pinned: false,
      primary: primary,
      secondary: secondary,
      children: [
        const SizedBox(height: 20),
        if (request != null) ...[
          _Card(request: request),
          const SizedBox(height: 19),
          Semantics(
            header: true,
            child: Text(
              'Historique de la demande',
              style: ccText(
                17,
                21.4,
                weight: FontWeight.w700,
                color: NexusColors.textInk,
                display: true,
              ),
            ),
          ),
          const SizedBox(height: 16),
          SizedBox(height: 164, child: _Timeline(events)),
        ] else
          const SizedBox(height: 330),
        _Now(
          text: now,
          asset: visual.asset,
          width: visual.width,
          height: visual.height,
        ),
      ],
    );
  }
}

/// « Dossier / Identification » : 342 × 110, rayon 16.
class _Card extends StatelessWidget {
  const _Card({required this.request});
  final MembershipRequest request;

  @override
  Widget build(BuildContext context) {
    final (label, background, color) = switch (request.status) {
      MembershipStatus.refused => (
        'Refusé',
        NexusColors.surfaceStatusRefused,
        NexusColors.statusDanger,
      ),
      MembershipStatus.active => (
        'Actif',
        NexusColors.surfaceStatusActive,
        NexusColors.interactionCobaltPressed,
      ),
      _ => (
        'En attente',
        NexusColors.surfaceStatusPending,
        NexusColors.textOnSolar,
      ),
    };
    final ink = ccText(
      15,
      18.9,
      weight: FontWeight.w700,
      color: NexusColors.textInk,
    );
    return Semantics(
      container: true,
      liveRegion: true,
      child: Container(
        height: 110,
        decoration: BoxDecoration(
          color: NexusColors.surfacePorcelain,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: NexusColors.borderSubtle),
        ),
        child: Stack(
          children: [
            Positioned(
              left: 14,
              top: 13,
              right: 160,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'RÉFÉRENCE DE LA DEMANDE',
                    style: ccText(
                      10,
                      12.6,
                      weight: FontWeight.w700,
                      color: NexusColors.textTertiary,
                    ),
                  ),
                  const SizedBox(height: 3),
                  Text(request.reference, style: ink),
                ],
              ),
            ),
            Positioned(
              right: 12,
              top: 12,
              child: Container(
                width: 134,
                height: 42,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: background,
                  borderRadius: BorderRadius.circular(11),
                ),
                child: Semantics(
                  label: 'Statut : $label',
                  excludeSemantics: true,
                  child: Text(
                    label,
                    style: ccText(
                      12,
                      15.1,
                      weight: FontWeight.w700,
                      color: color,
                    ),
                  ),
                ),
              ),
            ),
            Positioned(
              left: 14,
              right: 14,
              top: 57,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    request.institutionName,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: ink,
                  ),
                  const SizedBox(height: 7),
                  Text(
                    'Mis à jour le ${_stamp(request.updatedAt)}',
                    style: ccText(
                      11,
                      13.9,
                      weight: FontWeight.w500,
                      color: NexusColors.textTertiary,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Event {
  const _Event(this.label, this.date, this.color);
  final String label;
  final String date;
  final Color color;
}

/// Chronologie : anneaux de 20 px reliés par un trait de 2 px, une étape tous les 52 px.
class _Timeline extends StatelessWidget {
  const _Timeline(this.events);
  final List<_Event> events;

  @override
  Widget build(BuildContext context) => Stack(
    children: [
      Positioned(
        left: 13,
        top: 13,
        child: Container(
          width: 2,
          height: 52.0 * (events.length - 1),
          decoration: BoxDecoration(
            color: NexusColors.borderSubtle,
            borderRadius: BorderRadius.circular(1),
          ),
        ),
      ),
      Column(
        children: [
          for (final event in events)
            Semantics(
              label: '${event.label}, ${event.date}',
              excludeSemantics: true,
              child: SizedBox(
                height: 52,
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Padding(
                      padding: const EdgeInsets.only(left: 4, top: 5),
                      child: Container(
                        width: 20,
                        height: 20,
                        alignment: Alignment.center,
                        decoration: BoxDecoration(
                          color: NexusColors.surfaceWhite,
                          shape: BoxShape.circle,
                          border: Border.all(color: event.color, width: 2),
                        ),
                        child: Container(
                          width: 8,
                          height: 8,
                          decoration: BoxDecoration(
                            color: event.color,
                            shape: BoxShape.circle,
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(width: 16),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            event.label,
                            style: ccText(
                              14,
                              17.6,
                              weight: FontWeight.w700,
                              color: NexusColors.textInk,
                            ),
                          ),
                          const SizedBox(height: 5),
                          Text(
                            event.date,
                            style: ccText(
                              12,
                              15.1,
                              weight: FontWeight.w500,
                              color: NexusColors.textTertiary,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    ],
  );
}

/// « Action recommandée » : encadré « À présent » (342 × 104, rayon 14) et son illustration.
class _Now extends StatelessWidget {
  const _Now({
    required this.text,
    required this.asset,
    required this.width,
    required this.height,
  });
  final String text;
  final String asset;
  final double width;
  final double height;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Container(
      constraints: const BoxConstraints(minHeight: 104),
      padding: const EdgeInsets.fromLTRB(12, 12, 8, 12),
      decoration: BoxDecoration(
        color: NexusColors.surfacePorcelain,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: NexusColors.borderSubtle),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'À présent',
                  style: ccText(
                    12,
                    15.1,
                    weight: FontWeight.w700,
                    color: NexusColors.brandCobalt,
                  ),
                ),
                const SizedBox(height: 5),
                Text(
                  text,
                  style: ccText(
                    13,
                    16.4,
                    weight: FontWeight.w500,
                    color: NexusColors.textInk,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 10),
          ExcludeSemantics(
            child: SizedBox(
              width: 77,
              child: Center(
                child: SvgPicture.asset(asset, width: width, height: height),
              ),
            ),
          ),
        ],
      ),
    ),
  );
}
