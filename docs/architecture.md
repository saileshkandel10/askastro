# ASK ASTRO — Architecture (summary)

Modular monolith: Laravel 13 / PHP 8.3+, Vue 3 + Inertia, Tailwind,
MySQL 8, Redis, Sanctum, Reverb, Horizon, PWA. Domain code in
`app/Modules/{Identity,Settings,Audit,Admin,Platform,Notifications,
Localization,Astrologers,Finance,Consultations,Astrology,Ai,Live,
Stories,Puja,Shop,Courses,Cms,Marketing,Support,Analytics}`;
controllers stay thin, services own rules, API v1 at parity with web.

Processes: web (Nginx+PHP-FPM), Horizon (queues), scheduler
(per-minute billing ticks etc.), Reverb (websockets). See
`PRODUCTION.md` for topology, `DEPLOY_VERCEL.md` for preview limits.

Detailed docs: `architecture/system-architecture.md`,
`architecture/module-breakdown.md`, `architecture/database-design.md`,
`architecture/api-architecture.md`, phase reports `PHASE_1.md` …
`PHASE_11.md`, design system in `design/`.

Key invariants: server-side money (integer paisa, immutable ledger),
never trust frontend prices/balances/statuses, no fake integrations
(unconfigured providers return honest 503/skipped states), no
fabricated astrology/AI results, trilingual en/ne/hi with no
hardcoded translatable strings, permission-guarded admin + audit log.
