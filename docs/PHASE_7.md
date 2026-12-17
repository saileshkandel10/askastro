# ASK ASTRO – Phase 7 (e-Puja Marketplace) Report

Date: 2026-12-17 · Status: **complete and verified locally** (limitations listed honestly).
No fake catalog: only six admin-editable ritual **category names** are seeded;
services/packages/add-ons exist only when an admin creates them, and public
pages show honest empty states until then. No simulated payment success —
bookings are paid from the wallet through the Phase 3 ledger only.

## Verification

- Baseline first: **252 Pest tests green** on SQLite before Phase 7 work.
- Final: **275 Pest tests passed (3,387 assertions) on SQLite and on MySQL 8**
  (`ask_astro_testing`). Phase 7 added 23 tests
  (`tests/Feature/Puja/PujaMarketplaceTest.php`) covering: public discovery
  search/filter/detail + inactive hiding, no seeded priced services, admin
  catalog CRUD permission guard + audit, price/package/add-on/policy snapshot
  immutability after catalog price changes, client-amount ignoring, booking
  idempotency, wallet hold + commission snapshot + duplicate-pay single charge,
  insufficient balance blocking (booking stays `PENDING_PAYMENT`, nothing
  posted), full lifecycle assign→accept→start→evidence→complete→confirm with
  balanced journal + ledger reconciliation, provider double-booking conflict,
  reassignment history + audit, auto-assign eligibility, cancellation refund
  tiers (full/partial/none) with exact wallet balances, admin full-refund
  cancel, dispute partial refund from hold, post-capture refund clawback of
  provider earnings + commission, unauthorized transitions + IDOR (web + API),
  timezone conversion (Kathmandu vs UTC wall time), provider onboarding state
  machine (draft→submitted→under_review→needs_correction→approved→suspended→
  reactivated, rejected→draft reapply), KYC private storage + admin download
  audit, payout encryption at rest + masking, role granted on approval only
  and removed on suspension, provider decline → reassignment queue, API v1
  parity, offline location/region enforcement, auto-confirm job.
- `migrate --seed --force` run twice on MySQL and twice on a fresh SQLite
  file: idempotent, safe for the Vercel preview entrypoint. (One MySQL-only
  bug was caught and fixed during verification: an auto-generated index name
  exceeded MySQL's 64-char limit; indexes are now explicitly named.)
- `npm run build` passed (existing large-chunk warnings only).
- Routes: **651 total** (Phase 6: 561; +90 puja routes web + API v1).
- i18n parity: **2,265 `app.*` keys** each in en/ne/hi (+284 puja keys).
- Local smoke (MySQL + Redis): `/`, `/e-puja`, `/api/v1/puja/services`,
  `/api/v1/health` all 200; catalog API returns an honest empty list.

## Catalog

`app/Modules/Puja` — categories, services, packages, add-ons with trilingual
name/description/materials, integer-paisa prices, duration, online/offline
modes, materials, location requirements, regional availability (empty =
everywhere), cancellation-policy text, active/sort ordering. Admin CRUD at
`/admin/puja/catalog` (`puja.catalog.manage`, audit-logged; deleting a
booked service deactivates it instead, deleting a non-empty category is
refused). Public discovery `/e-puja` + detail `/e-puja/{slug}` with
search/category/mode/region/sort filters; API `/api/v1/puja/categories`,
`/api/v1/puja/services[/{slug}]`.

## Provider onboarding

Application at `/e-puja/provider/apply`: display name, bio, skills,
languages, service areas, modes, offered services, weekly availability +
unavailable dates, timezone, payout method + details (**encrypted cast,
only ever shown masked**), terms acceptance with version. KYC documents
(identity/certificate/other, jpg/png/webp/pdf ≤10MB) on the **private**
disk; download is owner-or-`puja.providers.view` only and staff views are
audit-logged. States: `draft → submitted → under_review → approved |
needs_correction | rejected`, `needs_correction → submitted`,
`rejected → draft` (reapply), `approved ↔ suspended`. Submission requires
display name, languages, area/mode, payout details, terms and an identity
document. Admin review at `/admin/puja/providers`
(`puja.providers.view` / `.review`), every action audit-logged; the
`puja_provider` role (and `puja.provider.operate`) is granted **on approval
only** and removed on suspension.

## Booking lifecycle & money

States `PENDING_PAYMENT → CONFIRMED → AWAITING_ASSIGNMENT → ASSIGNED →
SCHEDULED → IN_PROGRESS → COMPLETED`, plus `CANCELLED`, `REFUNDED`,
`DISPUTED`; every change is validated against `PujaBooking::TRANSITIONS`
and recorded in `puja_booking_events`. Booking captures service/package/
add-ons, date/time + timezone (converted server-side to app timezone),
mode, offline address/city/region, contact phone, family + sankalp details,
instructions — with **price, policy and provider snapshots**; the client
never supplies amounts. Lead time / max advance are settings
(`puja.booking_lead_hours` 12, `puja.max_advance_days` 90).

Payment is a **wallet hold** (available/promo → reserved, promo-first):
commission is resolved via `CommissionService` (service scope `e_puja`,
falling back to the global rule/settings) and **snapshotted at payment
time**; the hold expiry is extended past service end + dispute window so
the generic hold-expiry job can never release a live booking. Duplicate
pay is a no-op (deterministic idempotency key `puja:pay:{uuid}`);
insufficient balance blocks with 422 and posts nothing. Zero-total
bookings confirm without a hold.

Assignment is admin manual, admin auto-assign, or automatic on payment
(`puja.auto_assign`, default off). Eligibility: approved + available,
mode, offline service area, offered-services pivot (when set), unavailable
dates, weekly availability slots, and **transactional double-booking
prevention** (provider row locked, overlap check on
ASSIGNED/SCHEDULED/IN_PROGRESS). Reassignment and provider decline keep
full assignment history. Provider accepts (`ASSIGNED → SCHEDULED`), starts
(no earlier than 60 min before, admin override), uploads completion
evidence (photo/video file on private disk, video link, or note — at least
one required), completes. Customer confirms → **capture**: one balanced
journal debiting reserved, crediting provider pending earnings (net) and
platform commission (4000); earnings are `AstrologerEarning` rows
(`service=e_puja`) so settlement/withdrawal reuse the finance pipeline,
with a `CommissionRecord` from the snapshot. No confirmation within
`puja.dispute_window_hours` (72) → hourly `PujaAutoConfirmJob` captures.

Cancellation uses the **policy snapshot** tiers (settings
`puja.cancel_full_refund_hours` 72 / `puja.cancel_partial_refund_hours` 24 /
`puja.cancel_partial_refund_percent` 50): the refund share is released
back to available/promo, the fee share is captured split
provider/commission when assigned (else platform). Admin cancel always
refunds 100%. Disputes (pre-confirmation) resolve to release-to-provider,
full or partial refund from the hold. Post-capture admin refunds claw back
pending/available provider earnings and reverse commission via
`WalletService::refundConsultation`; any shortfall becomes a provider
receivable (ledger account `1300`, seeded by `PujaSeeder`).

Notifications are in-app (database) via `PujaNotification` (template-ready,
localized en/ne/hi fallback lines) to customer, provider and admins on
booking confirmed/created, assigned, scheduled, unassigned, started,
completed, captured, cancelled, disputed, dispute resolved, refunded and
provider application events.

## Surfaces & permissions

- Customer: `/e-puja`, `/e-puja/{slug}`, `/e-puja/bookings[/{uuid}]`
  (pay/cancel/confirm/dispute, wallet balance, refund-% preview, timeline,
  evidence). IDOR-safe: other customers' bookings 404.
- Provider: `/e-puja/provider/apply`, `/e-puja/provider` dashboard
  (assigned bookings, accept/decline/start/evidence/complete, availability,
  pending/available earnings + earning history).
- Admin: `/admin/puja` (reports + bookings + assign/auto-assign/start/
  cancel/refund/dispute resolution), `/admin/puja/catalog`,
  `/admin/puja/providers`.
- API v1 parity for all of the above under `/api/v1/puja/*` and
  `/api/v1/admin/puja/*` with the shared envelope; `PujaException` maps to
  stable error codes in `bootstrap/app.php`.
- Permissions `puja.book`, `puja.provider.operate`, `puja.catalog.manage`,
  `puja.providers.view/review`, `puja.bookings.view/manage`,
  `puja.refunds.manage`, `puja.disputes.resolve`, `puja.reports.view` are in
  `config/askastro.php`, the `RolePermissionSeeder` matrix (customer/
  astrologer/vendor/instructor book; finance refunds/reports; support
  bookings/providers/disputes; content catalog; admin/super-admin all) and
  `PujaSeeder`, enforced by route middleware + service-level ownership
  checks. Nav links added (public header, customer sidebar, admin sidebar).
- Settings group `puja`: enabled, auto_assign, lead/advance windows,
  cancellation tiers, dispute window, terms version/text — seeded
  idempotently, admin-editable in the Configuration Center.

## Run / test / deploy

```bash
cd ~/workspace/ask-astro
php artisan migrate --seed        # idempotent; categories/permissions/settings
php artisan serve                 # /e-puja, /e-puja/provider/apply, /admin/puja
npm run build
php artisan horizon               # queues (auto-confirm job)
php artisan schedule:work         # hourly PujaAutoConfirmJob + finance jobs
php vendor/bin/pest               # SQLite (275 tests)
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php vendor/bin/pest
```

Deploy as before (see `docs/DEPLOY_VERCEL.md`): the Vercel preview
entrypoint migrates + seeds ephemeral SQLite on boot, which now includes
the puja tables/categories. Production still needs external MySQL/Redis +
worker host (scheduler for auto-confirm + settlement) and private
S3-compatible storage for KYC/evidence uploads.

## Pending (honest)

- No real services, packages, prices or providers exist until admins
  create catalog entries and approve providers — by design (no fake
  offerings). Commission uses the existing global 20% rule unless an
  `e_puja` service-scope rule is created in Admin → Finance.
- Payment is wallet-only (recharge via existing Phase 3 providers/manual
  transfer first); there is no direct gateway checkout for a booking.
- Provider payout uses the existing earnings settlement + withdrawal flow;
  payout details collected at onboarding are stored for ops reference and
  are not yet wired to an automated payout rail.
- Weekly availability is stored and enforced for auto-assign eligibility;
  there is no provider-facing weekly-slot editor UI yet (unavailable dates
  + accepting toggle + offered services are editable; weekly slots can be
  set via API/application payload).
- Evidence/KYC files are on the local private disk; move to private
  S3-compatible storage before production (same caveat as Phase 3 proofs).
  No video transcoding/duration checks (size + mime only).
- No customer reviews/ratings for puja providers yet; no calendar/reminder
  notifications beyond the in-app events above.
- JS bundle chunk-size warning pre-existing.
