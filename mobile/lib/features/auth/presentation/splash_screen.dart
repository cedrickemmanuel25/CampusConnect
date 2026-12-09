import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../data/auth_repository.dart';
import 'auth_routes.dart';
import 'widgets/auth_ui.dart';

/// ACC-01 Démarrage de l'application (Figma 28:6, état réseau 31:24).
///
/// Vérifie la session native avant d'afficher toute donnée : sans jeton ou jeton refusé → ACC-02 ;
/// session valide → ACC-06 (contrôle des espaces). Réseau indisponible : message et « Réessayer »,
/// aucun ancien espace n'est ouvert sans contrôle.
class SplashScreen extends ConsumerStatefulWidget {
  const SplashScreen({super.key});

  @override
  ConsumerState<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends ConsumerState<SplashScreen> {
  bool _offline = false;

  @override
  void initState() {
    super.initState();
    _check();
  }

  Future<void> _check() async {
    final auth = ref.read(authRepositoryProvider);
    if (!await auth.hasToken()) {
      if (mounted) context.go(AuthRoutes.login);
      return;
    }
    try {
      await auth.me();
      if (mounted) context.go(AuthRoutes.spaces);
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.kind == ApiErrorKind.network) {
        setState(() => _offline = true);
        return;
      }
      if (e.kind == ApiErrorKind.unauthenticated) {
        await auth.clearLocalSession();
      }
      if (mounted) context.go(AuthRoutes.login);
    }
  }

  void _retry() {
    setState(() => _offline = false);
    _check();
  }

  @override
  Widget build(BuildContext context) {
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.dark.copyWith(
        statusBarColor: Colors.transparent,
      ),
      child: Scaffold(
        backgroundColor: NexusColors.surfacePorcelain,
        body: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.symmetric(horizontal: 24),
            child: AnimatedSwitcher(
              duration: NexusDurations.medium,
              child: _offline ? _offlineView() : _checkingView(),
            ),
          ),
        ),
      ),
    );
  }

  Widget _checkingView() => Column(
    key: const ValueKey('checking'),
    mainAxisSize: MainAxisSize.min,
    children: [
      const BrandLogo(width: 292),
      const SizedBox(height: 26),
      const ProgressTrack(
        label: 'Vérification de votre session',
        width: 84,
        signalWidth: 32,
        trackColor: NexusColors.surfaceBlueSoft,
        withSolar: true,
      ),
      const SizedBox(height: 14),
      Semantics(
        liveRegion: true,
        child: Text(
          'Vérification de votre session…',
          textAlign: TextAlign.center,
          style: ccText(
            13,
            16.4,
            weight: FontWeight.w500,
            color: NexusColors.textSecondary,
          ),
        ),
      ),
    ],
  );

  Widget _offlineView() => Column(
    key: const ValueKey('offline'),
    mainAxisSize: MainAxisSize.min,
    children: [
      const BrandLogo(width: 292),
      const SizedBox(height: 50),
      Semantics(
        header: true,
        liveRegion: true,
        child: Text(
          'Aucune connexion Internet',
          textAlign: TextAlign.center,
          style: ccText(20, 25.2, weight: FontWeight.w700, display: true),
        ),
      ),
      const SizedBox(height: 17),
      Text(
        'Vérifiez votre connexion, puis réessayez.',
        textAlign: TextAlign.center,
        style: ccText(14, 17.6, color: NexusColors.textSecondary),
      ),
      const SizedBox(height: 41),
      SizedBox(
        width: 294,
        height: 56,
        child: Material(
          color: NexusColors.brandCobalt,
          shape: const StadiumBorder(),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: _retry,
            child: Center(
              child: Text(
                'Réessayer',
                style: ccText(
                  16,
                  20.2,
                  weight: FontWeight.w700,
                  color: NexusColors.textOnBrand,
                ),
              ),
            ),
          ),
        ),
      ),
    ],
  );
}
