import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../account/presentation/account_routes.dart';
import '../../account/presentation/account_session.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../data/notifications_repository.dart';
import 'notifications_ui.dart';

enum _Phase { loading, ready, offline }

/// ACC-13 Notifications, mobile (maquettes all-0 54632:5523, unread-3 54632:6148) : onglets Toutes /
/// Non lues, groupes « Aujourd'hui » / « Antérieures », marquer lue, tout marquer comme lu,
/// notifications antérieures (curseur), cible ouverte avec les droits actuels ; « Ressource
/// indisponible » si le droit a été retiré.
class NotificationsScreen extends ConsumerStatefulWidget {
  const NotificationsScreen({super.key, this.unread = false});

  /// Onglet « Non lues » à l'ouverture (`?filtre=non-lues`).
  final bool unread;

  @override
  ConsumerState<NotificationsScreen> createState() =>
      _NotificationsScreenState();
}

class _NotificationsScreenState extends ConsumerState<NotificationsScreen> {
  late bool _unreadTab = widget.unread;
  List<AppNotification> _items = const [];
  String? _cursor;
  int _unreadCount = 0;
  _Phase _phase = _Phase.loading;
  bool _more = false;

  /// Identifiant en cours (`-1` : tout marquer) et échec affiché.
  int? _busy;
  int? _failed;
  int _generation = 0;

  NotificationsRepository get _repo =>
      ref.read(notificationsRepositoryProvider);

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final generation = ++_generation;
    setState(() => _phase = _Phase.loading);
    try {
      final page = await _repo.list(unread: _unreadTab);
      if (!mounted || generation != _generation) return;
      setState(() {
        _items = page.items;
        _cursor = page.nextCursor;
        _unreadCount = page.unreadCount;
        _phase = _Phase.ready;
      });
    } catch (e) {
      if (!mounted || generation != _generation) return;
      if (sessionLost(context, ref, e)) return;
      setState(() => _phase = _Phase.offline);
    }
  }

  void _selectTab(bool unread) {
    if (unread == _unreadTab) return;
    setState(() {
      _unreadTab = unread;
      _failed = null;
    });
    _load();
  }

  Future<void> _loadOlder() async {
    final cursor = _cursor;
    if (cursor == null || _more) return;
    setState(() => _more = true);
    try {
      final page = await _repo.list(unread: _unreadTab, cursor: cursor);
      if (!mounted) return;
      setState(() {
        _items = [
          ..._items,
          ...page.items.where((n) => !_items.any((c) => c.id == n.id)),
        ];
        _cursor = page.nextCursor;
        _unreadCount = page.unreadCount;
      });
    } catch (e) {
      if (mounted) sessionLost(context, ref, e);
    } finally {
      if (mounted) setState(() => _more = false);
    }
  }

  void _applyRead(int id) {
    final target = _items.where((n) => n.id == id).firstOrNull;
    if (target == null || !target.unread) return;
    _unreadCount = _unreadCount > 0 ? _unreadCount - 1 : 0;
    _items = _unreadTab
        ? _items.where((n) => n.id != id).toList()
        : [for (final n in _items) n.id == id ? n.markedRead() : n];
  }

  Future<void> _markOne(int id) async {
    setState(() {
      _busy = id;
      _failed = null;
    });
    try {
      await _repo.markRead(id);
      if (!mounted) return;
      setState(() => _applyRead(id));
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() => _failed = id);
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  Future<void> _markAll() async {
    setState(() {
      _busy = -1;
      _failed = null;
    });
    try {
      await _repo.markAllRead();
      if (!mounted) return;
      setState(() {
        _unreadCount = 0;
        if (_unreadTab) {
          _items = const [];
          _cursor = null;
        } else {
          _items = [for (final n in _items) n.markedRead()];
        }
      });
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() => _failed = -1);
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  void _open(AppNotification n) {
    if (!n.available) {
      showNotificationSheet<void>(
        context,
        title: 'Ressource indisponible',
        text: 'Cette ressource n’est plus accessible. Vos droits actuels sont vérifiés à chaque ouverture.',
        actionsTop: 184,
        height: 260,
        actions: (sheet) => [
          NotifButton(label: 'Fermer', onTap: () => Navigator.of(sheet).pop()),
        ],
      );
      return;
    }
    final to = notificationTarget(n);
    if (to == null) return;
    if (n.unread) {
      _repo.markRead(n.id).catchError((_) {});
      setState(() => _applyRead(n.id));
    }
    context.push(to);
  }

  @override
  Widget build(BuildContext context) {
    return NotificationsPage(
      title: 'Notifications',
      lead: 'Retrouvez les alertes de votre espace.',
      onBack: () => context.go(AccountRoutes.profile),
      aside: TextAction(
        label: 'Préférences',
        width: 134,
        height: 42,
        onTap: () => context.push(AccountRoutes.notificationPreferences),
      ),
      footer: _phase == _Phase.ready && _cursor != null && _items.isNotEmpty
          ? NotifButton(
              label: 'Charger les notifications antérieures',
              kind: NotifButtonKind.outline,
              height: 44,
              busy: _more,
              onTap: _loadOlder,
            )
          : null,
      children: [
        const SizedBox(height: 33.6),
        _Tabs(
          unread: _unreadTab,
          unreadCount: _unreadCount,
          onSelect: _selectTab,
        ),
        const SizedBox(height: 9),
        Container(height: 1, color: NexusColors.borderSubtle),
        if (_failed == -1)
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: _ErrorText(
              'Les notifications n’ont pas pu être marquées comme lues. Réessayez.',
            ),
          ),
        switch (_phase) {
          _Phase.loading => const Padding(
            padding: EdgeInsets.only(top: 72),
            child: Center(
              child: CircularProgressIndicator(color: NexusColors.brandCobalt),
            ),
          ),
          _Phase.offline => _Empty(
            title: 'Connexion indisponible',
            text: 'Vos notifications n’ont pas pu être chargées. Réessayez dans un instant.',
            actionLabel: 'Réessayer',
            onAction: _load,
          ),
          _Phase.ready when _items.isEmpty => _Empty(
            icon: true,
            title: _unreadTab ? 'Vous êtes à jour' : 'Aucune notification',
            text: _unreadTab
                ? 'Aucune notification non lue.'
                : 'Vos alertes apparaîtront ici.',
            actionLabel: _unreadTab ? 'Voir toutes les notifications' : null,
            onAction: () => _selectTab(false),
          ),
          _Phase.ready => _list(),
        },
      ],
    );
  }

  Widget _list() {
    final today = _items.where((n) => isToday(n.createdAt)).toList();
    final older = _items.where((n) => !isToday(n.createdAt)).toList();
    final groups = [
      if (today.isNotEmpty) ('AUJOURD’HUI', today),
      if (older.isNotEmpty) ('ANTÉRIEURES', older),
    ];
    return Stack(
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            for (final (i, (label, items)) in groups.indexed) ...[
              SizedBox(height: i == 0 ? 17 : 9),
              NotifLabel(label),
              SizedBox(height: i == 0 ? 14 : 11),
              for (final n in items)
                _Row(
                  notification: n,
                  clickable: !n.available || notificationTarget(n) != null,
                  busy: _busy != null,
                  failed: _failed == n.id,
                  onOpen: () => _open(n),
                  onMarkRead: () => _markOne(n.id),
                ),
            ],
          ],
        ),
        if (_unreadCount > 0)
          Positioned(
            top: 0,
            right: 0,
            child: TextAction(
              label: 'Tout marquer comme lu',
              width: 208,
              height: 40,
              onTap: _busy == null ? _markAll : null,
            ),
          ),
      ],
    );
  }
}

/// Onglets 165 × 44 (écart 12), rayon 7 ; actif : Blue Soft, Cobalt, indicateur Solar 3 px.
class _Tabs extends StatelessWidget {
  const _Tabs({
    required this.unread,
    required this.unreadCount,
    required this.onSelect,
  });

  final bool unread;
  final int unreadCount;
  final ValueChanged<bool> onSelect;

  @override
  Widget build(BuildContext context) => Row(
    children: [
      Expanded(
        child: _Tab(
          label: 'Toutes',
          active: !unread,
          onTap: () => onSelect(false),
        ),
      ),
      const SizedBox(width: 12),
      Expanded(
        child: _Tab(
          label: unreadCount > 0 ? 'Non lues ($unreadCount)' : 'Non lues',
          active: unread,
          onTap: () => onSelect(true),
        ),
      ),
    ],
  );
}

class _Tab extends StatelessWidget {
  const _Tab({required this.label, required this.active, required this.onTap});
  final String label;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    selected: active,
    label: label,
    excludeSemantics: true,
    child: Material(
      color: active ? NexusColors.surfaceBlueSoft : Colors.transparent,
      borderRadius: BorderRadius.circular(7),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: SizedBox(
          height: 44,
          child: Stack(
            children: [
              Center(
                child: Text(
                  label,
                  style: ccText(
                    13,
                    16.4,
                    weight: FontWeight.w700,
                    color: active
                        ? NexusColors.brandCobalt
                        : NexusColors.textSecondary,
                  ),
                ),
              ),
              if (active)
                Positioned(
                  left: 0,
                  right: 0,
                  top: 41,
                  child: Container(
                    height: 3,
                    decoration: BoxDecoration(
                      color: NexusColors.brandSolar,
                      borderRadius: BorderRadius.circular(2),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    ),
  );
}

/// Ligne « ACC-13 / Ligne notification · Mobile » (342 × 109).
class _Row extends StatelessWidget {
  const _Row({
    required this.notification,
    required this.clickable,
    required this.busy,
    required this.failed,
    required this.onOpen,
    required this.onMarkRead,
  });

  final AppNotification notification;
  final bool clickable;
  final bool busy;
  final bool failed;
  final VoidCallback onOpen;
  final VoidCallback onMarkRead;

  @override
  Widget build(BuildContext context) {
    final n = notification;
    final label = describeNotification(n.kind);
    final secondary = ccText(
      11,
      13.9,
      weight: FontWeight.w500,
      color: NexusColors.textSecondary,
    );
    final date = formatNotificationDate(n.createdAt);
    return SizedBox(
      height: 109,
      child: Stack(
        children: [
          Positioned.fill(
            child: Semantics(
              button: clickable,
              label:
                  '${label.title}. ${label.text} $date${n.unread ? ', non lue' : ', lue'}',
              excludeSemantics: true,
              child: InkWell(onTap: clickable ? onOpen : null),
            ),
          ),
          Positioned(
            left: 0,
            top: 12,
            child: IgnorePointer(
              child: Container(
                width: 40,
                height: 40,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: NexusColors.surfaceBlueSoft,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: SvgPicture.asset(
                  label.icon.asset,
                  width: 22,
                  height: 22,
                ),
              ),
            ),
          ),
          Positioned(
            left: 52,
            top: 12,
            width: 269,
            child: IgnorePointer(
              child: Text(
                label.title,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: ccText(13.5, 17, weight: FontWeight.w700),
              ),
            ),
          ),
          Positioned(
            left: 52,
            top: 35,
            width: 274,
            child: IgnorePointer(
              child: Text(
                label.text,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: ccText(
                  12,
                  15.1,
                  weight: FontWeight.w500,
                  color: NexusColors.textSecondary,
                ),
              ),
            ),
          ),
          Positioned(
            left: 52,
            top: 76,
            width: 145,
            child: IgnorePointer(child: Text(date, style: secondary)),
          ),
          if (n.unread) ...[
            Positioned(
              right: 1,
              top: 13,
              child: Container(
                width: 8,
                height: 8,
                decoration: const BoxDecoration(
                  color: NexusColors.brandCobalt,
                  shape: BoxShape.circle,
                ),
              ),
            ),
            Positioned(
              right: 0,
              top: 67,
              child: TextAction(
                label: 'Marquer lue',
                semanticsLabel: 'Marquer lue : ${label.title}',
                width: 140,
                height: 36,
                onTap: busy ? null : onMarkRead,
              ),
            ),
          ] else
            Positioned(
              right: 0,
              top: 76,
              width: 60,
              child: Text('Lue', textAlign: TextAlign.right, style: secondary),
            ),
          if (failed)
            Positioned(
              left: 52,
              top: 92,
              child: _ErrorText('Action non enregistrée. Réessayez.'),
            ),
          Positioned(
            left: 0,
            right: 0,
            bottom: 0,
            child: Container(height: 1, color: NexusColors.borderSubtle),
          ),
        ],
      ),
    );
  }
}

class _ErrorText extends StatelessWidget {
  const _ErrorText(this.text);
  final String text;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Text(
      text,
      style: ccText(
        11,
        13.9,
        weight: FontWeight.w600,
        color: NexusColors.statusDanger,
      ),
    ),
  );
}

/// État vide « Vous êtes à jour » (icône 64 à y 348, titre 432, texte 470, bouton 592) ; aussi
/// utilisé, sans icône, pour l'échec du chargement.
class _Empty extends StatelessWidget {
  const _Empty({
    required this.title,
    required this.text,
    required this.onAction,
    this.actionLabel,
    this.icon = false,
  });

  final String title;
  final String text;
  final String? actionLabel;
  final VoidCallback onAction;
  final bool icon;

  @override
  Widget build(BuildContext context) => Column(
    children: [
      const SizedBox(height: 72),
      if (icon) ...[
        SvgPicture.asset(NotificationAssets.upToDate, width: 64, height: 64),
        const SizedBox(height: 20),
      ],
      Semantics(
        header: true,
        child: Text(
          title,
          textAlign: TextAlign.center,
          style: ccText(23, 29, weight: FontWeight.w700, display: true),
        ),
      ),
      const SizedBox(height: 9),
      Text(
        text,
        textAlign: TextAlign.center,
        style: ccText(
          13,
          16.4,
          weight: FontWeight.w500,
          color: NexusColors.textSecondary,
        ),
      ),
      if (actionLabel != null) ...[
        SizedBox(height: icon ? 105.6 : 32),
        NotifButton(
          label: actionLabel!,
          kind: NotifButtonKind.outline,
          onTap: onAction,
        ),
      ],
    ],
  );
}
