# ASK ASTRO – Phase 1 (Foundation) Report

Date: 2026-12-14 · Status: **complete and verified** (see verification section; limitations listed honestly at the end)

## Environment actually used

| Component | Version | Verified how |
|---|---|---|
| Laravel | **13.46.0** | `php artisan --version` |
| PHP | 8.3.6 (Ubuntu 24.04 packages) | `php -v`; extensions: pdo_mysql, redis (phpredis), mbstring, xml, curl, zip, bcmath, intl, gd, sqlite3 |
| Composer | 2.11.4 | `composer --version` |
| Node / npm | 24.22.1 / 10.9.4 | `node -v`, `npm -v` |
| MySQL | **8.0.46 running** | `mysqladmin ping` → alive; migrations + seed + full Pest suite run against it |
| Redis | **7.0.15 running** | `redis-cli ping` → PONG; cache/session/queue configured on Redis; Horizon started on it |
| Inertia | server 3.8.0 / Vue adapter 3.11, Vue 3.5 | composer.lock / package.json |
| Sanctum / Reverb / Horizon | 4.5.0 / 1.15.0 / 5.52.0 | composer.lock; Reverb + Horizon both started successfully |
| Pest | 4.7.8 (+ pest-plugin-laravel 4.1) | test run below |
| Tailwind | 4.x via `@tailwindcss/vite` | production build |

System packages (PHP/MySQL/Redis) were installed via apt into this VM. They may **not** persist
across VM replacement — reinstall with the commands below if the machine is rebuilt.
Project code in `~/workspace/ask-astro/` persists. MySQL data lives in `/var/lib/mysql`
(also not guaranteed to persist); re-running migrations + seeders recreates the schema.

## Completed features

1. **Scaffold** – Laravel 13 in `~/workspace/ask-astro/` (docs preserved), git initialized,
   `.gitignore` covers `.env`, `vendor/`, `node_modules/`, `public/build`. No commit made (working tree left for review).
2. **Frontend** – Vue 3 + Inertia + Tailwind 4 (Vite), Lucide icons (`lucide-vue-next`),
   responsive/accessible base layout (skip-friendly landmarks, aria labels, focus styles,
   mobile menu), real home page (hero + phase-2..6 feature overview as information, not dead buttons),
   dashboard, login/register pages, admin settings page, offline page. Every link/button goes to a real route.
3. **i18n (en/ne/hi)** – `lang/{en,ne,hi}/app.php` + `auth.php` are the single source of truth;
   shared to Vue via Inertia props and consumed with vue-i18n. No hardcoded user-facing strings in Vue.
   Language switcher persists to session (guests) and `users.locale` (signed-in users).
   A test asserts all three locales have identical translation keys.
4. **Web auth** – register/login/logout (session, CSRF, rate-limited `throttle:auth` 10/min per email+IP),
   new registrations default to the `customer` role and their chosen locale.
5. **API v1 (Flutter-ready)** – `GET /api/v1/health` (DB + Redis status),
   `POST /api/v1/auth/register|login` (Sanctum bearer token), `GET /api/v1/auth/me`,
   `POST /api/v1/auth/logout` (revokes current token). Consistent envelope:
   success `{success:true,data,message?}`, error `{success:false,error:{code,message,details?}}`
   for validation (422), unauthenticated (401), forbidden (403), not found (404), rate limit (429).
6. **RBAC** – `roles` + `user_roles` tables; seeded `super_admin, admin, astrologer, customer, support, finance`.
   `User::hasRole/hasAnyRole/isAdmin/assignRole`, `role:` middleware, `SettingPolicy` + `manage-settings` gate.
   Admin-only routes enforced on web (`/admin/settings`) and API (`/api/v1/admin/settings`,
   `PUT /api/v1/admin/users/{user}/roles`) — customers get 403 (tested).
7. **Database-driven settings** – `settings` table + `SettingsService` (cached `get/set/all/publicSettings`,
   config fallbacks before seeding). Seeded: `platform.name`, `platform.default_locale`,
   `platform.default_currency` (NPR), `platform.timezone` (Asia/Kathmandu),
   `commission.default_percent` (20 — **configuration placeholder only; no financial logic reads it yet**).
   Admin update endpoint validates keys/types server-side and rejects unknown keys.
8. **Audit log** – `audit_logs` table (actor, action, morph subject, changes, context, IP, user agent)
   + `AuditLogger` service. Wired into settings updates, role assignment and role sync (tested).
9. **Modular structure** – `app/Modules/Identity` (Role model, AuthService, RoleService, SettingPolicy),
   `app/Modules/Settings` (Setting model, SettingsService), `app/Modules/Audit` (AuditLog model, AuditLogger).
   Controllers are thin; business logic lives in services.
10. **PWA** – `public/manifest.webmanifest`, `public/sw.js` (network-first navigations with offline
    fallback, stale-while-revalidate assets, API never cached), `public/offline.html` (en/ne/hi),
    `/offline` Inertia route, placeholder moon/star icons (`public/icons/icon-192.png`, `icon-512.png`
    — generated placeholders, replace with brand assets). Service worker registers in production builds only.
11. **Reverb + Horizon** – installed and configured (`config/reverb.php`, `config/broadcasting.php`,
    `config/horizon.php`), `broadcasting/auth` route live, private user channel defined,
    Horizon gate restricted to `super_admin`/`admin` roles, phpredis client (predis not needed).
    Both servers were started and verified (Horizon: "running"; Reverb: listening on 127.0.0.1:8080).

## Verification performed

- `php artisan migrate --force` + `db:seed` against **MySQL 8.0.46** — all 8 migrations applied, roles/settings seeded.
- **Pest: 25 passed (146 assertions)** — default run (SQLite in-memory) **and** a second full run
  against MySQL (`ask_astro_testing`). Coverage: web register/login/logout, API token flow incl.
  revocation, health, RBAC 403/allow (web + API), settings update + audit entry, role sync + audit,
  locale switching/persistence, translation-key parity, error envelopes.
- `npm run build` — succeeds (Vite 8, ~377 kB JS / 58 kB CSS before gzip).
- Live smoke test via `php artisan serve`: home 200, `/api/v1/health` reports database+redis ok,
  API register → token → `/auth/me` works, manifest/sw/offline/icon 200, login page 200,
  guest `/admin/settings` redirects to login. (One smoke-test user remains in the dev DB; its token was revoked.)
- Pint: style fixed on app/routes/tests/database/bootstrap/config.

## Pending / not in Phase 1 (by design)

- Phase 2+: astrologer marketplace, wallet/ledger/payments, consultations (chat/voice/video),
  kundali/panchang + AI astrology, live streaming, e-Puja, AstroShop, courses, full admin panel.
- Decisions still needed: Nepal payment gateways (eSewa/Khalti/FonePay) + merchant/sandbox accounts,
  voice/video + live provider, AI provider, kundali calculation source, brand assets/domain.
- No admin user is seeded (avoid default credentials). Create one after registering:
  `php artisan tinker --execute="App\Models\User::where('email','you@example.com')->first()->assignRole('super_admin');"`
- Email verification and password reset are not wired yet (no mail provider configured; `MAIL_MAILER=log`).
- Validation messages (`lang/en/validation.php`) are English-only; app/auth strings are fully en/ne/hi.
- PWA icons are placeholders; no push notifications yet.
- Inertia SSR is disabled (`INERTIA_SSR_ENABLED=false`); client-side rendering only.
- Horizon/Reverb/MySQL/Redis are not running as managed services in this VM (no systemd);
  start them manually with the commands below. In production use a process manager (systemd/Supervisor)
  and put Reverb behind TLS/a reverse proxy.

## Exact commands

### One-time machine setup (Ubuntu 24.04, if PHP/MySQL/Redis are missing)

```bash
sudo apt-get update
sudo apt-get install -y php8.3-cli php8.3-mysql php8.3-redis php8.3-mbstring php8.3-xml \
  php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl php8.3-gd php8.3-sqlite3 unzip \
  mysql-server redis-server
# Composer: https://getcomposer.org/download/
sudo service mysql start
sudo service redis-server start
mysql -u root -e "CREATE DATABASE ask_astro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'ask_astro'@'127.0.0.1' IDENTIFIED BY 'CHANGE_ME';
  GRANT ALL PRIVILEGES ON ask_astro.* TO 'ask_astro'@'127.0.0.1'; FLUSH PRIVILEGES;"
```

(In this VM there is no systemd; MySQL was started with
`mysqld --user=mysql --innodb-buffer-pool-size=128M --performance-schema=OFF &` and Redis with
`redis-server --daemonize yes --bind 127.0.0.1 --save '' --appendonly no`.)

### Project setup

```bash
cd ~/workspace/ask-astro
cp .env.example .env      # set DB_PASSWORD and REVERB_* (or run: php artisan reverb:install)
composer install
php artisan key:generate
php artisan migrate --seed
npm install
```

### Run (local dev, separate terminals)

```bash
php artisan serve                 # web + API on http://127.0.0.1:8000
npm run dev                       # Vite HMR (or npm run build for production assets)
php artisan horizon               # queues
php artisan reverb:start          # websockets on :8080
```

### Test / verify

```bash
php vendor/bin/pest               # full suite (SQLite in-memory)
# same suite against MySQL:
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing DB_USERNAME=ask_astro DB_PASSWORD=... \
  php vendor/bin/pest
npm run build
curl http://127.0.0.1:8000/api/v1/health
```

### Deploy (production outline)

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
# Run under a process manager: php-fpm + nginx (web), php artisan horizon (queues),
# php artisan reverb:start (websockets, behind TLS proxy). Set APP_ENV=production,
# APP_DEBUG=false, real DB/Redis/Reverb secrets in .env (never commit .env).
```

## Key environment variables

`APP_NAME, APP_ENV, APP_KEY, APP_DEBUG, APP_URL, APP_TIMEZONE=Asia/Kathmandu, APP_LOCALE`,
`DB_CONNECTION=mysql, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD`,
`CACHE_STORE=redis, SESSION_DRIVER=redis, QUEUE_CONNECTION=redis, BROADCAST_CONNECTION=reverb`,
`REDIS_CLIENT=phpredis, REDIS_HOST, REDIS_PASSWORD, REDIS_PORT`,
`REVERB_APP_ID, REVERB_APP_KEY, REVERB_APP_SECRET, REVERB_HOST, REVERB_PORT, REVERB_SCHEME`
(+ `VITE_REVERB_*` mirrors), `MAIL_*`. See `.env.example` — it contains no real secrets.
