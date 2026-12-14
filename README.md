# ASK ASTRO

Vedic astrology consultation marketplace — Nepal first (English / Nepali / Hindi), international later.
Responsive website + installable PWA, with a Flutter-ready versioned REST API.

**Stack (fixed):** Laravel 13 · PHP 8.3+ · Vue 3 + Inertia.js · Tailwind CSS · MySQL 8 · Redis ·
Sanctum · Reverb · Horizon · Pest · Lucide icons. No Filament.

## Status

Phase 1 (Foundation) complete — see [docs/PHASE_1.md](docs/PHASE_1.md) for completed/pending
features and exact run/deploy commands. Master rules: [docs/MASTER_INSTRUCTIONS.md](docs/MASTER_INSTRUCTIONS.md).
Roadmap: [docs/IMPLEMENTATION_PLAN.md](docs/IMPLEMENTATION_PLAN.md).

## Quick start (local)

Prerequisites: PHP 8.3+ with mysql/redis/mbstring/xml/curl/zip/bcmath/intl/gd extensions,
Composer 2, Node 20+, MySQL 8, Redis.

```bash
cp .env.example .env        # fill DB_* and REVERB_* values
composer install
php artisan key:generate
php artisan migrate --seed
npm install
npm run build               # or: npm run dev
php artisan serve           # http://127.0.0.1:8000
php artisan horizon         # queues (separate terminal)
php artisan reverb:start    # websockets (separate terminal)
php vendor/bin/pest         # tests
```
