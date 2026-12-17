# Mobile Architecture

## Decision: one role-aware app
Single Flutter app (`com.askastro.app`, TODO confirm) for customer +
astrologer; role from `GET /auth/me` (`roles[]`) switches tabs/actions
(astrologer: online status, consultation inbox, earnings, live host,
stories). Two flavors/apps would double store review, push certs and
release work for a marketplace where astrologers are also customers.
Revisit only if store policy or branding forces a split. Environments
(dev/staging/prod) via `--dart-define=API_BASE_URL=...` (+ flavor
entrypoints later if needed), not separate codebases.

## Layers (feature-first, no codegen)
```
mobile/lib/
  main.dart, app.dart            entry, MaterialApp.router, locale boot
  core/config                    dart-define config (API base, version)
  core/network                   Dio ApiClient: envelope unwrap,
                                 ApiException, bearer + Accept-Language
                                 + X-App-Version interceptors
  core/storage                   flutter_secure_storage: token,
                                 install device_id, locale
  core/theme                     brand navy/royal/gold/ivory
  core/router                    go_router shell (5 tabs) + detail routes
  l10n                           hand-written en/ne/hi AppStrings
  features/<feature>/            screen + repository/service per feature
```
State: Riverpod (`StateNotifierProvider` auth, `FutureProvider`
app-config, plain `Provider` repositories). No build_runner/codegen —
keeps the scaffold compilable as-is once an SDK exists. Screens use
`FutureBuilder` over repository calls; promote to `AsyncNotifier` per
feature when pagination/caching arrives.

## Rules inherited from the platform
- Money is integer paisa, server-calculated; app only formats
  (`formatPaisa`). Never send prices/balances/statuses the server
  should decide; idempotency keys on recharge/gifts/membership.
- No fabricated data: empty catalogs show empty states; AI replies are
  labelled AI; horoscope is editorial; panchang/kundli are calculated
  server-side and rendered as returned.
- Token in secure storage only; never logged; cleared on
  logout/logout-all/delete. 401 → clear token → login (wire the Dio
  error interceptor to the auth controller when building; currently
  boot-time `/auth/me` failure clears it).
- App start sequence: read locale → `GET /app/config` (force-update /
  maintenance gate) → boot auth (`/auth/me`) → `POST /devices`.
- Offline: no offline cache of private data (wallet/chat/birth
  profiles). Public catalog caching (astrologers/panchang) may be
  added with explicit staleness labels.

## Dependencies (pubspec)
flutter_riverpod, dio, flutter_secure_storage, go_router, intl.
Deliberately not yet added (need accounts/SDK): firebase_messaging
(push), agora_rtc_engine (RTC), webview_flutter (gateway checkout),
app_links (deep links), cached_network_image, permission_handler.
Add one at a time with platform config + device QA.
