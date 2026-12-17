# ASK ASTRO — Agent Notes

Read `docs/MASTER_INSTRUCTIONS.md` and `docs/IMPLEMENTATION_PLAN.md` before any phase work.
Final audit register/fixes/blockers: `docs/FINAL_AUDIT.md` (regression tests: `tests/Feature/FinalAuditTest.php`).
Phase 12 status/mobile backend + UNVERIFIED Flutter scaffold rules/run commands: `docs/PHASE_12.md`
(package: `docs/mobile/`, app: `mobile/` — no SDK in build VM, never claim analyze/test/store-ready).
Phase 11 status/PWA-push-performance-security-production rules/run commands: `docs/PHASE_11.md`
(readiness blockers: `docs/PRODUCTION_READINESS.md`, ops: `docs/PRODUCTION.md`).
Phase 10 status/CMS-SEO-marketing-support rules/run commands: `docs/PHASE_10.md`.
Phase 9 status/Courses rules/run commands: `docs/PHASE_9.md`.
Phase 8 status/AstroShop rules/run commands: `docs/PHASE_8.md`.
Phase 7 status/e-Puja rules/run commands: `docs/PHASE_7.md`. Phase 6 status/AI+live credentials/run commands: `docs/PHASE_6.md`.
Phase 5 status/provider decision/accuracy/run commands: `docs/PHASE_5.md`
(provider evaluation: `docs/astrology/provider-evaluation.md`). Phase 4
status/billing rules/Agora setup/run commands: `docs/PHASE_4.md` (Phase 3:
`docs/PHASE_3.md`, Phase 2: `docs/PHASE_2.md`, Phase 1 Core: `docs/PHASE_1_CORE.md`)
(original foundation + machine setup: `docs/PHASE_1.md`; stage notes:
`docs/development/stage-2-auth-config-i18n.md`, `stage-3-admin-profile-ui.md`).
Architecture: `docs/architecture/` (system, database, API, modules). Design system + page
specs: `docs/design/`. Roadmap + unresolved decisions: `docs/development/development-roadmap.md`.
Brand: navy #11152C, royal #292448, gold #C49A52 (accent only), ivory #F6F1E8; Playfair
Display headings, Inter UI, Noto Sans Devanagari ne/hi (@fontsource). Reusable components in
`resources/js/Components/ui/`; dashboards: customer `/dashboard`, astrologer
`/astrologer/dashboard`, admin `/admin` (permission-based: users/roles/permissions/
countries/currencies/locales/configuration center `/admin/settings`/feature flags/audit
logs/notification templates/translations/profile; sidebar permission-filtered, routes
independently `permission:`-guarded). API v1 (`/api/v1`) is at parity with the web admin
panel — keep it that way for new modules (shared services/requests, envelope, audit).

- Fixed stack: Laravel 13, PHP 8.3+, Vue 3 + Inertia, Tailwind, MySQL 8, Redis, Sanctum,
  Reverb, Horizon, PWA, Pest, versioned REST API (`/api/v1`), Lucide icons. No Filament.
- Modular monolith: domain code in `app/Modules/{Identity,Settings,Audit,Admin,Platform,
  Notifications,Localization,Astrologers,Finance,Consultations,Astrology,Ai,Live,Stories,Puja,Shop,Courses,Cms,Marketing,Support,Analytics,Mobile}` with services; controllers stay thin.
  Consultation lifecycle/billing are server-controlled (`ConsultationService`/
  `ConsultationBillingService`); Agora certificate server-side only, short-lived tokens.
  Astrology calculations stay server-side behind `AstrologyProviderInterface`; the
  built-in PHP engine is the default provider, external credentials stay encrypted in
  Settings, provider failures must never return fabricated results, fallback to the
  built-in engine requires the explicit admin setting, and horoscope content is
  editorial (never presented as calculated). AI Astro (`app/Modules/Ai`) must
  never fabricate answers: unconfigured/disabled provider = honest 503, chart
  context is PII-stripped (no name/DOB/place to provider), monetization is
  backend-only via the Finance ledger with reversal on provider failure. Live
  streaming (`app/Modules/Live`) reuses Phase 4 Agora settings; host/audience
  tokens server-issued, video honestly unavailable without credentials while
  chat/gifts/viewer-count work; gift prices/commission are DB/settings-only and
  settle through the ledger. Stories are moderation-gated, expiry from approval.
  e-Puja (`app/Modules/Puja`): catalog is admin-created only (seeded category
  names, no fake services); provider role on approval only, KYC private disk,
  payout details encrypted/masked; booking price/policy/commission/provider
  snapshots, wallet hold at payment -> capture on customer confirm/auto-confirm
  after dispute window, tiered cancellation release/capture, post-capture
  refund clawback via Finance; provider double-booking prevented under lock.
  Courses (`app/Modules/Courses`): LMS; seeded category names only, no fake
  courses; instructor role on approval only, KYC private disk, payout
  encrypted/masked; course review draft/submitted/under_review/
  changes_requested/approved/rejected/published/unpublished, published edits
  re-enter review (enrolled keep access); enrollment wallet ledger with
  commission snapshot instructor>category>global, instructor pending
  earnings, idempotent; quiz answers server-side only; private lesson files
  via signed expiring URLs + access re-check + range streaming (no DRM
  claim), external YouTube/Vimeo embeds not access-controlled; certificates
  with verification code + public verify; policy refunds claw back earnings.
  AstroShop (`app/Modules/Shop`): multi-vendor commerce; seeded category names
  + provinces only, no fake products, disclaimer fields, no authenticity/healing
  claims; vendor role on approval only, KYC private disk, payout encrypted/masked;
  product moderation draft/pending/approved/published; commission
  vendor>category>global snapshotted per line, shipping flat/zone/free-above from
  settings; stock reserved under row locks at checkout (expiry job releases),
  decrement on shipment, adjustment logs + reconciliation; wallet/gateway/COD
  capture through Finance ledger, partial refunds claw back vendor earnings
  (receivable if short), earnings settle/withdraw via Finance.
  CMS/blog/banners/SEO (`app/Modules/Cms`): policy pages seeded as drafts
  marked legal-review (banner until admin publishes reviewed version),
  blog workflow content-manager drafts vs `blog.publish` approval, sitemap/
  robots/JSON-LD/noindex via SeoMiddleware blade head. Marketing
  (`app/Modules/Marketing`): coupon engine scopes shop/puja/courses/
  membership redeemed (consultation/ai quote-only), single coupon, discount
  reduces captured total (no separate journal); referrals promo-credit on
  qualifying event, self void, same-IP flagged; memberships wallet-ledger,
  AI allowance bridged into AiChatService + course discount, no auto-renew
  charge. Notifications delivery logs honest skipped_unconfigured (never
  fake sent; push has no sender library yet); support internal notes never
  reach customers; analytics real DB queries only.
  PWA/security (Phase 11): SW cache denylist in `config/pwa.php` must
  mirror `public/sw.js` (never cache api/admin/wallet/chat/birth/
  report/auth, non-GET, Authorization or Inertia XHR; public pages
  only when server-marked guest `X-PWA-Cacheable`); SecurityHeaders
  middleware (CSP report-only default, authenticated no-store); TOTP
  MFA (`TwoFactorService`, enforcement setting
  `security.mfa_enforce_privileged`); public reference data via
  `PublicDataCache` (attribute arrays, model-event invalidation —
  never cache Eloquent collections); PricingEngine is request-scoped
  with memoized rules. Production is NOT ready: see readiness doc.
  Mobile (Phase 12): native devices in `mobile_devices` (push token
  never echoed, re-registration detaches from other accounts, sending
  NOT built — no FCM/APNs credentials); `GET /app/config|/app/version`
  public + maintenance-bypassed version gate (`mobile.*` settings);
  token refresh rotates (old dies); logout-all password-confirmed;
  account deletion anonymizes PII but retains ledger rows, privileged
  accounts blocked; `.well-known` link files are TODO placeholders.
  Reference-data
  definitions shared web+API: `app/Modules/Admin/ReferenceDataDefinitions.php`;
  admin mutations go through `AdminManagementService` (audited).
- No fake integrations or non-functional buttons. No hardcoded translatable text —
  strings live in `lang/{en,ne,hi}/app.php` + `auth.php` and are shared to Vue via Inertia.
- Financial rules: server-side calculations only, integer paisa, immutable double-entry
  ledger (`LedgerService`/`WalletService` in `app/Modules/Finance` — never write balances
  directly), DB transactions + row locking, idempotency keys, never trust frontend
  prices/balances/statuses, never credit on redirect alone (signature + status lookup /
  signed webhook / admin manual verification), no simulated payment success.
- Migrations only; tests (Pest) for important logic; audit-log admin/financial actions.
- Before a phase: inspect repo/DB/docs, plan, preserve existing functionality.
  After a phase: migrate, run tests, check authorization + responsive layouts, update docs,
  list completed/pending, give exact run/deploy commands. Never mark incomplete work complete.
