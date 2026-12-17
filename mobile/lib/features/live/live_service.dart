import '../../core/network/api_client.dart';

/// Live streaming + gifts + stories (Phase 6). Video needs
/// agora_rtc_engine + credentials; chat/gifts/viewer count work via API.
class LiveService {
  LiveService(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> rooms() => _api.get('/live');
  Future<Map<String, dynamic>> show(int id) => _api.get('/live/$id');
  Future<Map<String, dynamic>> join(int id) => _api.post('/live/$id/join');
  Future<Map<String, dynamic>> leave(int id) => _api.post('/live/$id/leave');
  Future<Map<String, dynamic>> token(int id) => _api.post('/live/$id/token');
  Future<Map<String, dynamic>> messages(int id) => _api.get('/live/$id/messages');
  Future<Map<String, dynamic>> sendMessage(int id, String body) =>
      _api.post('/live/$id/messages', body: {'body': body});
  Future<Map<String, dynamic>> giftsCatalog() => _api.get('/gifts');
  Future<Map<String, dynamic>> sendGift(int liveId, int giftId, String idempotencyKey) =>
      _api.post('/live/$liveId/gifts', body: {'gift_id': giftId, 'idempotency_key': idempotencyKey});
  Future<Map<String, dynamic>> storiesRail() => _api.get('/stories/rail');
}
