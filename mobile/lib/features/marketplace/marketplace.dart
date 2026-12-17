import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/network/api_client.dart';
import '../../l10n/app_strings.dart';
import '../auth/auth.dart';

class Astrologer {
  Astrologer(this.raw);
  final Map<String, dynamic> raw;
  String get slug => (raw['slug'] ?? '').toString();
  String get name => (raw['display_name'] ?? '').toString();
  String get headline => (raw['headline'] ?? '').toString();
  bool get online => raw['online_status'] == 'online';
  double get rating => (raw['rating_average'] as num? ?? 0).toDouble();
  int get ratingCount => (raw['rating_count'] as num? ?? 0).toInt();
  int? ratePaisa(String service) {
    final rates = raw['rates'];
    if (rates is Map && rates[service] is Map) {
      return ((rates[service] as Map)['rate_paisa'] as num?)?.toInt();
    }
    return null;
  }
  List<String> get specializations =>
      (raw['specializations'] as List<dynamic>? ?? [])
          .map((e) => (e as Map)['name'].toString()).toList();
}

class MarketplaceRepository {
  MarketplaceRepository(this._api);
  final ApiClient _api;

  Future<List<Astrologer>> list({String? q, bool onlineOnly = false, int page = 1}) async {
    final data = await _api.get('/astrologers', query: {
      if (q != null && q.isNotEmpty) 'q': q,
      if (onlineOnly) 'online': 1,
      'page': page,
      'per_page': 20,
    });
    return (data['astrologers'] as List<dynamic>? ?? [])
        .map((e) => Astrologer(e as Map<String, dynamic>)).toList();
  }

  Future<Map<String, dynamic>> detail(String slug) => _api.get('/astrologers/$slug');
  Future<void> toggleFavorite(String slug) => _api.post('/astrologers/$slug/favorite');
}

final marketplaceRepositoryProvider = Provider<MarketplaceRepository>(
    (ref) => MarketplaceRepository(ref.watch(apiClientProvider)));

class AstrologersScreen extends ConsumerStatefulWidget {
  const AstrologersScreen({super.key});
  @override
  ConsumerState<AstrologersScreen> createState() => _AstrologersScreenState();
}

class _AstrologersScreenState extends ConsumerState<AstrologersScreen> {
  final _search = TextEditingController();
  bool _onlineOnly = false;
  late Future<List<Astrologer>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<Astrologer>> _load() => ref
      .read(marketplaceRepositoryProvider)
      .list(q: _search.text.trim(), onlineOnly: _onlineOnly);

  void _reload() => setState(() => _future = _load());

  @override
  Widget build(BuildContext context) {
    final s = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(s.t('astrologers'))),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.all(16),
          child: Row(children: [
            Expanded(
              child: TextField(
                controller: _search,
                decoration: InputDecoration(
                  hintText: s.t('search'),
                  prefixIcon: const Icon(Icons.search),
                ),
                onSubmitted: (_) => _reload(),
              ),
            ),
            FilterChip(
              label: Text(s.t('online')),
              selected: _onlineOnly,
              onSelected: (v) { _onlineOnly = v; _reload(); },
            ),
          ]),
        ),
        Expanded(
          child: FutureBuilder<List<Astrologer>>(
            future: _future,
            builder: (context, snapshot) {
              if (snapshot.connectionState == ConnectionState.waiting) {
                return const Center(child: CircularProgressIndicator());
              }
              if (snapshot.hasError) {
                return _ErrorRetry(error: snapshot.error, onRetry: _reload);
              }
              final items = snapshot.data ?? [];
              if (items.isEmpty) return const Center(child: Text('—'));
              return ListView.builder(
                itemCount: items.length,
                itemBuilder: (context, i) {
                  final a = items[i];
                  final chat = a.ratePaisa('chat');
                  return ListTile(
                    leading: CircleAvatar(child: Text(a.name.isEmpty ? '?' : a.name[0])),
                    title: Text(a.name),
                    subtitle: Text([
                      if (a.headline.isNotEmpty) a.headline,
                      a.specializations.join(', '),
                      if (a.ratingCount > 0) '${a.rating.toStringAsFixed(1)} (${a.ratingCount})',
                    ].where((e) => e.isNotEmpty).join('\n')),
                    trailing: Column(mainAxisSize: MainAxisSize.min, children: [
                      Icon(Icons.circle, size: 10,
                          color: a.online ? Colors.green : Colors.grey),
                      if (chat != null)
                        Text('${formatPaisa(chat)}${s.t('perMinute')}'),
                    ]),
                    onTap: () => context.push('/astrologers/${a.slug}'),
                  );
                },
              );
            },
          ),
        ),
      ]),
    );
  }
}

class AstrologerDetailScreen extends ConsumerWidget {
  const AstrologerDetailScreen({super.key, required this.slug});
  final String slug;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(s.t('astrologers'))),
      body: FutureBuilder<Map<String, dynamic>>(
        future: ref.read(marketplaceRepositoryProvider).detail(slug),
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return _ErrorRetry(error: snapshot.error, onRetry: () {});
          }
          final data = snapshot.data!;
          final a = Astrologer(data['astrologer'] as Map<String, dynamic>);
          final reviews = data['reviews'] as List<dynamic>? ?? [];
          return ListView(padding: const EdgeInsets.all(16), children: [
            Text(a.name, style: Theme.of(context).textTheme.headlineSmall),
            if (a.headline.isNotEmpty) Text(a.headline),
            const SizedBox(height: 8),
            Text(a.specializations.join(', ')),
            const SizedBox(height: 16),
            for (final service in ['chat', 'audio', 'video'])
              if (a.ratePaisa(service) != null)
                ListTile(
                  title: Text(service),
                  trailing: Text('${formatPaisa(a.ratePaisa(service))}${s.t('perMinute')}'),
                ),
            // Consultation start needs the consultations screen + Agora
            // SDK (docs/mobile/screen-spec.md); no dead button is shown.
            const Divider(),
            for (final r in reviews)
              ListTile(
                title: Text((r as Map)['customer_name']?.toString() ?? ''),
                subtitle: Text((r['body'] ?? '').toString()),
                trailing: Text('${r['rating'] ?? ''}'),
              ),
          ]);
        },
      ),
    );
  }
}

class _ErrorRetry extends StatelessWidget {
  const _ErrorRetry({required this.error, required this.onRetry});
  final Object? error;
  final VoidCallback onRetry;
  @override
  Widget build(BuildContext context) {
    return Center(child: Column(mainAxisSize: MainAxisSize.min, children: [
      Text(error.toString()),
      TextButton(onPressed: onRetry, child: Text(AppStrings.of(context).t('retry'))),
    ]));
  }
}
