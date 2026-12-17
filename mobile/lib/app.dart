import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'core/router/app_router.dart';
import 'core/theme/app_theme.dart';
import 'features/auth/auth.dart';
import 'l10n/app_strings.dart';

class AskAstroApp extends ConsumerStatefulWidget {
  const AskAstroApp({super.key});
  @override
  ConsumerState<AskAstroApp> createState() => _AskAstroAppState();
}

class _AskAstroAppState extends ConsumerState<AskAstroApp> {
  @override
  void initState() {
    super.initState();
    Future.microtask(() async {
      final locale = await ref.read(tokenStorageProvider).readLocale();
      if (locale != null) {
        ref.read(localeProvider.notifier).state = Locale(locale);
      }
      await ref.read(authControllerProvider.notifier).boot();
    });
  }

  @override
  Widget build(BuildContext context) {
    final router = ref.watch(routerProvider);
    final locale = ref.watch(localeProvider);
    return MaterialApp.router(
      title: 'ASK ASTRO',
      theme: AppTheme.light(),
      locale: locale,
      supportedLocales: AppStrings.supportedLocales,
      localizationsDelegates: const [
        AppStrings.delegate,
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      routerConfig: router,
    );
  }
}
