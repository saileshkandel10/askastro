# ASK ASTRO — Payments & Ledger (summary)

Detail: `PHASE_3.md` (finance), `PHASE_4.md` (consultation billing),
module docs in phase reports 7–10.

- Money is integer paisa + currency; no floats. Percentages in basis
  points, half-up rounding; FX via bcmath decimal strings.
- Immutable double-entry ledger (`LedgerService`/`WalletService`):
  balanced postings, DB transactions + row locking, unique
  idempotency keys, cached wallet buckets updated atomically,
  corrections by mirror reversal only. Journal/wallet/coin/
  commission rows cannot be updated or deleted at the model layer.
- Wallet buckets: available / promo / reserved / pending earnings /
  coins; never negative; promo-first spending where configured.
- Flows: recharge, coin packages, consultation reserve→per-period
  capture→settlement, puja hold→capture/refund, shop capture/partial
  refunds, course enrollment, memberships, AI pay-per-message,
  gifts, referrals (promo credit), withdrawals, admin adjustments
  (permission + reason + audit). Discounts (coupons/membership)
  reduce the captured total; redemption rows are the audit trail.
- Providers behind `PaymentProvider`: eSewa, Khalti, FonePay,
  connectIPS, manual bank transfer, Stripe. Credit requires
  signature verification and/or authoritative status lookup — never a
  frontend redirect, never simulated success. Sandbox merchants are
  refused in production mode. Credentials are encrypted settings.
- Reconciliation: `php artisan finance:reconcile` (daily) compares
  journal-derived balances with cached buckets + trial balance.
- Provider HTTP: 20s timeout / 5s connect; retries only on idempotent
  status-lookup GETs (Phase 11), never on payment initiation.
