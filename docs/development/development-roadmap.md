# ASK ASTRO — Development Roadmap

**Date:** 2026-12-14 · **Market:** Nepal first (English / Nepali / Hindi), international later
**Product:** Premium Vedic astrology consultation marketplace — responsive website + installable
PWA, Flutter-ready versioned REST API (`/api/v1`) for future Android/iOS apps.
**Fixed stack (do not change without explained approval):** Laravel 13 / PHP 8.3+, Vue 3 +
Inertia, Tailwind CSS 4, MySQL 8, Redis, Sanctum, Reverb, Horizon, PWA, Pest, Lucide icons.
No Filament. No fake integrations or non-functional buttons.

Companions: [`../design/design-system.md`](../design/design-system.md) ·
[`../design/page-specifications.md`](../design/page-specifications.md) ·
`../MASTER_INSTRUCTIONS.md` · `../IMPLEMENTATION_PLAN.md` · `../PHASE_1.md`

---

## Phase numbering — reconciliation

| Phase | Name | Status |
|---|---|---|
| **0** | Architecture & Design | **This phase** (2026-12-14) |
| **1** | Foundation (Phase 1 Core) | ✅ Done 2026-12-14 |
| **2** | Astrologer Marketplace | ✅ Done 2026-12-14 (docs/PHASE_2.md) |
| **3** | Wallet, Ledger & Payments | Next |
| **4** | Consultations (chat / voice / video + billing) | Planned |
| **5** | Vedic Tools + AI Astro | Planned |
| **6** | Live, e-Puja, AstroShop, Courses, Blog | Planned |
| **7** | Admin Completion, Hardening & Launch | Planned |

**Why Phase 0 comes after Phase 1 chronologically:** Phase 1 (foundation: auth, RBAC, settings,
audit, i18n, PWA) was built first to prove the stack end-to-end. Phase 0 was then requested to
formalise architecture/design before marketplace features multiply the surface area — brand
tokens, fonts, reusable `ui/` components, restyled existing pages, role dashboards, and these
specifications. Numbering reflects logical dependency (design system underpins everything),
not calendar order. No Phase 1 functionality is replaced or removed by Phase 0.

## Rules for every phase

**Before:** inspect repo + database + docs, identify completed modules/dependencies/conflicts,
write the phase plan, preserve existing functionality.
**After (exit gate):** migrations run, Pest tests pass (incl. authorization), responsive check
(320px → desktop, all three locales), no dead buttons/fake data, docs updated, completed vs
pending listed, exact run/deploy commands given. A feature is not "complete" unless it works
end-to-end. Financial logic: server-side only, integer paisa, immutable ledger, transactions +
row locking, never trust frontend prices/balances/statuses. No hardcoded translatable text.
Migrations only — never manual production table changes, never delete/reset production data.

---

## Phase 0 — Architecture & Design (2026-12-14)
- **Goal:** One visual language + component kit + written specs so Phases 2–7 build consistently.
- **In scope:** Tailwind 4 brand tokens (`--color-navy/royal/gold/ivory-*`, `--font-display/sans`);
  `@fontsource` Playfair Display / Inter / Noto Sans Devanagari; `resources/js/Components/ui/`
  (AppButton, AppCard, AppBadge, SectionHeading, StatCard, EmptyState, PageHeader, ConfirmDialog,
  DataTable, Pagination, FormField) + existing AuthField/LanguageSwitcher; restyle Home, Auth,
  Dashboard, Admin Settings, Offline; customer `/dashboard` (real account data);
  astrologer `/astrologer/dashboard` (role-gated, honest onboarding-pending, no fake earnings);
  admin `/admin` (role-gated, real users-by-role/settings/audit counts, recent audit, real search
  over users + settings) with `AdminLayout`; configuration centre = `/admin/settings`;
  design-system, page-specifications, and this roadmap.
- **Out of scope:** Any marketplace/payment/consultation feature; logo finalisation (decision below).
- **Dependencies:** Phase 1 foundation.
- **Entry:** Phase 1 verified. **Exit:** build passes, existing tests pass, restyled pages work in
  en/ne/hi at mobile + desktop, no dead buttons introduced, docs written.
- **Risks:** Token/component churn later — mitigated by specs; Devanagari font weight/size —
  mitigated by subsetting + swap.

## Phase 1 — Foundation / Phase 1 Core ✅ (done 2026-12-14)
- **Delivered:** Laravel 13 / PHP 8.3, MySQL 8 + Redis running, Vue 3/Inertia/Tailwind;
  full core schema + idempotent seeders; 10 roles / 39 permissions, permission-based
  admin; complete auth (registration toggle, password reset, email verification,
  devices/tokens, OTP + social architecture returning honest 503 until providers are
  configured); configuration center (grouped, encrypted masked settings, uploads,
  maintenance mode); DB translation overrides over en/ne/hi lang files; full admin
  panel (users/roles/permissions/countries/currencies/locales/settings/feature
  flags/audit/notification templates/translations/profile); customer/astrologer
  profile UI; API v1 at parity with web; PWA; structured log channel; 115 Pest tests
  (1,614 assertions) passing on SQLite and MySQL. Report: `docs/PHASE_1_CORE.md`
  (original foundation: `docs/PHASE_1.md`; stage notes in this folder).
- **Carried decisions:** payment/video/AI/brand choices deferred to their phases (below);
  real OTP/social providers, mail provider, user hard-delete revisit before finance,
  and JS code-splitting are tracked as pending in `docs/PHASE_1_CORE.md`.
- **Next:** Phase 2 — Astrologer Marketplace.

## Phase 2 — Astrologer Marketplace ✅ (done 2026-12-14, see docs/PHASE_2.md)
- **Goal:** Real astrologer supply: profiles the public can browse and trust.
- **In scope:** Astrologer profile model (photo, bio per locale, specialisations, languages,
  experience, price/min per mode — stored, charged in Phase 4), onboarding + KYC document upload,
  admin approval/rejection workflow with reasons, public listing `/astrologers` (search/filter/
  sort/pagination) + details `/astrologers/{slug}`, presence model (online/busy/offline — display
  only until Phase 4), favourites, admin users/astrologers management, audit-log view,
  static/policy pages (about/contact/terms/privacy/refund/consultation policy content),
  customer mobile bottom nav once destinations exist, SEO for listing/profiles.
- **Out of scope:** Taking money, live chat/calls, reviews (need completed consultations).
- **Dependencies:** Phase 0 components, Phase 1 RBAC/settings; KYC + pricing/commission decisions.
- **Entry:** KYC requirements + commission policy decided; storage for photos/documents chosen.
- **Exit:** Approved astrologer visible publicly; unapproved never visible; authorization tests
  (astrologer edits own profile only, admin approves); filters work server-side; en/ne/hi + responsive pass.
- **Risks:** KYC/privacy handling of documents (encrypt at rest, restricted access, retention policy);
  fake profiles — verification workflow must be real; photo moderation.

## Phase 3 — Wallet, Ledger & Payments ✅ (done 2026-12-14, see docs/PHASE_3.md)
- **Delivered:** immutable double-entry ledger + wallets (available/pending/reserved/promo/coins), reserve/capture/settle, commission engine, eSewa/Khalti/FonePay/connectIPS/manual/Stripe adapters (signature + status verification, no simulated success; merchant credentials pending per provider matrix in PHASE_3.md), refunds, withdrawals/payouts, invoices, FX rates, admin finance dashboard + CSV, reconciliation command/jobs, 152 Pest tests on SQLite+MySQL, concurrent-spend race script passed.
- **Goal:** Money in, held, and accounted for — provably correct.
- **In scope:** Customer wallet, recharge via chosen gateway(s) (eSewa/Khalti/FonePay),
  immutable double-entry-style ledger (integer paisa), transaction history + receipts,
  astrologer earnings balance + payout requests + admin/finance_manager approval, commission engine
  (config-driven), refunds to wallet/gateway per policy, idempotent webhook handling,
  reconciliation reports, finance admin area, payment settings in configuration centre
  (non-secret config only; secrets server-side).
- **Out of scope:** Consultation billing consumption (Phase 4 uses this ledger), shop checkout (Phase 6 reuses it).
- **Dependencies:** Phase 2 (earnings belong to astrologers); gateway merchant accounts + refund policy.
- **Entry:** Merchant accounts approved, sandbox credentials, commission + refund policy signed off.
- **Exit:** Sandbox + live-smoke recharge end-to-end; ledger balances always derivable from entries;
  concurrent-spend row-locking tests; webhook replay/idempotency tests; authorization tests
  (finance vs support); audit on every financial admin action.
- **Risks:** Gateway downtime/settlement delays, webhook forgery (signature verification),
  double-credit, regulatory/tax requirements in Nepal — get professional advice before live money.

## Phase 4 — Consultations: Chat, Voice, Video + Billing ✅ (done 2026-12-14, see docs/PHASE_4.md; live Agora calls pending credentials)
- **Goal:** The core paid product: per-minute consultations with fair, transparent billing.
- **In scope:** Consultation lifecycle (request → accept → active → ended), chat (Reverb),
  audio/video (chosen provider, server-issued tokens), presence enforcement (online/busy),
  per-minute billing against wallet with low-balance warnings + grace rules, astrologer earnings
  + commission split via ledger, ratings/reviews after completion, consultation history/receipts
  (customer + astrologer), admin consultation oversight, dispute/support flow, notifications
  (in-app; push/email/SMS per provider decisions).
- **Out of scope:** Scheduled appointments (add only if demand/policy requires), live streaming (Phase 6).
- **Dependencies:** Phases 2 + 3; video provider decision; consultation/refund policy final.
- **Entry:** Provider account + pricing modelled against price/min; billing rules (minimum charge,
  rounding, disconnect handling) written and agreed.
- **Exit:** End-to-end paid chat + call in staging with correct ledger entries; disconnect/reconnect
  does not double-charge; insufficient-balance path tested; load test on Reverb; authorization
  (participants only) tests; captions/accessibility plan for video.
- **Risks:** Call quality on Nepali networks, billing disputes (mitigate: server timestamps,
  transparent timer, receipts), abuse/harassment (report/block, moderation), provider cost creep.

## Phase 5 — Vedic Tools + AI Astro
- **Goal:** Free/paid tools for acquisition and retention; AI as a clearly-labelled complement.
- **In scope:** Kundli (birth chart + saved charts + PDF if feasible), matchmaking, panchang,
  muhurat, daily horoscope (content workflow), AI Astro chat with guardrails + quotas,
  birth-data privacy controls (view/delete), BS/AD date handling where relevant.
- **Out of scope:** Guaranteed predictions; AI impersonating astrologers; medical/financial advice.
- **Dependencies:** Calculation source decision (library vs API, ayanamsa), AI provider decision;
  Phase 3 if tools are paid; Phase 2/4 for CTAs.
- **Entry:** Calculation accuracy validated against known charts by a practising astrologer;
  AI guardrails + Nepali/Hindi quality evaluated.
- **Exit:** Chart outputs match reference cases in tests; disclaimers present; AI refuses
  out-of-scope requests in tests; cost per AI conversation tracked and capped.
- **Risks:** Calculation errors destroying trust, AI hallucinations/offensive output,
  sensitive birth-data breach, content-licensing for horoscopes.

## Phase 6 — Live, e-Puja, AstroShop, Courses, Blog
- **Goal:** Additional revenue lines on the same wallet/ledger/admin foundation.
  (May be split into 6a Live+e-Puja, 6b Shop, 6c Courses+Blog if resourcing requires.)
- **In scope:** Live streaming (list/room, moderated chat, gifts/paid entry only if policy +
  payments support), e-Puja catalogue/booking/fulfilment, AstroShop (products, inventory, cart,
  checkout, orders, delivery zones), courses (catalogue, enrolment, lesson player, progress),
  blog CMS + public blog, related admin modules + search entities.
- **Dependencies:** Phases 3 (payments) and 4 (live provider reuse); storage/CDN decision;
  delivery/logistics arrangements for physical goods.
- **Entry:** Per sub-module: fulfilment owner, pricing, refund/returns policy, content ready.
- **Exit:** Each sub-module end-to-end (book/buy/enrol → pay → fulfil → receipt → admin view);
  inventory cannot oversell (locking tests); moderation tools live before public chat.
- **Risks:** Scope sprawl — ship sub-modules sequentially, each behind its own exit gate;
  physical-goods logistics/returns; live-chat abuse; course video piracy (signed URLs).

## Phase 7 — Admin Completion, Hardening & Launch
- **Goal:** Operate safely at public scale in Nepal; prepare international expansion.
- **In scope:** Remaining admin (roles/permissions UI, support tooling, notification templates,
  reports/exports), security hardening (rate limiting, 2FA for admins, audit review, backups +
  restore drill, dependency updates), performance (caching, queues/Horizon tuning, image pipeline),
  SEO/sitemap/analytics-with-consent, PWA polish (install prompt, push if decided),
  API documentation + Flutter-readiness review, legal finalisation (terms/privacy/refund/tax),
  launch runbook + monitoring/alerting + incident process.
- **Dependencies:** All prior phases; hosting decision; legal review.
- **Entry:** Feature freeze for MVP scope; staging mirrors production.
- **Exit:** Launch checklist below fully green; rollback plan tested.
- **Risks:** Launching with untested restore/monitoring; legal/tax gaps; support load without tooling.

---

## Cross-cutting workstreams (every phase)
| Workstream | Standard |
|---|---|
| i18n | en/ne/hi for every string; Devanagari layout check; no hardcoded copy; locale-aware dates/numbers |
| PWA | Installable, offline shell, no stale financial data from cache; test on mid-range Android |
| API / Flutter readiness | Every feature via `/api/v1` (Sanctum) with same authorization; versioned, documented, no web-only business logic |
| Security | Server-side authorization on every route, validation, rate limiting, secrets server-side only, audit admin/financial actions, OWASP basics |
| QA | Pest tests for business logic + authorization, responsive + locale pass, keyboard/screen-reader spot-check, no-dead-button audit |
| Design | Design-system tokens/components only; new patterns added to `ui/` + specs before reuse |
| Data | Migrations only, seeders for reference data, backups; never reset/delete production data |

---

## Unresolved technical decisions

| # | Decision | Options | Recommendation | Needed by |
|---|---|---|---|---|
| 1 | Payment gateways + merchant accounts | eSewa, Khalti, FonePay (one vs several); card via gateway | Start with eSewa + Khalti (widest Nepal wallet reach), FonePay QR next; begin merchant KYC paperwork immediately — it is the long pole | Phase 3 entry (start now) |
| 2 | Video/live provider | Agora, Daily, LiveKit (self-hosted vs cloud) | Agora or Daily cloud for speed/reliability in Nepal; LiveKit only if unit economics demand self-hosting; prototype call quality on Nepali networks before committing | Phase 4 entry |
| 3 | AI provider + guardrails | Major LLM APIs; model tier vs cost; content policy | One provider behind a server-side abstraction, mid-tier model, strict system prompt + output filters, per-user quotas, human-escalation CTA; evaluate Nepali/Hindi quality first | Phase 5 entry |
| 4 | Kundli/panchang calculation source | Open-source library (e.g. Swiss Ephemeris-based) vs commercial API; ayanamsa (Lahiri standard) | Lahiri ayanamsa; validate library vs API on accuracy, licence, cost, offline capability; astrologer sign-off on reference charts | Phase 5 entry |
| 5 | SMS/OTP + email provider | Nepal SMS aggregators, Twilio-type, SMTP vs transactional email service | Local SMS aggregator for OTP cost/deliverability; transactional email service for receipts/reset; both behind abstractions | Phase 2–3 (OTP/reset, receipts) |
| 6 | Push notifications | Web Push (PWA) now; FCM/APNs with Flutter later | Web Push in Phase 4/7 for consultation alerts; design notification model channel-agnostic | Phase 4 |
| 7 | Object storage / CDN | S3-compatible (AWS, Cloudflare R2, DigitalOcean Spaces…), local disk | S3-compatible + CDN from Phase 2 (photos/KYC — KYC bucket private, signed URLs); never public KYC | Phase 2 entry |
| 8 | Search engine | DB queries vs Meilisearch/Typesense | DB first; add Meilisearch only when listing/admin search measurably struggles | Phase 2 (DB), revisit Phase 6 |
| 9 | Brand logo / domain | Commission logo, register domain(s), trademark check | Simple wordmark in Playfair + gold motif consistent with design system; secure `.com` + `.np` if available | Phase 2 (public profiles), final by Phase 7 |
| 10 | Pricing / commission policy | Price/min bands, platform commission %, minimum recharge, free minutes | Written policy before Phase 3; config-driven values, never hardcoded; model astrologer take-home transparently | Phase 3 entry |
| 11 | KYC requirements for astrologers | Citizenship/passport, PAN, bank details, qualifications | Minimum: government ID + bank/payout details + photo; qualifications verified where claimed; legal advice on retention | Phase 2 entry |
| 12 | Refund / cancellation policy | Wallet credit vs gateway refund, consultation dispute window, e-Puja/shop returns | Wallet-credit-first with gateway refund where required; publish before taking money | Phase 3 entry |
| 13 | Hosting | Nepal/regional VPS vs cloud (AWS ap-south etc.), managed MySQL/Redis | Regional cloud close to Nepal with managed backups; staging = production mirror; decide before Phase 3 live money | Phase 3 (live), final Phase 7 |

Also open (product/legal, track alongside): tax/VAT treatment, content-moderation staffing,
astrologer code of conduct, data-retention periods, analytics/consent tooling.

---

## Nepal MVP launch-readiness checklist
MVP = Phases 0–4 + policy pages (tools/live/shop/courses may follow post-launch).

- [ ] Astrologers onboarded, KYC-verified, profiles complete in en + ne (hi where offered)
- [ ] eSewa/Khalti live merchant accounts; recharge, billing, payout, refund tested with real money (small amounts)
- [ ] Ledger reconciliation report balances; finance owner named; payout schedule published
- [ ] Chat + audio + video quality tested on Nepali mobile networks; billing/disconnect rules verified
- [ ] Terms, privacy, refund, consultation policies legally reviewed and published in en/ne/hi
- [ ] Support channel staffed (hours published), dispute + report/block process documented
- [ ] Security: admin 2FA, rate limits, backups + restore drill passed, secrets audit, dependency scan
- [ ] PWA install + offline verified on Android; performance budget met on mid-range device
- [ ] SEO basics, sitemap, analytics-with-consent, error monitoring + uptime alerts live
- [ ] Runbook: deploy, rollback, incident contacts, gateway/provider escalation paths
- [ ] No dead buttons / fake data audit across every shipped page, all three locales
- [ ] Pest suite green (business logic + authorization + financial concurrency), docs updated
