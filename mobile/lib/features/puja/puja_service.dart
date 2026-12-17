import '../../core/network/api_client.dart';

/// e-Puja (Phase 7): catalog, booking, wallet-hold payment, confirm/dispute.
class PujaService {
  PujaService(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> categories() => _api.get('/puja/categories');
  Future<Map<String, dynamic>> services({String? category}) =>
      _api.get('/puja/services', query: {if (category != null) 'category': category});
  Future<Map<String, dynamic>> service(String slug) => _api.get('/puja/services/$slug');
  Future<Map<String, dynamic>> bookings() => _api.get('/puja/bookings');
  Future<Map<String, dynamic>> createBooking(Map<String, dynamic> body) =>
      _api.post('/puja/bookings', body: body);
  Future<Map<String, dynamic>> pay(String uuid) => _api.post('/puja/bookings/$uuid/pay');
  Future<Map<String, dynamic>> confirm(String uuid) =>
      _api.post('/puja/bookings/$uuid/confirm');
  Future<Map<String, dynamic>> cancel(String uuid) =>
      _api.post('/puja/bookings/$uuid/cancel');
  Future<Map<String, dynamic>> dispute(String uuid, String reason) =>
      _api.post('/puja/bookings/$uuid/dispute', body: {'reason': reason});
}
