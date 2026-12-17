# Phase 8 — AstroShop multi-vendor commerce

Status: **complete and verified** (2026-12-17). Multi-vendor marketplace for
physical goods (rudraksha, gemstones, yantras, puja materials, books,
accessories, gifts, idols) built on the Phase 3 Finance ledger. No products
are seeded — only editable category names and Nepal province reference data.
No authenticity or healing claims are made anywhere; every product carries
trilingual disclaimer fields and a default no-guarantee disclaimer is shown
when the vendor leaves them empty.

## Surfaces

- Public: `/shop` (search, category/vendor/price/availability filters, sort),
  `/shop/{slug}` product detail with variant selector and gallery,
  `/shop/cart` (server-side cart; guests get a token cookie, merged into the
  user cart on login via `/shop/cart/merge`).
- Customer (`shop.buy`): `/shop/checkout`, `/shop/orders`,
  `/shop/orders/{uuid}` (pay pending order, cancel, return request, invoice
  receipt download), `/shop/wishlist`.
- Vendor application: `/shop/vendor/apply` (any authenticated user).
- Vendor dashboard (`shop.vendor.operate`, granted only on approval):
  `/shop/vendor` — products, variants, images, inventory adjustments,
  sub-order fulfillment with carrier/tracking, COD collection, earnings,
  payout methods and withdrawals (Finance reuse).
- Admin: `/admin/shop` (reports, settings, categories, coupons, inventory
  reconciliation), `/admin/shop/vendors` (review, commission override),
  `/admin/shop/products` (moderation), `/admin/shop/orders` (fulfillment,
  cancel, refunds, COD collection, returns review).
- API v1 parity for all of the above under `/api/v1/shop/*` and
  `/api/v1/admin/shop/*` (114 shop routes, 765 routes total).

## Domain rules

- Vendor onboarding states: `draft → submitted → under_review →
  needs_correction / approved / rejected`, plus `suspended` (role removed)
  and reactivation. KYC documents live on the private `local` disk; staff
  downloads are audit-logged. Payout details are encrypted at rest and only
  ever shown masked. Terms acceptance stores the accepted version.
- Product states: `draft → pending → approved → published`, plus `rejected`
  (reason required) and `archived`. Public catalog shows only published
  products of approved vendors. SKUs are globally unique. Images are
  validated uploads on the public disk. Editing a published product does
  not re-enter moderation (admin takedown via archive is available).
- Money is integer paisa, server-side only; client totals are ignored.
  Commission resolves vendor override → category override → global setting
  and is snapshotted per order line (percent, scope, amount). Shipping is
  flat / province-zone rate / free-above-threshold from settings and is
  allocated to vendors proportionally, included in vendor earnings.
  Coupon discount is allocated across lines by largest remainder and
  reduces vendor net (vendor-funded; Phase 10 may revisit funding).
- Inventory: `available = stock_quantity − reserved_quantity`. Checkout
  locks variant rows in id order inside one transaction, so concurrent
  purchases of the last unit cannot oversell. Reservations expire for
  unpaid gateway orders (`ExpireShopOrdersJob`, every 5 minutes) and are
  released on cancel; shipment decrements both stock and reserved.
  Adjustments cannot go below reserved and are logged
  (`shop_inventory_logs`); the admin reconciliation view compares cached
  reserved quantities against active reservations.
- Orders: parent states `pending_payment / confirmed / processing /
  shipped / delivered / cancelled / returned / refunded`, derived from
  per-vendor sub-orders. Payment methods: wallet (ledger capture inside
  the checkout transaction — insufficient funds roll back everything),
  gateway (Phase 3 providers; order stays `pending_payment` with
  reservation expiry, no simulated success; verified payment credits the
  wallet first, then the `PaymentCompleted` event settles the order — if
  the order expired meanwhile the money stays in the customer wallet),
  and COD (config toggle; capture to clearing account when marked
  collected). Duplicate checkout/pay/refund calls are idempotent.
- Refunds (partial by item or amount, full on cancel) reverse the ledger:
  customer credited to wallet, vendor pending earnings clawed back first
  (then available, shortfall to receivable account 1300), commission
  reversed proportionally to the line snapshot. Returns: customer request
  within the return window → admin approve → received restocks + refunds.
- Vendor earnings are `AstrologerEarning` rows with `service=astroshop`,
  pending for `shop.earning_settlement_days`, then settle/withdraw through
  the existing Finance flow. Invoices reuse Finance `invoices` (plain-text
  receipt download, consistent with Phase 3).
- Coupons: minimal Phase-10-extendable model — fixed/percent (basis
  points), minimum spend, start/expiry window, global + per-user usage
  limits, max-discount cap, server-side calculation, usage released on
  cancel/expiry.
- Permissions `shop.*` (12) are seeded and enforced server-side; vendor and
  customer resources are IDOR-safe (other users' orders return 404, other
  vendors' products/sub-orders 403). Order notifications are in-app,
  localized en/ne/hi (2,562 `app.*` keys per locale).

## Settings (group `shop`, admin-editable)

`shop.enabled`, `shop.cod_enabled`, `shop.commission_percent` (10),
`shop.shipping_flat_paisa` (15000), `shop.shipping_free_above_paisa` (0 =
off), `shop.shipping_zone_rates` (JSON province → paisa),
`shop.reservation_minutes` (60), `shop.return_window_days` (7),
`shop.earning_settlement_days` (7), `shop.terms_version`, `shop.terms_text`.

## Verification

- Baseline before Phase 8: 275 tests / 3,387 assertions (SQLite).
- Phase 8 tests: `tests/Feature/Shop/AstroShopTest.php` — 20 tests covering
  catalog visibility/filters, onboarding transitions + KYC privacy + masked
  payout, product moderation/SKU/IDOR, guest cart merge + wishlist, coupon
  edge cases, shipping flat/zone/free-above, multi-vendor wallet checkout
  with commission snapshots/earnings/ledger balance/invoice/idempotency,
  insufficient-funds rollback, last-item contention, gateway reservation
  expiry + coupon release, manual gateway verification settling exactly
  once, COD flow + stock decrement + collection, cancel refund/restock,
  partial refund clawback + duplicate-refund idempotency, return flow,
  commission snapshot after config change, inventory adjustment guard,
  permissions/IDOR, API parity.
- Full suite SQLite: **295 tests / 3,698 assertions passed**.
- Full suite MySQL (`ask_astro_testing`): **295 tests / 3,698 assertions passed**.
- Concurrency: `scripts/shop-race-test.php` on MySQL — two forked
  processes check out the last unit; exactly one succeeds, reserved = 1,
  available = 0. **Passed.**
- Migrations + seeders run twice on fresh SQLite (8 categories, 7
  provinces, 0 products) and on MySQL; `npm run build` passes.

## Run / test

```bash
php artisan migrate --seed          # idempotent; safe to re-run
php artisan test                    # SQLite suite
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php artisan test
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php scripts/shop-race-test.php
npm run build
```

Scheduler must run for reservation expiry (`php artisan schedule:run` /
Horizon + scheduler host in production, as with earlier phases).

## Honest limitations

- Gateway merchant credentials are still pending (Phase 3); unconfigured
  providers are refused honestly and unpaid orders expire. Manual bank
  transfer works end-to-end with admin verification.
- Coupon discounts are vendor-funded; shipping revenue goes to vendors.
  Both are policy defaults in settings/code that Phase 10 can revisit.
- Amount-based admin refunds convert to whole units (item-based refunds
  are exact); shipping is refunded only when a whole sub-order is
  refunded and the admin opts in.
- Product images use the public disk and KYC the private local disk;
  production needs S3-compatible object storage (same as earlier phases).
- Invoice download is a plain-text receipt, not a branded/VAT PDF.
- Vercel preview remains ephemeral SQLite (migrate+seed on boot); it is a
  demo, not production — production still needs external MySQL/Redis, a
  worker/scheduler host, and object storage.
- Editing a published product does not trigger re-moderation; variant
  stock changes via the product form do not write adjustment logs (the
  dedicated inventory adjustment does).
