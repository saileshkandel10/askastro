import '../../core/network/api_client.dart';

/// Support tickets (Phase 10). Internal notes never reach customers.
class SupportService {
  SupportService(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> tickets() => _api.get('/support/tickets');
  Future<Map<String, dynamic>> create(Map<String, dynamic> body) =>
      _api.post('/support/tickets', body: body);
  Future<Map<String, dynamic>> show(String uuid) => _api.get('/support/tickets/$uuid');
  Future<Map<String, dynamic>> reply(String uuid, String body) =>
      _api.post('/support/tickets/$uuid/reply', body: {'message': body});
  Future<Map<String, dynamic>> rate(String uuid, int rating) =>
      _api.post('/support/tickets/$uuid/rate', body: {'rating': rating});
}
