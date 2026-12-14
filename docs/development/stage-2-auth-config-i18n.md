# Stage 2 — Auth + Configuration + i18n Backend

Date: 2026-12-14 · Builds on Stage 1 foundation (roles/permissions/settings/flags/templates).
Admin CRUD UI and profile UI polish are Stage 3; this stage provides the backend
endpoints/services plus functional Inertia pages for auth flows, profile and devices.

## Auth behaviour

- Registration respects `registration.enabled` (web: notice instead of form + redirect
  with localized error; API: 403 `registration_disabled`). Register links/CTAs hide when
  disabled. Web form requires the terms checkbox; terms+privacy consent rows are recorded
  (version `config('askastro.consent_version')`). API clients may send `terms: true` to
  record consent. Welcome notification (mail+database, template-driven) and verification
  mail are sent on registration. New migration: `notifications` table.
- Suspended/deactivated users cannot log in (web or API, localized error).
  `last_login_at` updates on web/API/OTP/social login and registration.
- Post-login redirect by permission/role: `dashboard.admin.view` → `/admin`,
  astrologer → `/astrologer/dashboard`, else `/dashboard`. Admin area (web+API) is now
  permission-based (`permission:dashboard.admin.view` gate + per-route permissions), so
  finance/support/content staff can enter within their matrix scope.
- Forgot/reset password: Laravel broker, Inertia pages, template-driven localized mail
  (`ResetPasswordNotification`), API endpoints, `throttle:password-reset` (5/min per
  email+IP), no account enumeration, API tokens revoked on API reset.
- Email verification: signed routes (`verification.verify` web, API twin), notice page,
  resend throttled 6/min. Enforcement only when flag `email_verification_required` is on
  (`email.verified` middleware: web redirect to notice, API 403 `email_unverified`;
  verification/logout/locale/`auth/me` exempt). Default off.

## Devices / sessions / tokens

`DeviceTrackingService` records `user_devices` on web login/register (session id stored
in session as `device_id`) and API login/register/OTP (Sanctum token id), with simple UA
parsing (device name/type/platform/browser), IP, `last_seen_at`. `TouchDevice` middleware
refreshes `last_seen_at` at most every 5 minutes and logs out revoked web sessions on
their next request (works for any session driver; sessions-table row also deleted).
Revoking an API device deletes its token. Logout-other-devices requires password
confirmation and also revokes legacy tokens without device rows.

Web: `GET /profile/devices` (`profile.devices`), `DELETE /profile/devices/{device}`,
`POST /profile/devices/logout-others`, `DELETE /profile/tokens/{token}`.
API: `GET/DELETE /api/v1/auth/devices[/{device}]`, `DELETE /api/v1/auth/tokens/{token}`,
`POST /api/v1/auth/logout-other-devices`.

Device prop shape: `{id, device_name, device_type, platform, browser, ip_address,
is_api_token, is_current, last_seen_at, created_at}`. API devices response also includes
`tokens: [{id, name, last_used_at, created_at, is_current}]`.

## OTP architecture (no fake OTP)

Contract `App\Modules\Identity\Contracts\OtpProvider::send(phone, code, purpose, locale)`.
`OtpService` is available only when flag `otp_login` is on AND setting `otp.enabled` is
true AND a provider resolves: either a real provider bound in the container, or
`otp.provider` naming a class in `config('askastro.otp_providers')` with encrypted
`otp.api_key` set (built with `apiKey`/`senderId` constructor args). Unknown provider
class or missing key → `NullOtpProvider` → endpoints return 503
(`feature_unavailable` API / localized 503 page web). Codes: 6-digit, hashed at rest,
expiry `otp.expiry_minutes` (5), attempts `otp.max_attempts` (5), 60s resend cooldown,
purpose checked; code never returned or logged; delivery failure deletes the challenge.
Endpoints: `POST /api/v1/auth/otp/request|verify`, web `GET /login/otp`,
`POST /login/otp/request|verify` (verify also serves signed-in phone verification).
Login-purpose verify issues a Sanctum token (API) / web session; unknown phone → 422.
Integration point for a real SMS gateway: implement the contract, register the class in
`config/askastro.php` `otp_providers`, set `otp.provider`/`otp.api_key`/`otp.enabled`,
enable the flag. Use the `otp_code` notification templates for message text.

## Social login architecture (no fake buttons)

Contract `SocialProvider` (`redirectUrl`, `userFromCallback`). A provider (google,
facebook in `config('askastro.social.providers')`) is configured only when flag
`social_login` is on AND an adapter class is set AND client id/secret exist (env
`GOOGLE_CLIENT_ID/SECRET` etc. via `config/services.php`, or encrypted settings
`social.{provider}_client_id/_client_secret`). Otherwise routes
`GET /auth/social/{provider}/redirect|callback` return 503 and the login page receives
`socialProviders: []` (no buttons). `SocialLoginService::linkOrCreateUser` links by
social account → matching email → new customer (random password; email verified only if
provider asserts it); tokens stored encrypted in `social_accounts`. Socialite is not
installed; an adapter can wrap it later.

## Profile backend

Web `profile.*` and API `/api/v1/profile...`: show/update (name, phone, locale,
timezone, country, profile fields), avatar upload (image-validated, public disk, old
file cleaned), change password (current-password check), addresses CRUD (own only via
`UserAddressPolicy`, default handling incl. promotion on delete), consents list/update
(append-only history, latest per type is current).
Profile prop shape: `ProfileResource` (id/name/email/phone/verified timestamps/locale/
status/avatar_url/roles/permissions/last_login_at/profile{...}); addresses are
`UserAddressResource[]`; consents `[{consent_type, granted, version, granted_at,
revoked_at}]`; web profile page also gets active `countries` for selects.

## Configuration center backend

- `GET /admin/settings` + `GET /api/v1/admin/settings`: flat `settings` (non-encrypted,
  backwards compatible), `groupedSettings`/`grouped_settings` (group → items
  `{key, value, type, label, description, is_public, is_encrypted, sort_order}`,
  encrypted values masked `null`), `settingGroups`/`setting_groups` metadata.
  Web page also keeps legacy `editableKeys` for the current simple form (Stage 3 UI
  should build on groupedSettings).
- Update `PUT|POST /admin/settings` and `/api/v1/admin/settings` (POST for multipart
  logo/favicon): editable keys are exactly the seeded setting rows; values validated and
  coerced per stored type (boolean/integer/decimal/json/image/file/string/text) plus
  key-specific rules (locale, currency, timezone, commission 0–100, URLs, hex colours,
  SMTP/OTP ranges, default role). Encrypted fields write-only (blank = keep). Image/file
  uploads stored on public disk under `settings/{group}/`, old file deleted, setting
  value = path; empty string clears. Every change audit-logged (encrypted redacted),
  cache invalidated. Response includes `changed_keys` (API).
- Maintenance mode middleware (`maintenance.enabled`/`.message`): public/guest/customer
  web routes → localized 503 Inertia `Maintenance` page; API → 503 `maintenance`
  envelope. Bypass: admin/super-admin and `dashboard.admin.view` staff, login/logout,
  password reset, email verification, locale, offline, manifest, health.
- Shared Inertia props: `platform` (flat public settings, BC), `platformSettings`
  (structured name/tagline/logo_url/favicon_url/default locale+currency/timezone/
  date+time format/contact/social — only configured links — registration_enabled/
  maintenance/pwa), `socialProviders`, `features`
  (`otp_login_available`, `social_login`, `email_verification_required`),
  `auth.user` extended (phone/avatar_url/status/email_verified/permissions).
  Layout uses logo/brand, footer contact/social (configured only), register links hide
  when disabled; blade title/favicon/theme-color/description from settings; html lang
  from locale.
- PWA manifest is now dynamic: `GET /manifest.webmanifest` from `pwa.*` settings +
  logo (static `public/manifest.webmanifest` removed; service worker precache URL
  unchanged).
- Settings-driven mail (`AppServiceProvider::applySettingsDrivenMailConfig`, boot):
  from name/address apply only when `email.from_address` is a valid email; SMTP applies
  only when `email.mailer = smtp` and host set (encrypted password decrypted server-side
  only). Otherwise `.env` mailer untouched (log local / array tests). Admin edits apply
  from the next request. Platform timezone setting also applied at boot when valid.

## i18n backend

- `TranslationService`: DB overrides over lang files. `get()` order DB(locale) →
  file(locale) → DB(en) → file(en) → key; `allForGroup()` merges DB dot-keys over the
  file array and feeds shared Inertia `translations` (app+auth). Cached; set/delete
  audit-logged. Admin API: `GET|PUT|DELETE /api/v1/admin/translations`
  (`translations.view`/`translations.update`).
- `lang/ne|hi/validation.php` + `passwords.php`: common validation rules and attributes
  localized (required/email/min/max/confirmed/unique/string/numeric/boolean/image/mimes
  etc.); rarer rules keep English framework wording with placeholders preserved.
- `NotificationTemplateRenderer`: template lookup with locale fallback to en, placeholder
  replacement, null for missing templates. Welcome/verify/reset notifications use it with
  localized lang fallbacks (`auth.notifications.*`) when no template row exists.
- All new UI strings in `lang/{en,ne,hi}/app.php` + `auth.php` (parity test covers).

## Tests

New: `AuthFlowsTest`, `OtpSocialTest`, `ProfileDevicesTest`, `ConfigurationCenterTest`,
`LocalizationBackendTest` (34 tests). Two existing tests updated for intentional
behaviour changes (web registration now requires terms; staff roles with
`dashboard.admin.view` can open `/admin`). Full suite: 87 passed (781 assertions) on
SQLite and on MySQL 8 (`ask_astro_testing`). `npm run build` succeeds.
