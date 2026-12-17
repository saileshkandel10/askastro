import '../../core/network/api_client.dart';

/// In-app notifications + preferences (Phase 10) and native device
/// registration (Phase 12). Push sending needs FCM/APNs credentials.
class NotificationsService {
  NotificationsService(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> list({int page = 1}) =>
      _api.get('/notifications', query: {'page': page});
  Future<Map<String, dynamic>> markRead() => _api.post('/notifications/read');
  Future<Map<String, dynamic>> preferences() =>
      _api.get('/notifications/preferences');
  Future<Map<String, dynamic>> updatePreferences(Map<String, dynamic> body) =>
      _api.put('/notifications/preferences', body: {'preferences': body});
  Future<Map<String, dynamic>> devices() => _api.get('/devices');
  Future<Map<String, dynamic>> unregisterDevice(String deviceId) =>
      _api.delete('/devices/$deviceId');
}
