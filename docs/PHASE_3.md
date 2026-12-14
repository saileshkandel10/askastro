# ASK ASTRO – Phase 3 (Financial Engine) Report

Date: 2026-12-14 · Status: **complete and verified** (limitations listed honestly)

## Verification

- Baseline first: 130 Pest tests (Phase 0–2) green before Phase 3 work.
- Final: **152 Pest tests passed (1,922 assertions) on SQLite and on MySQL 8**
  (22 new finance tests). `migrate --seed` + re-seed idempotent on MySQL.
- `npm run build` OK. Live smoke: `/`, `/astrologers`, `/login` 200;
  guest `/wallet` + `/admin/finance` 302 → login; `/api/v1/health` DB+Redis ok;
  bad-signature Stripe webhook → 400.
- Concurrent spending: `DB_DATABASE=ask_astro_testing php scripts/finance-race-test.php`
  — two forked processes racing to reserve the full balance on MySQL:
  exactly one succeeded, other got `InsufficientFundsException`, balances exact.
- `php artisan finance:reconcile` — trial balance + wallet drift check.

## Accounting model

Money is integer paisa + currency everywhere; no floats. Percentages are
basis points with half-up rounding (`Money::percentBps`). FX rates are
decimal strings converted with bcmath (`Money::convert`).

Double-entry ledger (`LedgerService`): every posting is balanced
(debits = credits > 0), runs in one DB transaction, locks wallet rows in
id order, carries a unique idempotency key (duplicate returns the original
entry), and updates cached wallet buckets atomically with the journal.
`journal_entries`, `journal_lines`, `wallet_transactions`,
`coin_transactions`, `commission_records` are immutable at the model layer
(update/delete throw); corrections are mirror reversals
(`LedgerService::reverse`). Wallet buckets are liability sub-balances
(credit increases, debit decreases) and can never go negative.

Chart of accounts (seeded): `1000` payment clearing (asset), `1010` bank,
`2000` customer wallet liability, `2010` astrologer payable, `2020` promo
liability, `2040` coin liability, `2100` refunds payable, `4000`
commission revenue, `5000` promo expense, `5010` provider fees, `5030`
adjustment expense.

Flows (all through the ledger, `WalletService`):
- Recharge: Dr clearing / Cr customer available. Coin package: Dr clearing
  (+ Dr promo expense for bonus value) / Cr coin liability; redeem reverses
  coin liability into available at `finance.coin_value_paisa` (default 100).
- Reserve (Phase 4 capture-ready): available/promo → reserved, promo first
  when `finance.promo_first`; hold records the breakdown, expires via job.
- Capture: Dr customer reserved / Cr astrologer pending (net) + Cr
  commission revenue; uncaptured remainder released. Commission snapshot
  in `commission_records` + journal metadata.
- Settlement job: pending → available after `finance.settlement_days` (3).
- Withdrawal: available → reserved on request; reject releases; mark-paid
  Dr reserved / Cr bank with recorded payout reference.
- Refund: Dr customer available / Cr clearing (blocks if funds already
  spent — no overdraft; see policy below).
- Admin adjustment: Dr/Cr adjustment expense, requires `finance.adjust`,
  reason, audit log. No endpoint accepts a client-supplied balance.

Commission priority: promotional > astrologer > service > global >
`commission.default_percent` settings fallback; effective windows, priority,
min/max clamps, fixed or bps. Seeded global rule 20%.

Reconciliation: `finance:reconcile` (daily 02:30) derives bucket balances
from journal lines and compares with cached columns, plus trial balance;
admin dashboard shows drift + trial-balance status.

## Provider matrix

All adapters behind `PaymentProvider`; config from encrypted DB settings
(Admin → Configuration → Payments) with env fallback (`config/finance.php`).
Disabled/unconfigured providers are hidden in UI and return 503 via API.
**No simulated success anywhere in application code** (Http::fake in tests
only). Wallet credit requires signature verification and/or authoritative
status lookup — never a frontend redirect alone. Duplicate callbacks and
webhooks credit exactly once (status transition under lock + ledger
idempotency + `payment_webhooks` unique provider/event).

| Provider | Integration | Verification | Refund | Status |
|---|---|---|---|---|
| eSewa ePay v2 | Signed form POST (`rc-epay` sandbox / `epay` prod) | Return signature (HMAC-SHA256) **then** status API | No public API → manual record | Sandbox-ready with public `EPAYTEST` merchant (prefilled, labelled, refused in production mode); enable in settings. Prod needs merchant product code + secret |
| Khalti KPG-2 | Initiate API → pidx + payment_url (pidx stored immediately) | Lookup API; only `Completed` + amount match credits; 400 body read for Expired/User canceled | Manual record | Needs merchant secret key (sandbox key from test-admin.khalti.com) |
| FonePay | Signed redirect (DV = HMAC-SHA512 hex) | Return DV verified; txnVerification additionally when panel username/password + URL configured | No public API → manual record | Sandbox-ready with public dev merchant `NBQM` (prefilled, refused in production); prod needs acquiring-bank onboarding + panel credentials |
| connectIPS | Form POST, RSA-SHA256 TOKEN from creditor `.pfx`/`.pem` (server file path via env, never DB) | `validatetxn` API (redirect carries only TXNID) | None → manual record | Needs bank enrolment: merchant/app IDs, app password, private key file. No public sandbox |
| Manual bank transfer | User submits reference + proof (private disk) | Admin verifies against statement (`finance.payments.verify`), proof views audit-logged | Manual record with reference | **Live-capable now** (enabled by default; set bank details in settings) |
| Stripe (international) | Checkout Sessions via plain HTTPS, no SDK | Signed webhook (`Stripe-Signature`, 5-min tolerance) and/or session lookup | Refunds API | Disabled until secret + webhook secret configured; test/live key vs environment mismatch refused |

Sandbox testing: enable eSewa/FonePay in Admin → Configuration → Payments
(environment `sandbox`), recharge from `/wallet`, pay with the providers'
published test accounts (eSewa developer docs; FonePay dev gateway), and
confirm the wallet credits only after return verification. Khalti: create a
test merchant at test-admin.khalti.com, paste its secret key (encrypted
setting), enable, recharge. Stripe: use `sk_test_…` + webhook secret, point
the webhook at `/api/v1/payments/webhooks/stripe`.

## Policies as implemented

- **Refunds:** admin-initiated full/partial (`finance.refund`), wallet
  reversal first; if the customer already spent the funds the refund is
  blocked (no negative balances) and must be resolved by admin adjustment /
  payable outside the refund flow. Provider refund API used only for
  Stripe; Nepal providers get a manual refund record with bank reference —
  never a faked provider success.
- **Withdrawals:** minimum `finance.min_withdrawal_paisa` (NPR 500);
  only available balance counts (pending/reserved excluded); funds reserved
  at request; reject requires reason and releases; mark-paid requires a
  payout reference. CSV exports for transactions/withdrawals.
- **Settlement:** earnings pending for `finance.settlement_days`, then
  available via hourly job.
- **Payment expiry:** `finance.payment_expiry_minutes` (30); expiry job
  re-verifies with the provider first (recovers paid-but-unreturned
  payments), then expires. Manual payments get 7 days for proof.
- **Invoices/receipts:** issued on verified completion, sequential number
  `{prefix}-{Ymd}-{id}`, snapshot JSON, downloadable by owner/finance staff.
- **Notifications:** wallet recharged / payment failed / refund / withdrawal
  paid+rejected via localized templates (en/ne/hi, mail + database).

## Admin finance

`/admin/finance` (`finance.view`): total recharge, consultation revenue,
platform commission, astrologer payable, customer liability, pending
withdrawals, refunds, payment failures, provider breakdown, reconciliation
status, transaction search, date/currency filters, CSV exports, withdrawal
approve/reject/mark-paid, refunds, manual verification, commission rules,
coin packages, FX rates, wallet adjustment. Permissions:
`finance.view/adjust/refund/withdrawals.review/payouts.record/reports.export/
commission.manage/packages.manage/rates.manage/payments.verify`
(Finance Manager gets all; admin/super-admin via matrix). API v1 parity
under `/api/v1/admin/finance`, wallet/earnings under `/api/v1/wallet`,
`/api/v1/astrologer/earnings`.

Customer UI `/wallet`; astrologer UI `/astrologer/earnings`. i18n: 268
`app.finance.*` keys per locale (en/ne/hi parity).

## Run / test / deploy

```bash
cd ~/workspace/ask-astro
php artisan migrate --seed        # idempotent; seeds accounts/packages/rules/settings
php artisan serve                 # /wallet, /astrologer/earnings, /admin/finance
npm run dev                       # or npm run build
php artisan horizon               # queues (expiry/settlement/hold jobs)
php artisan reverb:start
php artisan schedule:work         # or cron: * * * * * php artisan schedule:run
php vendor/bin/pest               # SQLite
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php vendor/bin/pest
DB_DATABASE=ask_astro_testing php scripts/finance-race-test.php
php artisan finance:reconcile
```

Deploy: as Phase 1 outline, plus scheduler cron + Horizon worker must run
for expiry/settlement; set provider credentials in encrypted settings (or
env), flip provider environment to `production` only with real merchant
credentials (sandbox merchants are refused in production mode).

## Pending (honest)

- Real merchant onboarding still needed: eSewa production product code,
  Khalti secret (sandbox + prod), FonePay acquiring bank + panel
  credentials for txnVerification, connectIPS bank enrolment + `.pfx`,
  Stripe keys. Adapters are complete; credentials are the blocker.
- Consultation capture is service-level (reserve/capture/settle) ready for
  Phase 4; no public checkout until consultations exist.
- Refund of spent funds is blocked by design (policy above); chargeback
  handling and provider fee accounting (`5010` exists, unused) pending
  provider contracts.
- Manual proof/invoice files on local private disk; move to private
  S3-compatible storage before production. Invoice is a text receipt, not
  a branded PDF/VAT invoice — tax treatment pending finance advice.
- JS bundle chunk-size warning pre-existing.
