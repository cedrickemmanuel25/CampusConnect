import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../account/data/account_models.dart';
import '../../account/data/account_repository.dart';
import '../../account/presentation/account_routes.dart';
import '../../account/presentation/account_session.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../data/notifications_repository.dart';
import 'notifications_ui.dart';

/// ACC-13 Préférences de notification, mobile (maquettes prefs 54632:6252, prefsBlocked 54632:6322) :
/// canaux par catégorie (push, e-mail), autorisation système réelle de l'appareil (les boutons
/// « Simuler… » de la maquette sont remplacés, KNOWN_ISSUES §K), alertes obligatoires verrouillées.
class NotificationPreferencesScreen extends ConsumerStatefulWidget {
  const NotificationPreferencesScreen({super.key});

  @override
  ConsumerState<NotificationPreferencesScreen> createState() =>
      _NotificationPreferencesScreenState();
}

class _NotificationPreferencesScreenState
    extends ConsumerState<NotificationPreferencesScreen> {
  Map<AlertCategory, Channels>? _channels;
  bool _failed = false;
  bool _saving = false;
  bool _saveFailed = false;
  PushAuthorization _push = PushAuthorization.granted;
  late final AppLifecycleListener _lifecycle;

  PushPermissions get _permissions => ref.read(pushPermissionsProvider);

  @override
  void initState() {
    super.initState();
    // Retour des réglages de l'appareil : l'autorisation a pu changer.
    _lifecycle = AppLifecycleListener(onResume: _readPermission);
    _readPermission();
    _load();
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    super.dispose();
  }

  Future<void> _readPermission() async {
    final status = await _permissions.status();
    if (mounted) setState(() => _push = status);
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    try {
      final prefs = await ref.read(accountRepositoryProvider).preferences();
      if (!mounted) return;
      setState(() => _channels = channelsFromPreferences(prefs));
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() => _failed = true);
    }
  }

  bool get _blocked => _push == PushAuthorization.denied;

  void _toggle(AlertCategory c, {required bool push}) {
    final channels = _channels!;
    final current = channels[c]!;
    setState(() {
      _saveFailed = false;
      _channels = {
        ...channels,
        c: push
            ? (push: !current.push, email: current.email)
            : (push: current.push, email: !current.email),
      };
    });
  }

  Future<void> _save() async {
    final channels = _channels;
    if (channels == null || _saving) return;
    setState(() {
      _saving = true;
      _saveFailed = false;
    });
    try {
      await ref
          .read(accountRepositoryProvider)
          .savePreferences(channelsToPreferences(channels));
      if (!mounted) return;
      setState(() => _saving = false);
      showNotificationSheet<void>(
        context,
        title: 'Préférences enregistrées',
        text: 'Les notifications obligatoires restent actives selon la politique.',
        actionsTop: 166,
        height: 244,
        actions: (sheet) => [
          NotifButton(
            label: 'Terminer',
            onTap: () => Navigator.of(sheet).pop(),
          ),
        ],
      );
    } catch (e) {
      if (!mounted) return;
      setState(() => _saving = false);
      if (sessionLost(context, ref, e)) return;
      setState(() => _saveFailed = true);
    }
  }

  void _showPermission() {
    final requestable = _push == PushAuthorization.requestable;
    const base =
        'Le push dépend de l’autorisation de cet appareil. Les notifications internes restent disponibles.';
    showNotificationSheet<void>(
      context,
      title: 'Autorisation système',
      text: _blocked
          ? '$base L’autorisation se modifie dans les réglages de l’appareil.'
          : base,
      actionsTop: 155,
      height: 268,
      actions: (sheet) => [
        NotifButton(
          label: requestable
              ? 'Demander l’autorisation'
              : 'Ouvrir les réglages de l’appareil',
          height: 44,
          onTap: () async {
            Navigator.of(sheet).pop();
            if (requestable) {
              final result = await _permissions.request();
              if (mounted) setState(() => _push = result);
            } else {
              await _permissions.openSettings();
            }
          },
        ),
        const SizedBox(height: 10),
        NotifButton(
          label: 'Annuler',
          kind: NotifButtonKind.plain,
          height: 40,
          onTap: () => Navigator.of(sheet).pop(),
        ),
      ],
    );
  }

  void _back() => context.canPop()
      ? context.pop()
      : context.go(AccountRoutes.notifications);

  @override
  Widget build(BuildContext context) {
    final channels = _channels;
    return NotificationsPage(
      title: 'Préférences',
      titleSize: 28,
      titleLineHeight: 35.3,
      lead: 'Choisissez les canaux de réception autorisés.',
      onBack: _back,
      footerBottom: 50,
      footer: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (_saveFailed)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Semantics(
                liveRegion: true,
                child: Text(
                  'Enregistrement impossible. Vérifiez votre connexion ; vos choix sont conservés.',
                  textAlign: TextAlign.center,
                  style: ccText(
                    11,
                    13.9,
                    weight: FontWeight.w600,
                    color: NexusColors.statusDanger,
                  ),
                ),
              ),
            ),
          NotifButton(
            label: 'Enregistrer les préférences',
            busy: _saving,
            onTap: channels != null ? _save : null,
          ),
        ],
      ),
      children: [
        if (channels == null && _failed)
          AccountLoadError(onRetry: _load)
        else if (channels == null)
          const Padding(
            padding: EdgeInsets.only(top: 64),
            child: Center(
              child: CircularProgressIndicator(color: NexusColors.brandCobalt),
            ),
          )
        else ...[
          const SizedBox(height: 23.6),
          const NotifLabel('CANAUX DE RÉCEPTION'),
          const SizedBox(height: 10.1),
          _ChannelRow(
            height: 49,
            label: 'Dans l’application',
            description: 'Toujours consultable',
            trailing: Semantics(
              label: 'Dans l’application : toujours actif',
              child: Padding(
                padding: const EdgeInsets.only(top: 14, right: 8),
                child: SvgPicture.asset(
                  NotificationAssets.lock,
                  width: 18,
                  height: 18,
                ),
              ),
            ),
          ),
          const SizedBox(height: 5),
          _ChannelRow(
            height: 64,
            label: 'Notifications push',
            description: _blocked
                ? 'Autorisation système refusée'
                : 'Gérer l’autorisation de cet appareil',
            descriptionColor: _blocked
                ? NexusColors.statusDanger
                : NexusColors.textSecondary,
            trailing: Padding(
              padding: const EdgeInsets.only(top: 3),
              child: TextAction(
                label: 'Réglages',
                semanticsLabel: 'Réglages de l’autorisation push',
                width: 94,
                height: 44,
                onTap: _showPermission,
              ),
            ),
          ),
          const SizedBox(height: 19),
          const NotifLabel('CATÉGORIES · CANAUX OPTIONNELS'),
          const SizedBox(height: 8.1),
          SizedBox(
            height: 13.9,
            child: Stack(
              children: [
                Positioned(left: 221, width: 44, child: _ColumnHead('Push')),
                Positioned(left: 276, width: 42, child: _ColumnHead('E-mail')),
              ],
            ),
          ),
          const SizedBox(height: 9.1),
          for (final c in AlertCategory.values)
            _CategoryRow(
              category: c,
              channels: channels[c]!,
              pushBlocked: _blocked,
              onPush: () => _toggle(c, push: true),
              onEmail: () => _toggle(c, push: false),
            ),
          const SizedBox(height: 19),
          const _Mandatory(),
        ],
      ],
    );
  }
}

class _ColumnHead extends StatelessWidget {
  const _ColumnHead(this.text);
  final String text;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Text(
      text,
      textAlign: TextAlign.center,
      style: ccText(
        11,
        13.9,
        weight: FontWeight.w700,
        color: NexusColors.textSecondary,
      ),
    ),
  );
}

/// Canal de réception (« Interne » 49 px, « Push » 64 px) : libellé 14/17.6 à +5, description à
/// +26/+27, élément à droite, filet en bas.
class _ChannelRow extends StatelessWidget {
  const _ChannelRow({
    required this.height,
    required this.label,
    required this.description,
    required this.trailing,
    this.descriptionColor = NexusColors.textSecondary,
  });

  final double height;
  final String label;
  final String description;
  final Color descriptionColor;
  final Widget trailing;

  @override
  Widget build(BuildContext context) {
    final push = height > 49;
    return Container(
      height: height,
      decoration: const BoxDecoration(
        border: Border(bottom: BorderSide(color: NexusColors.borderSubtle)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const SizedBox(height: 5),
                Text(label, style: ccText(14, 17.6, weight: FontWeight.w700)),
                SizedBox(height: push ? 4.4 : 3.4),
                Text(
                  description,
                  style: push
                      ? ccText(
                          11.5,
                          14.5,
                          weight: FontWeight.w500,
                          color: descriptionColor,
                        )
                      : ccText(
                          11,
                          13.9,
                          weight: FontWeight.w500,
                          color: descriptionColor,
                        ),
                ),
              ],
            ),
          ),
          trailing,
        ],
      ),
    );
  }
}

/// Catégorie (342 × 69) : interrupteurs Push (x 245) et E-mail (x 300) à +15.
class _CategoryRow extends StatelessWidget {
  const _CategoryRow({
    required this.category,
    required this.channels,
    required this.pushBlocked,
    required this.onPush,
    required this.onEmail,
  });

  final AlertCategory category;
  final Channels channels;
  final bool pushBlocked;
  final VoidCallback onPush;
  final VoidCallback onEmail;

  @override
  Widget build(BuildContext context) => Container(
    height: 69,
    decoration: const BoxDecoration(
      border: Border(bottom: BorderSide(color: NexusColors.borderSubtle)),
    ),
    child: Stack(
      children: [
        Positioned(
          left: 0,
          top: 6,
          width: 211,
          child: Text(
            category.label,
            style: ccText(13, 16.4, weight: FontWeight.w700),
          ),
        ),
        Positioned(
          left: 0,
          top: 28,
          width: 211,
          child: Text(
            categoryDescription(category),
            style: ccText(
              11,
              13.9,
              weight: FontWeight.w500,
              color: NexusColors.textSecondary,
            ),
          ),
        ),
        Positioned(
          left: 221,
          top: 4,
          child: pushBlocked
              ? Semantics(
                  label: 'Push · ${category.label} : autorisation refusée',
                  child: Padding(
                    padding: const EdgeInsets.only(top: 11),
                    child: Container(
                      width: 44,
                      height: 26,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: NexusColors.borderActionsDivider,
                        borderRadius: BorderRadius.circular(13),
                      ),
                      child: SvgPicture.asset(
                        NotificationAssets.lock,
                        width: 15,
                        height: 15,
                      ),
                    ),
                  ),
                )
              : _Switch(
                  value: channels.push,
                  label: 'Push · ${category.label}',
                  onTap: onPush,
                ),
        ),
        Positioned(
          left: 276,
          top: 4,
          child: _Switch(
            value: channels.email,
            label: 'E-mail · ${category.label}',
            onTap: onEmail,
          ),
        ),
      ],
    ),
  );
}

/// Interrupteur « ACC-13 » 44 × 26 (zone tactile 44 × 48) : Cobalt actif, Toggle Off inactif.
class _Switch extends StatelessWidget {
  const _Switch({
    required this.value,
    required this.label,
    required this.onTap,
  });
  final bool value;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    toggled: value,
    label: label,
    button: true,
    excludeSemantics: true,
    child: GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: SizedBox(
        width: 44,
        height: 48,
        child: Center(
          child: AnimatedContainer(
            duration: reduceMotion(context)
                ? Duration.zero
                : NexusDurations.fast,
            curve: NexusCurves.out,
            width: 44,
            height: 26,
            padding: const EdgeInsets.all(3),
            alignment: value ? Alignment.centerRight : Alignment.centerLeft,
            decoration: BoxDecoration(
              color: value
                  ? NexusColors.brandCobalt
                  : NexusColors.borderToggleOff,
              borderRadius: BorderRadius.circular(13),
            ),
            child: Container(
              width: 20,
              height: 20,
              decoration: const BoxDecoration(
                color: NexusColors.surfaceWhite,
                shape: BoxShape.circle,
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

/// « Alertes obligatoires » (342 × 77, Porcelain, rayon 9).
class _Mandatory extends StatelessWidget {
  const _Mandatory();

  @override
  Widget build(BuildContext context) => Container(
    height: 77,
    padding: const EdgeInsets.fromLTRB(11, 10, 12, 0),
    decoration: BoxDecoration(
      color: NexusColors.surfacePorcelain,
      borderRadius: BorderRadius.circular(9),
    ),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.only(top: 2),
          child: SvgPicture.asset(
            NotificationAssets.lock,
            width: 19,
            height: 19,
          ),
        ),
        const SizedBox(width: 9),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Alertes obligatoires',
                style: ccText(13, 16.4, weight: FontWeight.w700),
              ),
              const SizedBox(height: 5.6),
              Text(
                'Sécurité et obligations de service restent actives selon la politique.',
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
      ],
    ),
  );
}
