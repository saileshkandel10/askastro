# Phase 12 — Flutter Readiness (Mobile Backend + Unverified Scaffold)

Status: **backend complete and verified; Flutter app scaffold written
but UNVERIFIED** (2026-12-17). Baseline: 348 tests, commit `4b62d5c`.

## Flutter/Dart SDK: NOT available
`which flutter dart` empty; no SDK at `/opt/flutter`, `~/flutter`,
`/usr/lib/flutter`, `~/development/flutter`. Therefore **no
`flutter analyze`, no `flutter test`, no build, no store-ready claim.**
The scaffold under `mobile/` must be verified on a machine with the
SDK before any further claim (steps in `mobile/README.md`).

## Backend mobile completeness (verified)
API audit: 470 `/api/v1` routes (263 non-admin). Customer+astrologer
flows for profile, marketplace, wallet, consultations, astrology,
AI, live, gifts, stories, puja, shop, courses, orders, notifications,
support and membership already existed (Phases 1–11). Gaps filled:
- **Native devices**: `mobile_devices` table + `GET/POST/PUT/DELETE
  /api/v1/devices` (platform android/ios, FCM/APNs push token+provider,
  app/build version, OS, model, locale en/ne/hi, timezone,
  notifications_enabled). Upsert by install `device_id`; push token
  never echoed; token re-registration detaches it from other accounts;
  update/unregister own-only (404 otherwise). Push *sending* is not
  built — no FCM/APNs credentials exist (honest blocker).
- **App config/version**: `GET /api/v1/app/config` (+ `/app/version`
  alias), public and maintenance-bypassed: min/latest version per
  platform, `force_update`/`update_available` from `?platform&
  app_version`, store URL, maintenance state, feature flags evaluated
  for the optional bearer user, locales/currency/timezone, support,
  legal URLs. Settings `mobile.*` in Admin Settings (Phase12Seeder,
  idempotent, admin edits preserved).
- **Token lifecycle**: `POST /auth/token/refresh` rotates the Sanctum
  token (old dies, device row re-pointed); `POST /auth/logout-all`
  (password) revokes all tokens + native devices.
- **Account deletion** (store requirement): `DELETE /profile/account`
  (password + `confirm:DELETE`); PII anonymized, tokens/devices/
  addresses/birth profiles/profile/social deleted, status
  deactivated; financial/consultation rows retained against the
  anonymized user for legal/accounting duties; privileged accounts
  cannot self-delete.
- **Deep links**: `public/.well-known/apple-app-site-association` +
  `assetlinks.json` placeholders with TODO Team ID / Play signing
  fingerprint / package `com.askastro.app` — will not verify until
  real values exist. Scheme + route table in
  `docs/mobile/push-deeplinks.md`.

## Mobile package (`docs/mobile/`)
Architecture (one role-aware app decision), API contract verification
(endpoint inventory → screens, auth/token lifecycle, Reverb/Agora
notes, payment webview + store IAP policy risk), curated OpenAPI 3.1
core spec (`openapi.yaml`, 22 paths, YAML-validated), screen-by-screen
spec customer+astrologer, localization plan, push/deep-link plan,
store release checklist (metadata, privacy disclosures, signing,
screenshots, astrology/IAP review risks).

## Flutter scaffold (`mobile/`, UNVERIFIED)
pubspec (Riverpod/Dio/flutter_secure_storage/go_router/intl), app
entry, dart-define config, Dio envelope client, secure token storage,
brand theme, go_router shell, hand-written en/ne/hi strings, real
screens wired to the API: auth (login/register/MFA field/logout/
logout-all/delete), home with force-update/maintenance gate,
astrologer list/detail, wallet (balance/packages/recharge initiation),
panchang, birth-profile + kundli, profile + locale. Remaining
features have typed API service classes with payloads cross-checked
against controllers; no fake screens. Platform folders intentionally
absent (generate with SDK). ~1,600 lines Dart + 2 unit tests, none run.

## Verification
- Phase 12 tests: 12 (app config gate/settings/maintenance, device
  auth/validation/no-token-echo/upsert/own-only/token-move, refresh
  rotation, logout-all, account deletion + privileged block,
  well-known placeholders, seeder idempotency).
- Full suite: see commit report (SQLite + MySQL), `npm run build`,
  998 routes, i18n parity en/ne/hi.
- Vercel: see commit report (READY + health + `/api/v1/app/version`).

## Honest blockers
No Flutter SDK here (analyze/test/build/device QA all pending);
no Play/App Store accounts, signing keys, Team ID or Play fingerprint;
no FCM/APNs credentials or push sender; no Agora project (mobile RTC
untested, B-04); payment merchant credentials missing (B-02) and the
store IAP-vs-gateway decision unresolved; legal pages still drafts
(B-03) so privacy URL/deletion disclosures are not final; production
hosting still unchosen (B-01). The app is **not store-ready**.

## Run / test
```bash
php artisan migrate --seed
php artisan test tests/Feature/Phase12/Phase12Test.php
php artisan test
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php artisan test
npm run build
curl 'http://127.0.0.1:8000/api/v1/app/config?platform=android&app_version=1.0.0'
# On a machine WITH Flutter SDK:
cd mobile && flutter create . --org com.askastro --platforms=android,ios
flutter pub get && flutter analyze && flutter test
flutter run --dart-define=API_BASE_URL=https://your-domain.example/api/v1
```
