# Localization (en / ne / hi)

- App UI strings: `mobile/lib/l10n/app_strings.dart` (hand-written
  maps, en fallback) so the scaffold compiles without codegen.
  Migrate to ARB + `flutter gen-l10n` with the SDK, keeping keys.
- Server content: `Accept-Language: en|ne|hi` header on every request
  (ApiClient interceptor); catalog names, templates and errors come
  back localized from Laravel `lang/{en,ne,hi}`.
- Locale choice: profile screen picker, persisted in secure storage,
  sent on device registration (`locale`) for future push language.
  Default: device locale if supported, else `default_locale` from
  `/app/config`.
- Fonts: bundle Inter + Playfair Display + Noto Sans Devanagari
  (ne/hi) as assets with licenses recorded; test Devanagari shaping
  and line height on real devices. Dates/numbers via `intl` with the
  active locale; currency NPR from paisa; timezone Asia/Kathmandu
  default, user timezone for slots (`?timezone=` on slots endpoint).
- Store listings localized en + ne (hi optional) — see checklist.
- QA: pseudo-localization pass, longest-string (ne) overflow check on
  every screen, RTL not required (all three locales are LTR).
