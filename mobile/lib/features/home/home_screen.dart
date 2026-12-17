import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/network/api_client.dart';
import '../../core/theme/app_theme.dart';
import '../../l10n/app_strings.dart';
import '../astrology/astrology.dart';
import '../auth/auth.dart';
import '../marketplace/marketplace.dart';

/// Home: app-config gate (force update / maintenance) first, then
/// today's panchang summary and online astrologers from the real API.
class HomeScreen extends ConsumerWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = AppStrings.of(context);
    final config = ref.watch(appConfigProvider);
    return Scaffold(
      appBar: AppBar(title: Text(s.t('appName'))),
      body: config.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => Center(child: Text(e.toString())),
        data: (data) {
          final version = data['version'] as Map<String, dynamic>? ?? {};
          final maintenance = data['maintenance'] as Map<String, dynamic>? ?? {};
          if (version['force_update'] == true) {
            return _Gate(message: (version['message'] as String?)?.isNotEmpty == true
                ? version['message'].toString()
                : s.t('forceUpdate'));
          }
          if (maintenance['enabled'] == true) {
            return _Gate(message: (maintenance['message'] as String?)?.isNotEmpty == true
                ? maintenance['message'].toString()
                : s.t('maintenance'));
          }
          return ListView(padding: const EdgeInsets.all(16), children: [
            Card(
              color: AppTheme.navy,
              child: ListTile(
                title: Text(s.t('panchang'),
                    style: const TextStyle(color: AppTheme.ivory)),
                trailing: const Icon(Icons.arrow_forward, color: AppTheme.gold),
                onTap: () => context.go('/panchang'),
              ),
            ),
            Card(
              child: ListTile(
                title: Text(s.t('kundli')),
                trailing: const Icon(Icons.arrow_forward),
                onTap: () => context.push('/kundli'),
              ),
            ),
            const SizedBox(height: 16),
            Text(s.t('astrologers'),
                style: Theme.of(context).textTheme.titleMedium),
            FutureBuilder<List<Astrologer>>(
              future: ref.read(marketplaceRepositoryProvider)
                  .list(onlineOnly: true),
              builder: (context, snapshot) {
                if (snapshot.connectionState == ConnectionState.waiting) {
                  return const Padding(
                      padding: EdgeInsets.all(16),
                      child: CircularProgressIndicator());
                }
                if (snapshot.hasError) return Text(snapshot.error.toString());
                final items = (snapshot.data ?? []).take(5);
                return Column(children: [
                  for (final a in items)
                    ListTile(
                      title: Text(a.name),
                      subtitle: Text(a.specializations.join(', ')),
                      trailing: a.ratePaisa('chat') == null
                          ? null
                          : Text('${formatPaisa(a.ratePaisa('chat'))}${s.t('perMinute')}'),
                      onTap: () => context.push('/astrologers/${a.slug}'),
                    ),
                ]);
              },
            ),
            FutureBuilder<Map<String, dynamic>>(
              future: ref.read(astrologyRepositoryProvider).panchang(),
              builder: (context, snapshot) {
                if (!snapshot.hasData) return const SizedBox.shrink();
                final d = snapshot.data!;
                return Card(
                  child: ListTile(
                    title: Text(s.t('panchang')),
                    subtitle: Text(d.entries
                        .take(4)
                        .map((e) => '${e.key}: ${e.value}')
                        .join('\n')),
                  ),
                );
              },
            ),
          ]);
        },
      ),
    );
  }
}

class _Gate extends StatelessWidget {
  const _Gate({required this.message});
  final String message;
  @override
  Widget build(BuildContext context) => Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Text(message, textAlign: TextAlign.center),
        ),
      );
}
