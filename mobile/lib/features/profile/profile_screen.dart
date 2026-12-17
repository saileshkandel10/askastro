import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/network/api_client.dart';
import '../../l10n/app_strings.dart';
import '../auth/auth.dart';

class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = AppStrings.of(context);
    final auth = ref.watch(authControllerProvider);
    final user = auth.user;
    if (user == null) {
      return Scaffold(
        appBar: AppBar(title: Text(s.t('profile'))),
        body: Center(
          child: FilledButton(
            onPressed: () => context.go('/login'),
            child: Text(s.t('login')),
          ),
        ),
      );
    }
    return Scaffold(
      appBar: AppBar(title: Text(s.t('profile'))),
      body: ListView(children: [
        ListTile(title: Text(user.name), subtitle: Text(user.email)),
        if (user.isAstrologer)
          const ListTile(
            title: Text('Astrologer account'),
            subtitle: Text(
                'Online status, earnings and consultation inbox screens: '
                'docs/mobile/screen-spec.md (API services included).'),
          ),
        ListTile(
          title: Text(s.t('language')),
          trailing: DropdownButton<String>(
            value: ref.watch(localeProvider).languageCode,
            items: const [
              DropdownMenuItem(value: 'en', child: Text('English')),
              DropdownMenuItem(value: 'ne', child: Text('नेपाली')),
              DropdownMenuItem(value: 'hi', child: Text('हिन्दी')),
            ],
            onChanged: (v) async {
              if (v == null) return;
              ref.read(localeProvider.notifier).state = Locale(v);
              await ref.read(tokenStorageProvider).writeLocale(v);
            },
          ),
        ),
        ListTile(
          title: Text(s.t('wallet')),
          onTap: () => context.go('/wallet'),
        ),
        ListTile(
          title: Text(s.t('logout')),
          onTap: () async {
            await ref.read(authControllerProvider.notifier).logout();
            if (context.mounted) context.go('/login');
          },
        ),
        ListTile(
          title: Text(s.t('deleteAccount'),
              style: const TextStyle(color: Colors.red)),
          onTap: () => _confirmDelete(context, ref),
        ),
      ]),
    );
  }

  Future<void> _confirmDelete(BuildContext context, WidgetRef ref) async {
    final controller = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(AppStrings.of(context).t('deleteAccount')),
        content: TextField(
          controller: controller,
          obscureText: true,
          decoration: InputDecoration(
              labelText: AppStrings.of(context).t('password')),
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('Cancel')),
          FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: Text(AppStrings.of(context).t('deleteAccount'))),
        ],
      ),
    );
    if (confirmed != true || !context.mounted) return;
    try {
      await ref
          .read(authControllerProvider.notifier)
          .deleteAccount(controller.text);
      if (context.mounted) context.go('/login');
    } on ApiException catch (e) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(e.message)));
      }
    }
  }
}
