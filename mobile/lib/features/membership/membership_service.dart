import '../../core/network/api_client.dart';

/// Memberships/coupons/referrals (Phase 10). No auto-renew charge;
/// purchase is wallet-ledger server-side. Store IAP policy: see
/// docs/mobile/store-release-checklist.md before selling in-app.
class MembershipService {
  MembershipService(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> plans() => _api.get('/membership/plans');
  Future<Map<String, dynamic>> mine() => _api.get('/membership');
  Future<Map<String, dynamic>> purchase(String planSlug, String idempotencyKey) =>
      _api.post('/membership/purchase',
          body: {'plan_slug': planSlug, 'idempotency_key': idempotencyKey});
  Future<Map<String, dynamic>> cancel(String uuid) =>
      _api.post('/membership/$uuid/cancel');
  Future<Map<String, dynamic>> referral() => _api.get('/referrals/mine');
}
