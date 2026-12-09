import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/providers.dart';
import '../core/theme/nexus_theme.dart';
import '../features/auth/presentation/access_unavailable_screen.dart';
import '../features/auth/presentation/auth_routes.dart';
import 'router.dart';

class CampusConnectApp extends ConsumerStatefulWidget {
  const CampusConnectApp({super.key});

  @override
  ConsumerState<CampusConnectApp> createState() => _CampusConnectAppState();
}

class _CampusConnectAppState extends ConsumerState<CampusConnectApp> {
  StreamSubscription<String>? _interruptions;

  @override
  void initState() {
    super.initState();
    // ACC-14 : espace retiré, suspendu ou réservé au Web ; ACC-15 : service indisponible.
    _interruptions = ref.read(interruptionProvider).stream.listen((code) {
      final router = ref.read(routerProvider);
      final motif = AccessMotif.fromApiCode(code);
      if (motif != null) {
        router.go(AuthRoutes.accessUnavailable(motif.name));
        return;
      }
      // ACC-15 : 503 en cours d'utilisation ; la page d'origine est gardée pour la reprise.
      // Sur ACC-15, la vérification traite elle-même le 503 (pas de boucle).
      final here = router.routerDelegate.currentConfiguration.uri;
      if (here.path == AuthRoutes.maintenancePath) return;
      router.go(
        AuthRoutes.maintenance(
          code == 'MAINTENANCE' ? 'maintenance' : 'outage',
          retour: here.toString(),
        ),
      );
    });
  }

  @override
  void dispose() {
    _interruptions?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp.router(
      title: 'CAMPUS CONNECT',
      debugShowCheckedModeBanner: false,
      theme: NexusTheme.light(),
      routerConfig: ref.watch(routerProvider),
    );
  }
}
