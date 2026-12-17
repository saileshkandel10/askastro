# ASK ASTRO — Production Readiness Report

Date: 2026-12-17 · Phase 11 · **Verdict: NOT production-ready.**
The codebase is feature-complete through Phase 11 and hardened
(PWA/push/MFA/security headers/performance/backups/docs), but launch
is blocked by credentials, legal review, hosting and operational
items below. Do not take real payments or onboard real users until
all **Critical/High** blockers are cleared and re-verified on staging.

Severity: Critical = cannot launch safely · High = launch would be
broken/risky for real users/money · Medium = degraded feature ·
Low = polish. Owner: User = business owner decision/action ·
Ops = whoever runs the server · Dev = code change needed.

| ID | Severity | Blocker | Owner | Remediation |
|---|---|---|---|---|
| B-01 | Critical | No production hosting chosen (Vercel preview is ephemeral SQLite, no Horizon/scheduler/Reverb) | User | Provision VPS/Forge/Cloud per `docs/PRODUCTION.md`; external MySQL+Redis if splitting |
| B-02 | Critical | Payment merchant credentials missing (eSewa prod, Khalti, FonePay bank onboarding, connectIPS enrolment, Stripe keys) | User | Complete merchant onboarding; set encrypted settings; sandbox E2E each provider on staging |
| B-03 | Critical | Policy pages are DRAFTS pending legal review (terms/privacy/refund/disclaimer banner until admin publishes reviewed text) | User | Lawyer review (Nepal law, payments, astrology disclaimer, data protection); publish with legal_reviewed |
| B-04 | High | Agora credentials missing — audio/video consultations + live video untested against a real project (token structure only) | User | Create Agora project, set App ID/Certificate + webhook secret, validate call + token renewal + webhook on staging |
| B-05 | High | AI provider key/model missing — AI Astro honestly unavailable | User | Set provider key/model/cost in `/admin/ai`, validate streaming + safeguards with real provider |
| B-06 | High | Mail/SMS/push providers unconfigured (channels ship disabled; push sender now implemented but no VAPID keys/subscriptions yet) | User/Ops | Configure SMTP + SMS adapter; `push:generate-vapid-keys` into settings; test real inbox/device delivery |
| B-07 | High | Private uploads on local disk (hardcoded `local` in modules) — fine on single VPS + backups, breaks on multi-server/Vercel and complicates scaling | Dev/Ops | Either commit to single-VPS + off-server backups, or refactor disks to configurable S3 + migrate files |
| B-08 | High | No error tracking (Sentry/Flare) or uptime alerting configured | Ops | Install SDK (PII scrubbing), uptime check on `/api/v1/health`, alert routing |
| B-09 | High | Backups exist but off-server copy + schedule not set up on a real server; RPO up to 24h (no binlog PITR) | Ops | Install cron + rclone/S3 copy, alert on failure, quarterly restore rehearsal |
| B-10 | High | Pricing/commission defaults are placeholders (consultation rates, membership NPR 499/999, gift/course/shop commissions) | User | Decide final pricing/commission; update settings/admin data |
| B-11 | Medium | External astrology API credentials absent (built-in engine is default; accuracy validation vs reference charts still recommended) | User/Dev | Decide provider; validate kundli/panchang against trusted references before marketing accuracy |
| B-12 | Medium | CSP is report-only; enforcing needs staging report review (Agora/Reverb/embeds) | Ops/Dev | Set CSP_REPORT_URI on staging, review, flip `CSP_MODE=enforcing` |
| B-13 | Medium | MFA implemented but no admin has enrolled; enforcement off by default | User/Ops | All admins enroll, then enable `security.mfa_enforce_privileged` |
| B-14 | Medium | PWA screenshots missing from manifest (none captured from real device); install/update/push flows not yet verified on real Android/iOS | Dev/User | Device QA pass; add real screenshots; verify push on Chrome Android + iOS PWA |
| B-15 | Medium | npm audit could not run in build VM (registry policy 403); composer audit clean after Phase 11 updates | Dev | Run `npm audit` in CI/normal network before launch; fix critical/high |
| B-16 | Medium | Load capacity unproven beyond local dev server (200 req @ conc 10, all 200, p50 611ms on `artisan serve`); catalogs were near-empty | Ops/Dev | k6 against staging with realistic data; tune PHP-FPM/Horizon/MySQL |
| B-17 | Medium | Domain, logo/brand assets, support email/phone, bank details for manual payments not finalized in settings | User | Finalize brand + contact + manual-payment details; replace placeholder seed content |
| B-18 | Low | Invoice is text receipt, not VAT/branded PDF; tax treatment undecided | User | Finance/tax advice; implement PDF/VAT invoice if required |
| B-19 | Low | Coupon scopes consultation/ai and membership shop/consultation discounts stored/validated but not redeemed in those checkouts | Dev | Wire redemption or hide those options in admin |
| B-20 | Low | No Inertia SSR (SEO meta is server-rendered in blade; acceptable) | Dev | Only revisit if SEO data demands it |

## Verified ready (Phase 11 evidence)

- 348 tests (SQLite + MySQL), build passing, route-level code
  splitting (main bundle 388 kB / gzip 123 kB, Agora lazy).
- PWA manifest/icons/offline/install/update; SW cache denylist
  behavior-tested (Node harness) — private/auth/API never cached.
- Native Web Push sender (RFC 8291/8292) crypto-verified in tests;
  delivery logging honest; gone subscriptions pruned.
- MFA TOTP end-to-end (web + API + enforcement), security headers,
  rate limits, upload mime hardening, Sanctum token expiry.
- Hot-path indexes, public-data Redis cache with invalidation,
  pricing N+1 eliminated, query counts 4–6 on key public pages
  (warm cache, seeded data).
- Health endpoint, Horizon/scheduler config, backup/restore scripts
  rehearsed into a scratch DB (160 tables), smoke + load scripts.
- `composer audit`: 26 advisories → patch-updated → clean.

## Go-live gate

All Critical + High blockers cleared, staging smoke + payment/Agora/
AI/push E2E evidence recorded, backups running off-server, error
tracking + uptime alerts live, legal pages published. Then follow
the release checklist in `docs/PRODUCTION.md`.
