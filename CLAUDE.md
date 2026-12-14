# ASK ASTRO — Agent Notes

Read `docs/MASTER_INSTRUCTIONS.md` and `docs/IMPLEMENTATION_PLAN.md` before any phase work.
Phase status and run/deploy commands: `docs/PHASE_1.md`.

- Fixed stack: Laravel 13, PHP 8.3+, Vue 3 + Inertia, Tailwind, MySQL 8, Redis, Sanctum,
  Reverb, Horizon, PWA, Pest, versioned REST API (`/api/v1`), Lucide icons. No Filament.
- Modular monolith: domain code in `app/Modules/{Identity,Settings,Audit,...}` with services;
  controllers stay thin.
- No fake integrations or non-functional buttons. No hardcoded translatable text —
  strings live in `lang/{en,ne,hi}/app.php` + `auth.php` and are shared to Vue via Inertia.
- Financial rules (later phases): server-side calculations only, integer paisa, immutable
  ledger, DB transactions + row locking, never trust frontend prices/balances/statuses.
- Migrations only; tests (Pest) for important logic; audit-log admin/financial actions.
- Before a phase: inspect repo/DB/docs, plan, preserve existing functionality.
  After a phase: migrate, run tests, check authorization + responsive layouts, update docs,
  list completed/pending, give exact run/deploy commands. Never mark incomplete work complete.
