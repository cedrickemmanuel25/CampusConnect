import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../data/auth_repository.dart';
import 'auth_routes.dart';
import 'widgets/auth_ui.dart';

/// Politique affichée par la maquette (« Exemple de politique : 12 caractères minimum, à arbitrer »).
/// Le serveur applique sa propre règle (8 caractères, lettres et chiffres) : écart D05,
/// docs/setup/KNOWN_ISSUES.md §F.
const _minLength = 12;
final _tokenPattern = RegExp(r'^[A-Za-z0-9]{64}$');

enum _Feedback { none, error, offline }

enum _View { form, invalid, success }

/// ACC-05 Définition du nouveau mot de passe — mobile (Figma 63:1359, états 63:1496,
/// Secure Reset 63:3240). Le jeton du lien n'est jamais affiché.
class ResetPasswordScreen extends ConsumerStatefulWidget {
  const ResetPasswordScreen({super.key, required this.token});
  final String? token;

  @override
  ConsumerState<ResetPasswordScreen> createState() =>
      _ResetPasswordScreenState();
}

class _ResetPasswordScreenState extends ConsumerState<ResetPasswordScreen> {
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  final _confirmationFocus = FocusNode();
  bool _showFirst = false;
  bool _showSecond = false;
  bool _busy = false;
  _Feedback _feedback = _Feedback.none;
  late _View _view = _tokenPattern.hasMatch(widget.token ?? '')
      ? _View.form
      : _View.invalid;

  @override
  void dispose() {
    _password.dispose();
    _confirmation.dispose();
    _confirmationFocus.dispose();
    super.dispose();
  }

  bool get _longEnough => _password.text.length >= _minLength;
  bool get _matches =>
      _confirmation.text.isNotEmpty && _confirmation.text == _password.text;

  Future<void> _submit() async {
    if (_busy || !_longEnough || !_matches) return;
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _feedback = _Feedback.none;
    });
    try {
      await ref
          .read(authRepositoryProvider)
          .resetPassword(token: widget.token!, password: _password.text);
      if (mounted) setState(() => _view = _View.success);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        if (e.code == 'RESET_TOKEN_INVALID') {
          _view = _View.invalid;
        } else {
          _feedback = e.kind == ApiErrorKind.network
              ? _Feedback.offline
              : _Feedback.error;
        }
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => NexusFoldScaffold(
    line1: 'Un nouveau',
    line2: 'départ.',
    child: switch (_view) {
      _View.form => _formView(),
      _View.invalid => _invalidView(),
      _View.success => _successView(),
    },
  );

  Widget _hint(String text, Color color) => Semantics(
    liveRegion: true,
    child: Text(
      text,
      style: ccText(11, 13.9, weight: FontWeight.w500, color: color),
    ),
  );

  Widget _formView() {
    final first = _password.text;
    final firstHint = first.isEmpty
        ? _hint('12 caractères minimum.', NexusColors.textSecondary)
        : _longEnough
        ? _hint(
            '12 caractères minimum · respecté.',
            NexusColors.statusSuccessAlt,
          )
        : _hint(
            'Le mot de passe est trop court.',
            NexusColors.statusDangerStrong,
          );
    final second = _confirmation.text;
    final secondHint = second.isEmpty
        ? const SizedBox(height: 13.9)
        : _matches
        ? _hint(
            'Les deux mots de passe correspondent.',
            NexusColors.statusSuccessAlt,
          )
        : _hint(
            'Les deux mots de passe doivent être identiques.',
            NexusColors.statusDangerStrong,
          );
    final global = switch (_feedback) {
      _Feedback.error => 'Enregistrement impossible. Réessayez.',
      _Feedback.offline => 'Réseau indisponible. Vérifiez votre connexion.',
      _Feedback.none => null,
    };
    final ready = _longEnough && _matches;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const SizedBox(height: 12),
        AuthBackLink(
          label: 'Retour à la connexion',
          onTap: () => context.go(AuthRoutes.login),
        ),
        const AuthMarker('RÉINITIALISATION SÉCURISÉE'),
        const SizedBox(height: 8),
        const AuthTitle('Nouveau mot de passe', size: 26, lineHeight: 32.8),
        const SizedBox(height: 28),
        AutofillGroup(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              AuthField(
                label: 'Nouveau mot de passe',
                hint: 'Saisissez votre mot de passe',
                controller: _password,
                icon: 'assets/auth/icone-mot-de-passe.svg',
                obscure: !_showFirst,
                onToggleVisibility: () =>
                    setState(() => _showFirst = !_showFirst),
                enabled: !_busy,
                autofillHints: const [AutofillHints.newPassword],
                textInputAction: TextInputAction.next,
                onSubmitted: (_) => _confirmationFocus.requestFocus(),
                onChanged: (_) => setState(() => _feedback = _Feedback.none),
              ),
              const SizedBox(height: 5),
              firstHint,
              const SizedBox(height: 4),
              AuthField(
                label: 'Confirmer le mot de passe',
                hint: 'Confirmez le mot de passe',
                controller: _confirmation,
                focusNode: _confirmationFocus,
                icon: 'assets/auth/icone-mot-de-passe.svg',
                obscure: !_showSecond,
                onToggleVisibility: () =>
                    setState(() => _showSecond = !_showSecond),
                enabled: !_busy,
                autofillHints: const [AutofillHints.newPassword],
                textInputAction: TextInputAction.done,
                onSubmitted: (_) => _submit(),
                onChanged: (_) => setState(() => _feedback = _Feedback.none),
              ),
            ],
          ),
        ),
        const SizedBox(height: 5),
        secondHint,
        SizedBox(
          height: 15.1,
          child: global == null
              ? null
              : Semantics(
                  liveRegion: true,
                  child: Text(
                    global,
                    style: ccText(
                      12,
                      15.1,
                      weight: FontWeight.w500,
                      color: NexusColors.statusDangerStrong,
                    ),
                  ),
                ),
        ),
        const SizedBox(height: 19),
        AuthPrimaryButton(
          label: _busy
              ? 'Enregistrement…'
              : global != null
              ? 'Réessayer'
              : 'Valider le mot de passe',
          busy: _busy,
          onPressed: _busy || !ready ? null : _submit,
        ),
        const SizedBox(height: 10),
        AuthTextAction(
          label: 'Demander un nouveau lien',
          onTap: _busy ? null : () => context.go(AuthRoutes.recovery),
        ),
      ],
    );
  }

  Widget _invalidView() => Column(
    children: [
      const SizedBox(height: 12),
      AuthBackLink(
        label: 'Retour à la connexion',
        onTap: () => context.go(AuthRoutes.login),
      ),
      const SizedBox(height: 25),
      const StatusBadge(
        symbol: '!',
        background: NexusColors.surfaceSolarSoft,
        color: NexusColors.textOnSolar,
      ),
      const SizedBox(height: 24),
      Semantics(
        liveRegion: true,
        child: Column(
          children: [
            Text(
              'LIEN NON VALIDE',
              textAlign: TextAlign.center,
              style: ccText(
                11,
                13.9,
                weight: FontWeight.w700,
                color: NexusColors.textOnSolar,
              ),
            ),
            const SizedBox(height: 14),
            const AuthTitle('Lien invalide', align: TextAlign.center),
          ],
        ),
      ),
      const SizedBox(height: 15),
      const Padding(
        padding: EdgeInsets.symmetric(horizontal: 8),
        child: AuthIntro(
          'Ce lien ne permet pas de réinitialiser le mot de passe. Demandez un nouveau lien.',
          size: 14,
          lineHeight: 17.6,
          align: TextAlign.center,
        ),
      ),
      const SizedBox(height: 62),
      AuthPrimaryButton(
        label: 'Demander un nouveau lien',
        onPressed: () => context.go(AuthRoutes.recovery),
      ),
    ],
  );

  Widget _successView() => Column(
    children: [
      const SizedBox(height: 12),
      AuthBackLink(
        label: 'Retour à la connexion',
        onTap: () => context.go(AuthRoutes.login),
      ),
      const SizedBox(height: 10),
      const SealHalo(asset: 'assets/illustrations/acc-03-sceau-securite.svg'),
      const SizedBox(height: 20),
      Semantics(
        liveRegion: true,
        child: Column(
          children: [
            Text(
              'ACCÈS SÉCURISÉ',
              textAlign: TextAlign.center,
              style: ccText(
                11,
                13.9,
                weight: FontWeight.w700,
                color: NexusColors.brandCobalt,
              ),
            ),
            const SizedBox(height: 14),
            const AuthTitle('Mot de passe modifié', align: TextAlign.center),
          ],
        ),
      ),
      const SizedBox(height: 15),
      const Padding(
        padding: EdgeInsets.symmetric(horizontal: 8),
        child: AuthIntro(
          'Votre nouveau mot de passe est enregistré. Vos anciennes sessions ont été révoquées. Reconnectez-vous pour accéder à votre compte.',
          size: 14,
          lineHeight: 17.6,
          align: TextAlign.center,
        ),
      ),
      const SizedBox(height: 26),
      AuthPrimaryButton(
        label: 'Retour à la connexion',
        onPressed: () => context.go(AuthRoutes.login),
      ),
    ],
  );
}
