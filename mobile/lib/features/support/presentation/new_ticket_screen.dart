import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../account/presentation/account_routes.dart';
import '../../account/presentation/account_session.dart';
import '../../auth/data/auth_models.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../../notifications/presentation/notifications_ui.dart';
import '../data/support_repository.dart';
import 'support_ui.dart';

/// ACC-12 Nouvelle demande (maquettes new 54624:7047, validation 7087, attached 7171, fileError 7211,
/// sendError 7255, success 7335 ; panneaux category 7299 et discard 7317).
class NewTicketScreen extends ConsumerStatefulWidget {
  const NewTicketScreen({super.key});

  @override
  ConsumerState<NewTicketScreen> createState() => _NewTicketScreenState();
}

class _NewTicketScreenState extends ConsumerState<NewTicketScreen> {
  final _subject = TextEditingController();
  final _body = TextEditingController();
  SupportContext? _context;
  String? _category;
  UploadedFile? _file;
  bool _uploading = false;
  bool _sending = false;
  bool _failed = false;
  String? _error;
  CreatedTicket? _created;

  /// Même clé à chaque nouvel essai : le serveur ne crée pas de doublon.
  final _key = newIdempotencyKey();

  SupportRepository get _repo => ref.read(supportRepositoryProvider);

  bool get _dirty =>
      _created == null &&
      (_category != null ||
          _file != null ||
          _subject.text.trim().isNotEmpty ||
          _body.text.trim().isNotEmpty);

  @override
  void initState() {
    super.initState();
    _loadContext();
  }

  @override
  void dispose() {
    _subject.dispose();
    _body.dispose();
    super.dispose();
  }

  Future<void> _loadContext() async {
    try {
      final ctx = await _repo.context();
      if (mounted) setState(() => _context = ctx);
    } catch (e) {
      if (mounted) sessionLost(context, ref, e);
    }
  }

  void _clearError() {
    if (_error != null) setState(() => _error = null);
  }

  Future<void> _chooseCategory() async {
    final chosen = await showNotificationSheet<String>(
      context,
      title: 'Choisir une catégorie',
      text: '',
      actionsTop: 130,
      height: 250,
      actions: (sheet) => [
        for (final (id, label) in ticketCategories) ...[
          SupportButton(
            label: label,
            kind: SupportButtonKind.outline,
            height: 46,
            onTap: () => Navigator.of(sheet).pop(id),
          ),
          const SizedBox(height: 14),
        ],
        SupportButton(
          label: 'Annuler',
          kind: SupportButtonKind.plain,
          height: 44,
          onTap: () => Navigator.of(sheet).pop(),
        ),
        const SizedBox(height: 16),
      ],
    );
    if (chosen != null && mounted) {
      setState(() {
        _category = chosen;
        _error = null;
      });
    }
  }

  Future<void> _attach() async {
    final picked = await ref.read(attachmentPickerProvider)();
    if (picked == null || !mounted) return;
    if (picked.size > attachmentMaxBytes) {
      setState(() => _error = attachmentRefusal('size'));
      return;
    }
    setState(() {
      _uploading = true;
      _error = null;
    });
    try {
      final uploaded = await _repo.upload(picked.name, await picked.read());
      if (mounted) setState(() => _file = uploaded);
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() => _error = attachmentRefusal(e));
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  Future<void> _submit() async {
    final subject = _subject.text.trim();
    final body = _body.text.trim();
    if (_category == null || subject.isEmpty || body.isEmpty) {
      setState(() => _error = 'Renseignez les champs obligatoires.');
      return;
    }
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      final created = await _repo.create(
        idempotencyKey: _key,
        category: _category!,
        subject: subject,
        body: body,
        institutionId: _context?.institutionId,
        fileId: _file?.id,
      );
      if (mounted) setState(() => _created = created);
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() {
        _failed = true;
        _error = 'Échec d’envoi. Votre texte est conservé.';
      });
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  /// Retour ou « Annuler » : panneau « Abandonner la demande ? » si une saisie est en cours.
  Future<void> _leave() async {
    if (!_dirty) {
      context.go(AccountRoutes.tickets);
      return;
    }
    final leave = await showNotificationSheet<bool>(
      context,
      title: 'Abandonner la demande ?',
      text: 'Les modifications non envoyées seront perdues.',
      actionsTop: 143,
      height: 260,
      actions: (sheet) => [
        SupportButton(
          label: 'Abandonner',
          kind: SupportButtonKind.danger,
          height: 46,
          onTap: () => Navigator.of(sheet).pop(true),
        ),
        const SizedBox(height: 9),
        SupportButton(
          label: 'Continuer la saisie',
          kind: SupportButtonKind.plain,
          height: 44,
          onTap: () => Navigator.of(sheet).pop(false),
        ),
      ],
    );
    if (leave == true && mounted) context.go(AccountRoutes.tickets);
  }

  @override
  Widget build(BuildContext context) {
    final created = _created;
    if (created != null) return _Success(created: created);
    return PopScope(
      canPop: !_dirty,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _leave();
      },
      child: SupportScaffold(
        onBack: _leave,
        backLabel: 'Retour à mes tickets',
        footerBottom: 55,
        scrollBottom: 12,
        footer: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Ne communiquez jamais votre mot de passe.',
              style: ccText(
                11.5,
                14.5,
                weight: FontWeight.w500,
                color: NexusColors.textSecondary,
              ),
            ),
            const SizedBox(height: 17.5),
            SupportButton(
              label: _failed ? 'Réessayer' : 'Envoyer la demande',
              busy: _sending,
              onTap: _uploading ? null : _submit,
            ),
            const SizedBox(height: 12),
            SupportButton(
              label: 'Annuler',
              kind: SupportButtonKind.plain,
              height: 44,
              onTap: _leave,
            ),
          ],
        ),
        children: [
          const SupportHeading(
            title: 'Nouvelle demande',
            lead: 'Décrivez votre difficulté pour obtenir de l’aide.',
          ),
          const SizedBox(height: 20.6),
          Text(
            'Contexte  ·  ${_context?.label ?? ''}',
            style: ccText(
              12,
              15.1,
              weight: FontWeight.w700,
              color: NexusColors.textSecondary,
            ),
          ),
          const SizedBox(height: 14.9),
          const _Label('Catégorie *'),
          _CategoryField(
            label: _category == null ? null : categoryLabel(_category!),
            onTap: _chooseCategory,
          ),
          const SizedBox(height: 11),
          const _Label('Objet *'),
          SizedBox(
            height: 42,
            child: TextField(
              controller: _subject,
              maxLength: 191,
              style: supportFieldStyle,
              textInputAction: TextInputAction.next,
              onChanged: (_) => _clearError(),
              decoration: supportFieldDecoration('Saisissez un objet')
                  .copyWith(counterText: '', semanticCounterText: ''),
            ),
          ),
          const SizedBox(height: 11),
          const _Label('Description *'),
          SizedBox(
            height: 80,
            child: TextField(
              controller: _body,
              maxLength: 10000,
              maxLines: null,
              expands: true,
              textAlignVertical: TextAlignVertical.top,
              style: supportFieldStyle,
              onChanged: (_) => _clearError(),
              decoration: supportFieldDecoration(
                'Décrivez le problème rencontré…',
              ).copyWith(counterText: '', semanticCounterText: ''),
            ),
          ),
          const SizedBox(height: 17),
          const _Label('Pièce jointe (facultative)', gap: 7.9),
          _AttachField(
            file: _file,
            uploading: _uploading,
            onAttach: _attach,
            onRemove: () => setState(() => _file = null),
          ),
          if (_error != null) ...[
            const SizedBox(height: 10),
            SupportError(_error!),
          ],
        ],
      ),
    );
  }
}

/// Intitulé 12/15.1 au-dessus d'un champ (écart 8,9 px).
class _Label extends StatelessWidget {
  const _Label(this.text, {this.gap = 8.9});
  final String text;
  final double gap;

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.only(bottom: gap),
    child: Text(text, style: ccText(12, 15.1, weight: FontWeight.w700)),
  );
}

/// Champ « Catégorie » 342 × 42 : ouvre le panneau des catégories.
class _CategoryField extends StatelessWidget {
  const _CategoryField({required this.label, required this.onTap});
  final String? label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: 'Catégorie, ${label ?? 'Sélectionner une catégorie'}',
    excludeSemantics: true,
    child: Material(
      color: NexusColors.surfaceWhite,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(9),
        side: const BorderSide(color: NexusColors.borderSubtle),
      ),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(9),
        child: Container(
          height: 42,
          alignment: Alignment.centerLeft,
          padding: const EdgeInsets.symmetric(horizontal: 13),
          child: Text(
            label ?? 'Sélectionner une catégorie',
            style: ccText(
              13,
              16.4,
              weight: FontWeight.w500,
              color: label == null
                  ? NexusColors.textSecondary
                  : NexusColors.textPrimary,
            ),
          ),
        ),
      ),
    ),
  );
}

/// Pièce jointe 342 × 46 : trombone 20 à +13, texte Cobalt à +44 ; « nom · Retirer » une fois jointe.
class _AttachField extends StatelessWidget {
  const _AttachField({
    required this.file,
    required this.uploading,
    required this.onAttach,
    required this.onRemove,
  });

  final UploadedFile? file;
  final bool uploading;
  final VoidCallback onAttach;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final style = ccText(
      12,
      15.1,
      weight: FontWeight.w700,
      color: NexusColors.brandCobalt,
    );
    final current = file;
    final content = Row(
      children: [
        SvgPicture.asset(SupportAssets.clip, width: 20, height: 20),
        const SizedBox(width: 11),
        if (current == null)
          Expanded(
            child: Text(
              uploading ? 'Téléversement…' : 'Ajouter un fichier autorisé',
              style: style,
            ),
          )
        else ...[
          Flexible(
            child: Text(
              '${current.name} · ',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: style,
            ),
          ),
          Semantics(
            button: true,
            label: 'Retirer ${current.name}',
            excludeSemantics: true,
            child: GestureDetector(
              onTap: onRemove,
              behavior: HitTestBehavior.opaque,
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 12),
                child: Text('Retirer', style: style),
              ),
            ),
          ),
        ],
      ],
    );
    return Material(
      color: NexusColors.surfaceWhite,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(9),
        side: const BorderSide(color: NexusColors.borderSubtle),
      ),
      child: InkWell(
        onTap: current == null && !uploading ? onAttach : null,
        borderRadius: BorderRadius.circular(9),
        child: Container(
          height: 46,
          padding: const EdgeInsets.symmetric(horizontal: 13),
          child: current == null
              ? Semantics(
                  button: true,
                  label:
                      'Pièce jointe (facultative), Ajouter un fichier autorisé',
                  excludeSemantics: true,
                  child: content,
                )
              : content,
        ),
      ),
    );
  }
}

/// Confirmation (maquette success 54624:7335) : icône 64 à y 195, titre 289, référence 361,
/// texte 403, « Consulter mon ticket » 463 ; « Retour à mes tickets » fixé en bas.
class _Success extends StatelessWidget {
  const _Success({required this.created});
  final CreatedTicket created;

  @override
  Widget build(BuildContext context) => SupportScaffold(
    onBack: () => context.go(AccountRoutes.tickets),
    backLabel: 'Retour à mes tickets',
    footerBottom: 76,
    footer: SupportButton(
      label: 'Retour à mes tickets',
      kind: SupportButtonKind.outline,
      onTap: () => context.go(AccountRoutes.tickets),
    ),
    children: [
      const SizedBox(height: 101),
      Center(
        child: SvgPicture.asset(SupportAssets.sent, width: 64, height: 64),
      ),
      const SizedBox(height: 30),
      SizedBox(
        width: double.infinity,
        child: Semantics(
          header: true,
          liveRegion: true,
          child: Text(
            'Votre demande a été envoyée',
            textAlign: TextAlign.center,
            style: ccText(23, 29, weight: FontWeight.w700, display: true),
          ),
        ),
      ),
      const SizedBox(height: 14),
      SizedBox(
        width: double.infinity,
        child: Text(
          'Référence : ${created.reference}',
          textAlign: TextAlign.center,
          style: ccText(
            15,
            18.9,
            weight: FontWeight.w700,
            color: NexusColors.brandCobalt,
          ),
        ),
      ),
      const SizedBox(height: 23.1),
      SizedBox(
        width: double.infinity,
        child: Text(
          'Votre ticket est disponible dans Mes tickets.',
          textAlign: TextAlign.center,
          style: ccText(
            13,
            16.4,
            weight: FontWeight.w500,
            color: NexusColors.textSecondary,
          ),
        ),
      ),
      const SizedBox(height: 43.6),
      SupportButton(
        label: 'Consulter mon ticket',
        onTap: () => context.go(AccountRoutes.ticket(created.id)),
      ),
    ],
  );
}
