import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../../account/presentation/account_session.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../../notifications/presentation/notifications_ui.dart';
import '../data/support_repository.dart';
import 'support_ui.dart';
import 'tickets_screen.dart';

/// ACC-12 Détail d'un ticket (maquettes detail-0 54624:5315, replyError 5393, sent 5436,
/// detail-2 5513) : fil des échanges publics ; réponse et clôture tant que le ticket est ouvert,
/// boutons fixés en bas. Après la clôture, retour à la liste (maquette allAfterClose).
class TicketScreen extends ConsumerStatefulWidget {
  const TicketScreen({
    super.key,
    required this.ticketId,
    this.filter = TicketFilter.all,
  });

  final int ticketId;

  /// Filtre de la liste d'origine, conservé au retour.
  final TicketFilter filter;

  @override
  ConsumerState<TicketScreen> createState() => _TicketScreenState();
}

enum _Phase { loading, ready, offline, missing }

class _TicketScreenState extends ConsumerState<TicketScreen> {
  TicketDetail? _detail;
  _Phase _phase = _Phase.loading;
  final _reply = TextEditingController();
  final _focus = FocusNode();
  bool _sending = false;
  String? _error;

  SupportRepository get _repo => ref.read(supportRepositoryProvider);
  String get _back => ticketsLocation(widget.filter);

  @override
  void initState() {
    super.initState();
    _reply.addListener(() => setState(() {}));
    _load();
  }

  @override
  void dispose() {
    _reply.dispose();
    _focus.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _phase = _Phase.loading);
    try {
      final detail = await _repo.get(widget.ticketId);
      if (!mounted) return;
      setState(() {
        _detail = detail;
        _phase = _Phase.ready;
      });
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      final missing = e is ApiException && (e.status == 404 || e.status == 403);
      setState(() => _phase = missing ? _Phase.missing : _Phase.offline);
    }
  }

  Future<void> _send() async {
    final ticket = _detail?.ticket;
    final body = _reply.text.trim();
    if (ticket == null || _sending) return;
    if (body.isEmpty) {
      // « Envoyer une réponse » : amène à la saisie.
      _focus.requestFocus();
      return;
    }
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      await _repo.reply(ticket, body);
      if (!mounted) return;
      _reply.clear();
      _focus.unfocus();
      final detail = await _repo.get(ticket.id);
      if (mounted) setState(() => _detail = detail);
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() => _error = 'Échec d’envoi. Votre réponse est conservée.');
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _confirmClose() async {
    final ticket = _detail?.ticket;
    if (ticket == null) return;
    final confirmed = await showNotificationSheet<bool>(
      context,
      title: 'Clôturer ce ticket ?',
      text: 'Confirmez la résolution de votre demande.',
      actionsTop: 143,
      height: 260,
      actions: (sheet) => [
        SupportButton(
          label: 'Confirmer la clôture',
          kind: SupportButtonKind.danger,
          height: 46,
          onTap: () => Navigator.of(sheet).pop(true),
        ),
        const SizedBox(height: 9),
        SupportButton(
          label: 'Annuler',
          kind: SupportButtonKind.plain,
          height: 44,
          onTap: () => Navigator.of(sheet).pop(false),
        ),
      ],
    );
    if (confirmed != true || !mounted) return;
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      await _repo.close(ticket.id);
      if (mounted) context.go(_back);
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() {
        _sending = false;
        _error = 'La clôture n’a pas pu être enregistrée. Réessayez.';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final detail = _detail;
    final closed = detail?.ticket.status == TicketStatus.closed;
    return SupportScaffold(
      onBack: () => context.go(_back),
      backLabel: 'Retour à mes tickets',
      footerBottom: closed ? 76 : 78,
      footer: _phase != _Phase.ready
          ? null
          : closed
          ? Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const _ClosedNote(),
                const SizedBox(height: 62),
                SupportButton(
                  label: 'Retour à mes tickets',
                  kind: SupportButtonKind.outline,
                  onTap: () => context.go(_back),
                ),
              ],
            )
          : Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                SupportButton(
                  label: _reply.text.trim().isEmpty
                      ? 'Envoyer une réponse'
                      : 'Envoyer la réponse',
                  height: 46,
                  busy: _sending,
                  onTap: _send,
                ),
                const SizedBox(height: 12),
                SupportButton(
                  label: 'Clôturer le ticket',
                  kind: SupportButtonKind.danger,
                  height: 46,
                  onTap: _sending ? null : _confirmClose,
                ),
              ],
            ),
      children: switch (_phase) {
        _Phase.loading => const [
          Padding(
            padding: EdgeInsets.only(top: 120),
            child: Center(child: CircularProgressIndicator()),
          ),
        ],
        _Phase.missing => [
          SupportEmpty(
            title: 'Ticket introuvable',
            text: 'Ce ticket n’existe pas ou n’est plus accessible.',
            actionLabel: 'Retour à mes tickets',
            onAction: () => context.go(_back),
          ),
        ],
        _Phase.offline => [
          SupportEmpty(
            title: 'Connexion indisponible',
            text:
                'Le ticket n’a pas pu être chargé. Réessayez dans un instant.',
            actionLabel: 'Réessayer',
            onAction: _load,
          ),
        ],
        _Phase.ready => _content(detail!, closed),
      },
    );
  }

  List<Widget> _content(TicketDetail detail, bool closed) {
    final t = detail.ticket;
    final secondary = ccText(
      12,
      15.1,
      weight: FontWeight.w500,
      color: NexusColors.textSecondary,
    );
    return [
      const SizedBox(height: 14),
      Text(
        t.reference,
        style: ccText(
          12,
          15.1,
          weight: FontWeight.w700,
          color: NexusColors.textSecondary,
        ),
      ),
      const SizedBox(height: 10.9),
      Semantics(
        header: true,
        child: Text(
          t.subject,
          style: ccText(25, 31.5, weight: FontWeight.w700, display: true),
        ),
      ),
      const SizedBox(height: 34.5),
      TicketStatusBadge(t.status, width: 108),
      const SizedBox(height: 10),
      Text(
        '${categoryLabel(t.category)} · ${ticketContext(t)}',
        style: secondary,
      ),
      const SizedBox(height: 23.9),
      for (final (i, e)
          in detail.events.where((e) => e.body.isNotEmpty).indexed) ...[
        if (i > 0) const SizedBox(height: 9),
        _Message(event: e),
      ],
      if (!closed) ...[
        const SizedBox(height: 25),
        Semantics(
          label: 'Votre réponse',
          textField: true,
          child: SizedBox(
            height: 78,
            child: TextField(
              controller: _reply,
              focusNode: _focus,
              maxLength: 10000,
              maxLines: null,
              expands: true,
              textAlignVertical: TextAlignVertical.top,
              style: supportFieldStyle,
              onChanged: (_) {
                if (_error != null) setState(() => _error = null);
              },
              decoration: supportFieldDecoration('Écrivez votre réponse…')
                  .copyWith(
                    counterText: '',
                    contentPadding: const EdgeInsets.fromLTRB(8, 12, 6, 12),
                  ),
            ),
          ),
        ),
      ],
      if (_error != null) ...[const SizedBox(height: 8), SupportError(_error!)],
    ];
  }
}

/// Échange 342 px (≥ 104) : avatar 32 à +12/+12, auteur +9, date +28, texte +47 ; le vôtre sur fond
/// blanc filet Subtle, celui de l'assistance sur fond bleu doux.
class _Message extends StatelessWidget {
  const _Message({required this.event});
  final TicketEvent event;

  @override
  Widget build(BuildContext context) {
    final mine = event.mine;
    return Container(
      width: double.infinity,
      constraints: const BoxConstraints(minHeight: 104),
      // Le filet (1 px) s'ajoute au retrait : contenu aux mêmes positions sur les deux fonds.
      padding: mine
          ? const EdgeInsets.fromLTRB(11, 8, 11, 15)
          : const EdgeInsets.fromLTRB(12, 9, 12, 16),
      decoration: BoxDecoration(
        color: mine ? NexusColors.surfaceWhite : NexusColors.surfaceBlueSoft,
        border: mine ? Border.all(color: NexusColors.borderSubtle) : null,
        borderRadius: BorderRadius.circular(10),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.only(top: 3),
            child: SvgPicture.asset(
              mine ? SupportAssets.userAvatar : SupportAssets.agentAvatar,
              width: 32,
              height: 32,
            ),
          ),
          const SizedBox(width: 11),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  mine ? 'Vous' : 'Assistance CAMPUS CONNECT',
                  style: ccText(12, 15.1, weight: FontWeight.w700),
                ),
                const SizedBox(height: 3.9),
                Text(
                  formatTicketDate(event.createdAt),
                  style: ccText(
                    10.5,
                    13.2,
                    weight: FontWeight.w500,
                    color: NexusColors.textSecondary,
                  ),
                ),
                const SizedBox(height: 5.8),
                Text(
                  event.body,
                  style: ccText(12.5, 15.8, weight: FontWeight.w500),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// « Ce ticket est clôturé. » 342 × 70 (Porcelain, rayon 9) : titre +12, texte +35, retrait 14.
class _ClosedNote extends StatelessWidget {
  const _ClosedNote();

  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    padding: const EdgeInsets.fromLTRB(14, 12, 14, 20.5),
    decoration: BoxDecoration(
      color: NexusColors.surfacePorcelain,
      borderRadius: BorderRadius.circular(9),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Ce ticket est clôturé.',
          style: ccText(13, 16.4, weight: FontWeight.w700),
        ),
        const SizedBox(height: 6.6),
        Text(
          'Les échanges restent consultables.',
          style: ccText(
            11.5,
            14.5,
            weight: FontWeight.w500,
            color: NexusColors.textSecondary,
          ),
        ),
      ],
    ),
  );
}
