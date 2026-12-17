import '../../core/network/api_client.dart';

/// Consultations API (Phase 4). RTC join needs agora_rtc_engine +
/// Agora credentials; token endpoint is server-issued, short-lived.
/// Screens: docs/mobile/screen-spec.md.
class ConsultationsService {
  ConsultationsService(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> list({int page = 1}) =>
      _api.get('/consultations', query: {'page': page});
  Future<Map<String, dynamic>> astrologerInbox({int page = 1}) =>
      _api.get('/astrologer/consultations', query: {'page': page});
  Future<Map<String, dynamic>> create(Map<String, dynamic> body) =>
      _api.post('/consultations', body: body);
  Future<Map<String, dynamic>> show(String uuid) => _api.get('/consultations/$uuid');
  Future<Map<String, dynamic>> state(String uuid) =>
      _api.get('/consultations/$uuid/state');
  Future<Map<String, dynamic>> accept(String uuid) =>
      _api.post('/consultations/$uuid/accept');
  Future<Map<String, dynamic>> reject(String uuid) =>
      _api.post('/consultations/$uuid/reject');
  Future<Map<String, dynamic>> cancel(String uuid) =>
      _api.post('/consultations/$uuid/cancel');
  Future<Map<String, dynamic>> connect(String uuid) =>
      _api.post('/consultations/$uuid/connect');
  Future<Map<String, dynamic>> end(String uuid) => _api.post('/consultations/$uuid/end');
  Future<Map<String, dynamic>> heartbeat(String uuid) =>
      _api.post('/consultations/$uuid/heartbeat');
  Future<Map<String, dynamic>> rtcToken(String uuid) =>
      _api.post('/consultations/$uuid/rtc-token');
  Future<Map<String, dynamic>> messages(String uuid) =>
      _api.get('/consultations/$uuid/messages');
  Future<Map<String, dynamic>> sendMessage(String uuid, String body) =>
      _api.post('/consultations/$uuid/messages', body: {'body': body});
  Future<Map<String, dynamic>> review(String uuid, int rating, String? body) =>
      _api.post('/consultations/$uuid/review',
          body: {'rating': rating, if (body != null) 'body': body});
  Future<Map<String, dynamic>> setOnlineStatus(bool online) =>
      _api.post('/astrologer/online-status', body: {'online_status': online ? 'online' : 'offline'});
  Future<Map<String, dynamic>> earnings() => _api.get('/astrologer/earnings');
}
