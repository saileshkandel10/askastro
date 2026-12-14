# Deploying ASK ASTRO on Vercel

## Honest architecture note

ASK ASTRO is a Laravel 13 modular monolith with MySQL 8, Redis, Horizon
queues, a per-minute scheduler (consultation billing ticks, payment expiry,
settlement) and Reverb websockets. Vercel runs containers on Fluid compute
(`Dockerfile.vercel`, server listening on `$PORT`), which fits the **web
process**. It does not provide long-running workers, a scheduler, or
persistent disk. Therefore:

| Piece | On Vercel | Requirement |
|---|---|---|
| Web (Inertia/Vue + API) | ✅ `Dockerfile.vercel` (FrankenPHP) | — |
| MySQL 8 | ❌ external | Managed MySQL (e.g. PlanetScale, Aiven, Railway, RDS) |
| Redis (cache/session/queue) | ❌ external | Managed Redis (e.g. Upstash) |
| Horizon queue worker | ❌ | Long-running worker host (Railway/Render/VPS) |
| Scheduler (billing ticks!) | ❌ | Worker host running `php artisan schedule:work` |
| Reverb websockets | ❌ | Worker host running `php artisan reverb:start` behind TLS, or a hosted Pusher-compatible service |
| File uploads (KYC docs, proofs) | ❌ ephemeral disk | Private S3-compatible bucket |

Without the worker host, paid consultation billing ticks, payment expiry and
settlement jobs will not run. Do not take real payments on a Vercel-only
deployment.

## Preview deployment (demo only)

For a clickable preview with **ephemeral** data, set these Vercel env vars:

```
APP_ENV=production
APP_DEBUG=false
DB_CONNECTION=sqlite
SESSION_DRIVER=cookie
CACHE_STORE=file
QUEUE_CONNECTION=sync
BROADCAST_CONNECTION=log
```

The entrypoint migrates + seeds an SQLite database in `/tmp` on boot.
Data, uploads and sessions reset whenever the container is replaced.
Never use this mode for real users or money.

## Production deployment

1. Provision external MySQL 8 and Redis; note host/port/credentials.
2. Provision a worker host (small VPS / Railway / Render) running, from the
   same codebase and env:
   - `php artisan horizon`
   - `php artisan schedule:work`
   - `php artisan reverb:start` (behind TLS reverse proxy)
3. Configure a private S3 bucket for uploads (`FILESYSTEM_DISK=s3`).
4. In Vercel project settings, set environment variables:
   `APP_NAME, APP_ENV=production, APP_KEY` (stable, generated once),
   `APP_URL, APP_TIMEZONE=Asia/Kathmandu, DB_*` (external MySQL),
   `REDIS_*` (external Redis), `CACHE_STORE=redis, SESSION_DRIVER=redis,
   QUEUE_CONNECTION=redis, BROADCAST_CONNECTION=reverb, REVERB_*`
   (pointing at the worker host), `MAIL_*`, and provider credentials via
   the admin Configuration Center (encrypted) where supported.
5. Run migrations once against production MySQL from a trusted machine:
   `php artisan migrate --seed --force` (or set `RUN_MIGRATIONS=true` for
   the first deploy only, then remove it).
6. Deploy: import `github.com/saileshkandel10/askastro` in Vercel — it
   detects `Dockerfile.vercel` — or deploy via the Vercel connector/CLI.
7. Verify: `/api/v1/health` reports database + redis ok, login works,
   `/astrologers` loads, and the worker host processes a test job.

## Recommendation

For the Nepal MVP, a single small VPS (or Laravel Forge/Cloud) running web +
Horizon + scheduler + Reverb + MySQL + Redis is simpler, cheaper and safer
than splitting across Vercel + external services. Use Vercel for previews.
