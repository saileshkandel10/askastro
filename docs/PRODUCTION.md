# ASK ASTRO — Production Guide

Status: **not production-ready yet** — see `docs/PRODUCTION_READINESS.md`
for blockers. This document is the target production setup and runbook
once those blockers are cleared. Vercel preview details:
`docs/DEPLOY_VERCEL.md` (preview only, ephemeral data).

## Recommended topology (Nepal MVP)

One small VPS (2–4 vCPU / 4–8 GB RAM) running everything, or Laravel
Forge/Cloud equivalent:

```
Internet ── Nginx (TLS) ── PHP-FPM (Laravel web + API)
                │                │
                ├─ /app/ ── Reverb (websockets, 127.0.0.1:8080)
                │
           MySQL 8        Redis (cache/session/queue)
           Supervisor: Horizon + schedule:work + reverb:start
           Backups: scripts/backup.sh nightly, copied off-server
```

Split MySQL/Redis/workers onto managed services when traffic or
availability needs justify it; the app already reads them from env.
Private uploads currently use the local private disk
(`storage/app/private`) — correct on a single VPS with backups;
moving to S3 requires changing the hardcoded `local` disk in several
modules first (readiness blocker B-07).

## Server setup

1. Ubuntu LTS, PHP 8.3+ (extensions: pdo_mysql, redis, bcmath, intl,
   gd, zip, pcntl, sockets, mbstring, xml, curl, openssl), MySQL 8,
   Redis, Nginx, Supervisor, Node 24 (build only), certbot.
2. Create DB + user (utf8mb4), Redis password, deploy user.
3. Clone repo to `/var/www/ask-astro`, `composer install --no-dev
   --optimize-autoloader`, `npm ci && npm run build`.
4. `.env` from `deploy/env.production.example`, `chmod 600`,
   `php artisan key:generate` **once** (stable APP_KEY; rotating it
   invalidates encrypted settings and sessions).
5. Config examples in `deploy/`: `nginx.conf`, `php-fpm-pool.conf`,
   `mysql.cnf`, `redis.conf`, `supervisor/ask-astro.conf`,
   `cron.txt`, `logrotate.conf`.
6. `php artisan migrate --seed --force` (idempotent), then configure
   providers in Admin → Settings (encrypted): payments, Agora, AI,
   mail/SMS/push. Sandbox merchants are refused in production mode.
7. TLS: `certbot --nginx -d your-domain` (auto-renew via systemd
   timer; verify with `certbot renew --dry-run`). Set
   `SESSION_SECURE_COOKIE=true`, HSTS is sent by the app over HTTPS.
8. Verify: `BASE_URL=https://your-domain scripts/smoke.sh`,
   `/api/v1/health` ok, Horizon dashboard (admin role), a test job,
   scheduler ticking (`schedule:list`), Reverb connect, PWA install
   prompt + offline page on a real phone.

## Scheduler (must run — billing depends on it)

`schedule:work` under Supervisor (or cron `schedule:run` every minute —
exactly one). Jobs: consultation billing tick/request expiry/
connecting timeout/heartbeat/reminders (every minute), payment expiry
+ shop order expiry + blog publish (5 min), wallet hold expiry
(10 min), settlement + stories prune + puja auto-confirm + membership
expiry (hourly), finance reconcile (daily 02:30), Horizon snapshot
(5 min), queue pruning (daily/weekly). Full list:
`php artisan schedule:list`, source `routes/console.php`.

## Queues / Horizon

All jobs use the `default` queue and are idempotent; supervisor is
configured for 3 tries, 120s timeout, 256MB, production
`HORIZON_MAX_PROCESSES` (default 4). Failed jobs: Horizon UI
(`/horizon`, super_admin/admin) + `queue.failed` count in
`/api/v1/health`; pruned after 7 days — investigate before that.
Split into billing/notifications/default queues when wait times
(Horizon `waits` threshold 60s) show contention.

## Backups & restore

- Nightly: `scripts/backup.sh` (mysqldump `--single-transaction` +
  `storage/app` tarball + sha256, retention `RETENTION_DAYS`, 0700
  dir, 0600 files). Cron in `deploy/cron.txt`.
- **Copy off-server** (rclone to S3/B2 or rsync to another host) —
  same-disk backups do not survive disk loss.
- Restore: `scripts/restore.sh <db.sql.gz> <storage.tar.gz>`
  (confirmation prompt, maintenance mode, migrate, cache clear).
  Rehearsed 2026-12-17 into a scratch database: 160 tables restored,
  settings rows present. Rehearse on staging quarterly and after any
  schema-heavy release; record RTO/RPO from the rehearsal.
- WAL/binlog point-in-time recovery is not configured (see
  `deploy/mysql.cnf` notes) — RPO is currently up to 24h.

## Monitoring / error tracking / uptime

- Uptime: external checker (UptimeRobot/Better Stack) on
  `/api/v1/health` (expect `"status":"ok"`) + homepage, alert to
  phone/email. Health covers DB/Redis/cache/queue counts/storage.
- Errors: Sentry (or Flare/Bugsnag) — not yet installed; add the
  Laravel SDK, set DSN in env, scrub PII (birth details, tokens).
  Until then: `storage/logs` (daily channel, logrotate 14d) +
  Horizon failed jobs. **Do not launch paid traffic without error
  tracking.**
- Metrics: Horizon dashboard; server CPU/RAM/disk alerts from the
  host provider; MySQL slow query log (`long_query_time=1`).
- CSP: ships report-only; set `CSP_REPORT_URI` to a collector, review
  reports on staging, then `CSP_MODE=enforcing`.

## Staging

Separate subdomain + database + Redis DB index (or separate VPS),
same deploy steps, sandbox provider credentials, `APP_ENV=staging`,
robots noindex (basic-auth or IP allowlist preferred). Use staging
for: CSP enforcing trial, MFA enforcement trial, payment sandbox
E2E, Agora live-call validation, backup restore rehearsal, load
tests (`scripts/load-test.k6.js`), release candidate smoke.

## Release checklist

1. Tests green SQLite + MySQL, `npm run build`, `composer audit` clean.
2. Backup taken (and off-server copy confirmed).
3. Deploy code, `composer install --no-dev`, `npm run build`.
4. `php artisan migrate --force` (migrations are idempotent; still
   review destructive ones manually — there should be none).
5. `php artisan config:cache route:cache view:cache` (note: settings
   are DB-driven, config cache is safe), reload PHP-FPM (opcache).
6. `php artisan horizon:terminate` (Supervisor restarts Horizon),
   restart scheduler + Reverb.
7. Smoke: `scripts/smoke.sh`, health, login, one wallet/consultation
   path in sandbox/test mode, PWA update prompt appears.
8. Watch error log + Horizon for 30 minutes; rollback = previous
   release + backup restore if a migration was destructive.

## Incident runbook (first response)

| Symptom | Check | Action |
|---|---|---|
| Site 502/504 | PHP-FPM + Nginx logs, disk full? | Restart php-fpm; free disk; check slow queries |
| Health degraded: database | MySQL up? connections? | Restart MySQL; check `max_connections`, slow log |
| Health degraded: redis | Redis up/password? | Restart Redis; sessions/queues resume; users may re-login |
| Billing not ticking | Scheduler + Horizon running? failed jobs? | Restart supervisor programs; ticks are idempotent and catch up |
| Payments stuck pending | Provider status API, webhook log (`payment_webhooks`) | Expiry job re-verifies; never credit manually without provider proof + admin verification flow |
| Queue backlog growing | Horizon waits, failed jobs | Scale `HORIZON_MAX_PROCESSES`; fix failing job root cause |
| Suspected credential leak | Audit log, settings changes | Rotate APP_KEY only with plan (breaks encrypted settings); rotate provider keys in Admin Settings; force password resets; enable MFA enforcement |
| Data loss/corruption | — | Maintenance mode, restore latest backup, `finance:reconcile`, communicate |

## cPanel / shared hosting limitations

Not viable for production: no long-running Horizon/scheduler/Reverb
processes (billing ticks would not run), no Redis guarantees, no
Supervisor, PHP version/extension control is limited, websockets
unsupported, cron granularity and process limits break per-minute
jobs. A cPanel host can only serve a static marketing page. Use a
VPS (or Forge/Cloud/Railway/Render + managed MySQL/Redis).

## Security operations

- MFA: admins enroll at `/profile/security`; then set
  `security.mfa_enforce_privileged=true` (Admin Settings) — test on
  staging first so nobody locks themselves out. Recovery codes are
  single-use; lost authenticator + codes = manual DB reset by an
  operator with audit trail.
- Web Push: `php artisan push:generate-vapid-keys`, paste into Admin
  Settings `notifications.push_vapid_*` + subject, enable channel.
  Rotating keys invalidates existing subscriptions.
- Dependency audits monthly: `composer audit`, `npm audit` (fix
  critical/high within constraints; full test suite after).
- Secrets only in `.env` (600) or encrypted Admin Settings; never in
  git. Repo was scanned clean 2026-12-17 (Phase 11).
