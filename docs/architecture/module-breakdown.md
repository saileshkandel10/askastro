# ASK ASTRO — Module Breakdown

| Field | Value |
|---|---|
| Status | Living document — Phase 0 architecture/design, written after Phase 1 Foundation |
| Date | 2026-12-14 |
| Architecture | Modular monolith: domain code in `app/Modules/`, thin controllers |
| Companion docs | `system-architecture.md`, `database-design.md`, `api-architecture.md` |

> **Implemented** modules exist in the repository today. **Planned** modules
> are defined here so each future phase has a bounded scope; they contain no
> code yet and must not be represented as working. A planned module becomes
> real only in its own phase, with migrations, services, policies, UI/API,
> and Pest tests delivered together — no placeholder modules with fake data.

---

## 1. Module map

| Module | Status | One-line responsibility |
|---|---|---|
| Identity | **Implemented** | Users, roles/RBAC, authentication |
| Settings | **Implemented** | Database-driven platform configuration |
| Audit | **Implemented** | Append-only audit trail |
| Admin | **Implemented (Phase 0, web surface)** | Admin dashboard, counts/search, configuration centre UI |
| Astrologers | Planned | Astrologer profiles, onboarding/KYC, availability, presence |
| Consultations | Planned | Chat/voice/video sessions, per-minute billing orchestration |
| Wallet | Planned | Wallets, holds, immutable ledger, earnings, payouts, refunds |
| Payments | Planned | Gateway adapters, recharge, webhooks, verification |
| VedicTools | Planned | Kundli, matchmaking, horoscope, panchang, muhurat |
| AiAstrology | Planned | AI chat sessions behind a provider adapter |
| Live | Planned | Live streaming sessions, chat, gifts |
| EPuja | Planned | e-Puja catalogue and bookings |
| Shop | Planned | AstroShop catalogue, orders |
| Courses | Planned | Courses, lessons, enrollments |
| Content | Planned | Blog and editorial content |
| Notifications | Planned | In-app + SMS/email/push delivery |
| Support | Planned (scope TBD) | Support tickets and dispute handling |

"Admin" is a **surface**, not a domain owner: admin controllers/pages call
the owning modules' services (Settings for configuration, Identity for
roles, Wallet for payouts, …). It owns no business tables of its own. The
same applies to the customer/astrologer dashboards implemented in Phase 0.

## 2. Boundary rules

1. **A module owns its tables.** Only the owning module's services/models
   write to them. Other modules read through the owner's public services or
   query objects — never by writing another module's tables, and preferably
   not by reaching into its Eloquent models for writes.
2. **Public surface = services + events + DTOs.** Each module exposes a small
   set of service classes (its API to the rest of the app), domain events,
   and read models/DTOs. Controllers, jobs, and other modules depend only on
   that surface.
3. **Cross-module effects go through services or events.** Synchronous need
   (e.g. Consultations must place a wallet hold before starting) → call the
   owning service inside the caller's DB transaction where atomicity is
   required. Asynchronous/notification need (e.g. "consultation completed" →
   notify, prompt review) → domain event + queued listener.
4. **Money moves only through Wallet.** No module writes ledger entries or
   adjusts balances directly; Consultations, Shop, Courses, EPuja, Live, and
   AiAstrology all charge/credit via Wallet services so idempotency, locking,
   and audit are implemented once.
5. **Providers hide behind adapters** owned by the consuming module
   (Payments → gateways, Consultations/Live → video, AiAstrology → AI,
   VedicTools → calculation source, Notifications → SMS/email/push).
   Credentials are server-side only.
6. **Authorization lives with the resource.** Policies sit with the owning
   module; role middleware is only the coarse gate. Every module checks
   ownership/state server-side regardless of which surface calls it.
7. **No circular dependencies.** Dependency direction is defined in §4; if two
   modules seem to need each other, the shared concept moves down into the
   lower module or the shared kernel, or communication flips to events.
8. **Feature-flag rule.** An unfinished or provider-blocked module ships
   dark: routes/UI hidden or clearly non-interactive "coming soon", flag read
   server-side. No dead buttons, no fake data, no stub endpoints returning
   fabricated success.

## 3. Shared kernel and code placement

**Shared kernel** (small, stable, depended on by all; contains no business
rules): base model/controller concerns, money value object (paisa +
currency, formatting), API envelope/error response helpers, pagination
helpers, locale handling, idempotency-key handling, audit-calling
convention. If something starts encoding business policy, it moves into its
module.

**Where code lives:**

| Concern | Location |
|---|---|
| Domain models, services, events, listeners, jobs, policies, adapter interfaces/implementations | `app/Modules/{Module}/...` |
| Web controllers (thin) | `app/Http/Controllers/Web` |
| API controllers (thin) | `app/Http/Controllers/Api/V1` |
| Form Requests | `app/Http/Requests` (grouped by module) — validation only, no business logic |
| API Resources (response shaping) | `app/Http/Resources` (grouped by module) |
| Middleware (`EnsureRole`, `SetLocale`, `HandleInertiaRequests`, throttles) | `app/Http/Middleware` |
| Vue pages/components | `resources/js` (Pages per surface; reusable components shared) |
| Translations | `lang/{en,ne,hi}` — no hardcoded translatable strings anywhere |
| Migrations / seeders | `database/migrations`, `database/seeders` |
| Tests | `tests/` Pest, organized by module/feature |

Controllers translate HTTP ↔ service calls and nothing more: no queries, no
price math, no state machines in controllers. The same service backs the
Inertia page and the API endpoint.

## 4. Dependency direction

```mermaid
flowchart TB
    subgraph Surfaces
        WebUI["Web / PWA (Inertia)"]
        API["API v1 (Flutter-ready)"]
        AdminUI["Admin surface"]
    end

    subgraph Experience["Experience modules (planned)"]
        Consultations
        Live
        AiAstrology["AiAstrology"]
        EPuja
        Shop
        Courses
        Content["Content / Blog"]
        VedicTools
        Support
    end

    subgraph Core["Core domain modules"]
        Astrologers["Astrologers (planned)"]
        Wallet["Wallet (planned)"]
        Payments["Payments (planned)"]
        Notifications["Notifications (planned)"]
    end

    subgraph Foundation["Foundation (implemented)"]
        Identity
        Settings
        Audit
    end

    WebUI --> Experience
    API --> Experience
    AdminUI --> Experience
    AdminUI --> Core
    AdminUI --> Foundation

    Consultations --> Astrologers
    Consultations --> Wallet
    Live --> Astrologers
    Live --> Wallet
    AiAstrology --> Wallet
    EPuja --> Wallet
    Shop --> Wallet
    Shop --> Payments
    Courses --> Wallet
    Courses --> Payments
    Wallet --> Payments
    Experience --> Notifications
    Core --> Foundation
    Experience --> Foundation
    Notifications --> Foundation
```

Reading the diagram: arrows point from dependent to dependency. Foundation
depends on nothing. Wallet never depends on Consultations/Shop/etc. (they
depend on Wallet). Payments knows about gateways and payment transactions;
Wallet knows about balances/ledger; recharge orchestration calls Payments to
verify, then Wallet to credit. Notifications is a sink: modules emit events,
Notifications delivers; it never calls back into business modules.

## 5. Implemented modules

### 5.1 Identity — Implemented
- **Responsibilities:** registration/login/logout, password handling, roles
  and role assignment, RBAC primitives.
- **Owns tables:** `users`, `roles`, `user_roles` (+ framework
  `password_reset_tokens`, `sessions`, `personal_access_tokens` usage).
- **Public services:** `AuthService`, `RoleService`. (`SettingPolicy`
  currently lives in this module; it may move to Settings when that module
  next changes — noted, not silently relocated.)
- **Depends on:** Audit (role changes audited), Settings (default locale).
- **Planned growth:** email verification, OTP, social login, account
  status/suspension, admin user management — all inside Identity so web/API/
  Flutter share one auth path.

### 5.2 Settings — Implemented
- **Responsibilities:** database-driven platform configuration with typed
  values (`{"v": ...}` JSON envelope), grouping, public/private flag,
  caching with invalidation on write.
- **Owns tables:** `settings`.
- **Public services:** `SettingsService` (cached reads; audited writes).
- **Depends on:** Audit.
- **Rules:** only `is_public` settings reach the frontend; secrets never live
  in settings; business constants (commission default, limits, feature
  flags) belong here rather than in code.

### 5.3 Audit — Implemented
- **Responsibilities:** append-only audit trail for admin, authz, settings,
  and (planned) financial/moderation actions.
- **Owns tables:** `audit_logs`.
- **Public services:** `AuditLogger`.
- **Depends on:** nothing (actor is a nullable FK to users).
- **Rules:** no updates/deletes via application code; payloads redact secrets
  and minimize PII.

### 5.4 Admin surface — Implemented (Phase 0)
- **Responsibilities:** `/admin` dashboard with real database counts and user
  search, `/admin/settings` configuration centre; customer dashboard
  (`/dashboard`) and astrologer dashboard (`/astrologer/dashboard`,
  `role:astrologer`) are the corresponding user surfaces. Role-gated
  (`super_admin,admin` for admin), design-system UI, fully localized.
- **Owns tables:** none. Reads/writes go through Identity/Settings services.
- **Growth:** each planned module adds its admin section here (moderation,
  finance, catalogue) calling its own services; no admin-only business logic.

## 6. Planned modules

For each: responsibilities, owned tables (see `database-design.md` §5),
public services/events (names indicative), dependencies. Provider choices
marked TBD are undecided.

### 6.1 Astrologers
- **Responsibilities:** public profiles, specializations, languages, rates,
  weekly availability, online presence, onboarding review, KYC/payout-detail
  capture (restricted), rating aggregates.
- **Owns:** `astrologer_profiles`, `astrologer_kyc`, `specializations`,
  `astrologer_specialization`, `astrologer_languages`,
  `availability_schedules`, `astrologer_presence`.
- **Services/events:** `AstrologerProfileService`,
  `AvailabilityService`, `PresenceService`; events `AstrologerApproved`,
  `AstrologerSuspended`.
- **Depends on:** Identity (user + role), Settings, Audit, Notifications
  (approval notices). Wallet reads payout details via Astrologers service;
  Astrologers never touches money.

### 6.2 Wallet
- **Responsibilities:** wallets, holds, immutable double-entry-style ledger,
  balance projection + reconciliation, commission splits, astrologer
  earnings, payout requests/execution records, refunds (compensating
  entries), coupons' monetary effect.
- **Owns:** `wallets`, `wallet_holds`, `ledger_entries`,
  `payout_requests`, `payouts`, `coupons`, `coupon_redemptions`.
- **Services/events:** `WalletService` (hold/capture/release/charge/credit —
  all transactional, `lockForUpdate`, idempotency-keyed),
  `LedgerService`, `PayoutService`, `RefundService`,
  `ReconciliationService`; events `WalletCredited`, `WalletDebited`,
  `PayoutPaid`.
- **Depends on:** Identity, Settings (commission/limits), Audit, Payments
  (verify-then-credit for recharge/refund execution).
- **Rules:** integer paisa only; the sole writer of ledger entries; every
  other module charges through here.

### 6.3 Payments
- **Responsibilities:** gateway adapter interface + implementations
  (eSewa/Khalti/FonePay — **TBD**), recharge/payment initiation, webhook
  receipt + signature verification, server-side payment verification,
  gateway refunds, settlement import for reconciliation.
- **Owns:** `payment_transactions`.
- **Services/events:** `PaymentGateway` interface, `RechargeService`,
  `WebhookProcessor`; events `PaymentSucceeded`, `PaymentFailed`.
- **Depends on:** Identity, Settings, Audit; calls Wallet to credit after
  verification. Never credits on client say-so.

### 6.4 Consultations
- **Responsibilities:** request/accept/reject lifecycle, chat messages,
  voice/video session orchestration (provider **TBD**: Agora/Daily/LiveKit),
  per-minute billing ticks, low-balance warnings, settlement, reviews.
- **Owns:** `consultations`, `consultation_messages`,
  `consultation_billing_events`, `reviews`.
- **Services/events:** `ConsultationService`, `BillingService` (queued
  per-minute ticks, idempotency `consultation:{id}:minute:{n}`),
  `ReviewService`; events `ConsultationRequested`, `ConsultationStarted`,
  `ConsultationCompleted`.
- **Depends on:** Astrologers (profile/rates/presence), Wallet (holds,
  charges, commission split), Identity, Notifications, Reverb channels.
- **Rules:** rate/commission snapshotted at start; billing truth is ledger +
  billing events, realtime is notification only.

### 6.5 VedicTools
- **Responsibilities:** birth profiles, kundli generation/caching,
  matchmaking, horoscopes (editorial/generated), panchang, muhurat.
  Calculation source **TBD** (library vs API; ayanamsa standard to fix).
- **Owns:** `birth_profiles`, `kundali_charts`, `horoscopes`,
  `panchang_days`, `muhurat` (+ matchmaking reports if persisted).
- **Services/events:** `KundaliCalculator` adapter, `HoroscopeService`,
  `PanchangService`.
- **Depends on:** Identity, Settings, Audit (PII access where relevant).
  Free vs paid tooling decided in phase; if paid, charges via Wallet.

### 6.6 AiAstrology
- **Responsibilities:** AI chat sessions/messages, prompt construction with
  guardrails, provider adapter (**TBD**), token/cost metering, rate limits,
  optional wallet metering.
- **Owns:** `ai_sessions`, `ai_messages`.
- **Services/events:** `AiProvider` adapter, `AiChatService`.
- **Depends on:** Identity, Settings, VedicTools (birth-profile context, via
  service, with user consent), Wallet if metered, Notifications.
- **Rules:** server-side keys only; no PII beyond necessity in prompts;
  content policy for astrological advice; cost caps per user.

### 6.7 Live
- **Responsibilities:** scheduled/live/ended sessions, stream provider
  integration (**TBD**, may share Consultations' provider), live chat,
  viewer presence, gifts (wallet-backed), moderation.
- **Owns:** `live_sessions`, `live_chat_messages`, `live_gifts`.
- **Services/events:** `LiveSessionService`, `LiveGiftService`; events
  `LiveSessionStarted`, `LiveGiftSent`.
- **Depends on:** Astrologers, Wallet (gifts + commission), Identity,
  Notifications, Reverb.

### 6.8 EPuja
- **Responsibilities:** e-Puja catalogue, booking with schedule + devotee
  details, assignment to astrologer/priest, completion, refunds via Wallet.
- **Owns:** `epuja_services`, `epuja_bookings`.
- **Depends on:** Identity, Wallet/Payments, Astrologers (assignment),
  Notifications.

### 6.9 Shop
- **Responsibilities:** AstroShop categories/products/variants, stock,
  server-priced orders, fulfilment states.
- **Owns:** `shop_categories`, `products`, `product_variants`, `orders`,
  `order_items`.
- **Depends on:** Identity, Wallet/Payments, Notifications, media/storage.
- **Rules:** order totals computed server-side from catalogue at placement;
  item snapshots immutable after purchase.

### 6.10 Courses
- **Responsibilities:** courses/lessons, enrollment + payment, progress,
  signed access to paid lesson media.
- **Owns:** `courses`, `lessons`, `enrollments` (+ progress storage TBD).
- **Depends on:** Identity, Wallet/Payments, Notifications, media/storage.

### 6.11 Content
- **Responsibilities:** blog categories/posts in en/ne/hi, editorial workflow
  (draft/published), SEO fields. May also own static pages.
- **Owns:** `blog_categories`, `blog_posts`.
- **Depends on:** Identity (authors), media. No dependency on commerce
  modules; marketing CTAs link, not couple.

### 6.12 Notifications
- **Responsibilities:** in-app notifications, email/SMS/push adapters
  (providers **TBD**), templates localized en/ne/hi, delivery tracking,
  user preferences (planned).
- **Owns:** `notifications` (+ deliveries/device tokens as designed).
- **Services:** `NotificationService` + Laravel notification classes per
  event; queued delivery on the `notifications` queue.
- **Depends on:** Identity, Settings. Listens to other modules' events;
  business modules never send SMS/email directly.

### 6.13 Support (scope TBD)
- **Responsibilities:** tickets/messages, assignment to `support_agent` role,
  dispute intake linked to consultations/orders (linking, not owning, those
  records).
- **Owns:** `support_tickets`, `support_messages`.
- **Depends on:** Identity, Notifications, Audit. Refunds still execute via
  Wallet with finance_manager/admin approval — Support requests, Finance approves.

## 7. Testing per module

- **Every module:** Pest feature tests for its HTTP surface (web + API),
  authorization matrix (each role + owner/non-owner), validation, and
  localization of user-facing strings where applicable.
- **Money modules (Wallet, Payments, Consultations billing):** unit tests for
  ledger balancing (entries sum to zero), hold/capture/release, commission
  rounding in paisa, idempotency replays, insufficient-balance paths, and
  concurrency-sensitive flows (double-accept, double-payout-approval,
  webhook redelivery). Tests run against MySQL semantics where locking
  matters, not only SQLite.
- **Adapter modules:** fake the provider interface in tests; sandbox
  integration tests are opt-in and never use production credentials.
- **Definition of done per module phase:** migrations + seeders, services,
  policies, web/API surface, realtime/queue pieces, Pest tests green,
  responsive + i18n check, docs updated, completed/pending list, exact
  run/deploy commands. Anything less stays behind a feature flag and is
  reported as pending.

## 8. Build order implication

Foundation (done) → Astrologers → Wallet + Payments → Consultations →
Notifications (as needed by the above) → VedicTools → Content → EPuja / Shop /
Courses → Live → AiAstrology → Support. Order is indicative and confirmed in
the implementation plan; the dependency diagram in §4 is the constraint that
must hold regardless of order.
