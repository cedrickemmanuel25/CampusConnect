import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../data/auth_repository.dart';
import 'auth_routes.dart';
import 'widgets/auth_ui.dart';

const _codeLength = 6;

/// Délais de renvoi du prototype (fiche ACC-03 : « délais de test 3 s / 5 s, méthode et délais réels
/// à arbitrer », décision D05). Un délai fourni par le serveur (Retry-After) reste prioritaire.
const _resendWait = 3;
const _resendLimitWait = 5;

enum _Feedback {
  none,
  required,
  invalid,
  expired,
  resent,
  limited,
  unavailable,
}

enum _View { form, assistance, success }

/// ACC-03 Vérification supplémentaire — mobile (Figma 45:511, états 45:590, Nexus Seal 51:1177).
/// Affiché seulement si le serveur exige un second facteur ; aucun accès avant validation serveur.
class VerificationScreen extends ConsumerStatefulWidget {
  const VerificationScreen({super.key});

  @override
  ConsumerState<VerificationScreen> createState() => _VerificationScreenState();
}

class _VerificationScreenState extends ConsumerState<VerificationScreen> {
  late final PendingChallengeStore _store = ref.read(pendingChallengeProvider);
  late final PendingChallenge? _challenge = _store.value;
  final _code = TextEditingController();
  final _focus = FocusNode();
  bool _busy = false;
  _Feedback _feedback = _Feedback.none;
  _View _view = _View.form;
  int _wait = 0;
  Timer? _timer;
  Timer? _next;

  @override
  void initState() {
    super.initState();
    if (_challenge == null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) context.go(AuthRoutes.login);
      });
      return;
    }
    _focus.addListener(() => setState(() {}));
    _startWait(_resendWait);
  }

  @override
  void dispose() {
    _timer?.cancel();
    _next?.cancel();
    _code.dispose();
    _focus.dispose();
    // Les identifiants ne restent jamais en mémoire au-delà de l'écran.
    _store.clear();
    super.dispose();
  }

  void _startWait(int seconds) {
    _timer?.cancel();
    setState(() => _wait = seconds);
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) return t.cancel();
      setState(() => _wait = _wait - 1);
      if (_wait <= 0) t.cancel();
    });
  }

  void _succeed() {
    _store.clear();
    setState(() => _view = _View.success);
    // Après le sceau : contrôle des espaces autorisés (ACC-06), ou retour au rattachement demandé.
    _next = Timer(const Duration(milliseconds: 1600), () {
      if (mounted) {
        context.go(ref.read(returnToProvider).take() ?? AuthRoutes.spaces);
      }
    });
  }

  Future<void> _verify() async {
    final challenge = _challenge;
    if (_busy || challenge == null) return;
    if (_code.text.length != _codeLength) {
      setState(() => _feedback = _Feedback.required);
      _focus.requestFocus();
      return;
    }
    setState(() {
      _busy = true;
      _feedback = _Feedback.none;
    });
    try {
      await ref
          .read(authRepositoryProvider)
          .login(
            email: challenge.email,
            password: challenge.password,
            codeMfa: _code.text,
          );
      if (mounted) _succeed();
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        if (e.kind == ApiErrorKind.validation &&
            (e.code ?? '').contains('EXPIRED')) {
          _feedback = _Feedback.expired;
        } else if (e.kind == ApiErrorKind.validation ||
            e.kind == ApiErrorKind.unauthenticated) {
          _feedback = _Feedback.invalid;
        } else {
          _feedback = _Feedback.unavailable;
        }
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _resend() async {
    final challenge = _challenge;
    if (_wait > 0 || _busy || challenge == null) return;
    setState(() => _feedback = _Feedback.none);
    try {
      await ref
          .read(authRepositoryProvider)
          .login(email: challenge.email, password: challenge.password);
      // Réponse sans second facteur : la session est ouverte, on poursuit vers ACC-06.
      if (mounted) _succeed();
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == mfaRequiredCode) {
        setState(() => _feedback = _Feedback.resent);
        _startWait(e.retryAfter?.inSeconds ?? _resendWait);
      } else if (e.kind == ApiErrorKind.rateLimited) {
        setState(() => _feedback = _Feedback.limited);
        _startWait(e.retryAfter?.inSeconds ?? _resendLimitWait);
      } else {
        setState(() => _feedback = _Feedback.unavailable);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final challenge = _challenge;
    return NexusFoldScaffold(
      line1: 'Votre espace.',
      line2: 'Votre sécurité.',
      child: switch (_view) {
        _ when challenge == null => const SizedBox(height: 558),
        _View.success => _successView(),
        _View.assistance => _assistanceView(),
        _View.form => _formView(challenge),
      },
    );
  }

  Widget _successView() => Column(
    children: [
      const SizedBox(height: 12),
      AuthBackLink(
        label: 'Retour à la connexion',
        onTap: () => context.go(AuthRoutes.login),
      ),
      const SizedBox(height: 4),
      const SealHalo(
        asset: 'assets/illustrations/acc-03-sceau-securite.svg',
        size: 186,
        inner: 158,
        ring: 128,
        dot: 12,
      ),
      const SizedBox(height: 8),
      Semantics(
        liveRegion: true,
        child: Column(
          children: [
            Text(
              'IDENTITÉ CONFIRMÉE',
              textAlign: TextAlign.center,
              style: ccText(
                11,
                13.9,
                weight: FontWeight.w700,
                color: NexusColors.brandCobalt,
              ),
            ),
            const SizedBox(height: 14),
            const AuthTitle(
              'Identité vérifiée',
              size: 30,
              lineHeight: 37.8,
              align: TextAlign.center,
            ),
            const SizedBox(height: 15),
            const Padding(
              padding: EdgeInsets.symmetric(horizontal: 10),
              child: AuthIntro(
                'Votre vérification a réussi. Nous contrôlons maintenant les espaces auxquels vous avez accès.',
                size: 14,
                lineHeight: 17.6,
                align: TextAlign.center,
              ),
            ),
          ],
        ),
      ),
      const SizedBox(height: 22),
      Container(width: 280, height: 1, color: NexusColors.borderSubtle),
      const SizedBox(height: 16),
      Text(
        'Contrôle des droits d’accès',
        textAlign: TextAlign.center,
        style: ccText(13, 16.4, weight: FontWeight.w500),
      ),
      const SizedBox(height: 11),
      Text(
        'Aucun accès avant autorisation du serveur.',
        textAlign: TextAlign.center,
        style: ccText(11, 13.9, color: NexusColors.textSecondary),
      ),
    ],
  );

  Widget _assistanceView() => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      const SizedBox(height: 12),
      AuthBackLink(
        label: 'Revenir à la vérification',
        onTap: () => setState(() => _view = _View.form),
      ),
      const SizedBox(height: 7),
      const AuthMarker(null),
      const SizedBox(height: 8),
      const AuthTitle('Besoin d’aide ?'),
      const SizedBox(height: 3),
      const AuthIntro('Nous vous aidons à sécuriser votre accès.'),
      const SizedBox(height: 28),
      Container(
        width: double.infinity,
        padding: const EdgeInsets.fromLTRB(16, 18, 16, 32),
        decoration: BoxDecoration(
          color: NexusColors.surfaceBlueSoft,
          borderRadius: BorderRadius.circular(16),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Vous ne recevez pas votre code ?',
              style: ccText(16, 20.2, weight: FontWeight.w700),
            ),
            const SizedBox(height: 16),
            Text(
              'Vérifiez l’accès à l’adresse e-mail masquée. Si le problème persiste, contactez l’assistance de votre établissement.',
              style: ccText(14, 17.6),
            ),
            const SizedBox(height: 50),
            Text(
              'Ne communiquez jamais votre code.',
              style: ccText(13, 16.4, weight: FontWeight.w700),
            ),
          ],
        ),
      ),
    ],
  );

  Widget _formView(PendingChallenge challenge) {
    final error =
        _feedback == _Feedback.required ||
        _feedback == _Feedback.invalid ||
        _feedback == _Feedback.expired ||
        _feedback == _Feedback.unavailable;
    final message = _busy
        ? 'Vérification en cours…'
        : switch (_feedback) {
            _Feedback.required => 'Saisissez les 6 chiffres du code.',
            _Feedback.invalid => 'Code incorrect. Vérifiez-le puis réessayez.',
            _Feedback.expired => 'Ce code a expiré. Demandez un nouveau code.',
            _Feedback.resent => 'Un nouveau code a été demandé.',
            _Feedback.limited => 'Limite de renvoi atteinte. Patientez.',
            _Feedback.unavailable => 'Vérification indisponible. Réessayez.',
            _Feedback.none => '6 chiffres · saisie ou collage du code',
          };
    final messageColor = error
        ? NexusColors.statusDangerStrong
        : _feedback == _Feedback.limited
        ? NexusColors.textOnSolar
        : NexusColors.textSecondary;
    final resendReady = _wait <= 0 && !_busy;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const SizedBox(height: 12),
        AuthBackLink(
          label: 'Retour à la connexion',
          onTap: () => context.go(AuthRoutes.login),
        ),
        const SizedBox(height: 1),
        const AuthMarker('ACCÈS SÉCURISÉ'),
        const SizedBox(height: 6),
        const AuthTitle('Vérifiez votre identité'),
        const SizedBox(height: 3),
        const AuthIntro('Saisissez le code envoyé à votre adresse e-mail.'),
        const SizedBox(height: 8),
        Container(
          width: double.infinity,
          height: 56,
          padding: const EdgeInsets.fromLTRB(14, 9, 14, 0),
          decoration: BoxDecoration(
            color: NexusColors.surfacePorcelain,
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: NexusColors.borderSubtle),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'CODE ENVOYÉ À',
                style: ccText(
                  10,
                  12.6,
                  weight: FontWeight.w700,
                  color: NexusColors.textSecondary,
                ),
              ),
              const SizedBox(height: 6),
              Text(
                maskEmail(challenge.email),
                style: ccText(
                  15,
                  18.9,
                  weight: FontWeight.w700,
                  color: NexusColors.brandCobalt,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        ExcludeSemantics(
          child: Text(
            'Code de vérification',
            style: ccText(13, 16.4, weight: FontWeight.w700),
          ),
        ),
        const SizedBox(height: 9),
        _OtpBoxes(
          controller: _code,
          focusNode: _focus,
          enabled: !_busy,
          error: error && _feedback != _Feedback.required,
          onChanged: (_) {
            if (_feedback != _Feedback.resent &&
                _feedback != _Feedback.limited) {
              setState(() => _feedback = _Feedback.none);
            } else {
              setState(() {});
            }
          },
          onSubmitted: (_) => _verify(),
        ),
        const SizedBox(height: 10),
        Semantics(
          liveRegion: true,
          child: Text(
            message,
            style: ccText(
              12,
              15.1,
              weight: FontWeight.w500,
              color: messageColor,
            ),
          ),
        ),
        const SizedBox(height: 31),
        AuthPrimaryButton(
          label: _busy
              ? 'Vérification…'
              : _feedback == _Feedback.unavailable
              ? 'Réessayer'
              : 'Valider le code',
          busy: _busy,
          onPressed: _busy ? null : _verify,
        ),
        const SizedBox(height: 13),
        AuthTextAction(
          height: 48,
          label: _busy
              ? 'Renvoi momentanément indisponible'
              : _wait > 0
              ? 'Renvoyer dans ${formatCountdown(_wait)}'
              : 'Renvoyer le code',
          color: resendReady
              ? NexusColors.brandCobalt
              : NexusColors.textSecondary,
          onTap: resendReady ? _resend : null,
        ),
        const SizedBox(height: 6),
        AuthTextAction(
          height: 48,
          weight: FontWeight.w500,
          color: NexusColors.textSecondary,
          label: _feedback == _Feedback.unavailable
              ? 'Consulter les options d’assistance'
              : 'Besoin d’aide ?',
          onTap: () => setState(() => _view = _View.assistance),
        ),
      ],
    );
  }
}

/// Une seule saisie logique (accessible, collage, remplissage automatique), six cases visuelles
/// de 48 × 58 (« Auth / OTP / Case mobile »).
class _OtpBoxes extends StatelessWidget {
  const _OtpBoxes({
    required this.controller,
    required this.focusNode,
    required this.enabled,
    required this.error,
    required this.onChanged,
    required this.onSubmitted,
  });

  final TextEditingController controller;
  final FocusNode focusNode;
  final bool enabled;
  final bool error;
  final ValueChanged<String> onChanged;
  final ValueChanged<String> onSubmitted;

  @override
  Widget build(BuildContext context) {
    final code = controller.text;
    final active = code.length.clamp(0, _codeLength - 1);
    return SizedBox(
      height: 58,
      child: Stack(
        children: [
          ExcludeSemantics(
            child: Row(
              children: [
                for (var i = 0; i < _codeLength; i++) ...[
                  if (i > 0) const SizedBox(width: 10),
                  Expanded(
                    child: _box(i < code.length ? code[i] : null, i == active),
                  ),
                ],
              ],
            ),
          ),
          Positioned.fill(
            child: Semantics(
              label: 'Code de vérification',
              child: TextField(
                controller: controller,
                focusNode: focusNode,
                enabled: enabled,
                autofocus: true,
                keyboardType: TextInputType.number,
                autofillHints: const [AutofillHints.oneTimeCode],
                inputFormatters: [
                  FilteringTextInputFormatter.digitsOnly,
                  LengthLimitingTextInputFormatter(_codeLength),
                ],
                textInputAction: TextInputAction.done,
                onChanged: onChanged,
                onSubmitted: onSubmitted,
                showCursor: false,
                enableSuggestions: false,
                autocorrect: false,
                style: const TextStyle(color: Colors.transparent, fontSize: 1),
                decoration: const InputDecoration(
                  border: InputBorder.none,
                  counterText: '',
                  isCollapsed: true,
                  contentPadding: EdgeInsets.zero,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _box(String? digit, bool isActive) {
    final filled = digit != null;
    final focused = focusNode.hasFocus && isActive && !error;
    final borderColor = error && filled
        ? NexusColors.statusDanger
        : focused
        ? NexusColors.brandCobalt
        : filled
        ? NexusColors.borderOnBrand
        : NexusColors.borderSubtle;
    final borderWidth = (error && filled) || focused ? 1.7 : 1.0;
    return AnimatedContainer(
      duration: NexusDurations.fast,
      height: 58,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: filled
            ? NexusColors.surfaceBlueSoft
            : NexusColors.surfacePorcelain,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: borderColor, width: borderWidth),
      ),
      child: Text(
        digit ?? '–',
        style: ccText(
          23,
          29,
          weight: FontWeight.w700,
          display: true,
          color: !filled
              ? NexusColors.textMuted
              : error
              ? NexusColors.statusDangerStrong
              : NexusColors.brandUniversity,
        ),
      ),
    );
  }
}
