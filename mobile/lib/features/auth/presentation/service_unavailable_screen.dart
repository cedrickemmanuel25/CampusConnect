import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../help/data/help_content.dart';
import '../../../core/network/service_health.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import 'auth_routes.dart';
import 'widgets/auth_ui.dart';

/// États d'ACC-15 réalisés (maquettes « Mobile/Commun/ACC-15/* », 54659:5840). « cached » et
/// « pending » ne le sont pas : aucune donnée locale ni file d'opérations (KNOWN_ISSUES §J).
enum ServiceState { maintenance, outage, offline, checking, failed, restored }

/// ACC-15 Maintenance, réseau et reprise : atteint par toute réponse 503 de l'API. « Réessayer »
/// lance une seule vérification, sans boucle ; la reprise ramène à la page d'origine.
class ServiceUnavailableScreen extends ConsumerStatefulWidget {
  const ServiceUnavailableScreen({super.key, this.motif, this.retour});
  final String? motif;
  final String? retour;

  @override
  ConsumerState<ServiceUnavailableScreen> createState() =>
      _ServiceUnavailableScreenState();
}

class _ServiceUnavailableScreenState
    extends ConsumerState<ServiceUnavailableScreen> {
  late ServiceState _state = switch (widget.motif) {
    'maintenance' => ServiceState.maintenance,
    'offline' => ServiceState.offline,
    _ => ServiceState.outage,
  };
  DateTime _checkedAt = DateTime.now();

  /// Chemin interne de l'application uniquement.
  String get _destination {
    final r = widget.retour;
    return r != null &&
            r.startsWith('/m/') &&
            !r.startsWith(AuthRoutes.maintenancePath)
        ? r
        : AuthRoutes.start;
  }

  Future<void> _retry() async {
    if (_state == ServiceState.checking) return;
    setState(() => _state = ServiceState.checking);
    final result = await ref.read(serviceHealthCheckProvider)();
    if (!mounted) return;
    setState(() {
      _checkedAt = DateTime.now();
      _state = switch (result) {
        ServiceHealth.available => ServiceState.restored,
        ServiceHealth.maintenance => ServiceState.maintenance,
        ServiceHealth.offline => ServiceState.offline,
        ServiceHealth.unavailable => ServiceState.failed,
      };
    });
  }

  @override
  Widget build(BuildContext context) {
    final (picto, marker, title, description) = switch (_state) {
      ServiceState.maintenance => (
        'pictogramme-moniteur',
        'MAINTENANCE PROGRAMMÉE',
        'Maintenance en cours',
        'Une intervention est en cours. Le service sera accessible à nouveau après confirmation de son rétablissement.',
      ),
      ServiceState.outage => (
        'pictogramme-alerte',
        'SERVICE INDISPONIBLE',
        'Service temporairement indisponible',
        'Nous ne pouvons pas charger votre page pour le moment. Réessayez dans quelques instants.',
      ),
      ServiceState.offline => (
        'pictogramme-telephone',
        'CONNEXION INTERROMPUE',
        'Vous êtes hors ligne',
        'Vérifiez votre connexion Internet. Aucun contenu autorisé n’est disponible localement pour cette page.',
      ),
      ServiceState.checking => (
        'pictogramme-moniteur',
        'VÉRIFICATION EN COURS',
        'Vérification du service',
        'Vérification de la disponibilité, du contexte et des opérations en attente.',
      ),
      ServiceState.failed => (
        'pictogramme-alerte',
        'REPRISE NON CONFIRMÉE',
        'Toujours indisponible',
        'La nouvelle tentative n’a pas abouti. Vous pouvez réessayer manuellement ou consulter l’aide.',
      ),
      ServiceState.restored => (
        'pictogramme-reprise',
        'REPRISE CONFIRMÉE',
        'Le service est de nouveau disponible',
        'La connexion a été vérifiée. Vous pouvez revenir à votre page.',
      ),
    };
    final box = switch (_state) {
      ServiceState.maintenance => (
        'Service concerné',
        'CAMPUS CONNECT · maintenance',
      ),
      ServiceState.outage => (
        'Service concerné',
        'CAMPUS CONNECT · indisponible',
      ),
      ServiceState.offline => ('État du réseau', 'Connexion non disponible'),
      ServiceState.failed => (
        'État du service',
        'CAMPUS CONNECT · indisponible',
      ),
      ServiceState.restored => (
        'Service concerné',
        'CAMPUS CONNECT · disponible',
      ),
      ServiceState.checking => null,
    };
    final checking = _state == ServiceState.checking;
    void help() => context.push(HelpRoutes.home);

    // Les positions de la maquette supposent une barre système de 42 px.
    final top = MediaQuery.paddingOf(context).top;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.dark.copyWith(
        statusBarColor: Colors.transparent,
      ),
      child: Scaffold(
        backgroundColor: NexusColors.surfaceWhite,
        body: SingleChildScrollView(
          padding: EdgeInsets.fromLTRB(24, top + 18, 24, 24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Center(child: BrandLogo(width: 155)),
              const SizedBox(height: 31.9),
              Center(
                child: SvgPicture.asset(
                  'assets/access/$picto.svg',
                  width: 82,
                  height: 82,
                  excludeFromSemantics: true,
                ),
              ),
              const SizedBox(height: 19),
              ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 227),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      marker,
                      textAlign: TextAlign.center,
                      style: ccText(
                        11,
                        13.9,
                        weight: FontWeight.w700,
                        color: _state == ServiceState.restored
                            ? NexusColors.statusSuccess
                            : NexusColors.brandCobalt,
                      ),
                    ),
                    const SizedBox(height: 16),
                    Semantics(
                      header: true,
                      liveRegion: true,
                      child: Text(
                        title,
                        textAlign: TextAlign.center,
                        style: ccText(
                          25,
                          31.5,
                          weight: FontWeight.w700,
                          display: true,
                        ),
                      ),
                    ),
                    const SizedBox(height: 18),
                    Center(
                      child: Container(
                        width: 32,
                        height: 3,
                        decoration: BoxDecoration(
                          color: NexusColors.brandSolar,
                          borderRadius: BorderRadius.circular(2),
                        ),
                      ),
                    ),
                    const SizedBox(height: 21),
                    Text(
                      description,
                      textAlign: TextAlign.center,
                      style: ccText(
                        14,
                        17.6,
                        weight: FontWeight.w500,
                        color: NexusColors.textSecondary,
                      ),
                    ),
                    if (checking) const _CheckingProgress(),
                  ],
                ),
              ),
              if (box != null)
                _ServiceBox(
                  label: box.$1,
                  value: box.$2,
                  refreshed: formatRefresh(_checkedAt),
                ),
              SizedBox(height: checking ? 0 : 41),
              if (!checking) ...[
                _ServiceButton(
                  label: _state == ServiceState.restored
                      ? 'Revenir à ma page'
                      : 'Réessayer',
                  onTap: _state == ServiceState.restored
                      ? () => context.go(_destination)
                      : _retry,
                ),
                const SizedBox(height: 14),
              ],
              _ServiceButton(
                label: 'Aide',
                onTap: help,
                kind: checking ? _ButtonKind.link : _ButtonKind.secondary,
              ),
            ],
          ),
        ),
      ),
    );
  }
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

/// « 8 déc. 2026, 14:05 » (heure locale de la dernière vérification).
String formatRefresh(DateTime t) {
  String two(int v) => v.toString().padLeft(2, '0');
  return '${t.day} ${_months[t.month - 1]} ${t.year}, ${two(t.hour)}:${two(t.minute)}';
}

/// « Progression » : piste 342 × 5 et une seule tentative en cours.
class _CheckingProgress extends StatelessWidget {
  const _CheckingProgress();

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 51),
    child: Column(
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(3),
          child: LinearProgressIndicator(
            minHeight: 5,
            value: reduceMotion(context) ? 0.48 : null,
            color: NexusColors.brandCobalt,
            backgroundColor: NexusColors.borderSubtle,
            semanticsLabel: 'Vérification du service',
          ),
        ),
        const SizedBox(height: 10),
        Text(
          'Une seule tentative est en cours.',
          textAlign: TextAlign.center,
          style: ccText(
            12,
            15.1,
            weight: FontWeight.w500,
            color: NexusColors.textSecondary,
          ),
        ),
      ],
    ),
  );
}

/// Encadré « État du service » 342 × 104 : intitulé, valeur, filet, dernière actualisation.
class _ServiceBox extends StatelessWidget {
  const _ServiceBox({
    required this.label,
    required this.value,
    required this.refreshed,
  });
  final String label;
  final String value;
  final String refreshed;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Container(
      constraints: const BoxConstraints(minHeight: 104),
      padding: const EdgeInsets.fromLTRB(14, 13, 14, 21),
      decoration: BoxDecoration(
        color: NexusColors.surfacePorcelain,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            label,
            style: ccText(
              11,
              13.9,
              weight: FontWeight.w700,
              color: NexusColors.textSecondary,
            ),
          ),
          const SizedBox(height: 7),
          Text(value, style: ccText(14, 17.6, weight: FontWeight.w700)),
          const SizedBox(height: 6),
          const Divider(
            height: 1,
            thickness: 1,
            color: NexusColors.borderSubtle,
          ),
          const SizedBox(height: 10),
          Text(
            'Dernière actualisation · $refreshed',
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
  );
}

enum _ButtonKind { primary, secondary, link }

/// Bouton 342 × 48, rayon 11 : plein cobalt, blanc bordé ou lien sans cadre.
class _ServiceButton extends StatelessWidget {
  const _ServiceButton({
    required this.label,
    required this.onTap,
    this.kind = _ButtonKind.primary,
  });
  final String label;
  final VoidCallback onTap;
  final _ButtonKind kind;

  @override
  Widget build(BuildContext context) {
    final primary = kind == _ButtonKind.primary;
    return Semantics(
      button: true,
      label: label,
      excludeSemantics: true,
      child: Material(
        color: switch (kind) {
          _ButtonKind.primary => NexusColors.brandCobalt,
          _ButtonKind.secondary => NexusColors.surfaceWhite,
          _ButtonKind.link => Colors.transparent,
        },
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(11),
          side: kind == _ButtonKind.secondary
              ? const BorderSide(color: NexusColors.borderSubtle)
              : BorderSide.none,
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          highlightColor: primary ? NexusColors.interactionCobaltPressed : null,
          child: SizedBox(
            height: 48,
            child: Center(
              child: Text(
                label,
                textAlign: TextAlign.center,
                style: ccText(
                  13,
                  16.4,
                  weight: FontWeight.w700,
                  color: primary
                      ? NexusColors.textOnBrand
                      : NexusColors.brandCobalt,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
