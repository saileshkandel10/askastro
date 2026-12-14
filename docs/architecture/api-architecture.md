# ASK ASTRO — API Architecture

| Field | Value |
|---|---|
| Status | Living document — Phase 0 architecture/design, written after Phase 1 Foundation |
| Date | 2026-12-14 |
| Base path | `/api/v1` (versioned REST, JSON) |
| Companion docs | `system-architecture.md`, `database-design.md`, `module-breakdown.md` |

> **Implemented** endpoints exist and were verified in Phase 1 (plus Phase 0
> web dashboards, which are Inertia pages, not API). **Planned** endpoints are
> the agreed catalogue for future module phases; paths may be refined when
> built, but the conventions in §2–§9 are fixed. The API is the contract for
> the future Flutter apps: anything mobile needs must exist here first,
> documented and tested.

---

## 1. Principles

1. **One business logic, many surfaces.** API controllers are thin and call
   the same module services as the Inertia web controllers. No rule (price,
   commission, permission, state transition) is implemented twice.
2. **Never trust the client.** Prices, rates, balances, discounts, and
   payment statuses are computed/verified server-side. Clients send intent
   and identifiers, never trusted amounts. Where an amount is unavoidable
   (e.g. "recharge NPR 500"), the server validates it against settings
   (min/max) and treats the gateway-verified amount as truth.
3. **Money over the wire is integer paisa + currency.** Responses carry
   `amount_paisa` (integer) and `currency` (`"NPR"`); clients format for
   display. Floats for money never appear in requests or responses.
4. **Additive evolution within v1.** New fields/endpoints may be added;
   existing fields are not removed, renamed, or re-typed within v1 (see §8).
5. **No fake endpoints.** An endpoint is only documented as implemented when
   it works end-to-end with tests; unfinished modules are absent or
   feature-flagged off, never stubbed with fabricated data.

## 2. Conventions

- **Base URL:** `/api/v1/...`; resource names plural, `kebab-case` paths
  (`/astrologer-profiles`, `/payment-transactions`).
- **Content type:** `application/json` requests and responses; file uploads
  `multipart/form-data` (§10).
- **Locale:** `Accept-Language: en|ne|hi` (fallback: user locale, then
  platform default `en`). Error messages and translatable fields honour it.
  Timestamps are ISO 8601 UTC (`2026-12-14T10:22:00Z`); clients render in
  `Asia/Kathmandu` or device timezone.
- **IDs:** integer IDs for internal resources; UUIDs for
  consultations/orders/payment transactions where enumeration must not leak
  volume. Clients treat all IDs as opaque.
- **HTTP methods:** `GET` read, `POST` create/action, `PUT`/`PATCH` update,
  `DELETE` delete/deactivate. Non-CRUD actions are explicit sub-resources or
  action endpoints (`POST /consultations/{id}/accept`), never overloaded
  `PUT` with magic fields.

### 2.1 Response envelope (implemented)

Success:

```json
{
  "success": true,
  "data": { },
  "message": "Optional human-readable message"
}
```

Error:

```json
{
  "success": false,
  "error": {
    "code": "validation_failed",
    "message": "The given data was invalid.",
    "details": { "email": ["The email has already been taken."] }
  }
}
```

- `data` is an object for single resources, and for collections contains the
  items plus pagination meta (§5).
- `message` is localized and safe to display; clients must branch on
  `error.code` / HTTP status, never on message text.
- `details` is present for validation errors (field → messages) and omitted
  otherwise.

## 3. Authentication (implemented)

- **Sanctum bearer tokens:** `POST /api/v1/auth/register` and
  `POST /api/v1/auth/login` return a token; clients send
  `Authorization: Bearer <token>`. Auth endpoints are rate-limited
  (`throttle:auth`).
- `GET /api/v1/auth/me` returns the authenticated user with roles;
  `POST /api/v1/auth/logout` revokes the presented token.
- Unauthenticated calls to protected endpoints return `401` with code
  `unauthenticated`. Tokens are stored hashed server-side
  (`personal_access_tokens`).
- **Planned:** email verification, phone OTP login, social login — all
  issuing the same Sanctum token shape so clients don't change. Token
  expiry/refresh policy is an **open decision** (§11); until decided, tokens
  do not auto-expire unless configured, and logout/password-change revocation
  is the control.

## 4. Authorization (implemented pattern, applied per endpoint)

- **Role gate:** `EnsureRole` middleware (`role:super_admin,admin`, …) for
  coarse access; **policies** for per-resource rules (ownership, state,
  separation of duties). Both run server-side on every request.
- Customers can only access their own wallet, consultations, orders,
  bookings, and birth profiles. Astrologers only their profile, schedule,
  consultations, and earnings. `support_agent`/`finance_manager` get scoped admin access,
  never blanket super-admin.
- Authorization failure returns `403` (`forbidden`). Where revealing
  existence would leak data (another user's private resource), return `404`
  instead — decided per resource in its module phase and tested.
- Public endpoints (astrologer listings, horoscopes, blog, shop catalogue)
  are explicitly marked public in the catalogue; everything else requires
  auth by default.

## 5. Pagination, filtering, sorting, search (planned standard)

Applied uniformly as list endpoints are built:

- **Pagination:** `?page=1&per_page=20`; `per_page` capped (default 20, max
  100). Collection `data` shape:

```json
{
  "success": true,
  "data": {
    "items": [ ],
    "pagination": {
      "current_page": 1,
      "per_page": 20,
      "total": 137,
      "last_page": 7
    }
  }
}
```

- Cursor pagination may be adopted for append-only feeds (messages,
  notifications, ledger history) where offset pagination is unstable;
  decision per endpoint, documented in the catalogue when built.
- **Filtering:** explicit whitelisted query params per endpoint
  (e.g. `?specialization=vedic&language=ne&online=1`). Unknown params are
  ignored; filter values are validated. No generic "filter by any column".
- **Sorting:** `?sort=rating_desc|price_asc|newest` style whitelisted values,
  never raw column names from the client.
- **Search:** `?q=` for text search on listings (astrologers, products,
  blog). Implementation starts with MySQL `LIKE`/fulltext; a search engine
  is added only if measured need appears.

## 6. Validation and error catalogue

- Validation via Form Requests; failures return `422` with
  `code: validation_failed` and per-field `details` (localized).
- Errors never leak stack traces, SQL, secrets, or other users' data.

| HTTP | `error.code` | Meaning | Status |
|---|---|---|---|
| 400 | `bad_request` | Malformed request / invalid state transition input | Planned (general) |
| 401 | `unauthenticated` | Missing/invalid/revoked token | **Implemented** |
| 403 | `forbidden` | Authenticated but not authorized | **Implemented** |
| 404 | `not_found` | Resource missing (or hidden for privacy) | **Implemented** |
| 409 | `conflict` | State conflict (e.g. consultation already accepted, hold expired) | Planned |
| 422 | `validation_failed` | Validation errors with `details` | **Implemented** |
| 422 | `insufficient_balance` | Wallet balance/hold insufficient for the action | Planned |
| 429 | `rate_limited` | Too many requests; `Retry-After` header set | **Implemented** |
| 500 | `server_error` | Unexpected failure; logged, generic message | Implemented pattern |
| 502/503 | `provider_unavailable` | Payment/video/AI provider down; safe to retry where idempotent | Planned |

Domain-specific codes are added to this table in the module phase that
introduces them, with Pest tests asserting status + code.

## 7. Rate limits and idempotency

### 7.1 Rate limits

- **Implemented:** auth endpoints throttled (`throttle:auth`).
- **Planned limits** (exact numbers set per module with abuse testing):
  OTP request/verify (strict, per phone + IP), recharge initiation, AI
  messages (cost control), search/listing scraping protection, webhook
  endpoints (generous but bounded), general authenticated API ceiling.
- Limits are keyed by user ID when authenticated, IP otherwise; `429`
  responses include `Retry-After`.

### 7.2 Idempotency (planned, mandatory for money)

- Mutating financial endpoints (`POST /wallet/recharge`,
  consultation start, payout request, order placement, gift sending, refund
  actions) require an **`Idempotency-Key`** header (client-generated UUID).
- Server stores the key with a unique constraint scoped to user + endpoint;
  a retry with the same key returns the original result instead of
  re-executing. Same key with a different payload returns `409 conflict`.
- Billing ticks and webhook processing use server-side idempotency keys
  (`consultation:{id}:minute:{n}`, provider transaction ID) regardless of
  client behaviour.

## 8. Versioning and deprecation

- Version in the path (`/api/v1`). Within v1: additive changes only (new
  endpoints, new optional fields, new enum values clients must tolerate).
- Breaking changes require `/api/v2` running in parallel; v1 remains
  supported for a published overlap window so shipped Flutter apps keep
  working. Deprecations are announced in this document and in release notes
  with dates; `Deprecation`/`Sunset` headers may be added when a sunset is
  scheduled.
- The web (Inertia) surface is not versioned; it deploys with the backend.

## 9. Realtime channels (Reverb; infrastructure implemented, channels planned)

- Transport: Laravel Echo protocol over Reverb WebSockets; channel auth via
  the standard broadcasting auth endpoint with session (web) or Sanctum token
  (API/Flutter). Authorization callbacks enforce membership/ownership
  server-side.
- Naming convention:

| Channel | Type | Purpose |
|---|---|---|
| `private-user.{userId}` | private | Notifications, wallet balance changes |
| `private-consultation.{consultationUuid}` | private | Chat messages, typing, billing ticks, session state |
| `presence-astrologers` | presence | Astrologer online/busy presence for listings |
| `private-live.{liveSessionId}` | private | Live chat, viewer count, gifts |
| `private-admin` | private, role-gated | Admin alerts (reconciliation, disputes) — if needed |

- Events are namespaced (`consultation.message.created`,
  `consultation.billing.tick`, `wallet.balance.updated`,
  `live.gift.sent`). Payloads carry IDs and minimal state; **clients refetch
  authoritative state over HTTP** after reconnect or on any doubt. Realtime
  is never the billing source of truth.

## 10. File uploads (planned)

- `multipart/form-data` to module endpoints (e.g.
  `POST /astrologer-profiles/me/photo`, KYC document upload). Server validates
  MIME type by content (not extension), size limits per purpose, and stores
  via the media layer on the configured disk (object storage TBD).
- Responses return media references/URLs; private media (KYC, paid course
  files) is served only via short-lived signed URLs after authorization.
- Image resizing/optimization runs as queued jobs; originals retained per
  retention policy.

## 11. Webhooks (planned)

- Inbound: `POST /api/v1/webhooks/{provider}` (payments first). Signature /
  shared-secret verification before any processing; raw payload stored;
  processing queued; endpoint returns `200` quickly once verified and stored.
- Duplicate/out-of-order delivery is expected: provider transaction IDs are
  unique-constrained and status transitions are state-machine guarded.
  Payment success is confirmed via provider verification API before wallet
  credit unless the provider's signed webhook is documented authoritative
  (per-provider decision recorded in the Payments module docs).
- Outbound webhooks (to partners) are not planned at launch.

## 12. Flutter client strategy (planned)

- Same `/api/v1`, same envelope, same error codes as any client. No
  mobile-only endpoints; if the app needs it, it becomes a documented API.
- Token storage in Keychain/Keystore secure storage; **expiry/refresh is an
  open decision** — options: long-lived Sanctum token with revocation, or
  short-lived token + refresh flow. Must be decided and documented before
  mobile build starts; clients must handle `401` by routing to login.
- Realtime via Echo-compatible WebSocket client, same channels as web.
- Offline: cache read-only content (horoscopes, blog, listings) with clear
  staleness; **never queue financial mutations offline**; wallet/consultation
  state always fetched fresh.
- Push via FCM/APNs once the Notifications module exists; device token
  registration endpoint added then (`POST /devices`, planned).

## 13. Endpoint catalogue

Auth column: `public`, `user` (any authenticated), role names, or `owner`
(authenticated + ownership policy). **Status** is explicit per row.

### 13.1 Implemented (Phase 1)

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/api/v1/health` | public | Health check |
| POST | `/api/v1/auth/register` | public, throttled | Register, returns Sanctum token |
| POST | `/api/v1/auth/login` | public, throttled | Login, returns Sanctum token |
| GET | `/api/v1/auth/me` | user | Current user + roles |
| POST | `/api/v1/auth/logout` | user | Revoke presented token |
| GET | `/api/v1/admin/settings` | `super_admin,admin` | List settings (configuration centre API) |
| PUT | `/api/v1/admin/settings` | `super_admin,admin` | Update settings (audited) |
| PUT | `/api/v1/admin/users/{user}/roles` | `super_admin,admin` | Assign user roles (audited) |

Web (Inertia, not API) implemented: `/`, `/login`, `/register`,
`/dashboard` (customer), `/astrologer/dashboard` (`role:astrologer`),
`/admin` (`role:super_admin,admin`, real counts + search),
`/admin/settings`, `/offline`, `POST /locale`. The latter dashboards and the
design system were implemented in Phase 0 (this phase).

### 13.2 Planned — Identity & profile

| Method | Path | Auth | Purpose |
|---|---|---|---|
| POST | `/api/v1/auth/otp/request` / `/auth/otp/verify` | public, strict throttle | Phone OTP login (provider TBD) |
| POST | `/api/v1/auth/email/verify` + resend | user | Email verification |
| POST | `/api/v1/auth/password/forgot` / `/reset` | public, throttled | Password reset |
| GET/PUT | `/api/v1/me/profile` | user | Own profile, locale, avatar |
| POST | `/api/v1/devices` | user | Push device token registration |

### 13.3 Planned — Astrologers

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/api/v1/astrologers` | public | Listing: filter specialization/language/online, sort rating/price, search `q` |
| GET | `/api/v1/astrologers/{slug}` | public | Public profile, rates, reviews summary |
| GET | `/api/v1/specializations` | public | Reference list |
| GET/PUT | `/api/v1/astrologer/profile` | astrologer | Own profile, rates, accepting toggle |
| GET/PUT | `/api/v1/astrologer/availability` | astrologer | Weekly schedule |
| POST | `/api/v1/astrologer/presence/heartbeat` | astrologer | Online presence heartbeat |
| POST | `/api/v1/astrologer/kyc` | astrologer | KYC/payout details submission |
| GET | `/api/v1/admin/astrologers` + approve/reject/suspend actions | admin | Onboarding moderation |

### 13.4 Planned — Consultations

| Method | Path | Auth | Purpose |
|---|---|---|---|
| POST | `/api/v1/consultations` | customer | Request consultation (server rate + hold; idempotency key) |
| GET | `/api/v1/consultations` / `/{uuid}` | owner | History / detail with billing summary |
| POST | `/api/v1/consultations/{uuid}/accept` / `/reject` | astrologer | Respond to request |
| POST | `/api/v1/consultations/{uuid}/end` | participant | End + settle |
| GET/POST | `/api/v1/consultations/{uuid}/messages` | participant | Chat history / send message |
| POST | `/api/v1/consultations/{uuid}/review` | customer | Review completed consultation (once) |
| POST | `/api/v1/consultations/{uuid}/video-token` | participant | Server-minted video provider token (provider TBD) |

### 13.5 Planned — Wallet, payments, payouts

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/api/v1/wallet` | user | Balance (available/held), currency |
| GET | `/api/v1/wallet/transactions` | user | Ledger history (paginated) |
| POST | `/api/v1/wallet/recharge` | user | Initiate gateway recharge (idempotency key; gateway TBD) |
| GET | `/api/v1/payment-transactions/{uuid}` | owner | Recharge/payment status (server-verified) |
| POST | `/api/v1/webhooks/{provider}` | provider signature | Payment callbacks |
| GET | `/api/v1/astrologer/earnings` | astrologer | Earnings balance + history |
| POST/GET | `/api/v1/astrologer/payout-requests` | astrologer | Request/list payouts (idempotency key) |
| GET/POST | `/api/v1/admin/payout-requests` + approve/reject | finance_manager/admin | Payout review (audited) |
| POST | `/api/v1/admin/refunds` | finance_manager/admin | Issue refund (compensating entries, audited) |

### 13.6 Planned — Vedic tools, AI, live

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET/POST/PUT/DELETE | `/api/v1/birth-profiles` (+ `/{id}`) | owner | Birth profiles (PII, owner-only) |
| POST | `/api/v1/kundali` | user | Generate/fetch kundali chart (source TBD) |
| POST | `/api/v1/matchmaking` | user | Compatibility report |
| GET | `/api/v1/horoscopes/{sign}` | public | Daily/weekly/etc. horoscope by locale |
| GET | `/api/v1/panchang` / `/api/v1/muhurat` | public | Panchang day / auspicious windows |
| GET/POST | `/api/v1/ai/sessions` (+ `/{id}/messages`) | user | AI astrology chat (provider TBD, rate-limited) |
| GET | `/api/v1/live-sessions` | public | Live/upcoming sessions |
| POST | `/api/v1/live-sessions` + `/start` `/end` | astrologer | Schedule/run live session |
| POST | `/api/v1/live-sessions/{id}/gifts` | user | Send gift (wallet debit, idempotency key) |

### 13.7 Planned — e-Puja, shop, courses, content, support, admin

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/api/v1/epuja/services` (+ `/{slug}`) | public | e-Puja catalogue |
| POST/GET | `/api/v1/epuja/bookings` | user | Book / list bookings |
| GET | `/api/v1/shop/categories`, `/shop/products` (+ `/{slug}`) | public | AstroShop catalogue |
| POST/GET | `/api/v1/shop/orders` (+ `/{uuid}`) | user | Place/list orders (server-priced) |
| GET | `/api/v1/courses` (+ `/{slug}`) | public | Course catalogue |
| POST | `/api/v1/courses/{id}/enroll` | user | Enroll (wallet/gateway payment) |
| GET | `/api/v1/courses/{id}/lessons` | enrolled | Lesson access (signed media) |
| GET | `/api/v1/blog/posts` (+ `/{slug}`), `/blog/categories` | public | Blog content by locale |
| GET/POST | `/api/v1/notifications` + `/{id}/read` | user | In-app notifications |
| GET/POST | `/api/v1/support/tickets` (+ `/{id}/messages`) | user/support | Support tickets (scope TBD) |
| GET | `/api/v1/admin/users` (+ search) | admin | User management |
| GET | `/api/v1/admin/audit-logs` | `super_admin,admin` | Audit trail inspection |
| GET | `/api/v1/admin/reports/*` | admin/finance_manager | Revenue, reconciliation, consultation reports |

## 14. Testing requirements for the API

- Every endpoint ships with Pest feature tests: happy path, `401`, `403`,
  `404`, `422`, ownership isolation, and (for money) idempotency replay +
  concurrent-access behaviour.
- Envelope shape and error codes are asserted, not just HTTP status.
- Provider integrations are tested against fakes of the adapter interface;
  sandbox tests are separate and never run against production credentials.
