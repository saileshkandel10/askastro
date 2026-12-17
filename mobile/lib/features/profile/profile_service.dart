import '../../core/network/api_client.dart';

/// Profile/addresses/consents/security (MFA) API.
class ProfileService {
  ProfileService(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> show() => _api.get('/profile');
  Future<Map<String, dynamic>> update(Map<String, dynamic> body) =>
      _api.put('/profile', body: body);
  Future<Map<String, dynamic>> addresses() => _api.get('/profile/addresses');
  Future<Map<String, dynamic>> consents() => _api.get('/profile/consents');
  Future<Map<String, dynamic>> security() => _api.get('/profile/security');
  Future<Map<String, dynamic>> refreshToken() => _api.post('/auth/token/refresh');
}
