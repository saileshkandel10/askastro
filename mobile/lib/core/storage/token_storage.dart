import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Sanctum bearer token + install id in platform secure storage
/// (Keychain / EncryptedSharedPreferences). Never log the token.
class TokenStorage {
  TokenStorage([FlutterSecureStorage? storage])
      : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;
  static const _tokenKey = 'auth_token';
  static const _deviceIdKey = 'install_device_id';
  static const _localeKey = 'locale';

  Future<String?> readToken() => _storage.read(key: _tokenKey);
  Future<void> writeToken(String token) =>
      _storage.write(key: _tokenKey, value: token);
  Future<void> clearToken() => _storage.delete(key: _tokenKey);

  /// Stable per-install UUID sent as device_id to POST /devices.
  Future<String> deviceId() async {
    final existing = await _storage.read(key: _deviceIdKey);
    if (existing != null && existing.isNotEmpty) return existing;
    final id =
        'install-${DateTime.now().microsecondsSinceEpoch}-${identityHashCode(this)}';
    await _storage.write(key: _deviceIdKey, value: id);
    return id;
  }

  Future<String?> readLocale() => _storage.read(key: _localeKey);
  Future<void> writeLocale(String locale) =>
      _storage.write(key: _localeKey, value: locale);
}
