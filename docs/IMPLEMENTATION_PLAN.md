# ASK ASTRO – Implementation Plan

Status: Phase 3 Financial Engine complete and verified 2026-12-14 (docs/PHASE_3.md; Phase 2 docs/PHASE_2.md, Phase 1 Core docs/PHASE_1_CORE.md). Immutable double-entry ledger, wallets/coins/promo, reserve/capture/settle, commission engine, payment adapters eSewa/Khalti/FonePay/connectIPS/manual/Stripe (verification-first, merchant credentials pending), refunds/withdrawals/invoices/FX, admin finance + API parity, 58 permissions, 300 routes. 152 Pest tests passing on SQLite and MySQL, production build OK. Next: Phase 4 (consultations), pending video/live provider decision.

## Phase 0 findings
- No existing ASK ASTRO repository, `composer.json`, `package.json`, or `artisan` file was found in this workspace.
- This workspace (Ubuntu 24.04) currently has Node 24, npm 10, Git and SQLite, but no PHP, Composer, MySQL or Redis installed. Those must be installed/provisioned before Laravel scaffolding and migration/test runs can be verified here. Installed system packages may not persist across VM replacement; the project code in `~/workspace/ask-astro/` will persist.

## Architecture (modular monolith)
- `app/Modules/{Identity,Astrologers,Consultations,Wallet,Payments,AiAstrology,Live,EPuja,Shop,Courses,Admin,Notifications,Settings}` – each module owns its models, policies, requests, resources and routes; cross-module calls go through application services, never direct table writes from another module.
- Centralized business logic in application/domain services (e.g. `WalletService`, `ConsultationBillingService`, `CommissionService`). Controllers and Vue components never calculate money.
- Money stored as integer minor units (paisa) with currency code; never floats. All wallet movements write immutable `ledger_entries` inside a DB transaction with `lockForUpdate()` on the wallet row; balances are derived/reconciled from the ledger. Idempotency keys on every payment/credit/debit endpoint.
- RBAC: roles `super_admin`, `admin`, `astrologer`, `customer`, `support_agent`, `finance_manager` (extendable), enforced by policies/gates on every route and API endpoint.
- Database-driven settings table for commissions, pricing rules, feature flags and gateway toggles; secrets stay in `.env`/server config only.
- i18n: Laravel lang files (`en`, `ne`, `hi`) + Vue i18n fed from the same keys; no hardcoded user-facing strings.
- API: versioned `/api/v1`, Sanctum token auth, API resources, pagination and error envelope shared with the future Flutter app. Inertia web routes reuse the same services.
- Real-time: Reverb channels for consultation chat, presence (astrologer online/busy), live-session events; Horizon queues for billing ticks, notifications, AI jobs, payouts.
- Audit log for admin/financial actions; structured logging; Pest feature/unit tests per module, with ledger/concurrency tests mandatory.

## Phases
0. **Architecture & design system** ✅ DONE 2026-12-14 (after Phase 1 chronologically) – docs/architecture/*, docs/design/*, docs/development/development-roadmap.md, brand tokens/fonts/components, role dashboards.
1. **Foundation / Phase 1 Core** ✅ DONE 2026-12-14 – Laravel 13 + Inertia/Vue 3/Tailwind scaffold, then full core: complete schema/seeders, 10-role/39-permission RBAC, complete auth (registration toggle, reset, verification, devices, OTP/social architecture), configuration center (grouped, encrypted masked, uploads, maintenance), DB translations, full admin panel (users/roles/permissions/countries/currencies/locales/settings/feature flags/audit/templates/translations/profile), customer/astrologer profile UI, API v1 at parity with web, audit log, PWA, Reverb + Horizon, 115 Pest tests (SQLite + MySQL). Details: docs/PHASE_1_CORE.md (base: docs/PHASE_1.md).
2. **Astrologer marketplace** ✅ DONE 2026-12-14 – onboarding wizard + KYC documents (private disk), admin verification, public listing/details with real search/filters/sort/pagination, favorites, availability engine (weekly/breaks/exceptions/timezones), pricing engine (promo > astrologer > country > service > global) with immutable snapshots, slot reservations with double-booking prevention, reviews/aggregates, presence. Details: docs/PHASE_2.md.
3. **Wallet & payments** – wallet, immutable ledger, recharge, Nepal payment gateways (to confirm: eSewa, Khalti, FonePay), webhook verification server-side, refunds, commission split, astrologer earnings and payout requests.
4. **Consultations** – booking + instant connect, chat (Reverb), voice/video provider integration (to confirm), per-minute billing with row locking and auto-stop on insufficient balance, session history, ratings.
5. **Vedic tools & AI astrology** – kundali/birth chart, panchang, matching; AI reports/chat with server-side provider keys, usage limits and wallet charging.
6. **Live streaming, e-Puja, AstroShop, courses** – each as its own module reusing wallet/ledger/RBAC; no fake buttons: a feature ships only when its flow works end-to-end or stays behind a disabled feature flag.
7. **Admin & hardening** – custom Vue admin (no Filament), finance reconciliation, reports, security review, rate limiting, backups, deployment runbook.

## Decisions needed before Phase 1/3/4
1. Existing repository to clone, or scaffold new in `~/workspace/ask-astro/`?
2. Payment gateways for Nepal launch (eSewa/Khalti/FonePay) and whether merchant accounts/sandbox credentials exist.
3. Voice/video + live streaming provider preference (e.g. Agora, Daily, LiveKit) – affects cost and architecture.
4. AI provider for AI astrology, and the kundali/panchang calculation source (library vs third-party API) – accuracy is critical for Vedic calculations.
5. Brand assets: logo, colors, domain.
