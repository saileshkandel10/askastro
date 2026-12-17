import 'dart:io' show Platform;

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/config/app_config.dart';
import '../../core/network/api_client.dart';
import '../../core/storage/token_storage.dart';
import '../../l10n/app_strings.dart';

class AppUser {
  AppUser(this.raw);
  final Map<String, dynamic> raw;
  String get name => (raw['name'] ?? '').toString();
  String get email => (raw['email'] ?? '').toString();
  List<String> get roles =>
      (raw['roles'] as List<dynamic>? ?? []).map((e) => e.toString()).toList();
  bool get isAstrologer => roles.contains('astrologer');
}

final tokenStorageProvider = Provider<TokenStorage>((_) => TokenStorage());
final localeProvider = StateProvider<Locale>((_) => const Locale('en'));
final apiClientProvider = Provider<ApiClient>((ref) => ApiClient(
      ref.watch(tokenStorageProvider),
      locale: () => ref.read(localeProvider).languageCode,
    ));

class AuthState {
  const AuthState({this.user, this.booted = false});
  final AppUser? user;
  final bool booted;
  bool get signedIn => user != null;
}

class AuthController extends StateNotifier<AuthState> {
  AuthController(this._api, this._tokens) : super(const AuthState());
  final ApiClient _api;
  final TokenStorage _tokens;

  Future<void> boot() async {
    final locale = await _tokens.readLocale();
    if (locale != null) {
      // Locale applied by the widget layer reading localeProvider.
    }
    final token = await _tokens.readToken();
    if (token == null) {
      state = const AuthState(booted: true);
      return;
    }
    try {
      final data = await _api.get('/auth/me');
      state = AuthState(user: AppUser(data['user'] as Map<String, dynamic>), booted: true);
    } on ApiException {
      await _tokens.clearToken();
      state = const AuthState(booted: true);
    }
  }

  Future<void> login(String email, String password, {String? twoFactorCode}) async {
    final data = await _api.post('/auth/login', body: {
      'email': email,
      'password': password,
      'device_name': Platform.isIOS ? 'ios' : 'android',
      if (twoFactorCode != null && twoFactorCode.isNotEmpty)
        'two_factor_code': twoFactorCode,
    });
    await _tokens.writeToken(data['token'].toString());
    state = AuthState(user: AppUser(data['user'] as Map<String, dynamic>), booted: true);
    await registerDevice();
  }

  Future<void> register(String name, String email, String password) async {
    final data = await _api.post('/auth/register', body: {
      'name': name,
      'email': email,
      'password': password,
      'password_confirmation': password,
      'device_name': Platform.isIOS ? 'ios' : 'android',
    });
    await _tokens.writeToken(data['token'].toString());
    state = AuthState(user: AppUser(data['user'] as Map<String, dynamic>), booted: true);
    await registerDevice();
  }

  /// POST /devices — push_token stays null until FCM/APNs is wired
  /// (firebase_messaging + store accounts; docs/mobile/push-deeplinks.md).
  Future<void> registerDevice({String? pushToken, String? locale}) async {
    try {
      await _api.post('/devices', body: {
        'device_id': await _tokens.deviceId(),
        'platform': Platform.isIOS ? 'ios' : 'android',
        'push_token': pushToken,
        'push_provider': pushToken == null ? null : (Platform.isIOS ? 'apns' : 'fcm'),
        'app_version': AppConfig.appVersion,
        'os_version': Platform.operatingSystemVersion,
        'locale': locale ?? 'en',
      });
    } on ApiException {
      // Device registration must never block sign-in; retried next launch.
    }
  }

  Future<void> logout() async {
    try {
      await _api.delete('/devices/${await _tokens.deviceId()}');
      await _api.post('/auth/logout');
    } on ApiException {
      // Token is cleared locally regardless.
    }
    await _tokens.clearToken();
    state = const AuthState(booted: true);
  }

  Future<void> logoutAll(String password) async {
    await _api.post('/auth/logout-all', body: {'password': password});
    await _tokens.clearToken();
    state = const AuthState(booted: true);
  }

  Future<void> deleteAccount(String password) async {
    await _api.delete('/profile/account',
        body: {'password': password, 'confirm': 'DELETE'});
    await _tokens.clearToken();
    state = const AuthState(booted: true);
  }
}

final authControllerProvider =
    StateNotifierProvider<AuthController, AuthState>((ref) => AuthController(
          ref.watch(apiClientProvider),
          ref.watch(tokenStorageProvider),
        ));

/// Public bootstrap config: version gate / maintenance / feature flags.
final appConfigProvider = FutureProvider<Map<String, dynamic>>((ref) {
  return ref.watch(apiClientProvider).get('/app/config', query: {
    'platform': Platform.isIOS ? 'ios' : 'android',
    'app_version': AppConfig.appVersion,
  });
});

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});
  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _code = TextEditingController();
  String? _error;
  bool _busy = false;

  Future<void> _submit() async {
    setState(() { _busy = true; _error = null; });
    try {
      await ref.read(authControllerProvider.notifier).login(
            _email.text.trim(), _password.text,
            twoFactorCode: _code.text.trim(),
          );
      if (mounted) context.go('/');
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(s.t('appName'))),
      body: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(children: [
          TextField(controller: _email, keyboardType: TextInputType.emailAddress,
              decoration: InputDecoration(labelText: s.t('email'))),
          TextField(controller: _password, obscureText: true,
              decoration: InputDecoration(labelText: s.t('password'))),
          TextField(controller: _code, keyboardType: TextInputType.number,
              decoration: InputDecoration(labelText: s.t('twoFactor'))),
          if (_error != null)
            Padding(padding: const EdgeInsets.only(top: 12),
                child: Text(_error!, style: const TextStyle(color: Colors.red))),
          const SizedBox(height: 24),
          FilledButton(onPressed: _busy ? null : _submit, child: Text(s.t('login'))),
          TextButton(
            onPressed: () => context.go('/register'),
            child: Text(s.t('register')),
          ),
        ]),
      ),
    );
  }
}

class RegisterScreen extends ConsumerStatefulWidget {
  const RegisterScreen({super.key});
  @override
  ConsumerState<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends ConsumerState<RegisterScreen> {
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  String? _error;
  bool _busy = false;

  Future<void> _submit() async {
    setState(() { _busy = true; _error = null; });
    try {
      await ref.read(authControllerProvider.notifier)
          .register(_name.text.trim(), _email.text.trim(), _password.text);
      if (mounted) context.go('/');
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(s.t('register'))),
      body: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(children: [
          TextField(controller: _name,
              decoration: InputDecoration(labelText: s.t('name'))),
          TextField(controller: _email, keyboardType: TextInputType.emailAddress,
              decoration: InputDecoration(labelText: s.t('email'))),
          TextField(controller: _password, obscureText: true,
              decoration: InputDecoration(labelText: s.t('password'))),
          if (_error != null)
            Padding(padding: const EdgeInsets.only(top: 12),
                child: Text(_error!, style: const TextStyle(color: Colors.red))),
          const SizedBox(height: 24),
          FilledButton(onPressed: _busy ? null : _submit, child: Text(s.t('register'))),
          TextButton(onPressed: () => context.go('/login'), child: Text(s.t('login'))),
        ]),
      ),
    );
  }
}
