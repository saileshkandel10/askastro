# ASK ASTRO — Final Independent Audit & Remediation

Date: 2026-12-17 · Baseline: `main` 7f9cbb3 (Phases 0–12, 360 tests) ·
Auditor: independent pass, skeptical of phase-doc claims; every finding
below was verified in code and, where fixed, pinned by a regression test
in `tests/Feature/FinalAuditTest.php` (18 tests).

## Release recommendation: **NOT READY** (production) / **READY AFTER BLOCKERS** (controlled pilot)

The codebase is substantially sound: immutable double-entry ledger,
row-locked money paths, server-side pricing, permission-gated admin
(430 admin routes audited), honest unconfigured-provider states. This
audit found and fixed 1 Critical and 12 High issues (below). Even with
those fixed, production launch remains blocked by non-code items that
no audit can clear: **no production hosting, no payment merchant
credentials, no Agora/AI/mail/SMS credentials, policy pages still
legal-review drafts, pricing/commission placeholders undecided, no
error tracking/uptime alerting, backups not running off-server**
(see `docs/PRODUCTION_READINESS.md` B-01…B-10 — re-verified, still
accurate). A **controlled pilot** (manual bank transfer + chat
consultations only, invited users, single VPS) is reasonable once the
pilot blockers in §6 are done. Never take real gateway payments until
each provider is sandbox-E2E-verified on staging with real merchant
accounts and Nepal legal/accounting review of stored wallet value,
refunds, commissions and payouts is complete.

## 1. Method & evidence

- Read AGENTS.md, PRODUCTION_READINESS, phase docs; compared against
  the prompt book (`ASK_ASTRO_Phase_Wise_Development_Prompts.docx`,
  Phases 0–12 + FINAL). Verified claims in code, not docs: 603 PHP
  files, 998 routes (430 admin), 157 Vue pages, 161 tables.
- Route audit: every admin route carries `EnsurePermission` except
  `api/v1/admin/reports/phase6` (controller-checked; gate added, F-19).
  Unauthenticated writes are only auth/OTP/contact/webhooks/guest-cart/
  live-guest/stories-view — each inspected.
- Critical scenarios exercised by existing + new tests: duplicate
  callbacks/webhook replay/invalid signatures, concurrent wallet spend
  (row locks + `scripts/finance-race-test.php`), simultaneous
  consultation starts (per-astrologer lock + busy check), duplicate
  billing intervals (unique `(session, period_index)` + idempotent
  capture keys), insufficient balance/grace/refund/dispute clawback
  (receivable 1300), commission change after historical txn (snapshots
  in shop/courses/puja/gifts/consultation metadata), FX rounding
  (bcmath half-up, `Money::convert`), duplicate withdrawal, inventory
  race (variant row locks), duplicate orders, partial refunds
  (cumulative rounding), IDOR (birth profiles, reports, chats, lesson
  files signed+rechecked, tickets, orders — ownership checks verified),
  privilege escalation, malicious uploads (sniffed mime allowlists,
  server-generated names, private disks), OTP/AI/coupon/referral abuse
  + rate limits, secrets scan, ledger reconciliation (§4).
- Secrets scan: full git history (14 commits) — no live keys, private
  keys or `.env` committed; only public sandbox merchant ids and
  prefix checks. Frontend exposes only `VITE_REVERB_APP_KEY` (public
  by design). No `v-html`, no debug dumps, no `guarded=[]`.
- Dependency audit: no composer binary in VM and npm registry audit is
  policy-blocked (403). Packagist security-advisories API checked
  against all 146 locked packages with affected-range matching:
  **0 affected** (2 parser false positives manually cleared).
  `npm audit` must still run in CI before launch (B-15).

## 2. Issue register — fixed in this audit

Severity: Critical = exploitable privilege/money loss · High = money,
auth or data-integrity failure under realistic conditions · Medium =
abuse/degradation · Low = polish/ops.

### Critical

| ID | Finding (evidence) | Impact | Fix |
|---|---|---|---|
| F-01 | **Super-admin self-grant via API role sync.** `AdminUserRoleController` called `RoleService::sync()` with no super-admin guard, bypassing `AdminManagementService::guardSuperAdminGrant`. Any `roles.update` holder (admin) could `PUT /api/v1/admin/users/{self}/roles {roles:[super_admin]}`, or strip the last super admin. | Full platform takeover by a non-super admin. | Guard in `RoleService::sync/assign` (actor-aware): non-super cannot grant/strip `super_admin`/`admin`; last super admin cannot be stripped. Tests: direct endpoint + last-super. |

### High (all fixed)

| ID | Finding | Fix |
|---|---|---|
| F-02 | **Privileged registration default role.** `registration.default_role` accepted any role incl. `super_admin`/`astrologer`/`shop_vendor` (approval/KYC bypass); every signup would receive it. | Registration always assigns `customer`; settings validation whitelists `customer` only. |
| F-03 | **Role minting beyond own permissions.** `roles.create/update` allowed granting permissions the actor lacks (e.g. admin adding `permissions.update`). | `guardPermissionSubset` in `AdminManagementService::createRole/updateRole`. |
| F-04 | **Suspended/deactivated users kept access.** Status checked only at login; existing session/Sanctum token (30-day) remained fully valid. | New `EnsureAccountActive` middleware (web+api, status re-read from DB). |
| F-05 | **Coin-package refund kept coins.** Refund debited coin liability but never clawed back `coin_balance` — customer kept/redeemed coins *and* got refunded. | Proportional coin clawback in `WalletService::debitForRefund`; blocks when coins already redeemed (mirrors spent-wallet policy). |
| F-06 | **Webhook event-id poisoning.** Invalid-signature Stripe delivery was stored `processed_at`, so the genuine signed retry was discarded as duplicate — payment never credited. | Only valid deliveries mark processed; valid retry supersedes poisoned row; unique-race handled. |
| F-07 | **Unauthenticated payment-state mutation.** eSewa `?failed=1`/forged signature, FonePay forged DV, Stripe `?cancelled=1` marked payments failed/cancelled — anyone knowing the uuid/PRN could kill a pending payment. | Invalid/unauthenticated signals return `pending`; only authoritative lookup/signed data mutates state. Two existing tests updated with justification. |
| F-08 | **Cross-user idempotency replay.** Client keys are globally unique: another user's withdrawal key returned their withdrawal; coin-redeem key replayed their journal; puja key collision 500'd. | Ownership checks (withdrawal, redeem); puja key scoped `u{customer}:`. |
| F-09 | **Stale-payment expiry race.** `expireStalePayments` unconditionally overwrote status — a concurrently completed (credited) payment could become `expired`, breaking refund/duplicate handling. | Conditional update `whereIn(pending,processing)`. |
| F-10 | **Shop gateway order unpayable after expiry.** Server-fixed idempotency key returned the expired/failed payment forever. | Terminal attempt mints `:retry:N` attempt. |
| F-11 | **Duplicate refund double-pay.** Random refund idempotency key; duplicate admin submit refunded twice (bounded only by total); Stripe refund had no provider idempotency key and ran inside the DB transaction. | Deterministic cumulative key + optional client `idempotency_key` (web+API); Stripe `Idempotency-Key` header. |
| F-12 | **Shop sub-order state races.** Cancel/transition checked status before the lock only; concurrent ship+cancel could refund after fulfillment; fulfill decremented stock even with no active reservation. | In-lock status recheck; fulfill no-ops without active reservation. |
| F-13 | **Admin hard-delete 500 / history loss.** Deleting a user with wallet/orders hit restrict FKs as a 500 (comment in code admitted the revisit was pending). | Guard with validation error: deactivate instead. |

### Medium (fixed unless noted)

| ID | Finding | Fix / status |
|---|---|---|
| F-14 | OTP verify check-then-increment race: concurrent guesses could exceed `max_attempts`; code could verify twice. | Row lock + outcome-returned transaction (attempt increment commits). |
| F-15 | JSON-LD stored XSS: vendor/instructor/blog names into `<script type=ld+json>` without `JSON_HEX_TAG` (`</script>` breakout). | `JSON_HEX_TAG|JSON_HEX_AMP` in `app.blade.php`. |
| F-16 | Settings uploads: `file` type had no mime allowlist (arbitrary file to public disk); SVG logo stored unsanitized (same-origin script on direct navigation). | Mime allowlist; SVG script/event-handler/`javascript:` stripping on store. |
| F-17 | Web-push blind SSRF + endpoint hijack: user-supplied https endpoint POSTed by server (internal hosts allowed); subscribing a victim's endpoint reassigned it. | Private/reserved/loopback host rejection at subscribe + send; cross-user endpoint reassignment blocked. Residual: DNS rebinding between check and connect. |
| F-18 | Password change/reset (web) left Sanctum tokens valid. | Tokens revoked in `ProfileService::changePassword` + web reset. Note: API password change now also revokes the current token (re-login required). |
| F-19 | `api/v1/admin/reports/phase6` lacked dashboard/MFA gate (controller permission check existed). | Middleware added to match web. |
| F-20 | Paid astrology report: debit before create, non-atomic — create failure = charged, no report. | Debit+create in one transaction. |
| F-21 | AI empty completion billed the customer. | Treated as provider failure; charge reversed. |
| F-22 | `debitForService` replay failed on spent balance instead of returning original entry. | Idempotent replay check first. |
| F-23 | Puja post-capture refund replay double-counted refund metadata. | Journal-exists early return. |
| F-24 | Referral promo not clawed back if qualifying payment later refunded; recharge-qualified rewards can be farmed with alt accounts (promo spent first, recharge refunded). **Open** — policy decision: qualify on spend, claw back on refund, or accept as marketing cost with caps. Owner: User. |
| F-25 | Stripe amount/currency ambiguity: `unit_amount = amount_paisa` charged in configured Stripe currency (default USD) while wallet credits paisa 1:1. **Open** — decide FX model before enabling Stripe; do not enable with USD default for NPR wallets. Owner: User/Dev. |
| F-26 | Provider refund HTTP call inside DB transaction holding payment row lock (F-11 mitigates double-refund; lock held up to HTTP timeout). **Open** — restructure to pending-refund + outbox/retry when Stripe is enabled. |
| F-27 | COD/wallet shop reservations never expire if vendor never ships (stock stuck reserved); no stale-confirmed-order sweeper. **Open**. |
| F-28 | Receivable (1300) recovery from future earnings recorded, not automated (consultation/shop/puja/course clawback shortfalls). **Open** — manual ops process needed before payouts scale. |
| F-29 | Admin-set provider base URLs (AI, astrology, SMS endpoint) are SSRF-capable by a compromised admin; no egress allowlist. **Open** — restrict at network layer on production host. |

### Low (open unless noted)

- F-30 No CI workflow in repo (`.github/workflows` absent): tests, `npm audit`, pint not enforced on push. Add before pilot.
- F-31 No seeded first admin / documented bootstrap for production super admin (ops runbook gap).
- F-32 `Money::convert` half-up assumes non-negative amounts (reporting only today).
- F-33 Consultation per-period half-up rounding can over/under-charge ≤0.5 paisa/period vs whole-session pro-rate; minimum-duration (60s) applies once past 30s grace — disclose in pricing UI/terms.
- F-34 Guest live uid is crc32-derived (collisions possible, audience-only); live sessions are public by design (replay visibility only) — no private-stream feature exists.
- F-35 PWA icons are placeholders, no manifest screenshots, CSP report-only, invoice is text receipt not VAT PDF, coupon scopes consultation/ai quote-only, membership shop/consultation discounts unwired (B-14/B-12/B-18/B-19 re-verified).
- F-36 Flutter scaffold unverified (no SDK), `.well-known` placeholders, FCM/APNs sending not built, Agora cloud recording stub 503 — all honestly documented, not mocked as working.
- F-37 Astrology engine arcminute-class, external provider unverified, Devanagari PDF font, yoga/dosha rule coverage limits (Phase 5 pending list re-verified).
- F-38 Pre-existing Pint style issues in several files (routes/api.php, bootstrap/app.php, ShopOrderService…) — not introduced by this audit; new files are Pint-clean.

## 3. Prompt-book compliance (missing / partial / mocked / inaccessible)

Implemented and verified in code for Phases 0–11 backend+web+API
parity; Phase 12 mobile backend done, Flutter app unverified scaffold.
Nothing found mocked-as-working: unconfigured providers (payments,
Agora, AI, OTP, social, push, recording, external astrology) return
honest 503/unavailable states. Partial/inaccessible by design or
pending credentials: direct gateway checkout for puja (wallet-only),
puja provider weekly-slot editor UI (API only), puja reviews, admin
consultation message pagination (latest 50), receivable automation,
chargeback/provider-fee accounting, VAT invoice, Inertia SSR,
real-device PWA/push QA, load capacity beyond local dev server.
Catalogs seed category names only — no fake astrologers/products/
courses/services; public pages show honest empty states until admins
create content. Policy pages are legal-review drafts with banner.

## 4. Ledger reconciliation (every financial flow)

All flows post balanced journals through `LedgerService::post`
(debits=credits>0 enforced, wallet buckets never negative, unique
idempotency key, immutable entries/lines, reversal-only corrections)
or are documented non-ledger effects:

| Flow | Journal | Notes |
|---|---|---|
| Wallet recharge / coin package | Dr 1000 clearing / Cr 2000 liability; coins Dr 1000+5000 bonus / Cr 2040 (+4000 margin) | Credit only after verified callback/webhook/manual approval |
| Coin redeem / promo grant / referral | Dr 2040 / Cr 2000; Dr 5000 / Cr 2020 promo | Referral = promo grant (F-24) |
| Consultation reserve/capture/refund | reserved bucket hold → Dr reserved / Cr 2010 pending net + Cr 4000 commission; dispute clawback pending→available→1300 receivable | Per-period capture, snapshots |
| Puja hold/settle/refund | Same hold pattern; settle splits provider net/commission/refund-back | Post-capture clawback via refundConsultation |
| Shop wallet/gateway/COD capture + refunds | Dr 2000/2020 or 1000 COD / Cr 2010 vendor pending (incl. shipping) + Cr 4000; partial refunds reverse commission proportionally, claw vendor net, shortfall 1300 | Coupon discount reduces captured total — **no separate journal** (redemption record is audit trail; vendor-funded) |
| Courses enrollment/refund | Dr 2000/2020 / Cr 2010 instructor pending + Cr 4000; refund clawback | Coupon/membership discount reduces price, no separate journal |
| Gifts | Dr sender 2000/2020 / Cr 2010 pending net + Cr 4000 | Idempotent, self-gift blocked |
| AI messages/subscription, astrology reports, membership | `debitForService` Dr 2000/2020 / Cr 4020; AI failure = reversal entry | Membership coupon discount reduces debit |
| Withdrawal request/reject/paid | available→reserved→Dr 2010 / Cr 1010 bank | Reference required, audited |
| Admin adjustment / payment refund | Dr/Cr 5030 vs liability; refund Dr 2000 (or 2040 coins) / Cr 1000 | Reason + audit required |

`finance:reconcile` on dev DB: wallets 0, drifted 0, trial balance
0=0 OK (empty dev DB). Mixed-flow test asserts trial balance zero and
zero drift after adjust/promo/reserve/release/service-debit.

## 5. Verification evidence

- Baseline: 360 tests passed (SQLite) before changes.
- After fixes: **378 tests** (360 + 18 audit) — SQLite: **378 passed (4535 assertions)**;
  MySQL 8.0.46 (`ask_astro_testing`): **378 passed (4535 assertions)**.
- `npm run build`: passes (main 388 kB/gzip 123 kB, Agora lazy
  1.57 MB chunk warning pre-existing).
- Race scripts (`finance-race-test.php`, `shop-race-test.php`):
  both PASSED on MySQL testing DB — wallet reserve race: one ok, one InsufficientFundsException, available=0/reserved=100000; shop last-item race: one ok, one ShopException, stock=1/reserved=1/available=0.
- Vercel: deployment for audit commit `5e64650` **READY**
  (askastro-qsm7u8dqn-saileshkandel10.vercel.app). Health:
  `GET /api/v1/health` **HTTP 200**, status ok, database ok
  (2026-12-17 17:46 +0545). Preview only — ephemeral SQLite, not
  production (see B-01).
- Skipped tests: none. Failures: none after fixes (2 pre-existing
  assertions updated for F-07, documented above).

## 6. Blockers & exact next steps

**Pilot blockers (owner):** 1) Provision single VPS (MySQL+Redis+
Horizon+Reverb+scheduler) per `docs/PRODUCTION.md`, TLS, secure
cookie, `APP_DEBUG=false` (User/Ops). 2) Lawyer-reviewed policy pages
published (User). 3) Final pricing/commission + manual-payment bank
details in settings; create first super admin, enroll MFA, enable
`security.mfa_enforce_privileged` (User). 4) Off-server backups +
restore rehearsal, error tracking + uptime alert on `/api/v1/health`
(Ops). 5) CI with tests + `npm audit` (Dev). 6) Decide F-24/F-25
policies; keep Stripe/Agora/AI disabled until credentialed (User).

**Production blockers:** all of B-01…B-10 in PRODUCTION_READINESS
(merchant onboarding per provider + sandbox E2E on staging, Agora/AI/
mail/SMS/push credentials + real-device QA, private-file storage
decision, load test with realistic data, CSP enforcing after report
review, Nepal legal/accounting sign-off for stored value/payouts/tax).

**Manual checks still required:** real Agora call + token renewal +
webhook; each payment provider sandbox→prod E2E incl. refund;
AI streaming with real provider; push on Android/iOS; PWA install/
update on real devices; browser responsive QA; astrology accuracy vs
trusted reference charts; backup restore on the production host.
