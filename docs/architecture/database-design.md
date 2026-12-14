# ASK ASTRO — Database Design

| Field | Value |
|---|---|
| Status | Living document — Phase 0 architecture/design, written after Phase 1 Foundation |
| Date | 2026-12-14 |
| Engine | MySQL 8 (InnoDB), Redis for cache/queues/presence (never system of record) |
| Companion docs | `system-architecture.md`, `api-architecture.md`, `module-breakdown.md` |

> **Implemented** = table exists via migration and was verified in Phase 1.
> **Planned** = design intent for a future phase; column lists are the agreed
> starting point, not a migration that exists. Planned schemas may be refined
> in their module phase, but the conventions in §2 and the money/audit rules
> in §3 are fixed and require explicit approval to change.

---

## 1. Entity relationship diagrams

### 1.1 Implemented schema (Phase 1)

```mermaid
erDiagram
    users ||--o{ user_roles : "has"
    roles ||--o{ user_roles : "assigned via"
    users ||--o{ sessions : "web sessions"
    users ||--o{ personal_access_tokens : "Sanctum tokens (morph)"
    users ||--o{ audit_logs : "actor (nullable)"

    users {
        bigint id PK
        string name
        string email UK
        string locale "default en"
        timestamp email_verified_at "nullable"
        string password "hashed"
        string remember_token "nullable"
        timestamps timestamps
    }
    roles {
        bigint id PK
        string slug UK
        string name
        string description "nullable"
        timestamps timestamps
    }
    user_roles {
        bigint user_id PK_FK
        bigint role_id PK_FK
        timestamp assigned_at
    }
    settings {
        bigint id PK
        string key UK
        json value "envelope {v: ...}"
        string type
        string group "indexed"
        string description "nullable"
        boolean is_public
        timestamps timestamps
    }
    audit_logs {
        bigint id PK
        bigint actor_id FK "nullable, nullOnDelete"
        string action "indexed"
        string subject_type "nullable morph"
        bigint subject_id "nullable morph"
        json changes "nullable"
        json context "nullable"
        string ip_address "nullable"
        string user_agent "nullable"
        timestamp created_at "only, no updated_at"
    }
```

Framework tables also implemented: `password_reset_tokens`, `sessions`,
`cache` (+ locks), `jobs` / `job_batches` / `failed_jobs` (Horizon),
`personal_access_tokens` (Sanctum). Their schemas are Laravel-standard and
not redesigned here.

### 1.2 Planned schema (target, by domain)

```mermaid
erDiagram
    users ||--o| astrologer_profiles : "may be"
    astrologer_profiles ||--o{ astrologer_specialization : ""
    specializations ||--o{ astrologer_specialization : ""
    astrologer_profiles ||--o{ astrologer_languages : ""
    astrologer_profiles ||--o{ availability_schedules : ""
    users ||--o| wallets : "owns"
    wallets ||--o{ ledger_entries : ""
    users ||--o{ payment_transactions : ""
    users ||--o{ consultations : "customer"
    astrologer_profiles ||--o{ consultations : "astrologer"
    consultations ||--o{ consultation_messages : ""
    consultations ||--o{ consultation_billing_events : ""
    consultations ||--o| reviews : ""
    users ||--o{ birth_profiles : ""
    birth_profiles ||--o{ kundali_charts : ""
    users ||--o{ ai_sessions : ""
    ai_sessions ||--o{ ai_messages : ""
    astrologer_profiles ||--o{ live_sessions : ""
    live_sessions ||--o{ live_chat_messages : ""
    epuja_services ||--o{ epuja_bookings : ""
    users ||--o{ epuja_bookings : ""
    shop_categories ||--o{ products : ""
    products ||--o{ product_variants : ""
    users ||--o{ orders : ""
    orders ||--o{ order_items : ""
    courses ||--o{ lessons : ""
    users ||--o{ enrollments : ""
    courses ||--o{ enrollments : ""
    blog_categories ||--o{ blog_posts : ""
    users ||--o{ notifications : ""
    users ||--o{ payout_requests : ""
    users ||--o{ support_tickets : ""
```

The planned diagram is deliberately high-level; §5 gives per-table key
columns, foreign keys, indexes, and status enums.

---

## 2. Conventions (all tables, implemented and planned)

- **Naming:** `snake_case` plural table names; singular model names;
  foreign keys `<singular>_id`; pivot tables alphabetical singular pair
  (e.g. `astrologer_specialization`) unless a domain name is clearer
  (`user_roles`, implemented).
- **Primary keys:** `BIGINT UNSIGNED AUTO_INCREMENT` (`id`). Public-facing
  references that must not be enumerable (orders, payment transactions,
  consultations) additionally carry a `uuid` or human reference code with a
  unique index; internal FKs stay bigint.
- **Timestamps:** `created_at` / `updated_at` on mutable tables. Append-only
  tables (`audit_logs`, `ledger_entries`, billing events) have `created_at`
  only. All timestamps stored in **UTC**; display converted to
  `Asia/Kathmandu` (platform timezone setting) or the user's timezone.
  Date-only domain values (panchang day, date of birth) are `DATE` plus, where
  relevant, a separate local time — never timezone-shifted datetimes.
- **Money:** `BIGINT` **integer paisa** (NPR minor unit) + `CHAR(3)` currency
  code column (`NPR` at launch). Column names end in `_paisa`
  (e.g. `amount_paisa`, `rate_per_minute_paisa`) so units are unambiguous in
  code review. **Floats/decimals for money are forbidden.** Percentages are
  integers or basis points (`commission_bps`) — never float.
- **Enums/statuses:** `VARCHAR` + PHP backed enum + DB check where practical;
  status transitions enforced in services (state machines), not by callers
  writing status directly.
- **JSON:** used sparingly — settings values, audit changes/context, provider
  payloads, chart data, translatable content where a translations table is
  overkill (decision per module). Anything queried/filtered regularly gets a
  real column and index.
- **Foreign keys:** explicit constraints with deliberate delete behaviour:
  `cascadeOnDelete` only for true owned children (e.g. `user_roles`,
  `order_items`); `nullOnDelete` for actor references in audit/finance
  history; `restrictOnDelete` where deletion would destroy financial or
  historical records.
- **Indexes:** every FK indexed; composite indexes for known query patterns
  (listed per table); unique constraints are the enforcement mechanism for
  idempotency and natural keys — application checks alone are not enough.
- **Migrations only:** schema changes ship as migrations, backward-compatible
  where a rolling deploy needs it; never manual production edits; seeders are
  idempotent (`updateOrCreate` by natural key) and safe to re-run.
- **Soft deletes:** see §3.3 — used selectively, never as a substitute for
  retention policy.

## 3. Cross-cutting rules

### 3.1 Money and the ledger

- `ledger_entries` is **append-only and immutable**: no `updated_at`, no
  application code path updates or deletes a row. Corrections are new
  compensating entries referencing the original group.
- Entries from one business event share `transaction_group_id` (UUID) and
  their signed `amount_paisa` values sum to zero across accounts
  (double-entry-style; see `system-architecture.md` §6).
- `wallets.balance_paisa` is a cached projection updated **in the same
  transaction** as its ledger entries, under `lockForUpdate()`. A scheduled
  reconciliation verifies `balance = SUM(entries)` and alerts on drift.
- Holds are represented explicitly (`wallet_holds`, §5.4) so held vs.
  available balance is always explainable; available =
  balance − sum(active holds).

### 3.2 Audit

- `audit_logs` (implemented) is append-only; `actor_id` is `nullOnDelete` so
  history survives user deletion. Admin, role, settings, and (planned) all
  financial/moderation actions write audit rows with `changes`/`context`
  JSON. Secrets and full PII are never written into audit payloads.

### 3.3 Soft deletes vs retention

| Data class | Policy |
|---|---|
| Finance (`ledger_entries`, `payment_transactions`, `payouts`, orders, billing events) | **Never hard-deleted, never soft-deleted.** Retained for accounting/legal; corrections via compensating records. |
| Audit (`audit_logs`) | Never deleted by application code. Archival policy TBD with legal input. |
| Consultations & messages | Retained for dispute resolution; retention period TBD; user-facing deletion hides, does not destroy, until policy is set. |
| Catalogue/content (products, blog posts, courses, e-Puja services) | Soft deletes (`deleted_at`) so historical orders/bookings keep referential meaning. |
| User accounts | Deactivation/anonymization flow TBD (PII scrubbed, financial history retained under anonymized identity). No cascade that destroys finance/audit rows. |
| Ephemeral (presence, OTP codes, tokens) | Hard-deleted/expired aggressively. |

### 3.4 PII

- Birth date/time/place, phone, KYC documents, payout account details, and
  consultation content are sensitive. Store the minimum, restrict by role +
  policy, audit access, encrypt sensitive columns at rest where the module
  phase decides it is warranted (KYC/payout details at minimum), and never
  expose PII in logs, URLs, or public API resources.
- Astrologer public profile data is explicitly separated from private
  account/KYC data (§5.1).

### 3.5 Seeding

- Implemented seeds: six roles; settings `platform.name`,
  `platform.default_locale`, `platform.default_currency`,
  `platform.timezone`, `commission.default_percent` (placeholder).
- Planned seeds: specializations, languages reference data, shop/blog
  categories, e-Puja catalogue, horoscope sign reference data. Demo/staging
  data lives in separate seeders never run in production.

---

## 4. Implemented tables (Phase 1)

### 4.1 `users`
`id`, `name`, `email` (unique), `locale` (default `en`),
`email_verified_at` (nullable), `password` (hashed), `remember_token`
(nullable), `created_at`, `updated_at`.
Planned additions (later migrations, not present yet): `phone` (unique,
nullable, for OTP), `status` (active/suspended), `avatar` media reference,
`timezone`. Add only when the owning feature is built.

### 4.2 `roles`
`id`, `slug` (unique), `name`, `description` (nullable), timestamps.
Seeded slugs: `super_admin`, `admin`, `astrologer`, `customer`, `support_agent`,
`finance_manager`.

### 4.3 `user_roles`
Composite PK (`user_id`, `role_id`), `assigned_at`. Both FKs
`cascadeOnDelete`. A user may hold multiple roles (e.g. astrologer +
customer); authorization checks membership, never a single "primary role".

### 4.4 `settings`
`id`, `key` (unique), `value` (JSON envelope `{"v": ...}` so scalars, arrays,
and objects share one column shape), `type`, `group` (indexed),
`description` (nullable), `is_public` (boolean — only public settings are
shared to the frontend), timestamps. Read through the cached
`SettingsService`; writes invalidate cache and write an audit log.

### 4.5 `audit_logs`
`id`, `actor_id` (FK users, nullable, `nullOnDelete`), `action` (indexed),
`subject_type`/`subject_id` (nullable polymorphic), `changes` (JSON,
nullable), `context` (JSON, nullable), `ip_address`, `user_agent`
(nullable), `created_at` only. Append-only.

### 4.6 Framework tables
`password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`,
`job_batches`, `failed_jobs`, `personal_access_tokens` (Sanctum: morph to
user, hashed token, abilities, `last_used_at`, `expires_at`). Laravel
standard; token expiry policy is an open decision (see
`api-architecture.md`).

---

## 5. Planned tables

Column lists are key columns only; every table also gets `id` + timestamps
unless stated append-only. Money columns are paisa `BIGINT` with currency
where shown. All statuses are PHP backed enums mirrored as `VARCHAR`.

### 5.1 Astrologers domain

**`astrologer_profiles`** — public + professional profile, 1:1 with user.
`user_id` (FK unique), `slug` (unique, public URL), `display_name`,
`headline`, `bio` (translatable handling TBD: JSON per-locale or translations
table), `photo_media_id` (FK media, nullable), `experience_years`,
`status` (`pending_review` / `approved` / `suspended` / `rejected`),
`is_accepting_consultations` (bool), `chat_rate_per_minute_paisa`,
`voice_rate_per_minute_paisa`, `video_rate_per_minute_paisa`, `currency`,
`commission_bps` (nullable override; null = platform default),
`rating_average` (cached, decimal for display only — never money),
`rating_count`, `total_consultations` (cached counters, reconciled),
`approved_by`/`approved_at` (nullable). Indexes: `status`,
`is_accepting_consultations`, slug unique. Private KYC/payout data does
**not** live here.

**`astrologer_kyc`** (planned, restricted) — `astrologer_profile_id` (FK
unique), document media references, `payout_method`
(`bank`/`mobile_wallet`), encrypted payout account fields,
`verification_status`, `verified_by/at`. Access: admin/finance_manager only, audited.

**`specializations`** — `slug` (unique), `name` (translatable), `icon`,
`sort_order`, `is_active`.
**`astrologer_specialization`** — pivot PK (`astrologer_profile_id`,
`specialization_id`).
**`astrologer_languages`** — `astrologer_profile_id` FK, `language_code`
(`ne`/`hi`/`en`/…), unique pair. (Reference list of languages may become its
own table if admin-managed.)
**`availability_schedules`** — `astrologer_profile_id` FK, `day_of_week`
(0–6), `start_time`, `end_time`, `timezone` (default `Asia/Kathmandu`),
`is_active`. Index (`astrologer_profile_id`, `day_of_week`).
**`astrologer_presence`** — ephemeral online state; primary store Redis with
heartbeat TTL, optional DB mirror `astrologer_profile_id` PK, `status`
(`online`/`busy`/`offline`), `last_heartbeat_at`. Presence is never trusted
for billing decisions without a fresh check at consultation start.

### 5.2 Consultations domain

**`consultations`** — `uuid` (unique), `customer_id` FK users,
`astrologer_profile_id` FK, `type` (`chat`/`voice`/`video`), `status`
(`requested`/`accepted`/`active`/`completed`/`rejected`/`expired`/
`cancelled`/`failed`), `rate_per_minute_paisa` (snapshot), `currency`,
`commission_bps` (snapshot), `requested_at`, `started_at`, `ended_at`,
`billed_minutes`, `total_charged_paisa`, `end_reason`, provider session
reference (nullable, e.g. video room id). Indexes: (`customer_id`,
`created_at`), (`astrologer_profile_id`, `status`), `status`.
Totals are written from ledger/billing sums at settlement, never from client
input.

**`consultation_messages`** — `consultation_id` FK, `sender_id` FK users,
`body` (text), `attachment_media_id` nullable, `sent_at`, `read_at`
nullable. Index (`consultation_id`, `id`). Append-only in practice;
moderation hides via `hidden_at`/`hidden_by` rather than deleting.

**`consultation_billing_events`** — append-only, one row per billed minute:
`consultation_id` FK, `minute_index`, `amount_paisa`, `commission_paisa`,
`astrologer_earning_paisa`, `idempotency_key` (**unique**,
`consultation:{id}:minute:{n}`), `ledger_transaction_group_id`,
`created_at` only. Unique (`consultation_id`, `minute_index`) as a second
guard.

**`reviews`** — `consultation_id` FK **unique** (one review per completed
consultation), `customer_id` FK, `astrologer_profile_id` FK, `rating`
(1–5), `comment` nullable, `status` (`published`/`hidden`), timestamps.
Index (`astrologer_profile_id`, `status`).

### 5.3 Wallet and payments domain

**`wallets`** — `user_id` FK unique, `currency`, `balance_paisa` (cached
projection, §3.1), `status` (`active`/`frozen`). One wallet per user per
currency at launch (NPR only); unique (`user_id`, `currency`) to allow
multi-currency later without redesign.

**`wallet_holds`** — `wallet_id` FK, `amount_paisa`, `reason`
(`consultation`/`order`/…), `reference_type`/`reference_id` (polymorphic),
`status` (`active`/`released`/`captured`/`expired`), `expires_at`.
Index (`wallet_id`, `status`).

**`ledger_entries`** — append-only: `transaction_group_id` (UUID, indexed),
`wallet_id` FK nullable (null for pure system accounts),
`account_type` (`customer_wallet`/`astrologer_earnings`/
`platform_commission`/`gateway_clearing`/`payout_clearing`/`bonus_pool`/…),
`user_id` FK nullable (denormalized owner for reporting), `entry_type`
(enum, §6.2 of system architecture), signed `amount_paisa`, `currency`,
`balance_after_paisa` (nullable snapshot for the wallet row, aids debugging),
`reference_type`/`reference_id`, `idempotency_key` (nullable, unique where
present), `description`, `created_at` only. Indexes:
(`wallet_id`, `created_at`), (`user_id`, `entry_type`, `created_at`),
`transaction_group_id`.

**`payment_transactions`** — gateway recharge/payment attempts:
`uuid` unique, `user_id` FK, `gateway` (`esewa`/`khalti`/`fonepay`/… — TBD),
`gateway_transaction_id` (nullable, unique per gateway:
unique(`gateway`, `gateway_transaction_id`)), `purpose`
(`wallet_recharge`/`order`/`course`/`epuja`), `amount_paisa`, `currency`,
`status` (`initiated`/`pending`/`succeeded`/`failed`/`refunded`/
`partially_refunded`/`expired`), `idempotency_key` unique,
`request_payload`/`response_payload`/`webhook_payload` (JSON, secrets
redacted), `verified_at`, `ledger_transaction_group_id` nullable.
Indexes: (`user_id`, `created_at`), `status`.

**`payout_requests`** — `astrologer_profile_id` FK (or `user_id`),
`amount_paisa`, `currency`, `status` (`requested`/`approved`/`rejected`/
`processing`/`paid`/`failed`/`cancelled`), `requested_at`, `reviewed_by/at`,
`rejection_reason`, `idempotency_key` unique.
**`payouts`** — execution record: `payout_request_id` FK,
`method` (`bank`/`mobile_wallet`), provider reference, `paid_at`,
`ledger_transaction_group_id`, `failure_reason` nullable.

**`coupons`** — `code` unique, `type` (`percent`/`fixed_paisa`), `value`,
`currency` nullable, `max_redemptions`, `redeemed_count`, `starts_at`,
`ends_at`, `is_active`, applicability (JSON or pivot, TBD per module).
Redemptions tracked in `coupon_redemptions` (`coupon_id`, `user_id`,
reference, unique per order/consultation). Discount math is server-side;
coupon value never trusted from the client.

### 5.4 Vedic tools domain

**`birth_profiles`** — `user_id` FK, `label` (e.g. "Self", "Mother"),
`birth_date` (DATE), `birth_time` (TIME, nullable + `time_unknown` bool),
`birth_place_name`, `latitude`/`longitude` (decimal — coordinates, not
money), `timezone`. Sensitive PII; owner-only access.
**`kundali_charts`** — `birth_profile_id` FK, `chart_type`
(`lagna`/`navamsa`/…), `ayanamsa`, `calculation_source` + version,
`chart_data` JSON, `generated_at`. Cached calculation output; regenerable,
so safe to prune. Matchmaking results similarly cached
(`matchmaking_reports`: two birth profiles, score, `report_data` JSON) if
persisted at all — decision in module phase.
**`horoscopes`** — `sign` (enum of 12), `period` (`daily`/`weekly`/
`monthly`/`yearly`), `period_start` DATE, `locale`, `content` text,
`source` (`manual`/`generated`), unique (`sign`, `period`, `period_start`,
`locale`). Editorial content; soft-deletable.
**`panchang_days`** — `date` DATE, `location_key` (e.g. Kathmandu default),
`locale`-independent astronomical fields (tithi, nakshatra, yoga, karana,
sunrise/sunset, etc. as columns or JSON — decided with calculation source),
unique (`date`, `location_key`). Pre-generated by scheduler, cached heavily.
**`muhurat`** — auspicious windows: `date`, `category`
(`marriage`/`griha_pravesh`/…), `starts_at`/`ends_at` (local), `notes`
translatable, `source`. Shape finalized with calculation source TBD.

### 5.5 AI astrology domain

**`ai_sessions`** — `user_id` FK, `title` nullable, `locale`, `status`
(`active`/`closed`), `birth_profile_id` FK nullable (context),
`total_charged_paisa` (if AI is metered — pricing model TBD).
**`ai_messages`** — `ai_session_id` FK, `role` (`user`/`assistant`/`system`),
`content` text, `provider` + `model`, `tokens_in`/`tokens_out` (cost
metering), `created_at` only. Index (`ai_session_id`, `id`).
Provider prompts/responses logged with PII minimization; retention TBD.

### 5.6 Live domain

**`live_sessions`** — `astrologer_profile_id` FK, `title`, `status`
(`scheduled`/`live`/`ended`/`cancelled`), `scheduled_at`, `started_at`,
`ended_at`, provider stream reference, `viewer_peak`, `total_gifts_paisa`.
**`live_chat_messages`** — `live_session_id` FK, `user_id` FK, `body`,
`hidden_at/by` moderation fields. High-write; index (`live_session_id`,
`id`); retention/archival policy TBD.
**`live_gifts`** — `live_session_id` FK, `sender_id` FK, `gift_type`,
`amount_paisa`, `ledger_transaction_group_id`, `idempotency_key` unique.
Gifts are money: ledger-backed like consultations.

### 5.7 e-Puja domain

**`epuja_services`** — `slug` unique, translatable `name`/`description`,
`price_paisa`, `currency`, `duration_minutes`, `image_media_id`,
`is_active`, soft deletes.
**`epuja_bookings`** — `uuid` unique, `user_id` FK, `epuja_service_id` FK,
`astrologer_profile_id` FK nullable (assigned priest/astrologer),
`scheduled_at`, `status` (`pending_payment`/`confirmed`/`completed`/
`cancelled`/`refunded`), `amount_paisa` snapshot, devotee details
(name/gotra/sankalpa — PII, JSON or columns TBD), `ledger_transaction_group_id`.

### 5.8 Shop domain

**`shop_categories`** — `slug` unique, translatable `name`, `parent_id` FK
nullable (self), `sort_order`, `is_active`, soft deletes.
**`products`** — `category_id` FK, `slug` unique, translatable
`name`/`description`, `base_price_paisa`, `currency`, `status`
(`draft`/`published`/`archived`), `stock_tracking` bool, soft deletes.
**`product_variants`** — `product_id` FK, `sku` unique, `name`/attributes
JSON, `price_paisa`, `stock_quantity`, `is_active`.
**`orders`** — `uuid`/human `order_number` unique, `user_id` FK, `status`
(`pending_payment`/`paid`/`processing`/`shipped`/`delivered`/`cancelled`/
`refunded`), `subtotal_paisa`, `discount_paisa`, `shipping_paisa`,
`total_paisa` (all server-computed snapshots), `currency`, shipping address
fields (PII), `payment_transaction_id` FK nullable, `paid_at`.
**`order_items`** — `order_id` FK cascade, `product_id` FK restrict,
`product_variant_id` FK nullable, name/price snapshots
(`unit_price_paisa`, `quantity`, `line_total_paisa`). Snapshots survive
later catalogue edits/soft-deletes.

### 5.9 Courses domain

**`courses`** — `slug` unique, translatable title/description,
`instructor` (user FK nullable or platform), `price_paisa`, `currency`,
`status` (`draft`/`published`/`archived`), `cover_media_id`, soft deletes.
**`lessons`** — `course_id` FK, `title`, `type` (`video`/`text`/`quiz`),
`content`/`video reference`, `sort_order`, `is_preview` bool.
**`enrollments`** — `user_id` FK, `course_id` FK, unique pair,
`status` (`active`/`completed`/`refunded`), `enrolled_at`, `completed_at`,
`amount_paid_paisa`, progress JSON or `lesson_progress` table (TBD).

### 5.10 Content, notifications, media, support

**`blog_categories`** — `slug` unique, translatable `name`, soft deletes.
**`blog_posts`** — `category_id` FK nullable, `author_id` FK users,
`slug` unique per locale strategy TBD, translatable title/body (JSON
per-locale or `blog_post_translations` table — decision in Content phase),
`status` (`draft`/`published`/`archived`), `published_at`, SEO fields,
`cover_media_id`, soft deletes. Index (`status`, `published_at`).
**`notifications`** — Laravel database notifications shape (`uuid` PK,
`type`, morph `notifiable`, `data` JSON, `read_at`) plus channel delivery
tracking if needed (`notification_deliveries`: channel, provider reference,
status). In-app notifications are the record; SMS/email/push are deliveries.
**`media`** — `disk`, `path`, `mime_type`, `size_bytes`, `width`/`height`
nullable, `alt_text` translatable nullable, `uploaded_by` FK, polymorphic
owner or explicit FKs from owning tables (current plan: explicit
`*_media_id` FKs). Paid/private media served via signed URLs only.
**`support_tickets`** (maybe — confirm scope in Support phase) —
`user_id` FK, `subject`, `category`, `status`
(`open`/`pending`/`resolved`/`closed`), `priority`, `assigned_to` FK
nullable; **`support_messages`** — `ticket_id` FK, `sender_id` FK, `body`,
`is_internal_note` bool.

---

## 6. Indexing and performance notes

- Listing queries (astrologers by specialization/language/online/rating)
  drive composite indexes; add them with the module, verified with
  `EXPLAIN` on realistic seed volumes — no speculative index sprawl.
- Append-only high-volume tables (`ledger_entries`, `consultation_messages`,
  `live_chat_messages`, `audit_logs`) are indexed for their known access
  paths only; partitioning is a later, measured decision.
- Cached counters (`rating_average`, `total_consultations`, wallet balance)
  always have a reconciliation path back to source rows.
- Public read-heavy content (horoscopes, panchang, blog, listings) is cached
  in Redis with explicit invalidation on write; financial reads are never
  served from cache as truth.

## 7. Open database decisions

| # | Decision | Needed by |
|---|---|---|
| 1 | Translatable content strategy: JSON per-locale vs translation tables (profiles, blog, shop, e-Puja) | Astrologers / Content phase |
| 2 | Birth-profile / KYC column encryption scope | VedicTools / Astrologers |
| 3 | Consultation & message retention period; account anonymization flow | Consultations, legal |
| 4 | Panchang/muhurat schema once calculation source is chosen | VedicTools |
| 5 | AI metering/pricing model (per-message, subscription, free tier) | AiAstrology |
| 6 | Live chat retention/archival | Live |
| 7 | Multi-currency beyond NPR (schema already allows it; product decision) | International expansion |
