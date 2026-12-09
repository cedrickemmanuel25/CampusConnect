import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../data/account_repository.dart';
import 'account_routes.dart';
import 'account_session.dart';
import 'widgets/account_ui.dart';

/// Informations institutionnelles affichées par ACC-09 (seules à pouvoir être signalées).
const correctionFields = [
  'Nom complet',
  'Établissement',
  'Référence institutionnelle',
  'Formation',
  'Rôle attribué',
];

/// ACC-09 « correction » (maquette 134:6263) : la demande est transmise au service habilité
/// par un ticket de support (KNOWN_ISSUES §H2). États « Vide » et « Renseigné ».
class CorrectionScreen extends ConsumerStatefulWidget {
  const CorrectionScreen({super.key});

  @override
  ConsumerState<CorrectionScreen> createState() => _CorrectionScreenState();
}

class _CorrectionScreenState extends ConsumerState<CorrectionScreen> {
  final _description = TextEditingController();
  String? _field;
  int? _institutionId;
  bool _sending = false;

  @override
  void initState() {
    super.initState();
    // Établissement joint au ticket quand le compte n'a qu'un rattachement actif.
    ref
        .read(accountRepositoryProvider)
        .memberships()
        .then((items) {
          if (mounted && items.length == 1) {
            _institutionId = items.single.institutionId;
          }
        })
        .catchError((_) {});
  }

  @override
  void dispose() {
    _description.dispose();
    super.dispose();
  }

  bool get _dirty => _field != null || _description.text.trim().isNotEmpty;
  bool get _ready => _field != null && _description.text.trim().isNotEmpty;

  void _leave() => context.go(AccountRoutes.institution);

  void _back() => _dirty ? confirmAbandon(context, _leave) : _leave();

  Future<void> _chooseField() async {
    final choice = await showModalBottomSheet<String>(
      context: context,
      backgroundColor: Colors.transparent,
      elevation: 0,
      builder: (sheet) => _FieldChoices(selected: _field),
    );
    if (choice != null && mounted) setState(() => _field = choice);
  }

  Future<void> _send() async {
    setState(() => _sending = true);
    try {
      await ref
          .read(accountRepositoryProvider)
          .requestCorrection(
            field: _field!,
            description: _description.text.trim(),
            institutionId: _institutionId,
          );
      if (!mounted) return;
      setState(() => _sending = false);
      showAccountSheet<void>(
        context,
        icon: AccountIcons.sheetDone,
        title: 'Demande de correction',
        text: 'Votre demande a été transmise au service habilité.',
        actionLabel: 'Retour au profil',
        onAction: (sheet) {
          Navigator.of(sheet).pop();
          context.go(AccountRoutes.profile);
        },
      );
    } catch (e) {
      if (!mounted) return;
      setState(() => _sending = false);
      if (sessionLost(context, ref, e)) return;
      showSaveFailed(
        context,
        onRetry: _send,
        text: e is ApiException && e.kind == ApiErrorKind.rateLimited
            ? 'Trop de demandes envoyées. Réessayez dans quelques minutes.'
            : 'Vérifiez votre connexion. Les informations saisies sont conservées.',
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final filled = _field != null;
    return PopScope(
      canPop: !_dirty,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _back();
      },
      child: AccountPage(
        title: 'Correction administrative',
        titleSize: 25,
        titleLineHeight: 31.5,
        subtitle: 'Signalez une information institutionnelle incorrecte.',
        onBack: _back,
        bottomGap: 40,
        actions: [
          AccountButton(
            label: 'Envoyer la demande',
            busy: _sending,
            onTap: _ready ? _send : null,
          ),
          const SizedBox(height: 6),
          AccountLink(label: 'Annuler', onTap: _back),
        ],
        children: [
          const SizedBox(height: 23),
          const AccountNote(
            title: 'Données protégées',
            text: 'Votre demande sera examinée par le service habilité.',
          ),
          const SizedBox(height: 30),
          const AccountFieldLabel('Information concernée'),
          const SizedBox(height: 9),
          Semantics(
            button: true,
            label: 'Information concernée',
            value: _field ?? 'Sélectionner une information',
            excludeSemantics: true,
            child: InkWell(
              onTap: _chooseField,
              borderRadius: BorderRadius.circular(10),
              child: Container(
                height: 50,
                width: double.infinity,
                padding: const EdgeInsets.fromLTRB(13, 14, 13, 0),
                alignment: Alignment.topLeft,
                decoration: BoxDecoration(
                  color: NexusColors.surfaceWhite,
                  border: Border.all(
                    color: filled
                        ? NexusColors.brandCobalt
                        : NexusColors.borderSubtle,
                  ),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Text(
                  _field ?? 'Sélectionner une information',
                  style: ccText(
                    13,
                    16.4,
                    weight: FontWeight.w500,
                    color: filled
                        ? NexusColors.textPrimary
                        : NexusColors.textSecondary,
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(height: 26),
          AccountInput(
            label: 'Description de la demande',
            controller: _description,
            hint: 'Décrivez la correction souhaitée…',
            minLines: 6,
            height: 135,
            labelGap: 9,
            keyboardType: TextInputType.multiline,
            onChanged: (_) => setState(() {}),
          ),
          const SizedBox(height: 22),
          Text(
            'Action disponible selon les habilitations.',
            style: ccText(
              11,
              13.9,
              weight: FontWeight.w500,
              color: NexusColors.textSecondary,
            ),
          ),
        ],
      ),
    );
  }
}

/// Liste des informations signalables (panneau natif, style des overlays ACC-09).
class _FieldChoices extends StatelessWidget {
  const _FieldChoices({this.selected});
  final String? selected;

  @override
  Widget build(BuildContext context) => Container(
    padding: EdgeInsets.fromLTRB(
      24,
      14,
      24,
      24 + MediaQuery.paddingOf(context).bottom,
    ),
    decoration: BoxDecoration(
      color: NexusColors.surfaceWhite,
      border: Border.all(color: NexusColors.borderSheet),
      borderRadius: BorderRadius.circular(24),
      boxShadow: NexusShadows.overlay,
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
        const SizedBox(height: 17),
        Text(
          'Information concernée',
          style: ccText(12, 15.1, weight: FontWeight.w700),
        ),
        const SizedBox(height: 6),
        for (final field in correctionFields)
          InkWell(
            onTap: () => Navigator.of(context).pop(field),
            child: Container(
              height: 48,
              alignment: Alignment.centerLeft,
              decoration: const BoxDecoration(
                border: Border(
                  bottom: BorderSide(color: NexusColors.borderSubtle),
                ),
              ),
              child: Text(
                field,
                style: ccText(
                  13,
                  16.4,
                  weight: field == selected ? FontWeight.w700 : FontWeight.w500,
                  color: field == selected
                      ? NexusColors.brandCobalt
                      : NexusColors.textPrimary,
                ),
              ),
            ),
          ),
      ],
    ),
  );
}
