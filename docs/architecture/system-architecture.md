# ASK ASTRO — System Architecture

| Field | Value |
|---|---|
| Status | Living document — Phase 0 architecture/design, written after Phase 1 Foundation |
| Date | 2026-12-14 |
| Scope | Implemented system as verified in Phase 1, plus the planned target architecture |
| Companion docs | `database-design.md`, `api-architecture.md`, `module-breakdown.md` |

> **Honesty rule used throughout this document set:** anything labelled
> **Implemented** exists and was verified in the repository. Anything labelled
> **Planned** is a design decision or intention, not working code. Provider
> choices marked **TBD** have not been made and must not be presented to users,
> partners, or investors as decided. No fake integrations and no dead buttons:
> a feature is only exposed in the UI when it works end-to-end, or it is hidden
> behind a feature flag / "coming soon" state that performs no fake action.

---

## 1. Product and system context

ASK ASTRO is a premium Vedic astrology consultation marketplace, **Nepal
first**, in **English, Nepali, and Hindi** (`en` / `ne` / `hi`). It is delivered
as a responsive website and an installable **PWA**, with a versioned REST API
designed so future **Flutter** Android/iOS apps can be built against the same
backend without rework.

Planned business capabilities (none of these are live yet beyond the Phase 1
foundation and the Phase 0 dashboards/design system described in §2):

- Multi-astrologer marketplace: profiles, specializations, languages,
  availability, presence, ratings/reviews.
- Paid consultations over chat, voice, and video, billed **per minute** from a
  prepaid wallet.
- Wallet and recharge via Nepali payment gateways (provider TBD).
- AI astrology assistant (provider TBD).
- Live streaming sessions with chat and gifts/tips (provider TBD).
- e-Puja booking, AstroShop (e-commerce), and courses.
- Platform commissions, astrologer payouts, refunds.
- Vedic tools: horoscope, kundli (birth chart), matchmaking, panchang,
  muhurat (calculation source TBD).
- Blog / content marketing.

### 1.1 Actors

| Actor | Description | Primary surface |
|---|---|---|
| Customer | Registers, recharges wallet, consults astrologers, buys products/courses, books e-Puja | Web/PWA, future Flutter |
| Astrologer | Onboarded expert; sets availability/rates, accepts consultations, goes live, receives payouts | Web/PWA, future Flutter |
| Admin / Super Admin | Platform configuration, user/role management, moderation, finance oversight | Web admin (`/admin`) |
| Support | Handles tickets and disputes (role exists; tooling planned) | Web admin (planned) |
| Finance | Reconciliation, payout approval, refunds (role exists; tooling planned) | Web admin (planned) |
| External providers | Payment gateways, video/live, AI, SMS/email/push, kundali calculation | Server-side adapters only |

### 1.2 System context diagram

```mermaid
flowchart TB
    Customer["Customer<br/>(web / PWA / future Flutter)"]
    Astrologer["Astrologer<br/>(web / PWA / future Flutter)"]
    Admin["Admin / Support / Finance<br/>(web)"]

    subgraph ASK["ASK ASTRO platform (modular monolith)"]
        Web["Laravel 13 + Inertia + Vue 3<br/>web app"]
        API["REST API /api/v1<br/>(Sanctum tokens)"]
        RT["Laravel Reverb<br/>WebSockets"]
        Q["Horizon queues<br/>(Redis)"]
        DB[("MySQL 8")]
        Cache[("Redis<br/>cache / queue / presence")]
    end

    Pay["Payment gateways<br/>eSewa / Khalti / FonePay — TBD"]
    Video["Video & live provider<br/>Agora / Daily / LiveKit — TBD"]
    AI["AI provider — TBD"]
    Calc["Kundali / panchang<br/>calculation source — TBD"]
    Comms["SMS / email / push — TBD"]
    Storage["Object storage + CDN — TBD"]

    Customer --> Web
    Customer --> API
    Astrologer --> Web
    Astrologer --> API
    Admin --> Web
    Web --- DB
    API --- DB
    Web --- Cache
    API --- Cache
    Q --- DB
    Q --- Cache
    Customer -. "realtime events" .-> RT
    Astrologer -. "realtime events" .-> RT
    ASK -->|"server-side only"| Pay
    ASK -->|"server-side tokens"| Video
    ASK -->|"server-side only"| AI
    ASK -->|"server-side only"| Calc
    ASK --> Comms
    ASK --> Storage
    Pay -. "signed webhooks" .-> API
```

Key principle visible in the diagram: **the browser/mobile client never talks
directly to payment, AI, or calculation providers with platform credentials.**
Clients receive short-lived, scoped tokens (e.g. for video) minted by the
server, and all money movement is initiated and verified server-side.

---

## 2. What is implemented today

### 2.1 Phase 1 Foundation (verified)

- **Stack:** Laravel 13.46 / PHP 8.3, Vue 3 + Inertia + Tailwind CSS 4,
  MySQL 8, Redis, Sanctum 4.5, Reverb 1.15, Horizon 5.52, Pest (25 tests
  passing at Phase 1 verification).
- **Modules:** `app/Modules/Identity` (Role model, `AuthService`,
  `RoleService`, `SettingPolicy` — note: policy currently lives here),
  `app/Modules/Settings` (`Setting`, cached `SettingsService`, JSON
  `{"v": ...}` value envelope), `app/Modules/Audit` (append-only `AuditLog`,
  `AuditLogger`).
- **HTTP layer:** thin controllers in `app/Http/Controllers/{Web,Api/V1}`;
  middleware `EnsureRole` (`role:...`), `SetLocale`,
  `HandleInertiaRequests` (shares `auth.user` + roles, locale, translations
  from `lang/{en,ne,hi}`, public platform settings, flash messages).
- **Tables:** `users`, `password_reset_tokens`, `sessions`, cache/jobs tables,
  `personal_access_tokens` (Sanctum), `roles`, `user_roles`, `settings`,
  `audit_logs`. See `database-design.md` for columns.
- **Seeded roles:** `super_admin`, `admin`, `astrologer`, `customer`,
  `support_agent`, `finance_manager`.
- **Seeded settings:** `platform.name` = ASK ASTRO,
  `platform.default_locale` = `en`, `platform.default_currency` = `NPR`,
  `platform.timezone` = `Asia/Kathmandu`, `commission.default_percent` = `20`
  (**placeholder only — no finance logic reads it yet**).
- **API:** `GET /api/v1/health`, `POST /api/v1/auth/register|login`
  (throttled, Sanctum token), `GET /api/v1/auth/me`,
  `POST /api/v1/auth/logout` (revokes token),
  `GET|PUT /api/v1/admin/settings`,
  `PUT /api/v1/admin/users/{user}/roles`. Envelope and error format are
  specified in `api-architecture.md`.
- **Web:** `/`, `/login`, `/register`, `/dashboard`, `/admin/settings`,
  `/offline`, `POST /locale`.
- **PWA:** web app manifest + service worker with an offline fallback page.
  **API responses are never cached** by the service worker.

### 2.2 Phase 0 (this phase): architecture, dashboards, design system

Implemented in this phase, alongside these documents:

- Customer dashboard at `/dashboard`.
- Astrologer dashboard at `/astrologer/dashboard`, gated by
  `role:astrologer`.
- Admin area at `/admin`, gated by `role:super_admin,admin`, showing **real
  counts** from the database and user search (no fabricated metrics).
- Admin settings as a configuration centre at `/admin/settings`.
- Design system: deep midnight navy `#11152C`, royal purple `#292448`,
  premium gold `#C49A52`, warm ivory `#F6F1E8`, white; Playfair Display
  headings, Inter for English UI, Noto Sans Devanagari for Nepali/Hindi;
  Lucide icons; responsive, accessible, mobile-first layouts.

Everything else in this document is **planned** unless explicitly marked
implemented.

---

## 3. Modular monolith rationale

ASK ASTRO is a **modular monolith**: one Laravel application, one database,
one deployable, internally partitioned into modules under `app/Modules/`
(see `module-breakdown.md`).

Why not microservices now:

1. **Team and stage.** A Nepal-first launch with a small team gains nothing
   from distributed-systems overhead (service discovery, distributed
   transactions, cross-service auth) and loses a great deal of velocity.
2. **Money correctness.** Wallet debit + ledger entry + commission split +
   astrologer credit must be atomic. That is trivial inside one database
   transaction and genuinely hard across services. Financial integrity is the
   highest-risk part of this product; the monolith protects it.
3. **Realtime and queues are already separate processes.** Reverb (WebSockets)
   and Horizon (queue workers) scale independently of the HTTP app without
   splitting the domain.
4. **Modularity preserves the exit.** Strict module boundaries (services and
   domain events, no cross-module table writes) mean a module such as Live or
   AI can be extracted later if load or team structure ever justifies it.
5. **Operational simplicity.** One codebase to test (Pest), one migration
   history, one deployment, one backup/restore story — appropriate for the
   launch phase and for cost control.

Non-negotiables that follow from this choice:

- Centralized business logic in module services; controllers stay thin.
- No Filament or other admin-panel framework; admin UI is first-party
  Inertia/Vue so it follows the design system and i18n rules.
- Database-driven platform configuration via the Settings module; no
  hardcoded business constants scattered in code.
- Migrations only for schema change; never manual production table edits.
- No hardcoded translatable strings; all UI text via `lang/{en,ne,hi}`.

### 3.1 Component diagram

```mermaid
flowchart TB
    subgraph Clients
        Browser["Browser / installed PWA<br/>Vue 3 + Inertia"]
        Flutter["Future Flutter apps<br/>(planned)"]
    end

    subgraph Edge
        Nginx["nginx + TLS<br/>(reverse proxy)"]
    end

    subgraph App["Laravel 13 application (modular monolith)"]
        direction TB
        WebC["Web controllers<br/>app/Http/Controllers/Web"]
        ApiC["API controllers<br/>app/Http/Controllers/Api/V1"]
        MW["Middleware: session auth, Sanctum,<br/>EnsureRole, SetLocale, throttles"]
        subgraph Modules["app/Modules"]
            Identity["Identity"]
            Settings["Settings"]
            Audit["Audit"]
            Planned["Astrologers · Consultations · Wallet ·<br/>Payments · VedicTools · AiAstrology ·<br/>Live · EPuja · Shop · Courses ·<br/>Content · Notifications · Support<br/>(planned)"]
        end
        Policies["Policies (RBAC)"]
        Events["Domain events + listeners"]
    end

    Reverb["Reverb WebSocket server<br/>(separate process)"]
    Horizon["Horizon workers<br/>(separate processes)"]
    Scheduler["Laravel scheduler<br/>(cron)"]
    MySQL[("MySQL 8")]
    Redis[("Redis<br/>cache · queues · presence · locks")]

    Browser --> Nginx
    Flutter --> Nginx
    Nginx --> WebC
    Nginx --> ApiC
    Nginx -. "wss upgrade" .-> Reverb
    WebC --> MW
    ApiC --> MW
    MW --> Modules
    Modules --> Policies
    Modules --> Events
    Modules --> MySQL
    Modules --> Redis
    Events --> Horizon
    Horizon --> MySQL
    Horizon --> Redis
    Scheduler --> Horizon
    App -. "broadcast" .-> Reverb
    Reverb -. "events" .-> Browser
    Reverb -. "events" .-> Flutter
```

---

## 4. Request flows

### 4.1 Inertia web flow (implemented)

1. Browser requests a page; nginx passes to PHP-FPM / Laravel.
2. `SetLocale` resolves locale (user preference → session → platform default
   `en`); session auth identifies the user; `EnsureRole` guards
   role-restricted routes.
3. Thin web controller calls module services and returns an Inertia response.
4. `HandleInertiaRequests` shares props on every response: `auth.user` with
   roles, current locale, translations for that locale, **public** platform
   settings only, and flash messages.
5. Subsequent navigation is Inertia XHR visits exchanging JSON page props —
   no full reloads, no separate frontend API calls for page data.
6. Mutations are standard form posts / Inertia visits with CSRF protection;
   validation errors return as Inertia error props.

### 4.2 API v1 flow (implemented for auth/admin; rest planned)

1. Client (PWA features, future Flutter) calls `/api/v1/...` with
   `Authorization: Bearer <Sanctum token>` and `Accept-Language` / locale
   header.
2. Sanctum authenticates the token; `EnsureRole` and policies authorize.
3. Form Requests validate; controllers delegate to the same module services
   the web layer uses — **business logic is never duplicated per surface**.
4. Responses use the standard envelope (see `api-architecture.md`).
5. Errors are structured (`401/403/404/422/429` implemented; catalogue in the
   API doc).

### 4.3 Realtime flow with Reverb (infrastructure implemented; domain channels planned)

- Reverb 1.15 is installed and runs as its own process behind the TLS proxy
  (`wss://`).
- Planned channels (naming and auth rules in `api-architecture.md`):
  private consultation channels (chat messages, typing, billing ticks,
  session state), presence channels for astrologer online status, private
  user channels (notifications, wallet balance changes), and live-session
  channels (chat, viewer count, gifts).
- Channel authorization callbacks check membership/role server-side; a client
  can never subscribe to another user's consultation or wallet channel.
- **Realtime is a notification layer, never the source of truth.** Billing
  state, balances, and message history are always read from MySQL; a missed
  WebSocket event must be recoverable by refetching state over HTTP.

### 4.4 Queue flow with Horizon (infrastructure implemented; jobs planned)

- Horizon 5.52 supervises Redis-backed queues. Planned queue separation:
  `default`, `notifications` (SMS/email/push), `billing` (per-minute ticks,
  settlement), `media` (image processing), `webhooks` (payment callbacks),
  `ai` (long-running AI requests) — exact split decided when each module is
  built.
- Jobs must be **idempotent** (safe to retry) and carry IDs, not stale model
  snapshots, for anything financial.
- Failed jobs are retained for inspection; financial jobs additionally write
  audit records and must never silently drop.

### 4.5 Scheduler flow (planned jobs)

Laravel scheduler (single cron entry) will drive: consultation auto-close on
wallet exhaustion checks (backstop to billing ticks), astrologer presence
expiry, payout batch preparation, horoscope/panchang pre-generation,
notification digests, and cleanup of expired tokens/holds. Scheduled financial
work uses the same services and locking as interactive work.

```mermaid
sequenceDiagram
    participant C as Customer (PWA)
    participant API as Laravel API
    participant Svc as Module services
    participant DB as MySQL
    participant Q as Horizon/Redis
    participant R as Reverb
    participant A as Astrologer

    Note over C,A: Planned consultation flow (illustrative)
    C->>API: POST /consultations (astrologer_id, type=chat)
    API->>Svc: start consultation (server computes rate + hold)
    Svc->>DB: TX: create consultation + wallet hold (lockForUpdate)
    Svc-->>R: broadcast consultation.requested
    R-->>A: incoming request
    A->>API: accept
    API->>Svc: activate session, start billing
    loop every minute (queued billing tick)
        Q->>Svc: billing tick (idempotency key per minute)
        Svc->>DB: TX: debit wallet, ledger entries, commission split
        Svc-->>R: billing tick + remaining balance
        R-->>C: balance / time remaining
    end
    C->>API: end consultation
    API->>Svc: settle final partial minute, release hold remainder
    Svc->>DB: TX: final ledger entries, close session
```

---

## 5. Authentication and authorization architecture

### 5.1 Implemented

- **Web:** session-based auth (Laravel session, `sessions` table), login /
  register pages, CSRF protection, role-gated routes via `EnsureRole`
  middleware (`role:astrologer`, `role:super_admin,admin`, …).
- **API:** Sanctum personal access tokens. Register/login issue a token
  (auth endpoints throttled via `throttle:auth`), `GET /auth/me` returns the
  current user, logout revokes the presented token.
- **RBAC:** roles in `roles` + `user_roles`; seeded `super_admin`, `admin`,
  `astrologer`, `customer`, `support_agent`, `finance_manager`. Policies authorize
  fine-grained actions (e.g. `SettingPolicy`); role middleware is the coarse
  gate, policies are the real check. **Never authorize on frontend state.**
- **Audit:** role changes and settings changes are written to the append-only
  `audit_logs` via `AuditLogger`.

### 5.2 Planned

- **Email verification** (`email_verified_at` column already exists; flow and
  enforcement policy TBD — likely required before wallet recharge/payout).
- **OTP login** (phone/SMS) — very relevant for Nepal; provider TBD. Design:
  short-lived codes, hashed at rest, strict attempt throttling, same
  `AuthService` entry point so web/API/Flutter behave identically.
- **Social login** (Google/Apple) — TBD, only if it does not complicate
  account linking; Apple sign-in may be required for iOS if other social
  logins are offered.
- **Astrologer onboarding/KYC:** identity documents, bank/mobile-wallet payout
  details, admin approval workflow before an astrologer can accept paid
  consultations. KYC data is PII: encrypted at rest where appropriate,
  access-restricted to admin/finance_manager roles, every access audited.
- **Token lifecycle for Flutter:** expiry + refresh strategy is an open
  decision (see `api-architecture.md`); Sanctum tokens currently do not
  auto-expire unless configured. Decision required before mobile launch.
- **Admin hardening:** consider 2FA for `super_admin`/`finance_manager`, IP allowlist
  optional; at minimum, strong password policy and login throttling.

---

## 6. Financial architecture (planned — no finance logic implemented yet)

This is the highest-integrity part of the system. The only finance-adjacent
thing implemented today is the placeholder setting
`commission.default_percent = 20`, which nothing reads yet.

### 6.1 Core rules

1. **Money is integer minor units (paisa) + currency code.** NPR 1 = 100
   paisa. Amounts are `BIGINT` paisa columns with a `CHAR(3)` currency
   (`NPR` at launch). **Never floats, never decimal strings parsed on the
   client.** Display formatting happens at the edge.
2. **Server-side everything.** Prices, per-minute rates, balances, commission
   percentages, and payment statuses are computed/verified on the server.
   The frontend sends intent (e.g. "recharge NPR 500", "start chat with
   astrologer X"); it never sends a trusted price, balance, or "paid" flag.
3. **Immutable ledger.** Every money movement writes append-only
   `ledger_entries`. Balances are derived/checked against the ledger; a
   cached wallet balance column may exist for performance but the ledger is
   the source of truth and must reconcile to it. Ledger rows are never
   updated or deleted; corrections are new compensating entries.
4. **Transactions + row locking.** Any multi-row money operation runs in a DB
   transaction with `lockForUpdate()` on the wallet (and related rows) to
   serialize concurrent debits.
5. **Idempotency everywhere money moves.** Client- or provider-supplied
   idempotency keys on recharge, billing ticks, payouts, and refunds; unique
   constraints in the DB enforce exactly-once effect.
6. **Audit trail.** Every financial action writes `audit_logs` (actor, action,
   subject, before/after context) in the same transaction where feasible.

### 6.2 Wallet and double-entry-style ledger

- Each user who can hold money has a `wallets` row (customers: spendable
  balance; astrologers: earnings balance). Platform revenue, gateway
  clearing, and payout clearing are represented as system accounts so entries
  balance.
- Ledger entries are **double-entry-style**: each business event writes a set
  of entries whose signed amounts sum to zero across accounts, grouped by a
  shared `transaction_group_id` (UUID). Example — one billed minute at
  NPR 50/min with 20% commission:
  - customer wallet: −5,000 paisa
  - astrologer earnings: +4,000 paisa
  - platform commission revenue: +1,000 paisa
  - Sum: 0. ✔
- Entry types (planned enum): `recharge`, `consultation_charge`,
  `commission`, `astrologer_earning`, `refund`, `payout`, `bonus`,
  `adjustment`, `hold`, `hold_release`, `shop_purchase`, `course_purchase`,
  `epuja_booking`, `live_gift`, `ai_charge`. Final list fixed in the Wallet
  module phase.
- Wallet balance checks: `balance = SUM(ledger_entries.amount)` per wallet;
  a scheduled reconciliation job verifies cached balances and alerts on drift.

### 6.3 Holds / reservations for per-minute billing

Per-minute billing must never let a customer consume time they cannot pay for,
and must never double-charge on retries:

1. **Start:** server reads the astrologer's current per-minute rate (from DB,
   snapshotted onto the consultation), checks wallet balance ≥ minimum
   (e.g. first minute + buffer — exact policy TBD), and places a **hold**
   reserving funds for the session. Held funds are not spendable elsewhere.
2. **Tick:** a queued billing job fires each minute with an idempotency key
   `consultation:{id}:minute:{n}`. In one transaction it locks the wallet,
   converts one minute of hold into real ledger entries (customer debit,
   astrologer credit, commission), and broadcasts remaining balance/time.
3. **Low balance:** when remaining held balance falls below a threshold, the
   customer is warned in realtime and offered recharge; the session ends
   cleanly at exhaustion rather than overdrawing.
4. **End/settle:** final partial-minute policy (round up to the minute vs.
   pro-rate by second — **business decision TBD**) is applied, unused hold is
   released, consultation is closed with totals written from ledger sums.
5. **Crash safety:** if a billing worker dies, the next tick (or a scheduler
   backstop) reconciles from `consultation_billing_events`; idempotency keys
   make replays harmless. A consultation can never be billed for minutes
   after its recorded end time.

### 6.4 Commission, payouts, refunds

- **Commission:** percentage resolved server-side at charge time (platform
  default from settings; per-astrologer override planned), snapshotted onto
  each billing event so later rate changes never rewrite history.
- **Payouts:** astrologer requests payout → finance_manager/admin approves → payout
  executed via bank/mobile wallet (provider/process TBD) → ledger entries
  move earnings → payout clearing → paid. Minimum payout threshold and cycle
  are settings-driven (TBD values). Payout requests are idempotent and
  locked against concurrent approval.
- **Refunds:** always compensating ledger entries referencing the original
  transaction group; gateway refunds go through the payment adapter; partial
  refunds supported where the gateway allows. Refund approval roles:
  `finance_manager`/`admin` (policy TBD).
- **Reconciliation:** daily job comparing (a) ledger sums vs wallet balances,
  (b) payment transactions vs gateway settlement reports, (c) consultation
  totals vs billing events. Discrepancies create admin alerts, never silent
  auto-fixes to financial rows.

### 6.5 Concurrency summary

| Risk | Control |
|---|---|
| Double debit from double-tap / retry | Idempotency keys + unique constraints |
| Two sessions draining one wallet | Holds reserve funds; `lockForUpdate` serializes |
| Billing tick replay after worker crash | Per-minute idempotency key; ledger is truth |
| Webhook delivered twice | Provider transaction ID unique; state-machine guard |
| Admin approving payout twice | Row lock + status transition guard + idempotency |
| Balance edited directly | No code path updates balance without ledger entries |

---

## 7. Third-party integration architecture (all providers TBD)

### 7.1 Adapter pattern

Every external provider sits behind a **server-side adapter interface** owned
by the consuming module, e.g. `PaymentGateway`, `VideoProvider`,
`AiProvider`, `KundaliCalculator`, `SmsSender`. Consequences:

- Provider SDKs/HTTP calls never leak into controllers or Vue components.
- Credentials live only in server environment/config — never in the frontend
  bundle, never in `settings` rows exposed as public, never in git.
- A provider can be swapped (or a second one added) without touching business
  logic; tests fake the interface.
- Each adapter has: timeout + retry policy (retries only where idempotent),
  structured logging with secrets redacted, and a sandbox/test mode.

### 7.2 Integrations to decide

| Capability | Candidates (undecided) | Notes |
|---|---|---|
| Payments (Nepal) | eSewa, Khalti, FonePay | Need merchant onboarding, webhook + verification API, refund support, settlement reports. Possibly multiple gateways. |
| Video / voice / live | Agora, Daily, LiveKit | Server mints short-lived room tokens; per-minute billing stays ours. Live streaming scale/cost differs from 1:1 calls — may be same or different provider. |
| AI astrology | TBD | Server-side prompts with guardrails; cost metering per user; no PII leakage beyond necessity; content policy for astrology advice. |
| Kundali / panchang calculation | TBD (library vs API) | Accuracy of ephemeris/ayanamsa matters; cache charts; birth data is sensitive PII. |
| SMS / OTP | TBD (Nepal routes) | Delivery receipts, cost per message, abuse throttling. |
| Email | TBD (transactional provider) | SPF/DKIM/DMARC on platform domain. |
| Push notifications | Web Push (PWA) + FCM/APNs via Flutter later | VAPID keys server-side. |
| Object storage / CDN | TBD (S3-compatible) | Astrologer photos, shop media, course files; signed URLs for paid content. |

### 7.3 Webhooks

- Webhook endpoints live under `/api/v1/webhooks/{provider}` (planned),
  verify provider signatures/shared secrets before trusting anything, store
  the raw payload for audit/replay, and process asynchronously via queue.
- A webhook is a hint, not truth: payment success is confirmed via the
  provider's verification API before crediting a wallet, unless the
  provider's signed webhook is documented as authoritative (decision per
  provider, recorded in that module's docs).
- Duplicate/out-of-order webhooks are expected and handled by idempotency +
  status state machines.

### 7.4 Feature flags

Unfinished or provider-dependent features are gated by settings/feature flags
so code can ship dark. A flag-off feature must not render dead buttons: it is
either absent from the UI or shown as a clearly non-interactive "coming soon"
state. Flags are read server-side and shared to the frontend as booleans only.

---

## 8. PWA architecture (implemented foundation)

- **Manifest + service worker** make the site installable; offline fallback
  page at `/offline`.
- **Caching policy:** static assets (built JS/CSS, icons, fonts) may be
  cached with versioned cache names; **HTML is network-first** (personalized
  Inertia props must not go stale); **`/api/*` and all authenticated/mutating
  requests are never cached**. Wallet balances, consultation state, and
  settings must always come from the network.
- **Updates:** new service worker versions activate cleanly without trapping
  users on stale bundles; cache names are bumped per build.
- **Planned:** Web Push notifications, install prompt UX, offline reading for
  blog/horoscope content only (explicitly non-financial, non-personalized
  content), background sync is **not** planned for financial actions.
- Icons/splash follow the design system (navy `#11152C` theme).

## 9. Future Flutter strategy (planned)

- Flutter apps consume the **same `/api/v1`** as any API client; no
  mobile-only backend. Anything the app needs must exist as a documented,
  tested API endpoint first (see `api-architecture.md`).
- Auth via Sanctum tokens stored in platform secure storage
  (Keychain/Keystore); token expiry/refresh policy TBD before launch.
- Realtime via Reverb-compatible WebSocket client using the same channel
  names/auth as web.
- Video/live via the chosen provider's Flutter SDK with server-minted tokens.
- Payments: gateway flows in webview/redirect or native SDK per provider
  rules and app-store policy; wallet credit still verified server-side.
- Offline: cache read-only content (horoscopes, blog); never queue financial
  mutations offline.
- API versioning policy (additive changes within v1; breaking changes → v2
  with overlap period) exists specifically to protect shipped mobile apps.

---

## 10. Security architecture

- **OWASP baseline:** parameterized queries via Eloquent/query builder, output
  escaping in Vue, CSRF on web, strict validation via Form Requests,
  mass-assignment protection, security headers, TLS everywhere.
- **Authorization:** RBAC roles + policies on every sensitive action;
  ownership checks (a customer sees only their consultations/wallet/orders);
  admin/finance_manager/support separation of duties.
- **Rate limiting:** auth endpoints throttled (implemented); planned limits on
  OTP, recharge initiation, AI requests, search, and webhook endpoints
  (catalogue in `api-architecture.md`).
- **Secrets:** environment-based, server-side only, never committed, never
  sent to the client; rotation procedure documented at deployment time.
- **PII / KYC:** birth details, phone numbers, KYC documents, and payout
  details are sensitive. Minimize collection, encrypt sensitive columns where
  appropriate, restrict by role, audit access, define retention/deletion
  rules (finance/audit records retained; see `database-design.md`).
- **Audit:** append-only `audit_logs` (implemented) for authz-relevant and
  financial actions; audit rows are never edited or deleted by application
  code.
- **Abuse controls (planned):** consultation/chat moderation and reporting,
  astrologer verification before paid work, review integrity (only completed
  consultations can be reviewed), fraud checks on recharge/refund patterns.
- **Dependencies:** Composer/npm updates reviewed; no unvetted packages for
  finance/crypto paths.

## 11. Observability

- **Implemented:** Laravel logging, Horizon dashboard/metrics for queues,
  `GET /api/v1/health` endpoint, append-only audit log.
- **Planned:** structured log context (request ID, user ID, module) with
  secret/PII redaction; error tracking service (TBD, e.g. Sentry-class);
  uptime checks on web/API/Reverb; alerting on queue backlog, failed
  financial jobs, webhook failures, and reconciliation drift; admin-visible
  platform health summary. Metrics must never expose other users' data.

## 12. Deployment topology (target)

```mermaid
flowchart LR
    Users["Users"] --> LB["nginx<br/>TLS termination, static files"]
    LB --> FPM["PHP-FPM<br/>Laravel app"]
    LB -. "wss" .-> ReverbP["Reverb process"]
    FPM --> MySQL[("MySQL 8")]
    FPM --> Redis[("Redis")]
    HorizonP["Horizon workers"] --> MySQL
    HorizonP --> Redis
    Cron["Scheduler (cron)"] --> FPM
    ReverbP --> Redis
    MySQL --> Backup["Automated backups<br/>(off-host, tested restore)"]
```

- **Processes:** nginx + PHP-FPM (web/API), Horizon workers (queues), Reverb
  (WebSockets behind the TLS proxy), scheduler cron. Process supervision
  (systemd/Supervisor) with auto-restart.
- **Data:** MySQL 8 (primary; read replica only when load justifies), Redis
  for cache/queues/presence/locks. Redis is **not** a system of record:
  losing it must not lose money or messages (queues re-drive from DB state
  where financial).
- **Backups:** automated MySQL backups stored off-host, with a **tested**
  restore procedure; backup frequency/retention decided before launch and
  recorded in deployment docs. Media/object-storage versioning when storage
  provider is chosen.
- **Environments:** local development, staging (sandbox provider credentials,
  seeded demo data), production. Migrations run as part of deployment;
  zero-downtime practices (backward-compatible migrations) adopted before
  public launch.
- **Configuration:** environment variables for secrets/infrastructure;
  database `settings` for business configuration editable by admins. Public
  settings are explicitly flagged `is_public`; everything else never reaches
  the client.

## 13. Scaling path

Scale in this order, only when measurements demand it:

1. **Vertical + tuning:** bigger host, PHP-FPM/OPcache tuning, MySQL indexes,
   Redis caching of read-heavy public content (astrologer listings,
   horoscopes, panchang).
2. **Process scaling:** more Horizon workers per queue, multiple Reverb
   instances behind the proxy with Redis pub/sub.
3. **Stateless app tier:** multiple app servers behind a load balancer
   (sessions/cache/queues already in MySQL/Redis, uploads in object storage).
4. **Database:** read replica for reporting/search; table partitioning only
   for genuinely huge append-only tables (ledger, messages) if ever needed.
5. **Module extraction (last resort):** Live/AI/media processing are the
   natural first candidates; finance stays in the monolith longest.

Explicitly **not** planned: premature microservices, sharding, or a second
database technology without a measured need.

## 14. Open decisions (must be resolved in their module phases)

| # | Decision | Blocks |
|---|---|---|
| 1 | Payment gateway(s): eSewa / Khalti / FonePay, merchant onboarding, refund + settlement capabilities | Wallet recharge, payouts |
| 2 | Video/voice/live provider: Agora / Daily / LiveKit (or split) | Consultations (voice/video), Live |
| 3 | AI provider, model, cost controls, content guardrails | AI astrology |
| 4 | Kundali/panchang calculation source and ayanamsa standard | Vedic tools |
| 5 | SMS/OTP provider; email provider; push strategy | OTP login, notifications |
| 6 | Object storage + CDN provider | Media, shop, courses |
| 7 | Partial-minute billing policy (round-up vs pro-rate); minimum balance/hold policy | Consultations, Wallet |
| 8 | Commission model: flat default vs per-astrologer/category tiers | Wallet, Astrologers |
| 9 | Payout cycle, minimum threshold, payout rails | Payouts |
| 10 | Sanctum token expiry/refresh for Flutter | Mobile apps |
| 11 | Email verification + KYC requirements and enforcement points | Onboarding, payouts |
| 12 | Error tracking / observability provider | Operations |
| 13 | Hosting provider/region and backup retention | Deployment |
