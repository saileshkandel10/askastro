import 'package:flutter/material.dart';

/// ASK ASTRO brand: navy #11152C, royal #292448, gold #C49A52 (accent
/// only), ivory #F6F1E8. Playfair/Inter/Noto Sans Devanagari are web
/// fonts; bundle them as assets before release (docs/mobile).
class AppTheme {
  static const navy = Color(0xFF11152C);
  static const royal = Color(0xFF292448);
  static const gold = Color(0xFFC49A52);
  static const ivory = Color(0xFFF6F1E8);

  static ThemeData light() {
    final scheme = ColorScheme.fromSeed(
      seedColor: navy,
      primary: navy,
      secondary: gold,
      surface: ivory,
    );
    return ThemeData(
      useMaterial3: true,
      colorScheme: scheme,
      scaffoldBackgroundColor: ivory,
      appBarTheme: const AppBarTheme(
        backgroundColor: navy,
        foregroundColor: ivory,
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(backgroundColor: navy),
      ),
    );
  }
}
