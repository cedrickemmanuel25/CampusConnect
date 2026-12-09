import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../account/presentation/account_routes.dart';
import '../../account/presentation/account_session.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../data/support_repository.dart';
import 'support_ui.dart';

/// Adresse de la liste avec son filtre (`?filtre=`), conservé au retour depuis un ticket.
String ticketsLocation(TicketFilter filter) => filter.param == null
    ? AccountRoutes.tickets
    : '${AccountRoutes.tickets}?filtre=${filter.param}';

/// ACC-12 Mes tickets (maquette « Mobile/Commun/ACC-12/all », 54624:5253) : filtres, lignes
/// (référence, objet, catégorie, dernière activité, statut), « + Nouveau ticket » fixé en bas.
class TicketsScreen extends ConsumerStatefulWidget {
  const TicketsScreen({super.key, this.filter = TicketFilter.all});
  final TicketFilter filter;

  @override
  ConsumerState<TicketsScreen> createState() => _TicketsScreenState();
}

enum _Phase { loading, ready, offline }

class _TicketsScreenState extends ConsumerState<TicketsScreen> {
  late TicketFilter _filter = widget.filter;
  List<Ticket> _items = const [];
  String? _cursor;
  _Phase _phase = _Phase.loading;
  bool _more = false;
  int _generation = 0;

  SupportRepository get _repo => ref.read(supportRepositoryProvider);

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final generation = ++_generation;
    setState(() => _phase = _Phase.loading);
    try {
      final page = await _repo.list(filter: _filter);
      if (!mounted || generation != _generation) return;
      setState(() {
        _items = page.items;
        _cursor = page.nextCursor;
        _phase = _Phase.ready;
      });
    } catch (e) {
      if (!mounted || generation != _generation) return;
      if (sessionLost(context, ref, e)) return;
      setState(() => _phase = _Phase.offline);
    }
  }

  void _select(TicketFilter filter) {
    if (filter == _filter) return;
    setState(() => _filter = filter);
    // L'adresse porte le filtre (retour arrière et lien profond).
    context.replace(ticketsLocation(filter));
    _load();
  }

  Future<void> _loadMore() async {
    final cursor = _cursor;
    if (cursor == null || _more) return;
    setState(() => _more = true);
    try {
      final page = await _repo.list(filter: _filter, cursor: cursor);
      if (!mounted) return;
      setState(() {
        _items = [
          ..._items,
          ...page.items.where((t) => !_items.any((c) => c.id == t.id)),
        ];
        _cursor = page.nextCursor;
      });
    } catch (e) {
      if (mounted) sessionLost(context, ref, e);
    } finally {
      if (mounted) setState(() => _more = false);
    }
  }

  @override
  Widget build(BuildContext context) => SupportScaffold(
    onBack: () => context.go(AccountRoutes.help),
    backLabel: 'Retour au centre d’aide',
    footer: SupportButton(
      label: '+ Nouveau ticket',
      onTap: () => context.go(AccountRoutes.newTicket),
    ),
    children: [
      const SupportHeading(
        title: 'Mes tickets',
        lead: 'Retrouvez vos demandes et leurs échanges.',
      ),
      const SizedBox(height: 34.6),
      _Tabs(selected: _filter, onSelect: _select),
      const SizedBox(height: 9),
      Container(height: 1, color: NexusColors.borderSubtle),
      const SizedBox(height: 9),
      ...switch (_phase) {
        _Phase.loading => [
          const Padding(
            padding: EdgeInsets.only(top: 48),
            child: Center(child: CircularProgressIndicator()),
          ),
        ],
        _Phase.offline => [
          SupportEmpty(
            title: 'Connexion indisponible',
            text: 'Vos tickets n’ont pas pu être chargés. Réessayez dans un instant.',
            actionLabel: 'Réessayer',
            onAction: _load,
          ),
        ],
        _Phase.ready when _items.isEmpty => [
          SupportEmpty(
            title: 'Aucun ticket',
            text: _filter == TicketFilter.all
                ? 'Vos demandes d’assistance apparaîtront ici.'
                : 'Aucun ticket ne correspond à ce filtre.',
          ),
        ],
        _Phase.ready => [
          for (final t in _items)
            _Row(
              ticket: t,
              onTap: () =>
                  context.go(AccountRoutes.ticket(t.id), extra: _filter),
            ),
          if (_cursor != null) ...[
            const SizedBox(height: 16),
            SupportButton(
              label: 'Afficher les tickets suivants',
              kind: SupportButtonKind.outline,
              busy: _more,
              onTap: _loadMore,
            ),
          ],
        ],
      },
    ],
  );
}

/// Onglets 43 px (69, 83, 92, 89 de large, écart 3) : actif sur fond bleu doux, trait Solar.
class _Tabs extends StatelessWidget {
  const _Tabs({required this.selected, required this.onSelect});
  final TicketFilter selected;
  final ValueChanged<TicketFilter> onSelect;

  static const _widths = {
    TicketFilter.all: 69.0,
    TicketFilter.open: 83.0,
    TicketFilter.progress: 92.0,
    TicketFilter.closed: 89.0,
  };

  @override
  Widget build(BuildContext context) => Row(
    children: [
      for (final f in TicketFilter.values) ...[
        if (f != TicketFilter.all) const SizedBox(width: 3),
        _Tab(
          label: f.label,
          width: _widths[f]!,
          selected: f == selected,
          onTap: () => onSelect(f),
        ),
      ],
    ],
  );
}

class _Tab extends StatelessWidget {
  const _Tab({
    required this.label,
    required this.width,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final double width;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    selected: selected,
    label: label,
    excludeSemantics: true,
    child: Material(
      color: selected ? NexusColors.surfaceBlueSoft : Colors.transparent,
      borderRadius: BorderRadius.circular(7),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: SizedBox(
          width: width,
          height: 43,
          child: Stack(
            children: [
              Positioned(
                left: 0,
                right: 0,
                top: 11,
                child: Text(
                  label,
                  textAlign: TextAlign.center,
                  style: ccText(
                    13,
                    16.4,
                    weight: FontWeight.w700,
                    color: selected
                        ? NexusColors.brandCobalt
                        : NexusColors.textSecondary,
                  ),
                ),
              ),
              if (selected)
                Positioned(
                  left: 0,
                  right: 0,
                  top: 40,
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

/// Ligne 342 × 112 : référence +9, objet +37, catégorie +61, activité +84, statut 99 × 27 à
/// droite (+7), flèche 18 (+44), filet en bas.
class _Row extends StatelessWidget {
  const _Row({required this.ticket, required this.onTap});
  final Ticket ticket;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final secondary = ccText(
      11.5,
      14.5,
      weight: FontWeight.w500,
      color: NexusColors.textSecondary,
    );
    final date = formatTicketDate(ticket.updatedAt);
    return Semantics(
      button: true,
      label:
          '${ticket.subject}, ${ticket.reference}, ${categoryLabel(ticket.category)}, '
          'dernière activité $date, ${ticketStatusLabel(ticket.status)}',
      excludeSemantics: true,
      child: InkWell(
        onTap: onTap,
        child: SizedBox(
          height: 112,
          child: Stack(
            children: [
              Positioned(
                left: 0,
                top: 9,
                width: 204,
                child: Text(
                  ticket.reference,
                  style: ccText(
                    11,
                    13.9,
                    weight: FontWeight.w700,
                    color: NexusColors.textSecondary,
                  ),
                ),
              ),
              Positioned(
                right: 0,
                top: 7,
                child: TicketStatusBadge(ticket.status),
              ),
              Positioned(
                left: 0,
                right: 24,
                top: 37,
                child: Text(
                  ticket.subject,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: ccText(15, 18.9, weight: FontWeight.w700),
                ),
              ),
              Positioned(
                left: 0,
                right: 32,
                top: 61,
                child: Text(
                  categoryLabel(ticket.category),
                  maxLines: 1,
                  style: secondary,
                ),
              ),
              Positioned(
                left: 0,
                right: 32,
                top: 84,
                child: Text(date, maxLines: 1, style: secondary),
              ),
              Positioned(
                right: 2,
                top: 44,
                child: SvgPicture.asset(
                  SupportAssets.arrow,
                  width: 18,
                  height: 18,
                ),
              ),
              Positioned(
                left: 0,
                right: 0,
                bottom: 0,
                child: Container(height: 1, color: NexusColors.borderSubtle),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
