import '../../core/network/api_client.dart';

/// AstroShop (Phase 8). Guest cart uses X-Cart-Token on web; signed-in
/// app users use their account cart. Checkout captures via wallet /
/// gateway / COD server-side — never trust client totals.
class ShopService {
  ShopService(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> categories() => _api.get('/shop/categories');
  Future<Map<String, dynamic>> products({String? q, int page = 1}) =>
      _api.get('/shop/products', query: {if (q != null) 'q': q, 'page': page});
  Future<Map<String, dynamic>> product(String slug) => _api.get('/shop/products/$slug');
  Future<Map<String, dynamic>> cart() => _api.get('/shop/cart');
  Future<Map<String, dynamic>> addToCart(int variantId, int quantity) =>
      _api.post('/shop/cart/items', body: {'variant_id': variantId, 'quantity': quantity});
  Future<Map<String, dynamic>> checkout(Map<String, dynamic> body) =>
      _api.post('/shop/checkout', body: body);
  Future<Map<String, dynamic>> orders() => _api.get('/shop/orders');
  Future<Map<String, dynamic>> order(String uuid) => _api.get('/shop/orders/$uuid');
  Future<Map<String, dynamic>> wishlist() => _api.get('/shop/wishlist');
}
