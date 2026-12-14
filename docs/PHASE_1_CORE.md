# ASK ASTRO – Phase 1 Core Foundation Report

Date: 2026-12-14 · Status: **complete and verified** (limitations listed honestly at the end)

Phase 1 Core expands the original Phase 1 foundation (`docs/PHASE_1.md`, machine setup
and base commands live there) into the full core platform: complete database schema,
10-role/39-permission RBAC, full auth (incl. OTP/social architecture), configuration
center, database translations, a complete permission-based admin panel, customer/
astrologer profile UI, and a Flutter-ready API v1 at parity with the web panel.
Built in four stages; stage notes: `docs/development/stage-2-auth-config-i18n.md`,
`docs/development/stage-3-admin-profile-ui.md` (Stage 1 = schema/RBAC/settings seeders,
Stage 4 = API parity + verification + this report).

Stack (fixed): Laravel 13.46, PHP 8.3.6, Vue 3 + Inertia, Tailwind 4, MySQL 8.0.46,
Redis 7, Sanctum, Reverb, Horizon, PWA, Pest 4, Lucide icons. No Filament.

## Completed features by area

### Database (MySQL 8, migrations only, seeders idempotent)

30 tables. Domain: `users`, `user_profiles`, `user_addresses`, `user_devices`,
`user_consents`, `social_accounts`, `otp_challenges`, `roles`, `permissions`,
`user_roles`, `role_permissions`, `settings`, `setting_groups`, `feature_flags`,
`countries`, `currencies`, `locales`, `notification_templates`, `translations`,
`audit_logs`, `notifications`. Framework: `sessions`, `password_reset_tokens`,
`personal_access_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`,
`failed_jobs`, `migrations`.

Seeded (re-running `db:seed` is safe and preserves admin edits): 10 roles,
39 permissions, 28 countries, 9 currencies (NPR default), 3 locales (en default),
41 settings in 10 groups, 8 feature flags (all off), 18 notification templates
(`welcome`, `email_verification`, `password_reset`, `otp_code` × locales/channels).
No admin user is seeded (no default credentials — see "First super admin" below).
`commission.default_percent` (20) is a configuration placeholder only; no financial
logic exists yet.

### Auth

- Register/login/logout (web session + API Sanctum tokens), rate-limited
  (`throttle:auth` 10/min), registration toggle (`registration.enabled` setting:
  web notice + API 403 `registration_disabled`), terms checkbox with recorded
  terms/privacy consent rows, welcome + verification notifications (template-driven).
- Suspended/deactivated users cannot log in; `last_login_at` tracked.
  Post-login redirect by permission/role: admin area → `/admin`, astrologer →
  `/astrologer/dashboard`, else `/dashboard`.
- Forgot/reset password (web + API, localized template mail, no account
  enumeration, API tokens revoked on API reset), email verification (signed links,
  resend throttled; **enforcement default off**, flag `email_verification_required`).
- Devices/sessions/tokens: every web/API login records a `user_devices` row
  (UA parsing, IP, last-seen); list/revoke devices, revoke tokens,
  logout-other-devices with password confirmation; revoked web sessions are
  logged out on next request.
- **OTP architecture (no fake OTP):** contract
  `App\Modules\Identity\Contracts\OtpProvider`; endpoints return **503**
  (`feature_unavailable`) until flag + setting + real provider are configured.
  Codes are 6-digit, hashed at rest, expiry/attempts/cooldown enforced, never
  returned or logged. Integration point below.
- **Social login architecture (no fake buttons):** contract `SocialProvider`;
  google/facebook routes 503 and no buttons render until an adapter class +
  credentials + `social_login` flag exist. Account linking
  (social → matching email → new customer) and encrypted token storage are ready.
- Profile (web + API): details, avatar upload, change password, addresses CRUD
  with default handling and ownership policy, consents (append-only history).

### Roles & permissions (matrix summary)

10 roles: `super_admin`, `admin`, `finance_manager`, `astrologer`, `customer`,
`puja_provider`, `shop_vendor`, `instructor`, `support_agent`, `content_manager`.
39 permissions in 13 groups (dashboard 2, users 4, roles 4, permissions 2,
settings 2, feature-flags 4, audit-logs 1, countries 4, currencies 4, locales 4,
notification-templates 4, translations 2, profile 2). Catalog:
`config/askastro.php` `permissions`; matrix: `database/seeders/RolePermissionSeeder.php`
(re-seeding re-syncs system-role permissions to the matrix — edit it there).

- `super_admin`: everything. `admin`: everything **except** `permissions.update`
  and `roles.delete`. `finance_manager`: admin dashboard, settings/audit/users
  view, own profile. `support_agent`: admin dashboard, users/audit view, own
  profile. `content_manager`: admin dashboard, notification templates CRUD,
  translations view/update, locales view, own profile.
  `astrologer`/`puja_provider`/`shop_vendor`/`instructor`: own dashboard + profile.
  `customer`: own profile only.
- Enforcement is permission-based everywhere (`permission:` middleware + policies/
  gates), not role-name checks, on web and API alike. Protections: no self-delete/
  self-suspend, last super_admin cannot be deleted/suspended/stripped, only a
  super_admin can grant/edit/delete super_admin access, system roles/flags and
  referenced/default reference rows are delete-protected.

### Admin panel (`/admin`, permission-filtered sidebar, all mutations audit-logged)

Dashboard (real counts: users by role/status, recent users/audit, flag state,
settings completeness) + permission-scoped global search; Users (search/filter/
sort/paginate, create, detail with profile/devices/consents/audit, edit with role
sync, delete with confirm); Roles (grouped permission checkboxes); Permissions
(grouped index, metadata edit, slug immutable); Countries/Currencies/Languages
(generic reference CRUD, transactional set-default syncing platform settings);
Configuration center (below); Feature flags (toggle with confirm, seeded flags
protected); Audit logs (read-only, filtered, detail); Notification templates
(CRUD + rendered preview); Translations (browse lang keys, DB override edit/remove);
admin's own profile + devices. Responsive: sidebar ≥lg, drawer nav below
(`DashboardShell.vue`); public header has a mobile menu (`AppLayout.vue`).

### Configuration center (`/admin/settings` + `/api/v1/admin/settings`)

41 database settings in 10 groups: general, contact, social, localization,
maintenance, registration, email, otp, pwa, platform. Typed inputs (toggle, number,
selects, logo/favicon upload with preview, colour pickers, JSON/textarea),
per-group save, read-only for `settings.view`-only staff, confirm on
maintenance/registration toggles. **Encrypted settings** (SMTP password, OTP API
key) are encrypted at rest, write-only in the UI/API (masked `null`, blank = keep),
redacted in audit logs, decrypted only server-side. Settings drive: branding
(logo/favicon/tagline), contact/social footer links (configured only), default
locale/currency/timezone, date/time formats, registration toggle, maintenance
mode (localized 503 page + API envelope; staff/login/reset/verification/health
bypass), mail from/SMTP config, dynamic PWA manifest (`GET /manifest.webmanifest`).

### Multilingual (en / ne / hi)

`lang/{en,ne,hi}/app.php` (464 keys) + `auth.php` (91) + `passwords.php` (5) at
full parity (test-asserted); `validation.php` localized for common rules
(ne/hi 156 keys, rarer rules keep English framework wording). No hardcoded
user-facing strings in Vue; strings shared via Inertia + vue-i18n. **Database
translation overrides** (`translations` table) layer over lang files
(DB locale → file locale → DB en → file en), editable in admin + API, cached,
audit-logged. Language switcher persists to session (guests) / `users.locale`.
Notification templates render per locale with en fallback.

### UI

Design system: navy `#11152C`, royal `#292448`, gold `#C49A52` (accent only),
ivory `#F6F1E8`; Playfair Display headings, Inter UI, Noto Sans Devanagari
(@fontsource). Reusable components in `resources/js/Components/ui/`; layouts:
public `AppLayout`, customer/astrologer/admin via `DashboardShell`. Pages: home,
login/register/forgot/reset/verify/OTP, customer dashboard, astrologer dashboard,
profile/addresses/devices, full admin (above), offline. PWA: dynamic manifest,
service worker (network-first navigations, offline fallback, API never cached),
placeholder icons. Every link/button goes to a real route; unconfigured features
(OTP/social) show nothing or an honest 503, never a dead button.

### API v1 (`/api/v1`, Flutter-ready, Sanctum bearer tokens)

Envelope everywhere: success `{success:true,data,message?}`, error
`{success:false,error:{code,message,details?}}` (401/403/404/422/429/503 mapped
in `bootstrap/app.php`). Endpoints: `GET /health` (DB+Redis), auth
(register/login/me/logout, forgot/reset, email verification, OTP request/verify,
devices/tokens/logout-other-devices), profile (+avatar/password/addresses/
consents), and the full admin surface at parity with web: users, roles,
**permissions** (index/update), **countries/currencies/locales**
(index/store/show/update/destroy + set-default for currencies/locales),
settings, feature-flags (+toggle), audit-logs (read-only),
**notification-templates** (CRUD), translations. (Bold = Stage 4 parity additions;
they reuse the web panel's `AdminManagementService`, form requests
`AdminPermissionRequest`/`AdminNotificationTemplateRequest`, and the shared
`App\Modules\Admin\ReferenceDataDefinitions` registry, so web/API cannot drift.)
Versioning is by URL prefix (`v1`); add `v2` routes alongside, never break `v1`.

### Backend foundation

- **Logging:** default `stack`→`single` (`storage/logs/laravel.log`) unchanged;
  `daily`/`monthly` channels configured; Stage 4 added an opt-in **`structured`**
  channel (daily rotation, one JSON object per line via Monolog `JsonFormatter`,
  `storage/logs/structured-YYYY-MM-DD.log`) — enable with `LOG_CHANNEL=structured`
  or `LOG_STACK=single,structured`. Verified by writing a probe entry.
- **Error handling:** API envelope for validation/auth/forbidden/not-found/
  rate-limit/503/500 (message hidden when `APP_DEBUG=false`); web renders Inertia
  pages with localized flash/validation errors; maintenance mode returns a
  localized 503 page (web) / envelope (API).
- **Queues/Horizon:** `QUEUE_CONNECTION=redis`, `config/horizon.php` present,
  Horizon gate restricted to super_admin/admin; run `php artisan horizon`.
- **Reverb:** `config/reverb.php` + `config/broadcasting.php` present,
  `broadcasting/auth` live, private user channel defined; run
  `php artisan reverb:start` (behind TLS proxy in production).
- **Audit:** `audit_logs` (actor, action, morph subject, changes, context, IP,
  user agent); every admin mutation, settings change, role/permission change and
  translation override is logged (encrypted values redacted).

## Architecture notes

- Modular monolith: `app/Modules/{Identity,Settings,Audit,Admin,Platform,
  Notifications,Localization}` own models/services/contracts/policies; controllers
  stay thin; web + API share services and form requests.
- OTP contract: `App\Modules\Identity\Contracts\OtpProvider::send(phone, code,
  purpose, locale)`. Social contract: `SocialProvider` (`redirectUrl`,
  `userFromCallback`). `NullOtpProvider`/missing adapter ⇒ honest 503.
- Encrypted settings: `is_encrypted` rows, Laravel encrypter, masked on read,
  write-only on update, never in public props or audit changes.
- Maintenance mode middleware + settings-driven mail/timezone applied at boot
  (`AppServiceProvider`); admin edits apply from the next request.
- Financial rules for later phases are already the house rules: server-side
  calculations only, integer paisa, immutable ledger, transactions + row locking,
  never trust frontend prices/balances/statuses.

## Verification (Stage 4, 2026-12-14)

- `php artisan migrate --force` (nothing pending) + `db:seed` **twice** on MySQL:
  idempotent, counts stable (10 roles / 39 permissions / 28 countries /
  9 currencies / 3 locales / 41 settings / 8 flags / 18 templates, exactly one
  default currency and locale).
- **Pest: 115 passed (1,614 assertions) on SQLite in-memory AND on MySQL 8**
  (`ask_astro_testing`). Stage 4 added `AdminApiParityTest` (5 tests: 403 +
  happy-path CRUD + audit per new resource) and `Phase1CompletionTest` (2 tests).
- Completion criteria, scripted end-to-end over HTTP in `Phase1CompletionTest`:
  new customer registers → customer dashboard → logout/login → profile update →
  address added (default) → devices listed; first super admin (register +
  `assignRole`) logs in to `/admin` → creates/suspends a user, creates a role,
  edits a permission, updates platform settings, toggles a feature flag — all
  audit-logged. No dev-DB smoke users were created in Stage 4.
- `npm run build` succeeds (JS 538.77 kB / gzip 150.60 kB; >500 kB chunk warning
  remains, see pending). Pint clean on all Stage 4 touched files.
- Live smoke (`php artisan serve`, seeded MySQL+Redis): `/` 200, `/login` 200,
  `/register` 200, guest `/admin` → 302 `/login`, `/api/v1/health` 200
  (database ok, redis ok), `/manifest.webmanifest` 200 (settings-driven),
  `/offline` 200, `POST /api/v1/auth/otp/request` → 503 `feature_unavailable`.
- Responsive nav verified at code level (no browser): `AppLayout` mobile menu
  (<lg), `DashboardShell` drawer (<lg) + sidebar (≥lg), scrollable admin nav.
  Translation parity verified (counts above; parity test in suite).

## Exact commands

Machine setup (PHP/MySQL/Redis install, DB/user creation): `docs/PHASE_1.md`.

```bash
# Project setup
cd ~/workspace/ask-astro
cp .env.example .env        # set DB_PASSWORD, REVERB_* (php artisan reverb:install)
composer install
php artisan key:generate
php artisan migrate --seed  # idempotent; safe to re-run
npm install

# Run (separate terminals)
php artisan serve           # web + API http://127.0.0.1:8000
npm run dev                 # Vite HMR (or: npm run build)
php artisan horizon         # queues (Redis)
php artisan reverb:start    # websockets :8080

# Test / verify
php vendor/bin/pest                                   # SQLite in-memory
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing \
  DB_USERNAME=ask_astro DB_PASSWORD=... php vendor/bin/pest   # MySQL 8
npm run build
curl http://127.0.0.1:8000/api/v1/health

# Deploy (production outline)
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force && php artisan db:seed --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
# Process manager: php-fpm + nginx (web), horizon (queues), reverb:start
# (websockets behind TLS proxy). APP_ENV=production, APP_DEBUG=false,
# real secrets in .env only (never commit .env). Back up MySQL before deploys.
```

### First super admin

No admin is seeded. Register through the UI/API with your real email, then:

```bash
php artisan tinker --execute="App\Models\User::where('email','you@example.com')->first()->assignRole('super_admin');"
```

Log in again — you land on `/admin`; create/manage all further admins and staff
from Admin → Users thereafter (only a super_admin can grant super_admin).

### Environment variables

See `.env.example` (no real secrets; social/OTP placeholders included). Key groups:
`APP_*` (name/env/key/debug/url/timezone/locale, `ASKASTRO_DEFAULT_CURRENCY`,
`ASKASTRO_CONSENT_VERSION`, `INERTIA_SSR_ENABLED=false`), `DB_*` (MySQL),
`CACHE_STORE/SESSION_DRIVER/QUEUE_CONNECTION=redis`, `BROADCAST_CONNECTION=reverb`,
`REDIS_*`, `REVERB_*` (+ `VITE_REVERB_*` mirrors), `MAIL_*` (overridable by DB
settings), `LOG_CHANNEL/LOG_STACK/LOG_LEVEL/LOG_DAILY_DAYS`,
`GOOGLE_CLIENT_ID/SECRET/REDIRECT_URI`, `FACEBOOK_CLIENT_ID/SECRET/REDIRECT_URI`,
`AWS_*` (only if S3 storage is adopted). OTP has **no** `.env` credentials by
design (encrypted DB settings, below).

### Provider integration points

- **OTP/SMS:** implement `App\Modules\Identity\Contracts\OtpProvider`, register
  the class in `config/askastro.php` `otp_providers` (key => class; built with
  `apiKey`/`senderId` constructor args), then in Admin → Configuration set
  `otp.provider` (the key), `otp.api_key` (encrypted), `otp.sender_id`,
  `otp.enabled=true`, and enable the `otp_login` feature flag. Message text:
  `otp_code` notification templates. Until all of that exists: 503.
- **Social:** write an adapter implementing `SocialProvider` (may wrap Socialite,
  not currently installed), set it in `config/askastro.php`
  `social.providers.{google,facebook}.adapter`, provide credentials via
  `GOOGLE_*`/`FACEBOOK_*` env (or encrypted settings
  `social.{provider}_client_id/_client_secret`), enable the `social_login` flag.
  Buttons/routes appear only when fully configured.

## Pending / unverified (honest list)

- **Real OTP and social providers are not integrated** — architecture + 503
  behaviour only, by design (no fake integrations). Needs provider choice,
  accounts/credentials, and the adapter/provider classes above.
- **Email verification enforcement is default off** (flag
  `email_verification_required`); verification mails send via `MAIL_MAILER=log`
  locally — a real mail provider/SMTP must be configured before launch.
- Setting-group descriptions and permission/role names/descriptions are English
  DB data (UI labels around them are localized); translate if the admin UI must
  be fully localized.
- **User hard-delete must be revisited before financial records ship:** deletion
  currently cascades user-owned tables; once wallet/ledger history exists, users
  with financial history will need deactivate-only handling.
- JS bundle is a single ~539 kB chunk (>500 kB Vite warning, eager page glob);
  consider lazy page imports/code-splitting in a later phase.
- PWA icons are placeholders; no push notifications; Inertia SSR disabled.
- Horizon/Reverb/MySQL/Redis run manually in this VM (no systemd); production
  needs a process manager + TLS. System packages may not persist across VM
  replacement (reinstall per `docs/PHASE_1.md`); project code persists.
- API parity is now complete for Phase 1 admin resources; future modules must
  ship web + API together to keep it that way.
- Next phase: Phase 2 astrologer marketplace (see
  `docs/development/development-roadmap.md`); payment/video/AI/kundali/brand
  decisions still pending for their phases.
