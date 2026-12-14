# ASK ASTRO – Phase 4 (Consultation Engine) Report

Date: 2026-12-14 · Status: **complete for paid chat end-to-end; audio/video built and
token-verified structurally, live calls pending Agora credentials** (see Pending).

## Verification
- **187 Pest tests passed (2,401 assertions) on SQLite AND MySQL 8** (152 Phase 0–3 + 35 consultation tests: Core 17, Chat 6, AgoraToken 5, Http 7).
- `migrate --seed` idempotent ×2 on MySQL; `npm run build` OK (Agora SDK is a separate
  lazy chunk, ~1.57 MB / gzip 429 kB, loaded only on call join; main bundle ~760 kB).
- Live smoke: `/`, `/astrologers`, `/login`, `/api/v1/health` 200; guest
  `/consultations`, `/astrologer/consultations`, `/admin/consultations` 302 → login.
- All 5 consultation jobs scheduled every minute (`withoutOverlapping`).
- Not runtime-tested in a real browser in this environment: Reverb whisper/broadcast
  flow and Agora join need a manual pass (runbook below). Polling fallbacks carry the
  workspace when Reverb is unconfigured.

## Completed

### Lifecycle (server-validated state machine)
`requested → accepted → connecting → active → ending → completed`, plus
`rejected / cancelled / expired / failed / disputed`. Session row is created with the
request; `session.state` and `request.status` stay in sync. Invalid transitions return
422 `consultation_state`. Instant requires approved+active+visible+online astrologer
with no live session (profile row lock; concurrent instant sessions blocked, tested).
Scheduled uses Phase 2 availability + slot reservation, activates only inside the
start window. Free intro (admin-enabled): once per customer–astrologer pair, capped
minutes, zero charge, no wallet hold. Request expiry, connecting timeout, heartbeat
drop detection (finalizes billing to last heartbeat), scheduled reminders — all jobs.
Astrologer presence flips to `busy` during live sessions and restores after.

### Billing (ConsultationBillingService, server clock only)
- Rate from Phase 2 pricing engine, snapshotted at request. Initial hold =
  `initial_reserve_minutes` (default 5) × rate via Phase 3 wallet reserve (promo-first).
- Grace seconds (default 30) free; periodic tick (scheduled job every minute +
  on-demand) charges **completed** billing intervals (default 60s); final partial
  period pro-rated by seconds; minimum duration (default 60s) once billable.
  Amount = half-up integer paisa `intdiv(rate × seconds + 30, 60)` per period.
- Each period captured through the ledger (`WalletService::capturePartialHold`,
  remainder stays held) with commission split to astrologer pending earnings +
  platform revenue; holds extended from available+promo as needed.
- Unique `session + period_index` + idempotency keys: duplicate ticks never double-charge (tested).
- Low-balance warning (broadcast + notification) once per threshold crossing;
  insufficient funds captures the covered part, then auto-terminates with
  `end_reason=insufficient_balance`, releasing the rest. Finalize writes summary +
  paid invoice, releases unused hold. Dispute refunds reverse proportionally
  (commission reversal, earnings clawback pending→available, shortfall booked to
  ledger account 1300 astrologer_receivable — buckets never go negative).

### Chat (Reverb)
Private channel `consultation.{sessionUuid}` (participants; staff with
`consultations.messages.view` read-only oversight — note Laravel cannot make a
subscriber truly read-only, whispers are cosmetic, all truth flows via HTTP).
Real `/broadcasting/auth` tested: participant 200, stranger 403. Text + image/document
attachments (mime/size validated, private disk, authorized download, admin downloads
audit-logged), delivery/read receipts, typing whispers, cursor pagination, client_uuid
dedupe, optimistic UI with retry, reconnection refetch, polling fallback without Reverb.
Messages only in connecting/active; completed sessions are read-only history.

### Audio/video (Agora behind RtcProvider abstraction)
- AccessToken2 generated server-side in PHP (HMAC-SHA256, RTC privileges
  join/publish audio/video/data, TTL ≤ 1h from settings, bound to channel+uid).
  App Certificate never reaches the browser; only App ID + short-lived token do.
  Packed expiry is the official **relative duration** form. Structural tests verify
  format/signature recomputation; **no official fixed test vector was obtainable —
  validate one token against a real Agora project before go-live.**
- Call UI: dynamic-imported `agora-rtc-sdk-ng`, join/leave, mute/camera, connection
  status, token renewal, call-event reporting, permission/unconfigured error states.
- Webhook `POST /api/v1/webhooks/agora`: 503 without notification secret, HMAC-SHA256
  signature check (`Agora-Signature` / `-V2` — re-confirm V2 scheme in Agora console),
  idempotent by noticeId, never affects billing.
- Unconfigured: audio/video creation + token endpoint return honest 503, buttons hidden
  with explanation; chat unaffected. ZegoCloud is a documented adapter point
  (`app/Modules/Consultations/Rtc/README.md`), no fake adapter.

### UX / Admin / API
Customer: profile booking actions (instant chat, audio/video when configured, free
intro when eligible, schedule slot picker in viewer timezone, wallet hint + recharge
link), waiting screen, workspace (chat/call, server-synced timer, billed/remaining,
low-balance banner, end confirmation), completed summary + invoice, star review
(syncs Phase 2 aggregate), dispute raise, history. Astrologer: live incoming requests
(Echo + poll), accept/reject, workspace with earnings estimate, history, availability.
Admin: consultation lists/filters, session detail (billing logs permission-gated,
message content permission-gated + audit-logged), disputes queue + resolve with refund,
revenue report, manual adjustment (strict permission + reason + audit). API v1 parity
for Flutter. 217 new i18n keys × en/ne/hi at parity (1,217 keys/locale total).

## Agora setup (to enable audio/video)
1. Create an Agora project (console.agora.io), enable RTC, copy App ID + App Certificate.
2. Admin → Configuration Center → Consultation: set `agora_app_id`,
   `agora_app_certificate` (encrypted), optionally `agora_notification_secret`
   (from Agora console notification settings) and `agora_token_ttl_seconds` (≤3600).
3. Configure Agora notifications webhook to `https://<domain>/api/v1/webhooks/agora`.
4. Validate: book an audio consultation between two test accounts, join from both,
   confirm media + token renewal + webhook events recorded in `call_events`.

## Reverb ops
Set `REVERB_APP_ID/KEY/SECRET`, `REVERB_HOST/PORT/SCHEME` + `VITE_REVERB_*` mirrors,
`BROADCAST_CONNECTION=reverb`, run `php artisan reverb:start` behind TLS proxy in
production, plus `php artisan horizon` and `php artisan schedule:work` (billing ticks,
expiry, heartbeat, reminders). Without Reverb keys the UI polls — functional, less live.

## Manual paid-chat runbook (E2E)
1. `php artisan migrate --seed`, `php artisan serve`, `npm run dev`,
   `php artisan schedule:work` (+ `reverb:start` if configured).
2. Register customer, recharge wallet (manual bank verified by admin, or eSewa sandbox).
3. Approve an astrologer (Phase 2 flow), set them online with chat rate + availability.
4. Customer: astrologer profile → Instant chat → astrologer accepts → both enter
   workspace → session activates → exchange messages/attachment → watch billed/remaining.
5. End session → summary/invoice, customer balance debited exactly, astrologer pending
   earnings = net after commission, admin finance + consultation detail agree.
   Automated equivalent: `tests/Feature/Consultations/CoreTest.php` + `HttpTest.php`.

## Pending (honest)
- Live Agora calls untested until credentials exist (token structure + UI ready).
- Browser runtime QA (Reverb whispers, mobile layout) needs a manual pass.
- Admin message view shows latest 50 (no admin pagination endpoint yet).
- Receivable (1300) recovery from future earnings recorded, not automated.
- Push notifications (Web Push/FCM) not yet; DB + mail notifications only.
- Main JS bundle chunk-size warning (pre-existing eager page glob).

## Run
```bash
cd ~/workspace/ask-astro
php artisan migrate --seed
php artisan serve            # /astrologers, /consultations, /astrologer/consultations, /admin/consultations
npm run dev                  # or npm run build
php artisan horizon
php artisan schedule:work    # billing ticks, expiry, heartbeat, reminders
php artisan reverb:start     # realtime chat/presence (needs REVERB_* keys)
php vendor/bin/pest
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php vendor/bin/pest
```
