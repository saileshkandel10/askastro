import 'package:flutter/material.dart';

/// Hand-written en/ne/hi strings for the core screens (no codegen step
/// needed to compile). Migrate to ARB + gen-l10n when the SDK is
/// available; keep keys identical. Server content is localized via the
/// Accept-Language header.
class AppStrings {
  AppStrings(this.locale);
  final Locale locale;

  static AppStrings of(BuildContext context) =>
      Localizations.of<AppStrings>(context, AppStrings) ?? AppStrings(const Locale('en'));

  static const delegate = _AppStringsDelegate();
  static const supportedLocales = [Locale('en'), Locale('ne'), Locale('hi')];

  String t(String key) =>
      _values[locale.languageCode]?[key] ?? _values['en']?[key] ?? key;

  static const _values = <String, Map<String, String>>{
    'en': {
      'appName': 'ASK ASTRO', 'home': 'Home', 'astrologers': 'Astrologers',
      'wallet': 'Wallet', 'panchang': 'Panchang', 'profile': 'Profile',
      'login': 'Sign in', 'register': 'Create account', 'email': 'Email',
      'password': 'Password', 'name': 'Full name', 'logout': 'Sign out',
      'kundli': 'Kundli', 'balance': 'Available balance',
      'forceUpdate': 'Please update ASK ASTRO to continue.',
      'maintenance': 'ASK ASTRO is under maintenance.',
      'search': 'Search astrologers', 'online': 'Online',
      'perMinute': '/min', 'retry': 'Retry', 'loading': 'Loading…',
      'twoFactor': 'Two-factor code (if enabled)',
      'deleteAccount': 'Delete account', 'language': 'Language',
    },
    'ne': {
      'appName': 'ASK ASTRO', 'home': 'गृह', 'astrologers': 'ज्योतिषी',
      'wallet': 'वालेट', 'panchang': 'पञ्चाङ्ग', 'profile': 'प्रोफाइल',
      'login': 'साइन इन', 'register': 'खाता बनाउनुहोस्', 'email': 'इमेल',
      'password': 'पासवर्ड', 'name': 'पूरा नाम', 'logout': 'साइन आउट',
      'kundli': 'कुण्डली', 'balance': 'उपलब्ध ब्यालेन्स',
      'forceUpdate': 'जारी राख्न ASK ASTRO अपडेट गर्नुहोस्।',
      'maintenance': 'ASK ASTRO मर्मतमा छ।',
      'search': 'ज्योतिषी खोज्नुहोस्', 'online': 'अनलाइन',
      'perMinute': '/मिनेट', 'retry': 'फेरि प्रयास', 'loading': 'लोड हुँदैछ…',
      'twoFactor': 'दुई-चरण कोड (सक्रिय भए)',
      'deleteAccount': 'खाता मेटाउनुहोस्', 'language': 'भाषा',
    },
    'hi': {
      'appName': 'ASK ASTRO', 'home': 'होम', 'astrologers': 'ज्योतिषी',
      'wallet': 'वॉलेट', 'panchang': 'पंचांग', 'profile': 'प्रोफ़ाइल',
      'login': 'साइन इन', 'register': 'खाता बनाएँ', 'email': 'ईमेल',
      'password': 'पासवर्ड', 'name': 'पूरा नाम', 'logout': 'साइन आउट',
      'kundli': 'कुंडली', 'balance': 'उपलब्ध शेष',
      'forceUpdate': 'जारी रखने के लिए ASK ASTRO अपडेट करें।',
      'maintenance': 'ASK ASTRO रखरखाव में है।',
      'search': 'ज्योतिषी खोजें', 'online': 'ऑनलाइन',
      'perMinute': '/मिनट', 'retry': 'पुनः प्रयास', 'loading': 'लोड हो रहा है…',
      'twoFactor': 'दो-चरण कोड (यदि सक्षम हो)',
      'deleteAccount': 'खाता हटाएँ', 'language': 'भाषा',
    },
  };
}

class _AppStringsDelegate extends LocalizationsDelegate<AppStrings> {
  const _AppStringsDelegate();
  @override
  bool isSupported(Locale locale) =>
      AppStrings.supportedLocales.any((l) => l.languageCode == locale.languageCode);
  @override
  Future<AppStrings> load(Locale locale) async => AppStrings(locale);
  @override
  bool shouldReload(_AppStringsDelegate old) => false;
}
