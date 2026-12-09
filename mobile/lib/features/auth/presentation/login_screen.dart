import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../help/data/help_content.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../data/auth_repository.dart';
import 'auth_routes.dart';
import 'widgets/auth_ui.dart';

enum _Feedback { none, required, invalid, limited, offline }

/// ACC-02 Connexion — Nexus Fold (Figma 36:184, états 38:181).
///
/// Identifiant + mot de passe masquable ; aucun choix d'établissement ou de rôle avant
/// authentification ; erreur générique ; délai fourni par le serveur ; double soumission empêchée.
class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _passwordFocus = FocusNode();
  bool _visible = false;
  bool _busy = false;
  _Feedback _feedback = _Feedback.none;
  int _wait = 0;
  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    _email.dispose();
    _password.dispose();
    _passwordFocus.dispose();
    super.dispose();
  }

  void _startWait(int seconds) {
    _timer?.cancel();
    setState(() => _wait = seconds);
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) return t.cancel();
      setState(() => _wait = _wait - 1);
      if (_wait <= 0) {
        t.cancel();
        setState(() => _feedback = _Feedback.none);
      }
    });
  }

  bool get _limited => _feedback == _Feedback.limited && _wait > 0;

  Future<void> _submit() async {
    if (_busy || _limited) return;
    final email = _email.text.trim();
    final password = _password.text;
    if (email.isEmpty || password.isEmpty) {
      setState(() => _feedback = _Feedback.required);
      return;
    }
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _feedback = _Feedback.none;
    });
    try {
      await ref
          .read(authRepositoryProvider)
          .login(email: email, password: password);
      TextInput.finishAutofillContext();
      if (mounted) {
        context.go(ref.read(returnToProvider).take() ?? AuthRoutes.spaces);
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == mfaRequiredCode) {
        ref.read(pendingChallengeProvider).value = PendingChallenge(
          email,
          password,
        );
        context.go(AuthRoutes.verification);
        return;
      }
      switch (e.kind) {
        case ApiErrorKind.rateLimited:
          _feedback = _Feedback.limited;
          _startWait(e.retryAfter?.inSeconds ?? 60);
        case ApiErrorKind.validation ||
            ApiErrorKind.unauthenticated ||
            ApiErrorKind.forbidden:
          setState(() => _feedback = _Feedback.invalid);
        default:
          setState(() => _feedback = _Feedback.offline);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// « Se rattacher » : ACC-07, avec ou sans session (sans session, l'étape 1 crée le compte :
  /// option C du porteur, 2026-12-08, KNOWN_ISSUES §G1).
  void _join() => context.go(AuthRoutes.join);

  @override
  Widget build(BuildContext context) {
    final notice = switch (_feedback) {
      _Feedback.required => const AuthNotice(
        'Renseignez votre identifiant et votre mot de passe.',
        tone: NoticeTone.danger,
      ),
      _Feedback.invalid => const AuthNotice(
        'Identifiant ou mot de passe incorrect.',
        tone: NoticeTone.danger,
      ),
      _Feedback.limited when _wait > 0 => AuthNotice(
        'Trop de tentatives. Réessayez dans ${formatCountdown(_wait)}.',
        tone: NoticeTone.warning,
      ),
      _Feedback.offline => const AuthNotice(
        'Réseau indisponible. Vérifiez votre connexion.',
        tone: NoticeTone.warning,
      ),
      // Rattachement demandé avant connexion (ACC-07 exige un compte connecté).
      _ when ref.read(returnToProvider).pendingJoin => const AuthNotice(
        'Connectez-vous pour demander votre rattachement.',
        tone: NoticeTone.warning,
      ),
      _ => null,
    };
    final buttonLabel = _busy
        ? 'Connexion en cours…'
        : _limited
        ? 'Réessayer dans ${formatCountdown(_wait)}'
        : _feedback == _Feedback.offline
        ? 'Réessayer'
        : 'Se connecter';

    return NexusFoldScaffold(
      line1: 'Un campus.',
      line2: 'Des possibilités.',
      child: AutofillGroup(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const SizedBox(height: 22),
            const AuthMarker('ESPACE PERSONNEL'),
            const SizedBox(height: 7),
            const AuthTitle('Connexion', size: 33, lineHeight: 41.6),
            const SizedBox(height: 3),
            const AuthIntro('Accédez à votre espace universitaire.'),
            const SizedBox(height: 18),
            AuthField(
              label: 'Identifiant',
              hint: 'Votre identifiant',
              controller: _email,
              icon: 'assets/auth/icone-identifiant.svg',
              enabled: !_busy,
              keyboardType: TextInputType.emailAddress,
              autofillHints: const [
                AutofillHints.email,
                AutofillHints.username,
              ],
              textInputAction: TextInputAction.next,
              onSubmitted: (_) => _passwordFocus.requestFocus(),
            ),
            const SizedBox(height: 15),
            AuthField(
              label: 'Mot de passe',
              hint: 'Votre mot de passe',
              controller: _password,
              focusNode: _passwordFocus,
              icon: 'assets/auth/icone-mot-de-passe.svg',
              obscure: !_visible,
              onToggleVisibility: () => setState(() => _visible = !_visible),
              enabled: !_busy,
              autofillHints: const [AutofillHints.password],
              textInputAction: TextInputAction.done,
              onSubmitted: (_) => _submit(),
            ),
            const SizedBox(height: 10),
            Align(
              alignment: Alignment.centerRight,
              child: SizedBox(
                width: 176,
                child: Semantics(
                  button: true,
                  label: 'Mot de passe oublié ?',
                  excludeSemantics: true,
                  child: InkWell(
                    onTap: _busy ? null : () => context.go(AuthRoutes.recovery),
                    borderRadius: BorderRadius.circular(8),
                    child: SizedBox(
                      height: 44,
                      child: Align(
                        alignment: Alignment.centerRight,
                        child: Text(
                          'Mot de passe oublié ?',
                          style: ccText(
                            13,
                            16.4,
                            weight: FontWeight.w700,
                            color: NexusColors.brandCobalt,
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ),
            if (notice != null) ...[notice, const SizedBox(height: 7)],
            AuthPrimaryButton(
              label: buttonLabel,
              busy: _busy,
              onPressed: _busy || _limited ? null : _submit,
            ),
            const SizedBox(height: 7),
            _JoinRow(onTap: _busy ? null : _join),
            AuthTextAction(
              label: 'Besoin d’aide ?',
              height: 48,
              weight: FontWeight.w500,
              color: NexusColors.textSecondary,
              leading: SvgPicture.asset(
                'assets/auth/icone-aide.svg',
                width: 18,
                height: 18,
              ),
              onTap: () => context.push(HelpRoutes.home),
            ),
          ],
        ),
      ),
    );
  }
}

/// « Nouvel étudiant ? Se rattacher » (P02 → ACC-07). Sans session, l'étape 1 d'ACC-07 crée le
/// compte (option C) ; la connexion est demandée une fois l'adresse confirmée.
class _JoinRow extends StatelessWidget {
  const _JoinRow({required this.onTap});
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: 'Nouvel étudiant ? Se rattacher',
    excludeSemantics: true,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(8),
      child: SizedBox(
        height: 48,
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Text('Nouvel étudiant ?', style: ccText(13, 16.4)),
            const SizedBox(width: 7),
            Text(
              'Se rattacher',
              style: ccText(
                13,
                16.4,
                weight: FontWeight.w700,
                color: NexusColors.brandCobalt,
              ),
            ),
          ],
        ),
      ),
    ),
  );
}
