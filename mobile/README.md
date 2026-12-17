# ASK ASTRO Mobile (Flutter) — UNVERIFIED SCAFFOLD

**Status: written without a Flutter/Dart SDK in the build environment.
`flutter analyze` and `flutter test` have NOT been run. Do not ship,
do not claim store-ready.** See `../docs/PHASE_12.md` and
`../docs/mobile/` for architecture, API contract, and release checklist.

Single role-aware app (customer + astrologer). Platform folders
(`android/`, `ios/`) are intentionally absent: generate them with the
SDK so they match the installed Flutter version, then apply the
signing/deep-link/push configuration in `docs/mobile/`.

## First run (developer machine with Flutter SDK)

```bash
cd mobile
flutter create . --org com.askastro --project-name ask_astro --platforms=android,ios
# flutter create may overwrite pubspec/lib — restore from git if it does:
#   git checkout -- pubspec.yaml lib test
flutter pub get
flutter analyze
flutter test
flutter run --dart-define=API_BASE_URL=https://your-domain.example/api/v1
```

`API_BASE_URL` defaults to `http://10.0.2.2:8000/api/v1` (Android
emulator → host Laravel dev server). iOS simulator: use
`http://127.0.0.1:8000/api/v1`.

## Implemented against the real API
Auth (login/register/MFA code field/logout/logout-all/delete account),
app-config version gate + maintenance, home, astrologer marketplace
(search/detail/favorite), wallet (balance/packages/transactions/
recharge initiation + payment status), panchang, birth profiles +
kundli generation, profile + locale (en/ne/hi), device registration
service. Remaining features (consultations, AI, live, puja, shop,
courses, support, membership, notifications) have typed API service
classes under `lib/features/*/…_service.dart`; their screens are
specified in `docs/mobile/screen-spec.md` and not yet built — no fake
screens are included.
