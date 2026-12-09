// Banc de test partagé des écrans mobiles (maquettes 390 × 844) : doubles des dépôts, rendu de
// l'application et captures (SHOT_DIR). Aucune donnée n'est écrite en base.
import 'dart:io';
import 'dart:ui' as ui;

import 'package:campus_connect/app/router.dart';
import 'package:campus_connect/core/network/api_exception.dart';
import 'package:campus_connect/core/theme/nexus_theme.dart';
import 'package:campus_connect/features/auth/data/auth_models.dart';
import 'package:campus_connect/features/auth/data/auth_repository.dart';
import 'package:campus_connect/features/auth/data/evidence_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:campus_connect/features/account/data/account_models.dart';
import 'package:campus_connect/features/account/data/account_repository.dart';

const shotDir = String.fromEnvironment('SHOT_DIR');
final shotKey = GlobalKey();

class FakeAuth implements AuthRepository {
  bool token = false;
  Account account = const Account(
    id: 1,
    email: 'test@exemple.test',
    firstName: 'Compte',
    lastName: 'Test',
    emailVerified: true,
  );
  ApiException? meError;
  ApiException? contextsError;
  ContextList list = const ContextList(contexts: [], webOnlyCount: 0);

  /// Réponse de /auth/login selon le code fourni (null : succès).
  ApiException? Function(String? code) loginResult = (_) => null;
  ApiException? Function(String id) selectResult = (_) => null;
  ApiException? resetRequestError;
  ApiException? resetError;
  final calls = <String>[];

  // Rattachement (ACC-06 « eligible », ACC-07, ACC-08).
  List<MembershipRequest> requests = const [];
  ApiException? requestsError;
  List<InstitutionOption> institutions = const [];
  ApiException? submitError;
  ApiException? verifyEmailError;
  PickedEvidence? picked;

  @override
  Future<List<MembershipRequest>> myRequests() async {
    calls.add('requests');
    if (requestsError != null) throw requestsError!;
    return requests;
  }

  @override
  Future<List<InstitutionOption>> searchInstitutions(String query) async {
    calls.add('search:$query');
    return institutions
        .where((i) => i.name.toLowerCase().contains(query.toLowerCase()))
        .toList();
  }

  @override
  Future<UploadedFile> uploadEvidence(String filename, List<int> bytes) async {
    calls.add('upload:$filename');
    return UploadedFile(id: 7, name: filename);
  }

  @override
  Future<int> submitMembership({
    required int institutionId,
    required String email,
    required String matricule,
    int? evidenceFileId,
  }) async {
    calls.add('submit:$institutionId:$matricule:$evidenceFileId');
    if (submitError != null) throw submitError!;
    return 42;
  }

  ApiException? registerError;

  @override
  Future<void> register({
    required String firstName,
    required String lastName,
    required String email,
  }) async {
    calls.add('register:$firstName|$lastName|$email');
    if (registerError != null) throw registerError!;
  }

  @override
  Future<void> sendVerificationEmail() async {
    calls.add('verify-email');
    if (verifyEmailError != null) throw verifyEmailError!;
  }

  @override
  Future<bool> hasToken() async => token;

  @override
  Future<void> login({
    required String email,
    required String password,
    String? codeMfa,
  }) async {
    calls.add('login:${codeMfa ?? '-'}');
    final error = loginResult(codeMfa);
    if (error != null) throw error;
    token = true;
  }

  @override
  Future<Account> me() async {
    calls.add('me');
    if (meError != null) throw meError!;
    return account;
  }

  @override
  Future<ContextList> contexts() async {
    calls.add('contexts');
    if (contextsError != null) throw contextsError!;
    return list;
  }

  @override
  Future<void> selectContext(String contextId) async {
    calls.add('select:$contextId');
    final error = selectResult(contextId);
    if (error != null) throw error;
  }

  /// Révocation distante (false : échec simulé, purge locale quand même).
  bool remoteLogout = true;

  @override
  Future<bool> logout() async {
    calls.add('logout');
    token = false;
    return remoteLogout;
  }

  @override
  Future<void> clearLocalSession() async {
    calls.add('clear');
    token = false;
  }

  @override
  Future<void> requestPasswordReset(String email) async {
    calls.add('reset-request');
    if (resetRequestError != null) throw resetRequestError!;
  }

  @override
  Future<void> resetPassword({
    required String token,
    required String password,
  }) async {
    calls.add('reset');
    if (resetError != null) throw resetError!;
  }
}

AuthContext ctx(String id, String label, String code, String role) =>
    AuthContext(
      id: id,
      scope: 'local',
      label: label,
      roleCode: code,
      roleLabel: role,
    );

final threeSpaces = ContextList(
  contexts: [
    ctx('c1', 'Établissement A — Étudiant', 'student', 'Étudiant'),
    ctx('c2', 'Établissement A — Enseignant', 'teacher', 'Enseignant'),
    ctx(
      'c3',
      'Établissement B — Administration d’établissement',
      'institution_admin',
      'Administration d’établissement',
    ),
  ],
  webOnlyCount: 0,
);

const validationError = ApiException(
  ApiErrorKind.validation,
  status: 422,
  code: 'INVALID_CREDENTIALS',
);
const networkError = ApiException(ApiErrorKind.network);
const mfaError = ApiException(
  ApiErrorKind.validation,
  status: 422,
  code: mfaRequiredCode,
);

Future<void> loadFonts() async {
  final sora = FontLoader('Sora')
    ..addFont(rootBundle.load('assets/fonts/Sora-Variable.ttf'));
  final jakarta = FontLoader('Plus Jakarta Sans')
    ..addFont(rootBundle.load('assets/fonts/PlusJakartaSans-Variable.ttf'));
  await Future.wait([sora.load(), jakarta.load()]);
}

Future<void> pumpApp(
  WidgetTester tester,
  FakeAuth auth,
  String location, {
  FakeAccount? account,
}) async {
  tester.view.devicePixelRatio = 2;
  tester.view.physicalSize = const Size(780, 1688);
  // Barre système de 42 px, comme dans les maquettes.
  tester.view.padding = const FakeViewPadding(top: 84, bottom: 0);
  tester.view.viewPadding = const FakeViewPadding(top: 84, bottom: 0);
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        authRepositoryProvider.overrideWithValue(auth),
        evidencePickerProvider.overrideWithValue(() async => auth.picked),
        accountRepositoryProvider.overrideWithValue(account ?? FakeAccount()),
        avatarPickerProvider.overrideWithValue(
          () async => (account ?? FakeAccount()).picked,
        ),
      ],
      child: RepaintBoundary(
        key: shotKey,
        child: MaterialApp.router(
          debugShowCheckedModeBanner: false,
          theme: NexusTheme.light(),
          routerConfig: createRouter(initialLocation: location),
        ),
      ),
    ),
  );
  await settle(tester);
}

/// Laisse passer transitions, appels simulés et chargements d'images/SVG (sans pumpAndSettle :
/// les indicateurs de chargement tournent en boucle).
Future<void> settle(WidgetTester tester, [int frames = 6]) async {
  for (var i = 0; i < frames; i++) {
    await tester.pump(const Duration(milliseconds: 100));
  }
}

Future<void> shot(WidgetTester tester, String name) async {
  if (shotDir.isEmpty) return;
  await tester.runAsync(() async {
    for (final element in find.byType(Image).evaluate()) {
      await precacheImage((element.widget as Image).image, element);
    }
    await Future<void>.delayed(const Duration(milliseconds: 300));
  });
  await settle(tester, 3);
  await tester.runAsync(() async {
    final boundary = tester.renderObject<RenderRepaintBoundary>(
      find.byKey(shotKey),
    );
    final image = await boundary.toImage(pixelRatio: 2);
    final bytes = await image.toByteData(format: ui.ImageByteFormat.png);
    File('$shotDir/$name.png').writeAsBytesSync(bytes!.buffer.asUint8List());
  });
}

Future<void> finish(WidgetTester tester) async {
  await tester.pumpWidget(const SizedBox());
  await tester.pump(const Duration(seconds: 2));
}

/// Double du dépôt du compte (ACC-09) : profil, rattachements et préférences en mémoire.
class FakeAccount implements AccountRepository {
  Profile current = const Profile(
    id: 1,
    email: 'test@exemple.test',
    emailVerified: true,
    firstName: 'Compte',
    lastName: 'Test',
  );
  List<InstitutionMembership> items = const [];
  List<NotificationPreference> prefs = const [];
  ApiException? loadError;
  ApiException? saveError;
  bool verificationSent = false;
  PickedEvidence? picked;
  final calls = <String>[];

  @override
  Future<Profile> profile() async {
    calls.add('profile');
    if (loadError != null) throw loadError!;
    return current;
  }

  @override
  Future<ProfileUpdate> updateProfile({
    required String email,
    required String? phone,
  }) async {
    calls.add('update:$email:$phone');
    if (saveError != null) throw saveError!;
    current = Profile(
      id: current.id,
      email: email,
      emailVerified: email == current.email && current.emailVerified,
      firstName: current.firstName,
      lastName: current.lastName,
      phone: phone,
    );
    return ProfileUpdate(current, verificationSent: verificationSent);
  }

  @override
  Future<Profile> changeAvatar(String filename, List<int> bytes) async {
    calls.add('avatar:$filename');
    if (saveError != null) throw saveError!;
    return current;
  }

  @override
  Future<List<InstitutionMembership>> memberships() async {
    calls.add('memberships');
    if (loadError != null) throw loadError!;
    return items;
  }

  @override
  Future<void> requestCorrection({
    required String field,
    required String description,
    int? institutionId,
  }) async {
    calls.add('correction:$field:$description:$institutionId');
    if (saveError != null) throw saveError!;
  }

  @override
  Future<List<NotificationPreference>> preferences() async {
    calls.add('preferences');
    if (loadError != null) throw loadError!;
    return prefs;
  }

  List<AccountSession> sessionList = const [];

  /// Identifiants dont la révocation échoue (réseau).
  Set<String> failingRevocations = const {};

  @override
  Future<List<AccountSession>> sessions() async {
    calls.add('sessions');
    if (loadError != null) throw loadError!;
    return sessionList;
  }

  @override
  Future<void> revokeSession(String id) async {
    calls.add('revoke:$id');
    if (failingRevocations.contains(id)) {
      throw const ApiException(ApiErrorKind.network);
    }
    sessionList = sessionList.where((s) => s.id != id).toList();
  }

  @override
  Future<void> savePreferences(List<NotificationPreference> list) async {
    calls.add('savePreferences:${list.length}');
    if (saveError != null) throw saveError!;
    prefs = list;
  }
}
