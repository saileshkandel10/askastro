# ASK ASTRO – Phase 6 (AI Astro + Live Streaming + Virtual Gifts + Stories) Report

Date: 2026-12-14 · Status: **implemented and verified locally. AI answers and live
video remain honestly unavailable until credentials are configured** — no AI API
key and no Agora credentials exist yet (see Pending). Nothing is fabricated:
unconfigured AI returns `503 feature_unavailable`, unconfigured Agora returns
`503` for tokens with chat/gifts/viewer-count fully functional.

## Verification

- **252 Pest tests passed (3,119 assertions) on SQLite** (Phase 5 baseline 210;
  Phase 6 added 42: AI 14, Live 10 + Gifts 7, Stories 11). One intermittent
  failure was observed once during integration runs and did not reproduce on
  three subsequent full runs.
- **252 Pest tests passed (3,119 assertions) on MySQL 8** (`ask_astro_testing`).
- `php artisan migrate --seed --force` run twice on MySQL and twice on a fresh
  SQLite file: idempotent, safe for the Vercel preview entrypoint.
- `npm run build` passed (existing large-chunk warnings; Agora SDK lazy-loaded).
- Routes: **561** total. i18n parity: **1,981 keys** each in en/ne/hi.

## Module A — AI Astro (`app/Modules/Ai`)

- `AIProviderInterface` + `OpenAiCompatibleProvider`: configurable base URL
  (OpenAI or any OpenAI-compatible provider), `/chat/completions`, non-streaming
  and SSE streaming, timeouts, mapped error codes, token usage from provider
  response (labelled estimate only when the provider omits usage).
- Admin config at `/admin/ai` via encrypted Settings: enabled kill-switch,
  provider, base URL, API key (write-only, encrypted, never in any response or
  Vue props — tested), model, system prompt, en/ne/hi language prompts,
  temperature, max tokens, max message chars, daily cap, price per message
  (paisa), free daily allowance, subscription toggle, cost-per-1k-tokens for
  accounting. Ships **disabled + unconfigured**.
- Context: structured Phase 5 chart snapshot (lagna, Moon rashi/nakshatra/pada,
  planet sign/house/nakshatra/retrograde, current dasha, yogas, doshas, current
  transits from the built-in engine). **PII minimization tested**: name, birth
  date/time/place, coordinates, email and user id are never sent to the provider.
- Hardcoded safeguard suffix in the system prompt: use only provided chart
  data, never invent positions, AI-generated guidance, no guaranteed
  predictions, no medical diagnosis, no financial/legal certainty. Keyword
  flagging (medical / financial-guarantee / self-harm / legal, en/ne/hi) adds a
  safe-completion instruction, stores flags, appends a localized disclaimer.
- Topics: general, birth chart, career, relationship, marriage compatibility
  (two profiles), education, dasha, daily, personalized horoscope. Follow-up
  conversations, history list/resume/delete (own only), feedback thumbs.
- Monetization (backend only): free daily allowance (default 3, Asia/Kathmandu
  day) → subscription allowance → pay-per-message wallet debit (default
  500 paisa) via `WalletService::debitForService` before the provider call,
  promo-first, revenue account 4020, idempotency `ai:message:{client_uuid}`;
  insufficient balance blocks before the provider is called; provider failure
  mirror-reverses the debit via `LedgerService::reverse`. Coins are not a
  direct charge source (redeem coins to wallet first — one money path).
- Subscription plans (admin CRUD, seeded `ai-monthly` NPR 299/30d and
  `ai-premium-monthly` NPR 599/30d, admin-editable): purchase via wallet ledger,
  idempotent, stacks after current end; plans with subscribers are deactivated,
  never deleted.
- Usage logs: provider, model, tokens, estimated cost paisa, charged paisa,
  source (free/paid/subscription), latency, status/failure. Admin analytics:
  today/7d/30d messages, tokens, cost, revenue, failures, top users, 14-day
  series. Rate limits on send endpoints; daily cap enforced server-side.
- UI `/ai-astro`: premium landing + chat, profile/language/topic selectors,
  suggested questions, SSE streaming with incremental rendering, history, usage
  indicator, recharge/upgrade prompts, feedback, honest unavailable banner.
  API v1 parity including streaming.

## Module B — Live Streaming (`app/Modules/Live`)

- Approved+active astrologers schedule sessions (title, description, category,
  language, cover), create rooms (unique Agora channel), go live, end, cancel.
  Public `/live` listing (live now + upcoming + replays), guest-viewable room
  page; chat/gifts auth-only. Favoriters are notified in-app on schedule and
  go-live (no fake push/email).
- Agora: reuses Phase 4 `consultation.agora_*` settings. Own AccessToken2
  builder because Phase 4's is publisher-only: host = publish privileges,
  audience = join-only (tested by decoding token privileges), TTL ≤ 1h,
  certificate server-only. Guests receive audience tokens. Unconfigured ⇒
  token endpoint `503 feature_unavailable` + honest UI banner; chat, gifts and
  viewer count still work. Video is untested against a real Agora project
  (no credentials) — same caveat as Phase 4 calls.
- Viewer counter: join/leave/heartbeat, present = heartbeat within 45s,
  peak/total stored. Live chat: cursor polling always, Reverb
  `private-live.{id}` best-effort (banned users cannot subscribe), slow mode
  per session, host/admin delete, mute/ban (ban also blocks join/token/gift).
- Replay: visibility public/followers(favoriters)/none enforced on the playback
  page; host/admin attach a recording URL; provider webhook stub returns 503
  until `live.replay_webhook_secret` is set, then HMAC-checked. Honest
  "replay not available" state otherwise. Agora cloud recording itself needs
  credentials + storage (pending).
- Admin `/admin/live`: list/filter, force-end, cancel, chat moderation, replay
  attach, stats. Audit-logged.

## Module C — Virtual Gifts

- Catalog admin CRUD (`/admin/gifts`), seeded idempotently: Flower 1000,
  Diya Lamp 2100, Gem 5100, Crown 11000 paisa (admin-editable). Lucide icon +
  color + animation type per gift.
- Sending (live room or astrologer profile): price from DB only (client price
  ignored — tested), commission from `gifts.commission_percent` (default 20,
  snapshotted per transaction), balanced Phase 3 journal (promo-first debit,
  astrologer pending earnings net + platform commission) with
  `AstrologerEarning` + `CommissionRecord`, so gift earnings flow into the
  existing withdrawal system. Idempotent; insufficient balance, inactive gift
  and self-gift rejected. Animated overlay in the live room from server
  event/polling payload. History for sender, astrologer and admin.
- Coins are intentionally not a gift currency (documented decision).

## Module D — Astrologer Stories (`app/Modules/Stories`)

- Approved+active astrologers upload photo (jpg/png/webp ≤5MB) or short video
  (mp4/webm ≤25MB, optional thumbnail; limits settings-configurable), caption,
  profile linking. Public disk by default (`stories.disk`, S3-ready; KYC stays
  private). No fake seeded stories.
- Moderation-gated by default (`stories.auto_approve=false`): admin queue
  approve/reject/remove with reason + audit. Expiry (default 24h) starts at
  **approval**, so moderation delay never eats lifetime. Only approved +
  unexpired + still-approved-astrologer stories are public. Hourly prune job
  reclaims expired media.
- Story rail (grouped by astrologer, `has_unseen`) mounted on Home; viewer
  modal with progress, reactions (like/heart/pray, one per user per type,
  toggle), deduped view counts (auth user or guest token). API v1 parity.
- Limitations: no video transcoding/duration cap (size+mime only); guest view
  dedupe is best-effort via client token.

## Module E — Admin + Reports

- `/admin/ai` (provider/prompts/model/pricing/plans/usage analytics),
  `/admin/live`, `/admin/gifts` (catalog + commission + transactions),
  `/admin/stories` (moderation), `/admin/reports/phase6` (7/30/90-day AI
  messages/tokens/cost/revenue/failures, live sessions/viewers, gift
  revenue/commission, story counts; any-of ai/live/stories admin permission).
- 12 new permissions seeded + in `config/askastro.php` catalog + role matrix:
  `ai.use`, `ai.admin.view/update`, `live.host`, `live.moderate`,
  `live.admin.view/update`, `gifts.admin.view/update`, `stories.create`,
  `stories.moderate`, `stories.admin.view`. Nav permission-filtered in admin,
  customer, astrologer and public layouts. Admin mutations audit-logged.

## Pending (honest)

- **AI credentials**: an OpenAI (or compatible) API key + model choice; set at
  `/admin/ai`, set cost-per-1k-tokens from provider pricing, enable. Until then
  AI Astro is visibly unavailable — by design.
- **Agora credentials**: App ID + App Certificate (shared with Phase 4 calls)
  for live video; cloud recording additionally needs Agora recording setup +
  storage bucket for automatic replays.
- Live video and AI streaming are untested against real providers (fakes in
  tests only). Validate host publish/audience play and a real AI stream before
  marketing either feature.
- Production hosting/worker decision, payment gateway merchant credentials,
  mail/SMS/push providers, private S3 storage, logo/domain — unchanged.
- Browser runtime QA on real devices still recommended (streaming chat, live
  room, story viewer).

## Run

```bash
cd ~/workspace/ask-astro
php artisan migrate --seed
php artisan serve
npm run build
php artisan horizon
php artisan schedule:work
php artisan reverb:start
php vendor/bin/pest
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php vendor/bin/pest
```

Phase 6 URLs: `/ai-astro`, `/live`, `/stories`, `/gifts/history`,
`/live/manage`, `/astrologer/stories`, `/admin/ai`, `/admin/live`,
`/admin/gifts`, `/admin/stories`, `/admin/reports/phase6`.

## Deploy

Push to GitHub `main` auto-deploys the Vercel preview (ephemeral SQLite demo,
`migrate --seed` on boot — verified idempotent). The demo has no AI key, no
Agora, no Redis/Horizon/scheduler/Reverb: AI chat and live video show their
honest unavailable states there; scheduling, chat, gifts, stories and admin
work. Production still needs external MySQL/Redis + worker host or a VPS —
see `docs/DEPLOY_VERCEL.md`.
