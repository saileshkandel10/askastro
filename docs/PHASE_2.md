# ASK ASTRO – Phase 2 (Astrologer Marketplace) Report

Date: 2026-12-14 · Status: **complete and verified**

## Environment restoration (VM was replaced)

PHP/Composer/MySQL/Redis binaries were gone; project code, `vendor/` and
`node_modules/` persisted. Reinstalled per `docs/PHASE_1.md` (Ubuntu 24.04,
single-mirror apt override to avoid the dual-mirror stall): PHP 8.3.6,
Composer 2.11.4, MySQL 8.0.46, Redis 7.0.15, started manually (no systemd).
Recreated `ask_astro` + `ask_astro_testing` DBs/user, `migrate --seed`,
and verified the Phase 1 baseline **before** Phase 2 work:
**115 Pest tests passed (1,614 assertions)**.

## Completed

### Database (1 migration, 15 tables, factories for every model)
`astrologer_profiles` (slug, status draft/pending/corrections_requested/
approved/rejected/suspended, is_active/is_visible, online_status +
last_seen_at, profile_completion, agreement stamp, payout fields with
**bank account encrypted + masked**, rating aggregates),
`astrologer_documents` (certificate/identity/payout_proof/other, private
disk, verification status, reviewer), `specializations` (en/ne/hi names)
+ pivot, `astrologer_languages`, `astrologer_pricing` (per-minute paisa),
`astrologer_availability` (weekly windows + breaks),
`astrologer_schedules` (slot duration/buffer/min-notice/max-advance —
kept as its own table per the brief), `astrologer_exceptions`
(holiday/custom/break), `astrologer_status_logs`, `astrologer_reviews`
(consultation_id nullable until Phase 4, unique per customer+consultation),
`astrologer_favorites`, `pricing_rules`, `pricing_snapshots` (immutable —
update/delete throw), `astrologer_slot_reservations`.
Seeded: 12 specializations (en/ne/hi), global + per-service default pricing
rules (chat NPR 20/min, audio 30, video 40 from settings), 9 new
permissions (48 total), 7 settings, 21 notification templates.
**No fake astrologers seeded** — marketplace starts empty until real
applications are approved.

### Onboarding (`/astrologer/apply`)
"Become an Astrologer" in public nav + customer dashboard. 6-step wizard
(personal → professional+rates → specializations/languages → documents →
payout → agreement & submit) with draft save/resume at any step,
server-computed completion %, per-step + submit validation (identity
document, ≥1 specialization/language, payout, agreement required).
Agreement text/version from settings (localized fallback), consent recorded
in `user_consents`. Documents validated (PDF/JPG/PNG/WebP ≤5 MB), stored on
the **private disk**, owner-only download. Status tracking with reviewer
notes; editable in draft/corrections/rejected; resubmit supported.
**Astrologer role granted on approval only.**

### Admin verification (`/admin/astrologers`, permission-gated)
Queue with status filter/search/pagination + pending count, application
detail (all sections, masked payout), secure document viewer (streamed
from private disk, **every view audit-logged**), approve / reject /
request-corrections / suspend / reactivate (reason required where
applicable), verification history from `astrologer_status_logs`.
Every action: status log + audit log + localized DB notification
(+ mail on approval). Specializations CRUD and pricing-rules management UI
included. New permissions: `astrologers.view/approve/reject/
request-corrections/suspend/reactivate`, `specializations.manage`,
`pricing.manage`, `reviews.moderate` (support_agent gets view-only).
Full API v1 parity (`/api/v1/admin/astrologers…`, specializations,
pricing-rules).

### Astrologer dashboard
Profile management (same wizard, approved profiles editable), completion
indicator, specializations/languages/experience/certificates, per-service
pricing (admin min/max bounds enforced), availability calendar (weekly
editor, breaks, exceptions/holidays/custom hours, timezone, schedule
settings), online/busy/offline switch (persisted + last_seen, reflected
publicly), consultation history (real slot reservations, honest empty
state), reviews received + aggregate, notifications (real DB
notifications, mark-all-read). Applicants see application status instead
of tools; tools 403 until approved.

### Public marketplace (`/astrologers`, `/astrologers/{slug}`)
Real DB search (name/headline/bio/specialization), filters (specialization,
language, online-only, service, price range, min rating, min experience,
country), sorting (recommended/price↑/price↓/rating/experience/newest),
server pagination. Cards/detail: verified badge, online status, resolved
per-service rates, languages, specializations, experience, ratings +
published reviews (paginated), next-slot availability preview in the
viewer's timezone, favorite toggle + favorites list. **Only approved +
active + visible profiles appear** (detail 404 otherwise, API too).
No dead consultation buttons — detail page states honestly that paid
consultations open with the wallet phase.

### Availability engine
Weekly windows − breaks − exceptions (holiday/custom/break) − existing
reservations, with buffer, minimum notice and max-advance. Times are
wall-clock in the astrologer's timezone, computed as UTC instants,
rendered in the viewer's timezone (tested Kathmandu/UTC/New York across a
date boundary). `GET /api/v1/astrologers/{slug}/slots?from&to&timezone`.

### Pricing engine
Server-side only, integer paisa. Priority: **promotional (in window) >
astrologer-specific (admin rule, then astrologer's own rate) >
country-specific > service-specific > global default > settings fallback**;
within a scope: service-specific beats any-service, then higher priority,
then newest. Admin configures global/service/country/astrologer/promo
rules; astrologers set own rates within settings bounds
(`pricing.min/max_rate_paisa`). Confirmation freezes an immutable
`pricing_snapshots` row (rate, currency, commission %, rule provenance).

### Reservations (ahead of Phase 4, no fake checkout)
Authenticated API creates a confirmed slot reservation: transactional,
row lock on the profile + overlap check (double-booking prevented and
tested), pricing snapshot attached, audit-logged, cancellable by customer/
astrologer/admin. No payment is taken or claimed (wallet = Phase 3).

### i18n
223 `app.astrologer.*` keys × en/ne/hi at parity (test-asserted by the
existing parity test), localized notification templates, no hardcoded
user-facing strings in new Vue pages.

## Verification
- **Pest: 130 passed (1,796 assertions)** on SQLite **and** MySQL 8
  (115 Phase 1 + 15 new: onboarding/submit validation, KYC lifecycle +
  role grant + logs/notifications, document authorization, visibility
  rules, search/filters/sort/pagination, favorites, online switch, review
  aggregates, pricing priority + snapshot immutability, availability
  breaks/holidays/custom, timezone conversion, double-booking prevention,
  reservation API). Two Phase 1 count expectations updated for Phase 2
  seed data; one dashboard test updated for applicant status view.
- `migrate --seed` twice on MySQL — idempotent.
- `npm run build` succeeds (chunk-size warning only). Pint clean on new code.
- Live smoke (`artisan serve`): `/`, `/astrologers`, `/login`, `/register`,
  manifest, `/api/v1/health` (DB+Redis ok), `/api/v1/astrologers`,
  `/api/v1/specializations` all 200; guests redirected to login from
  `/admin/astrologers` and `/astrologer/apply`. Marketplace correctly
  empty (no fake listings).
- Routes: 250.

## Pending / honest limitations
- Paid consultations, wallet and payments are Phase 3/4 — reservation API
  exists but there is deliberately **no public booking checkout UI** yet.
- Presence is DB-persisted truth; Reverb broadcast of presence changes is
  not wired yet (Phase 4 realtime).
- Reviews can be created via factory/admin data only until consultations
  exist (Phase 4); moderation UI is the `reviews.moderate` permission +
  status field, no dedicated admin page yet.
- Astrologer photo upload reuses the account avatar; no gallery.
- Documents on local private disk (move to S3-compatible private bucket
  before production, per roadmap decision #7).
- JS bundle ~609 kB (code-splitting deferred).

## Run
```bash
cd ~/workspace/ask-astro
php artisan migrate --seed   # idempotent; seeds specializations + pricing rules, NO fake astrologers
php artisan serve            # http://127.0.0.1:8000  (/astrologers, /astrologer/apply, /admin/astrologers)
npm run dev                  # or npm run build
php artisan horizon
php artisan reverb:start
php vendor/bin/pest
# MySQL suite:
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing DB_USERNAME=ask_astro DB_PASSWORD=... php vendor/bin/pest
```

Next per roadmap: Phase 3 — wallet, ledger and Nepal payment gateways
(decisions needed: eSewa/Khalti/FonePay merchant accounts, refund policy).
