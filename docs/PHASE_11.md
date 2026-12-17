# Phase 11 — PWA / Performance / Security / Production Readiness

Status: **complete and verified locally** (2026-12-17). The platform is
**not production-ready** — blockers in `docs/PRODUCTION_READINESS.md`.
Baseline before Phase 11: 332 tests green (SQLite), commit `341142b`.

## PWA

- Icon set generated from the brand mark (navy #11152C / gold #C49A52
  crescent + star, `scripts/generate-pwa-icons.py`): 96/192/512 `any`,
  192/512 `maskable` (safe-zone), 180 apple-touch. Manifest complete:
  name/short_name/theme/background/display standalone/start_url/scope/
  categories/shortcuts (Astrologers, e-Puja, Shop, Courses).
  **No screenshots** — none captured from a real device yet; fabricated
  ones would misrepresent the app.
- Service worker (`public/sw.js`, versioned caches + cleanup):
  app-shell precache, static assets stale-while-revalidate, public
  pages network-first with offline fallback (`/offline.html`, brand
  colours). **Never caches** non-GET, cross-origin, Authorization,
  Inertia XHR (props embed `auth.user`), denylisted paths
  (api/admin/wallet/chat/birth-profiles/reports/auth/account — list in
  `config/pwa.php`, mirrored in SW), or `private/no-store` responses.
  Public page copies are stored only when the server marks guest
  responses `X-PWA-Cacheable: public`; authenticated HTML is
  `private, no-store`; page cache is purged on login/logout.
  Behavior-tested by `scripts/test-sw.mjs` (Node SW simulation).
- Install prompt (`beforeinstallprompt`, dismissal persisted 14 days)
  and update prompt (waiting worker → user accepts → `SKIP_WAITING` →
  reload) in all layouts. Push/notificationclick handlers in SW.

## Web Push (Phase 10 gap closed)

Native sender, no new dependency (minishlink/web-push needs ext-gmp,
unavailable here): `WebPushSender` implements RFC 8292 VAPID (ES256
JWT) + RFC 8291 aes128gcm payload encryption (ECDH P-256, HKDF-SHA256,
AES-128-GCM) with OpenSSL. Tests decrypt the payload with receiver
keys and verify the JWT signature; delivery via
`NotificationDeliveryService` sends to all user subscriptions, prunes
404/410, and logs `sent` only on a push-service 2xx. Subscribe/
unsubscribe endpoints (web + API, own-subscription only, https +
keys validated), browser PushManager integration fixed
(base64url→Uint8Array, permission, unsubscribe). Keys:
`php artisan push:generate-vapid-keys` → Admin Settings
`notifications.push_vapid_*` (private encrypted) + subject.
**Not yet exercised against a live push service/browser** (no keys or
subscriptions exist) — device QA is a readiness item.

## Performance

- Indexes (migration `2026_12_17_000005`, idempotent): marketplace
  public/presence + rating, shop products/orders, courses/enrollments,
  puja services/bookings, support tickets, notification deliveries,
  blog posts, consultation sessions, payments, audit logs, push
  subscriptions — each justified by its hot-path filter/sort.
- N+1 fixed: pricing resolution issued 2 queries × 3 services × every
  marketplace card; now per-request memoized rules (scoped service,
  cleared on PricingRule model events) + eager-loaded own pricing.
  Repeat resolves issue 0 rule queries (tested).
- Redis public-data cache (`PublicDataCache`): specializations,
  countries, puja/shop/course/blog/support categories, shop provinces
  (attribute arrays + hydration — serialized Eloquent collections do
  not unserialize reliably from Redis; caught by the load test).
  Invalidated on model save/delete; settings + sitemap already cached.
- Route-level code splitting: lazy Inertia page glob. Main bundle
  388 kB (gzip 123 kB), was ~760 kB; Agora SDK remains a lazy chunk.
- Lazy-loading/decoding on listing images; pagination audit (86
  paginators; favorites capped at 100).
- Measured (warm cache, seeded near-empty catalogs, local MySQL):
  query counts `/` 4, `/astrologers` 5, `/shop` 6, `/courses` 6,
  `/e-puja` 5, `/blog` 6. Before: +2 queries per category list and
  up to 72 pricing queries on a full marketplace page.

## Reliability

- Horizon: 3 tries (jobs are idempotent), 120s timeout, 256MB,
  production `HORIZON_MAX_PROCESSES` (default 4); scheduler list
  documented in `docs/PRODUCTION.md` + horizon snapshot/pruning jobs.
- Backups: `scripts/backup.sh` (mysqldump + storage tar + sha256 +
  retention) and `scripts/restore.sh` (confirm prompt, maintenance
  mode). Rehearsed: real backup restored into scratch DB — 160
  tables, settings intact. Off-server copy still an ops task.
- Health: `/api/v1/health` now reports database/redis/cache/queue
  pending+failed/storage (statuses/counts only, no secrets).
- Providers: all HTTP adapters have timeouts; connect timeouts added;
  retries only on idempotent status-lookup GETs (eSewa, astrology),
  never on payment initiation/SMS/push/AI POSTs.

## Security

- Dependency audit: `composer audit` found 26 advisories (7 packages,
  incl. high-severity Symfony/Guzzle) → patch-updated within
  constraints (Symfony 7.4.27, Guzzle 8.8.1) → **clean**. `npm audit`
  endpoint is policy-blocked in this VM — rerun before launch.
- Headers middleware: CSP report-only by default (`CSP_MODE`),
  directives compatible with Inertia/Vite/Reverb/Agora/YouTube/Vimeo/
  payment form posts; X-Frame DENY, nosniff, Referrer-Policy,
  Permissions-Policy (camera/mic self), COOP, HSTS on HTTPS.
  Authenticated responses `private, no-store`.
- MFA/TOTP implemented properly: enroll (password-confirmed, secret
  encrypted at rest, otpauth URI), confirm, recovery codes (hashed,
  single-use, shown once), replay protection, web login challenge,
  API login `two_factor_code` gate, disable/regenerate, audit log,
  optional enforcement for super_admin/admin
  (`security.mfa_enforce_privileged` setting / env). Rate-limited.
- Rate limits reviewed: auth/OTP/password-reset/AI/support/contact/
  coupon (tightened to 20/min)/referral-via-register; new two-factor
  limiter (5/min per user+IP+route).
- Uploads: support attachments (incl. guest contact) now mime-sniff
  allowlisted (jpg/png/webp/pdf/txt ≤10MB) with server-generated
  filenames on the private disk; other modules already validated.
  Authz/IDOR spot checks covered by existing + new tests (push
  unsubscribe own-only, support internal notes, admin permissions).
- Webhook signatures reviewed: Stripe/eSewa/FonePay/Agora HMAC with
  `hash_equals`, status lookup decides credit, idempotent.
- Secrets scan: no committed `.env`/keys/credentials; Sanctum tokens
  now expire (30 days); session cookie flags documented for prod.

## Production docs/config

`docs/PRODUCTION.md` (topology, setup, scheduler, Horizon, backups,
monitoring, staging, release checklist, incident runbook, cPanel
limitations), `docs/PRODUCTION_READINESS.md` (20 blockers with
severity/owner/remediation — **not production-ready**), architecture
set (`architecture.md`, `database-erd.md`, `api.md`, `security.md`,
`payments-and-ledger.md`, `deployment.md`), and `deploy/` examples
(Nginx, PHP-FPM pool, MySQL, Redis, Supervisor Horizon/scheduler/
Reverb, cron backups, logrotate, production env template, certbot
via Nginx guide).

## Load / smoke (honest capacity statement)

Local dev server (`php artisan serve`, MySQL+Redis in this VM,
seeded near-empty catalogs): smoke script 25/25 checks pass;
load script 200 requests at concurrency 10 across public pages/APIs:
**all 200, 9.3 rps, p50 611ms, p90 1015ms, p99 1189ms**. This
measures the single-process dev server, **not** production capacity.
Run `scripts/load-test.k6.js` against staging with realistic data
before quoting capacity. The load run caught a real bug (Redis
Eloquent-collection unserialization) that is fixed and covered.

## Verification

- Phase 11 tests: `tests/Feature/Phase11/Phase11Test.php` — 16 tests
  (manifest/icons, SW denylist + Node harness, headers/cache policy,
  health, push authz, push crypto decrypt + VAPID verify, push
  delivery/prune, MFA flow/replay/recovery, MFA API + enforcement,
  rate limit, indexes + migration idempotency, public-data cache,
  pricing memo, backup/restore dry-run, upload rejection, seeder).
- Full suite: 348 passed SQLite; MySQL result in commit report.
  `npm run build` passes; 989 routes; i18n 3,049 `app.*` keys × en/ne/hi.
- Migrations + seeders idempotent (run twice on MySQL).

## Run / test

```bash
php artisan migrate --seed
php artisan test
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php artisan test
npm run build
node scripts/test-sw.mjs
BASE_URL=http://127.0.0.1:8000 bash scripts/smoke.sh
php scripts/load-test.php http://127.0.0.1:8000 200 10
php artisan push:generate-vapid-keys
bash scripts/backup.sh --dry-run
```
