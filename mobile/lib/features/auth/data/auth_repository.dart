import 'package:device_info_plus/device_info_plus.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/providers.dart';
import '../../../core/storage/secure_token_storage.dart';
import 'auth_models.dart';

/// Authentification native (F-AUTH-02, F-AUTH-03) : jeton Sanctum révocable conservé dans le
/// stockage sécurisé (cahier §11.2). Le contexte actif est mémorisé côté serveur sur le jeton.
class AuthRepository {
  AuthRepository(this._api, this._tokens);

  final ApiClient _api;
  final SecureTokenStorage _tokens;

  Future<bool> hasToken() async => (await _tokens.readToken()) != null;

  /// Connexion. Lève `ApiException` (code `MFA_REQUIRED` si le serveur exige un second facteur).
  Future<void> login({
    required String email,
    required String password,
    String? codeMfa,
  }) async {
    final data = await _api.postJson(
      '/auth/login',
      data: {
        'email': email,
        'password': password,
        if (codeMfa != null && codeMfa.isNotEmpty) 'code_mfa': codeMfa,
        'device_name': ?await _deviceName(),
      },
    );
    final token = data['token'];
    if (token is String && token.isNotEmpty) await _tokens.writeToken(token);
  }

  Future<Account> me() async {
    final data = await _api.getJson('/auth/me');
    return Account.fromJson(data['account'] as Map<String, dynamic>);
  }

  Future<ContextList> contexts() async =>
      ContextList.fromJson(await _api.getJson('/auth/contexts'));

  Future<void> selectContext(String contextId) =>
      _api.postJson('/auth/context', data: {'context_id': contextId});

  /// Révoque le jeton côté serveur puis l'efface localement, même si le serveur est injoignable.
  /// Renvoie `false` si la révocation distante n'a pas été confirmée (ACC-10 « localError »).
  Future<bool> logout() async {
    try {
      await _api.postJson('/auth/logout');
      return true;
    } catch (_) {
      // Jeton peut-être déjà révoqué : la purge locale reste obligatoire.
      return false;
    } finally {
      await _tokens.clear();
    }
  }

  /// Nom du jeton affiché dans ACC-10 (« Samsung SM-S921B », « iPhone »…) ; aucun identifiant.
  static Future<String?> _deviceName() async {
    try {
      final info = DeviceInfoPlugin();
      final String name;
      switch (defaultTargetPlatform) {
        case TargetPlatform.android:
          final a = await info.androidInfo;
          final brand = a.manufacturer.isEmpty
              ? ''
              : '${a.manufacturer[0].toUpperCase()}${a.manufacturer.substring(1)} ';
          name = '$brand${a.model}';
        case TargetPlatform.iOS:
          name = (await info.iosInfo).model;
        default:
          return null;
      }
      final trimmed = name.trim();
      return trimmed.isEmpty
          ? null
          : trimmed.substring(0, trimmed.length.clamp(0, 100));
    } catch (_) {
      return null;
    }
  }

  Future<void> clearLocalSession() => _tokens.clear();

  /// Réponse identique que le compte existe ou non (202).
  Future<void> requestPasswordReset(String email) =>
      _api.postJson('/auth/password/reset-requests', data: {'email': email});

  // ── Rattachement étudiant (F-AUTH-01) : ACC-07 et ACC-08, compte connecté ─────────────────

  /// Demandes du compte connecté (GET /auth/membership-requests, route secondaire §G2).
  Future<List<MembershipRequest>> myRequests() async {
    final data = await _api.getJson('/auth/membership-requests');
    return (data['items'] as List? ?? const [])
        .cast<Map<String, dynamic>>()
        .map(MembershipRequest.fromJson)
        .toList();
  }

  Future<List<InstitutionOption>> searchInstitutions(String query) async {
    final data = await _api.getJson(
      '/public/institutions',
      query: {'q': query},
    );
    return (data['public_items'] as List? ?? const [])
        .cast<Map<String, dynamic>>()
        .map(InstitutionOption.fromJson)
        .toList();
  }

  /// Dépôt du justificatif dans l'espace du compte (POST /me/files, analyse côté serveur).
  Future<UploadedFile> uploadEvidence(String filename, List<int> bytes) async =>
      UploadedFile.fromJson(
        await _api.postFile(
          '/me/files',
          field: 'file',
          filename: filename,
          bytes: bytes,
        ),
      );

  /// Transmet la demande ; renvoie l'identifiant de la demande créée.
  Future<int> submitMembership({
    required int institutionId,
    required String email,
    required String matricule,
    int? evidenceFileId,
  }) async {
    final data = await _api.postJson(
      '/auth/membership-requests',
      data: {
        'institution_id': institutionId,
        'email': email,
        'matricule': matricule,
        'evidence_file_id': ?evidenceFileId,
      },
    );
    return (data['request_id'] as num).toInt();
  }

  /// Création de compte depuis ACC-07 étape 1, sans session (option C, KNOWN_ISSUES §G1). Réponse
  /// neutre ; le lien d'activation reçu s'ouvre sur la plateforme Web (écran ACC-05).
  Future<void> register({
    required String firstName,
    required String lastName,
    required String email,
  }) => _api.postJson(
    '/auth/register',
    data: {'first_name': firstName, 'last_name': lastName, 'email': email},
  );

  /// Envoie (ou renvoie) le lien de confirmation à l'adresse du compte connecté.
  Future<void> sendVerificationEmail() =>
      _api.postJson('/auth/email/verification-notification');

  Future<void> resetPassword({
    required String token,
    required String password,
  }) => _api.postJson(
    '/auth/password/reset',
    data: {
      'token': token,
      'password': password,
      'password_confirmation': password,
    },
  );
}

final authRepositoryProvider = Provider<AuthRepository>(
  (ref) => AuthRepository(
    ref.watch(apiClientProvider),
    ref.watch(secureTokenStorageProvider),
  ),
);

/// Identifiants en attente du second facteur (ACC-02 → ACC-03), en mémoire uniquement.
class PendingChallenge {
  const PendingChallenge(this.email, this.password);
  final String email;
  final String password;
}

class PendingChallengeStore {
  PendingChallenge? value;
  void clear() => value = null;
}

final pendingChallengeProvider = Provider<PendingChallengeStore>(
  (ref) => PendingChallengeStore(),
);

/// Écran à rouvrir après la connexion (ACC-08, et ACC-07 au-delà de l'étape 1), en mémoire
/// uniquement. Seules les routes du rattachement sont acceptées.
class ReturnToStore {
  static final _allowed = RegExp(r'^/m/rattachement(/\d+)?$');

  String? _value;

  void set(String route) => _value = _allowed.hasMatch(route) ? route : null;

  /// Une demande de rattachement attend la connexion (avis de l'écran ACC-02).
  bool get pendingJoin => _value != null;

  String? take() {
    final value = _value;
    _value = null;
    return value;
  }
}

final returnToProvider = Provider<ReturnToStore>((ref) => ReturnToStore());

/// Pièce choisie sur le téléphone pour le justificatif d'ACC-07.
class PickedEvidence {
  const PickedEvidence({
    required this.name,
    required this.size,
    required this.read,
  });
  final String name;

  /// Taille en octets, connue avant lecture (contrôle des 20 Mio).
  final int size;
  final Future<List<int>> Function() read;
}

/// Ouvre le sélecteur de fichiers du système (remplacé dans les tests de widgets).
typedef EvidencePicker = Future<PickedEvidence?> Function();

const mfaRequiredCode = 'MFA_REQUIRED';

/// « amani@exemple.test » → « a•••••@exemple.test ».
String maskEmail(String email) {
  final at = email.indexOf('@');
  if (at < 1) return '•••••';
  return '${email[0]}•••••${email.substring(at)}';
}

/// Champ unique « Nom et prénom » d'ACC-07 → prénom + nom attendus par l'API. La maquette affiche le
/// prénom puis le nom (« Amani Démo ») : premier mot = prénom, reste = nom. null s'il manque l'un des deux.
({String firstName, String lastName})? splitFullName(String value) {
  final words = value.trim().split(RegExp(r'\s+')).where((w) => w.isNotEmpty);
  if (words.length < 2) return null;
  return (firstName: words.first, lastName: words.skip(1).join(' '));
}

final _emailPattern = RegExp(r'^[^\s@]+@[^\s@]+\.[^\s@]+$');

bool isValidEmail(String value) => _emailPattern.hasMatch(value.trim());
