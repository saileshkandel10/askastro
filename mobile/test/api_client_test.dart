import 'package:ask_astro/core/network/api_client.dart';
import 'package:ask_astro/l10n/app_strings.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('formatPaisa renders NPR from integer paisa', () {
    expect(formatPaisa(2000), 'NPR 20');
    expect(formatPaisa(2050), 'NPR 20.50');
    expect(formatPaisa(null), 'NPR 0');
  });

  test('strings fall back to English and localize core keys', () {
    expect(AppStrings(const Locale('ne')).t('wallet'), 'वालेट');
    expect(AppStrings(const Locale('hi')).t('panchang'), 'पंचांग');
    expect(AppStrings(const Locale('fr')).t('wallet'), 'Wallet');
  });
}
