import '../../core/network/api_client.dart';

/// AI Astro (Phase 6). Server returns honest 503 when the provider is
/// unconfigured — surface that message, never fabricate a reply.
/// AI guidance must be labelled as AI in the UI.
class AiService {
  AiService(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> conversations() => _api.get('/ai/conversations');
  Future<Map<String, dynamic>> createConversation() => _api.post('/ai/conversations');
  Future<Map<String, dynamic>> show(String uuid) => _api.get('/ai/conversations/$uuid');
  Future<Map<String, dynamic>> send(String uuid, String message) =>
      _api.post('/ai/conversations/$uuid/messages', body: {'content': message});
  Future<Map<String, dynamic>> usage() => _api.get('/ai/usage');
  Future<Map<String, dynamic>> plans() => _api.get('/ai/plans');
}
