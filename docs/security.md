# ASK ASTRO — Security (summary)

Phase 11 audit + controls; operational guidance in `PRODUCTION.md`,
blockers in `PRODUCTION_READINESS.md`.

- AuthN: session (secure/httpOnly/SameSite=lax cookies in prod),
  Sanctum tokens with expiry, OTP with attempt caps, TOTP MFA
  (enroll/confirm/recovery codes, replay protection, optional
  enforcement for super_admin/admin), rate limits on auth/OTP/MFA/
  AI/support/contact/coupon endpoints.
- AuthZ: permission-based admin (every route guarded server-side,
  sidebar filtering is cosmetic), ownership checks returning 404 for
  other users' records (IDOR), internal support notes never
  serialized to customers, quiz answers server-side only, private
  files via authorized/signed expiring downloads.
- Headers: CSP (report-only default, `CSP_MODE=enforcing` after
  staging review; Agora/Reverb/YouTube/Vimeo/payment form posts
  allowlisted), X-Frame-Options DENY, nosniff, Referrer-Policy,
  Permissions-Policy (camera/mic self only), COOP, HSTS over HTTPS.
- Cache safety: authenticated responses `private, no-store`; service
  worker denylist for api/admin/wallet/chat/birth/report/auth paths,
  never caches non-GET/Authorization/Inertia XHR; public guest pages
  only when server-marked `X-PWA-Cacheable: public`; page cache
  purged on login/logout. See `config/pwa.php` + `public/sw.js`.
- Uploads: mime sniffing allowlists + size caps, server-generated
  filenames, private disk for KYC/proofs/attachments, authorized
  download with audit log where sensitive.
- Webhooks/payments: signature verification (Stripe/eSewa/FonePay/
  Agora HMAC) + authoritative status lookup, idempotency keys,
  duplicate callbacks credit once. See `payments-and-ledger.md`.
- Secrets: `.env` (600) or encrypted Admin Settings only; repo
  scanned clean 2026-12-17; `composer audit` clean after Phase 11
  patch updates (npm audit endpoint was policy-blocked in the build
  VM — rerun before launch).
- PII: AI chart context strips name/DOB/place/email; birth details
  stay server-side; health endpoint exposes statuses/counts only.
