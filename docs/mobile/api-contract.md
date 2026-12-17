# API Contract Verification (Phase 12)

Verified against `routes/api.php` on main after Phase 12 backend work:
**470 API v1 routes**, of which 263 are non-admin (customer/astrologer/
public) and the rest admin parity (not used by the mobile app).
Envelope everywhere: `{success, data?, message?}` /
`{success:false, error:{code, message, details?}}`; validation errors
are 422 `validation_failed` with `error.details` per field.
Pagination: `?page&per_page` (5–100), `data.pagination` block.
Money: integer paisa. Locale: `Accept-Language: en|ne|hi`.

## Gaps found and filled in Phase 12
| Gap | Added |
|---|---|
| No native device/push-token registration (only web push) | `GET/POST/PUT/DELETE /devices` + `mobile_devices` table |
| No version gate / maintenance / flags bootstrap | `GET /app/config` + alias `/app/version` (public, maintenance-bypassed) |
| No token rotation | `POST /auth/token/refresh` (old token dies) |
| No sign-out-everywhere | `POST /auth/logout-all` (password-confirmed) |
| No in-app account deletion (store requirement) | `DELETE /profile/account` (password + `confirm:DELETE`, PII anonymized, ledger rows retained) |
| No universal/app-link files | `public/.well-known/*` placeholders with TODO IDs |

Everything else mapped below already existed (Phases 1–11).

## Endpoint inventory → screens (non-admin, grouped)
- **Bootstrap/auth**: `GET /health`, `GET /app/config|/app/version`,
  `POST /auth/register|login` (MFA `two_factor_code`),
  `GET /auth/me`, `POST /auth/logout`, `POST /auth/token/refresh`,
  `POST /auth/logout-all`, `POST /auth/logout-other-devices`,
  `GET /auth/devices`, `DELETE /auth/devices/{id}|/auth/tokens/{id}`,
  `POST /auth/forgot-password|reset-password`, OTP request/verify
  (503 until SMS provider), email verification resend/verify,
  `DELETE /profile/account`, devices CRUD.
- **Profile**: `GET/PUT /profile`, avatar, password, addresses CRUD,
  consents, `GET /profile/security` + MFA enroll/confirm/disable/
  recovery-codes.
- **Marketplace**: `GET /astrologers` (q/specialization/language/
  online/service/price/rating/experience/sort), `GET /astrologers/{slug}`
  (+reviews, next_slots), `GET /astrologers/{slug}/slots?timezone=`,
  `GET /specializations`, favorite toggle, `GET /favorites`,
  reservations create/list/cancel. Astrologer: application
  get/update/submit/documents, `POST /astrologer/online-status`
  (`online_status: online|busy|offline`), availability, earnings +
  payout methods + withdraw.
- **Wallet**: `GET /wallet` (balances paisa, providers, coin packages),
  `GET /wallet/transactions`, `POST /wallet/recharge`
  (provider + amount_paisa|coin_package_id + idempotency_key → 201
  payment + initiation; 503 `provider_not_configured` until merchant
  credentials), `GET /wallet/payments/{uuid}`, manual-proof upload,
  coins redeem.
- **Consultations**: list/create/show/state, accept/reject/cancel/
  connect/activate/end/heartbeat, review, dispute, messages
  list/send/read/delivered, attachments, `POST /{uuid}/rtc-token`
  (Agora, server-issued), call-events, astrologer inbox.
- **Astrology**: `GET /panchang|/muhurat|/horoscope/{period}/{sign}`
  (public), birth-profiles CRUD, `POST /kundli`, `GET /kundli/{uuid}`
  (+pdf), matchmaking create/show/pdf. Permission `astrology.use`.
- **AI**: conversations CRUD, messages + stream, feedback, usage,
  plans, subscription, subscribe. Honest 503 when unconfigured.
- **Live/gifts/stories**: `GET /live`, show/join/heartbeat/leave/
  token/state/messages/replay, host create/update/go-live/end/cancel/
  slow-mode/restrict, `GET /gifts`, gift send (live + astrologer,
  idempotency_key), gift history, stories rail/mine/show/view/react/
  create/delete.
- **e-Puja**: categories/services/service, bookings create/list/show/
  pay/confirm/cancel/dispute, provider application/dashboard/
  availability/accept/decline/start/complete/evidence.
- **Shop**: categories/provinces/products/product, cart get/add/
  update/remove/coupon/merge, checkout, orders list/show/pay/cancel/
  return, wishlist, vendor application/dashboard/products/withdraw.
- **Courses**: categories/list/detail, enroll, my-learning, learn,
  lessons + progress (`completed`, `position_seconds`) + quiz-attempt
  + assignment, certificates verify/pdf, instructor application/
  dashboard/courses/lessons/withdraw.
- **CMS/marketing/support**: homepage, cms pages, blog, seo,
  membership plans/mine/purchase (`plan_slug` + idempotency)/cancel,
  coupons quote, referrals mine, support tickets CRUD/reply/rate,
  contact.
- **Notifications**: list, read, preferences get/put
  (`{preferences:[...]}`), web push subscribe/unsubscribe, devices.

Full machine-readable route list: `php artisan route:list --path=api/v1`.
Curated schemas for core endpoints: `openapi.yaml` in this folder.

## Auth / token lifecycle
Sanctum bearer tokens, 30-day expiry (`SANCTUM_TOKEN_EXPIRATION`).
Login/register return `{user, token, token_type}`; MFA accounts must
send `two_factor_code` or get 401 `two_factor_required`. Refresh by
rotation (`/auth/token/refresh`) before expiry — there is no separate
refresh-token grant; an expired token means sign in again (acceptable
for v1; revisit if session length hurts retention). Logout revokes
the current token + device row; logout-all (password) revokes every
token + native device. Rate limits on auth/OTP/reset/MFA apply.
Email-verification gate (`email.verified` middleware) applies to most
account routes when the flag is on — app must handle that error state
with a resend-verification screen.

## Realtime (Reverb) + RTC (Agora) integration notes
- Reverb (Pusher protocol): private channels authorized via
  `/broadcasting/auth` with the bearer token. Mobile: use a Pusher-
  protocol client (`pusher_channels_flutter` or `dart_pusher_channels`)
  pointed at the Reverb host/key from server config — do not hardcode
  secrets; the app key is public, auth is per-user. Events drive
  consultation state/chat, live chat/viewer count, notifications.
  Fallback polling exists (`/consultations/{uuid}/state`,
  heartbeat endpoints) — keep it for poor networks.
- Agora: `agora_rtc_engine` with App ID from server settings; join
  token from `POST /consultations/{uuid}/rtc-token` or
  `/live/{id}/token` (short-lived, server-issued; certificate never
  leaves the server). Handle token-expiry renewal callback by
  re-calling the token endpoint. Camera/mic permissions with honest
  rationale strings; audio-only fallback. Blocked on Agora project
  credentials (readiness B-04) — video is honestly unavailable until
  then, chat/gifts work.

## Payments in-app (wallet/gateway rules)
- Recharge initiation returns provider-specific `initiation` data
  (redirect/form/manual instructions). Complete in a webview or
  external browser per provider rules; return via deep link
  `askastro://wallet`. Credit happens only on signed webhook/status
  lookup server-side — the app polls `GET /wallet/payments/{uuid}`
  and shows its status; never show success from a redirect alone.
- Store IAP policy risk: Apple/Google generally require IAP for
  digital goods consumed in-app (coins, membership, AI, courses).
  Nepal payment gateways (eSewa/Khalti) for wallet recharge may
  conflict with store rules outside specific exemptions. Decide with
  store-policy advice before submission: options include IAP for
  digital purchases with server receipt verification into the same
  ledger, or reader-app style external purchase where allowed.
  Physical goods (shop) and real-world services (puja) are typically
  exempt. This is a launch blocker to resolve, not a code detail.
