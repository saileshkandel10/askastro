# Consultation RTC providers

## Agora (implemented)

- Credentials: encrypted DB settings `consultation.agora_app_id`,
  `consultation.agora_app_certificate`, `consultation.agora_token_ttl_seconds`
  (capped at 3600), `consultation.agora_notification_secret`
  (Admin → Configuration → Consultations). The certificate/secret never
  leave the server.
- Tokens: `AgoraAccessToken2` builds official AccessToken2 ("007")
  publisher tokens (join + publish audio/video/data), uid = user id,
  channel = `consultation_sessions.channel_name`
  (`consultation-{sessionUuid}`). Packed expiry is a *relative* duration
  in seconds per the official sample; the API returns `expires_at` =
  issue time + TTL. Same `POST .../rtc-token` endpoint renews.
- Unconfigured Agora => audio/video creation and token issuance return
  503 `agora_not_configured`; chat is unaffected.
- Webhook: `POST /api/v1/webhooks/agora`. 503 until a notification
  secret is set; signature = HMAC-SHA256(raw body, secret) hex in
  `Agora-Signature` or `Agora-Signature-V2`. Events land in
  `call_events` idempotently by `noticeId`; they never affect billing.
- **Pre-go-live verification (part D):** no official fixed test vector
  was obtainable in part B, so token correctness is structural-test
  verified only. With a real Agora project: configure credentials,
  issue a token, join the channel with the Agora Web SDK, confirm
  publish/subscribe, and re-confirm the notification signature scheme
  for the enabled Agora notification version (especially V2) against
  Agora console docs. Tighten `AgoraProvider::verifyNotificationSignature`
  if V2 signs more than the raw body.

## ZegoCloud (documented adapter point only — not implemented)

To add ZegoCloud later, without touching controllers or billing:

1. Seed encrypted settings `consultation.zego_app_id` /
   `consultation.zego_server_secret` the same way `ConsultationSeeder`
   seeds the Agora keys.
2. Implement `RtcProvider` in `ZegoProvider` (server-side token04
   generation; `name()` returns `'zego'`; never return the secret).
3. Swap the `RtcProvider` binding in `AppServiceProvider::register()`
   (or make it settings-driven if both providers must coexist).
4. Add `POST /api/v1/webhooks/zego` beside the Agora webhook with
   Zego's signature scheme, recording into `call_events` the same way.
5. Frontend swaps the SDK behind the same `{app_id, channel, uid,
   token, expires_at, provider}` contract.

There is intentionally no fake Zego adapter in the codebase.
