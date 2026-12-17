# ASK ASTRO — Deployment (summary)

- Production target + runbook + release checklist + incident
  playbook: `PRODUCTION.md`. Config examples: `deploy/` (Nginx,
  PHP-FPM, MySQL, Redis, Supervisor, cron, logrotate, env template).
- Vercel preview (ephemeral SQLite demo only, no workers):
  `DEPLOY_VERCEL.md`. Do not take real payments on Vercel-only.
- Readiness blockers before launch: `PRODUCTION_READINESS.md`.
- Smoke/load: `scripts/smoke.sh`, `scripts/load-test.php`,
  `scripts/load-test.k6.js`. Backups: `scripts/backup.sh` /
  `scripts/restore.sh`.
