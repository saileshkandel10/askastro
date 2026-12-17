import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/astrology/astrology.dart';
import '../../features/auth/auth.dart';
import '../../features/home/home_screen.dart';
import '../../features/marketplace/marketplace.dart';
import '../../features/profile/profile_screen.dart';
import '../../features/wallet/wallet.dart';
import '../../l10n/app_strings.dart';

final routerProvider = Provider<GoRouter>((ref) {
  final auth = ref.watch(authControllerProvider);
  return GoRouter(
    initialLocation: '/',
    redirect: (context, state) {
      if (!auth.booted) return null;
      final onAuthPage =
          state.matchedLocation == '/login' || state.matchedLocation == '/register';
      // Guests may browse home/marketplace/panchang; account tabs
      // prompt sign-in themselves.
      if (auth.signedIn && onAuthPage) return '/';
      return null;
    },
    routes: [
      GoRoute(path: '/login', builder: (_, __) => const LoginScreen()),
      GoRoute(path: '/register', builder: (_, __) => const RegisterScreen()),
      GoRoute(
        path: '/astrologers/:slug',
        builder: (_, state) =>
            AstrologerDetailScreen(slug: state.pathParameters['slug']!),
      ),
      GoRoute(path: '/kundli', builder: (_, __) => const KundliScreen()),
      ShellRoute(
        builder: (context, state, child) => _Shell(child: child),
        routes: [
          GoRoute(path: '/', builder: (_, __) => const HomeScreen()),
          GoRoute(
              path: '/astrologers',
              builder: (_, __) => const AstrologersScreen()),
          GoRoute(path: '/wallet', builder: (_, __) => const WalletScreen()),
          GoRoute(
              path: '/panchang', builder: (_, __) => const PanchangScreen()),
          GoRoute(
              path: '/profile', builder: (_, __) => const ProfileScreen()),
        ],
      ),
    ],
  );
});

class _Shell extends ConsumerWidget {
  const _Shell({required this.child});
  final Widget child;

  static const _paths = ['/', '/astrologers', '/wallet', '/panchang', '/profile'];

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = AppStrings.of(context);
    final location = GoRouterState.of(context).matchedLocation;
    final index = _paths.indexWhere((p) => p == location);
    return Scaffold(
      body: child,
      bottomNavigationBar: NavigationBar(
        selectedIndex: index < 0 ? 0 : index,
        onDestinationSelected: (i) => context.go(_paths[i]),
        destinations: [
          NavigationDestination(icon: const Icon(Icons.home), label: s.t('home')),
          NavigationDestination(
              icon: const Icon(Icons.people), label: s.t('astrologers')),
          NavigationDestination(
              icon: const Icon(Icons.account_balance_wallet),
              label: s.t('wallet')),
          NavigationDestination(
              icon: const Icon(Icons.calendar_month), label: s.t('panchang')),
          NavigationDestination(
              icon: const Icon(Icons.person), label: s.t('profile')),
        ],
      ),
    );
  }
}
