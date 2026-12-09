import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Stockage sécurisé du jeton natif Sanctum (cahier §11.2 : « stockage sécurisé des jetons »).
/// Android : Keystore ; iOS : Keychain. Aucun jeton en SharedPreferences ni en clair.
class SecureTokenStorage {
  SecureTokenStorage([FlutterSecureStorage? storage])
    : _storage =
          storage ??
          const FlutterSecureStorage(
            iOptions: IOSOptions(
              accessibility: KeychainAccessibility.first_unlock_this_device,
            ),
          );

  final FlutterSecureStorage _storage;
  static const _tokenKey = 'cc_api_token';

  Future<String?> readToken() => _storage.read(key: _tokenKey);
  Future<void> writeToken(String token) =>
      _storage.write(key: _tokenKey, value: token);

  /// À appeler à la déconnexion et au changement de contexte (purge des données privées).
  Future<void> clear() => _storage.deleteAll();
}
