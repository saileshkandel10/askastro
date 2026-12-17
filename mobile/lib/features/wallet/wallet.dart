import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/network/api_client.dart';
import '../../l10n/app_strings.dart';
import '../auth/auth.dart';

class WalletRepository {
  WalletRepository(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> wallet() => _api.get('/wallet');
  Future<Map<String, dynamic>> transactions({int page = 1}) =>
      _api.get('/wallet/transactions', query: {'page': page, 'per_page': 20});
  Future<Map<String, dynamic>> recharge({
    required String provider,
    required int coinPackageId,
    required String idempotencyKey,
  }) =>
      _api.post('/wallet/recharge', body: {
        'provider': provider,
        'coin_package_id': coinPackageId,
        'idempotency_key': idempotencyKey,
      });
  Future<Map<String, dynamic>> payment(String uuid) =>
      _api.get('/wallet/payments/$uuid');
}

final walletRepositoryProvider =
    Provider<WalletRepository>((ref) => WalletRepository(ref.watch(apiClientProvider)));

class WalletScreen extends ConsumerStatefulWidget {
  const WalletScreen({super.key});
  @override
  ConsumerState<WalletScreen> createState() => _WalletScreenState();
}

class _WalletScreenState extends ConsumerState<WalletScreen> {
  late Future<Map<String, dynamic>> _future;
  String? _notice;

  @override
  void initState() {
    super.initState();
    _future = ref.read(walletRepositoryProvider).wallet();
  }

  void _reload() =>
      setState(() => _future = ref.read(walletRepositoryProvider).wallet());

  Future<void> _recharge(Map<String, dynamic> package) async {
    // Provider choice is simplified to the first configured provider
    // returned by the API; gateway completion happens in a webview /
    // external browser once merchant credentials exist. The app never
    // marks a payment successful itself — it polls /wallet/payments.
    try {
      final data = await ref.read(walletRepositoryProvider).recharge(
            provider: 'esewa',
            coinPackageId: (package['id'] as num).toInt(),
            idempotencyKey:
                'mobile-${DateTime.now().microsecondsSinceEpoch}',
          );
      final payment = data['payment'] as Map<String, dynamic>?;
      setState(() => _notice =
          'Payment ${payment?['uuid']} status: ${payment?['status']}. '
          'Complete it with the provider, then pull to refresh.');
    } on ApiException catch (e) {
      setState(() => _notice = e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(s.t('wallet'))),
      body: RefreshIndicator(
        onRefresh: () async => _reload(),
        child: FutureBuilder<Map<String, dynamic>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState == ConnectionState.waiting) {
              return const Center(child: CircularProgressIndicator());
            }
            if (snapshot.hasError) {
              return ListView(children: [
                Padding(padding: const EdgeInsets.all(24),
                    child: Text(snapshot.error.toString())),
              ]);
            }
            final data = snapshot.data!;
            final wallet = data['wallet'] as Map<String, dynamic>? ?? {};
            final packages = data['packages'] as List<dynamic>? ?? [];
            return ListView(padding: const EdgeInsets.all(16), children: [
              Text(s.t('balance')),
              Text(formatPaisa(wallet['available_paisa'],
                      currency: (wallet['currency'] ?? 'NPR').toString()),
                  style: Theme.of(context).textTheme.headlineMedium),
              Text('Coins: ${wallet['coin_balance'] ?? 0} · '
                  'Promo: ${formatPaisa(wallet['promo_paisa'])}'),
              if (_notice != null)
                Padding(padding: const EdgeInsets.symmetric(vertical: 12),
                    child: Text(_notice!)),
              const Divider(),
              for (final p in packages)
                ListTile(
                  title: Text((p as Map)['name'].toString()),
                  subtitle: Text('${p['coins']} coins'
                      '${(p['bonus_coins'] as num? ?? 0) > 0 ? ' + ${p['bonus_coins']} bonus' : ''}'),
                  trailing: FilledButton(
                    onPressed: () => _recharge(p as Map<String, dynamic>),
                    child: Text(formatPaisa(p['price_paisa'])),
                  ),
                ),
            ]);
          },
        ),
      ),
    );
  }
}
