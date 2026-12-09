import 'package:file_picker/file_picker.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/providers.dart';
import '../../auth/data/auth_repository.dart';
import 'account_models.dart';

/// ACC-09 Profil et sécurité du compte : routes secondaires `/me/profile`, `/me/avatar`,
/// `/me/memberships` (KNOWN_ISSUES §H1), support existant et préférences de notification.
class AccountRepository {
  AccountRepository(this._api);

  final ApiClient _api;

  Future<Profile> profile() async => Profile.fromJson(
    (await _api.getJson('/me/profile'))['profile'] as Map<String, dynamic>,
  );

  /// Seuls l'adresse e-mail et le téléphone sont modifiables.
  Future<ProfileUpdate> updateProfile({
    required String email,
    required String? phone,
  }) async {
    final data = await _api.sendJson(
      'PATCH',
      '/me/profile',
      data: {'email': email, 'phone': phone},
    );
    return ProfileUpdate(
      Profile.fromJson(data['profile'] as Map<String, dynamic>),
      verificationSent: data['email_verification_sent'] as bool? ?? false,
    );
  }

  /// Dépose l'image (POST /me/files, analyse serveur) puis l'associe au compte.
  Future<Profile> changeAvatar(String filename, List<int> bytes) async {
    final file = await _api.postFile(
      '/me/files',
      field: 'file',
      filename: filename,
      bytes: bytes,
    );
    final data = await _api.sendJson(
      'PUT',
      '/me/avatar',
      data: {'file_id': (file['file_id'] as num).toInt()},
    );
    return Profile.fromJson(data['profile'] as Map<String, dynamic>);
  }

  Future<List<InstitutionMembership>> memberships() async {
    final data = await _api.getJson('/me/memberships');
    return (data['items'] as List? ?? const [])
        .cast<Map<String, dynamic>>()
        .map(InstitutionMembership.fromJson)
        .toList();
  }

  /// Correction administrative : ticket de support (catégorie `other`, KNOWN_ISSUES §H2).
  Future<void> requestCorrection({
    required String field,
    required String description,
    int? institutionId,
  }) => _api.postJson(
    '/support/tickets',
    data: {
      'institution_id': ?institutionId,
      'category': 'other',
      'subject': 'Correction administrative · $field',
      'body': description,
    },
  );

  Future<List<NotificationPreference>> preferences() async {
    final data = await _api.getJson('/me/notification-preferences');
    return (data['preferences'] as List? ?? const [])
        .cast<Map<String, dynamic>>()
        .map(NotificationPreference.fromJson)
        .toList();
  }

  /// Sessions actives du compte (ACC-10).
  Future<List<AccountSession>> sessions() async {
    final data = await _api.getJson('/auth/sessions');
    return (data['sessions'] as List? ?? const [])
        .cast<Map<String, dynamic>>()
        .map(AccountSession.fromJson)
        .toList();
  }

  /// Révoque une session distante (jeton natif ou session Web).
  Future<void> revokeSession(String id) =>
      _api.sendJson('DELETE', '/auth/sessions/${Uri.encodeComponent(id)}');

  Future<void> savePreferences(List<NotificationPreference> prefs) =>
      _api.sendJson(
        'PUT',
        '/me/notification-preferences',
        data: {'preferences': prefs.map((p) => p.toJson()).toList()},
      );
}

final accountRepositoryProvider = Provider<AccountRepository>(
  (ref) => AccountRepository(ref.watch(apiClientProvider)),
);

/// Photo de profil : JPEG, PNG ou WebP (contrôle serveur `AVATAR_TYPE`).
const avatarExtensions = ['jpg', 'jpeg', 'png', 'webp'];

/// Sélecteur natif de la photo de profil (remplacé dans les tests de widgets).
final avatarPickerProvider = Provider<EvidencePicker>((ref) => _pickPhoto);

Future<PickedEvidence?> _pickPhoto() async {
  final file = await FilePicker.pickFile(
    type: FileType.custom,
    allowedExtensions: avatarExtensions,
  );
  if (file == null) return null;
  return PickedEvidence(
    name: file.name,
    size: file.lengthSync() ?? await file.length() ?? 0,
    read: file.readAsBytes,
  );
}
