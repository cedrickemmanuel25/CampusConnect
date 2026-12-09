import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../data/auth_repository.dart';
import 'auth_routes.dart';
import 'widgets/auth_ui.dart';

enum _Feedback { none, required, error, offline }

enum _View { form, assistance, success }

/// ACC-04 Récupération de compte — mobile (Figma 58:1149, états 59:1158, Nexus Recovery 59:1833).
/// Réponse identique pour un compte existant ou absent ; lien temporaire à usage unique → ACC-05.
class RecoveryScreen extends ConsumerStatefulWidget {
  const RecoveryScreen({super.key});

  @override
  ConsumerState<RecoveryScreen> createState() => _RecoveryScreenState();
}

class _RecoveryScreenState extends ConsumerState<RecoveryScreen> {
  final _email = TextEditingController();
  bool _busy = false;
  _Feedback _feedback = _Feedback.none;
  _View _view = _View.form;

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_busy) return;
    final email = _email.text.trim();
    if (email.isEmpty) {
      setState(() => _feedback = _Feedback.required);
      return;
    }
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _feedback = _Feedback.none;
    });
    try {
      await ref.read(authRepositoryProvider).requestPasswordReset(email);
      if (mounted) setState(() => _view = _View.success);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(
        () => _feedback = e.kind == ApiErrorKind.network
            ? _Feedback.offline
            : _Feedback.error,
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => NexusFoldScaffold(
    line1: 'Retrouvez',
    line2: 'votre accès.',
    child: switch (_view) {
      _View.form => _formView(),
      _View.assistance => _assistanceView(),
      _View.success => _successView(),
    },
  );

  Widget _formView() {
    final (message, color) = switch (_feedback) {
      _Feedback.required => (
        'Renseignez votre identifiant ou votre adresse e-mail.',
        NexusColors.statusDangerStrong,
      ),
      _Feedback.error => (
        'Impossible d’envoyer la demande. Réessayez.',
        NexusColors.statusDangerStrong,
      ),
      _Feedback.offline => (
        'Réseau indisponible. Vérifiez votre connexion.',
        NexusColors.textOnSolar,
      ),
      _Feedback.none => (
        'Utilisez les informations liées à votre compte.',
        NexusColors.textSecondary,
      ),
    };
    final retry =
        _feedback == _Feedback.error || _feedback == _Feedback.offline;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const SizedBox(height: 12),
        AuthBackLink(
          label: 'Retour à la connexion',
          onTap: () => context.go(AuthRoutes.login),
        ),
        const SizedBox(height: 3),
        const AuthMarker('RÉCUPÉRATION SÉCURISÉE'),
        const SizedBox(height: 12),
        const AuthTitle('Récupération de compte'),
        const SizedBox(height: 7),
        const AuthIntro(
          'Renseignez votre identifiant ou votre adresse e-mail pour demander un lien sécurisé.',
          size: 14,
          lineHeight: 17.6,
        ),
        const SizedBox(height: 15),
        AuthField(
          label: 'Identifiant ou adresse e-mail',
          hint: 'Votre identifiant ou adresse e-mail',
          controller: _email,
          enabled: !_busy,
          height: 56,
          textSize: 14,
          textLineHeight: 17.6,
          labelGap: 9,
          keyboardType: TextInputType.emailAddress,
          autofillHints: const [AutofillHints.email],
          textInputAction: TextInputAction.send,
          onSubmitted: (_) => _submit(),
          onChanged: (_) {
            if (_feedback == _Feedback.required) {
              setState(() => _feedback = _Feedback.none);
            }
          },
        ),
        const SizedBox(height: 11),
        Semantics(
          liveRegion: _feedback != _Feedback.none,
          child: Text(message, style: ccText(12, 15.1, color: color)),
        ),
        const SizedBox(height: 25),
        AuthPrimaryButton(
          label: _busy
              ? 'Envoi en cours…'
              : retry
              ? 'Réessayer'
              : 'Envoyer la demande',
          busy: _busy,
          onPressed: _busy ? null : _submit,
        ),
        const SizedBox(height: 12),
        SizedBox(
          height: 34,
          width: double.infinity,
          child: Center(
            child: Text(
              'Votre demande reste confidentielle.',
              textAlign: TextAlign.center,
              style: ccText(
                12,
                15.1,
                weight: FontWeight.w500,
                color: NexusColors.textSecondary,
              ),
            ),
          ),
        ),
        const SizedBox(height: 2),
        AuthTextAction(
          label: 'Je n’ai plus accès à mon adresse',
          height: 48,
          onTap: _busy ? null : () => setState(() => _view = _View.assistance),
        ),
      ],
    );
  }

  Widget _assistanceView() => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      const SizedBox(height: 12),
      AuthBackLink(
        label: 'Revenir à la récupération',
        onTap: () => setState(() => _view = _View.form),
      ),
      const SizedBox(height: 35),
      Text(
        'ASSISTANCE SÉCURISÉE',
        style: ccText(
          11,
          13.9,
          weight: FontWeight.w700,
          color: NexusColors.brandCobalt,
        ),
      ),
      const SizedBox(height: 13),
      const AuthTitle('Accès à votre adresse perdu ?'),
      const SizedBox(height: 8),
      const AuthIntro(
        'Si vous n’avez plus accès à votre canal de récupération confirmé, contactez l’assistance de votre établissement.',
        size: 14,
        lineHeight: 17.6,
      ),
      const SizedBox(height: 30),
      Container(
        width: double.infinity,
        padding: const EdgeInsets.fromLTRB(15, 15, 15, 43),
        decoration: BoxDecoration(
          color: NexusColors.surfaceBlueSoft,
          borderRadius: BorderRadius.circular(14),
        ),
        child: Text(
          'Votre identité devra être contrôlée avant toute récupération. Ne transmettez jamais votre mot de passe ni un lien de réinitialisation.',
          style: ccText(14, 17.6, weight: FontWeight.w500),
        ),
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
      const SizedBox(height: 8),
      const SealHalo(
        asset: 'assets/illustrations/acc-04-enveloppe-recuperation.svg',
      ),
      const SizedBox(height: 18),
      Semantics(
        liveRegion: true,
        child: Column(
          children: [
            Text(
              'DEMANDE PRISE EN COMPTE',
              textAlign: TextAlign.center,
              style: ccText(
                11,
                13.9,
                weight: FontWeight.w700,
                color: NexusColors.brandCobalt,
              ),
            ),
            const SizedBox(height: 13),
            const AuthTitle('Consultez vos messages', align: TextAlign.center),
          ],
        ),
      ),
      const SizedBox(height: 16),
      const Padding(
        padding: EdgeInsets.symmetric(horizontal: 8),
        child: AuthIntro(
          'Si un compte correspond aux informations fournies et dispose d’un canal de récupération confirmé, vous recevrez un lien de réinitialisation.',
          size: 14,
          lineHeight: 17.6,
          align: TextAlign.center,
        ),
      ),
      const SizedBox(height: 24),
      Text(
        'Vérifiez également vos courriers indésirables.',
        textAlign: TextAlign.center,
        style: ccText(
          12,
          15.1,
          weight: FontWeight.w500,
          color: NexusColors.textSecondary,
        ),
      ),
      const SizedBox(height: 20),
      AuthPrimaryButton(
        label: 'Retour à la connexion',
        onPressed: () => context.go(AuthRoutes.login),
      ),
      const SizedBox(height: 7),
      AuthTextAction(
        label: 'Besoin d’aide ?',
        onTap: () => setState(() => _view = _View.assistance),
      ),
    ],
  );
}
