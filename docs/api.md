# ASK ASTRO — API (summary)

Versioned REST API at `/api/v1` (998 routes total incl. web), at
parity with the web admin/account surfaces, Flutter-ready. Detail:
`architecture/api-architecture.md`; route source `routes/api.php`.

- Envelope: `{success, data?, message?}` / `{success:false,
  error:{code,message,details?}}`.
- Auth: Sanctum bearer tokens (30-day expiry, Phase 11); MFA-enabled
  accounts must send `two_factor_code` at login or get
  `401 two_factor_required`. Rate limits: auth/OTP/password-reset/
  two-factor/AI/support/coupon/contact throttles.
- Public: marketplace, horoscope/panchang, puja/shop/courses catalogs,
  blog/CMS/SEO, membership plans, health (`GET /api/v1/health`),
  mobile bootstrap (`GET /api/v1/app/config` + `/app/version`:
  version gate, maintenance, feature flags; Phase 12).
- Account: wallet/earnings, consultations + chat, birth profiles/
  kundli/matchmaking, AI Astro, live/gifts/stories, puja bookings,
  shop cart/checkout/orders, courses/learning, memberships/coupons/
  referrals/support/notifications (incl. push subscribe/unsubscribe),
  profile/security (MFA), native devices/push tokens (`/devices`),
  token refresh, logout-all, account deletion (Phase 12; mobile
  contract in `docs/mobile/api-contract.md`, OpenAPI core spec in
  `docs/mobile/openapi.yaml`).
- Admin: permission-guarded mirrors of the web admin (finance,
  consultations, astrologers, CMS/blog/banners, marketing, support,
  analytics, settings, users/roles/permissions, reference data);
  MFA-enforcement middleware applies when enabled.
- Webhooks: payment providers (signature + status lookup, idempotent),
  Agora notifications (HMAC, 503 until secret set), live replay
  (HMAC, 503 until secret set). Never credit on redirect alone.
