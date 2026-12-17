# Screen Spec — Customer + Astrologer

Status key: **[built]** in unverified scaffold · **[service]** API
service class exists, screen to build · all screens en/ne/hi, brand
theme, empty/error/loading states, no fabricated content.

## Shared / bootstrap
- Splash + version gate + maintenance gate **[built]** (home gate from
  `/app/config`; move to splash when SDK available)
- Login (email/password/MFA code), Register (terms consent checkbox
  required before release), Forgot/reset password **[built login/register;
  service: reset]**, OTP login when SMS provider exists, email
  verification pending + resend **[service]**
- Notifications list + preferences **[service]**, support tickets
  list/create/thread/rate **[service]**, CMS pages (terms/privacy/
  refund — legal-reviewed text only), blog list/detail **[service]**

## Customer
- Home: panchang summary, online astrologers, shortcuts **[built]**
- Astrologers: search/filter/sort, detail (rates per service,
  reviews, next slots, favorite), reserve slot **[built list/detail;
  service: slots/reservations/favorites]**
- Consultation: start (chat/audio/video, balance check + reserve),
  waiting/accept flow, chat with attachments, call UI (Agora),
  timer + low-balance warning from server state, end, review,
  dispute; history list **[service]**
- Wallet: balance/packages/transactions **[built]**; recharge via
  gateway webview + status polling, manual proof upload, coins
  redeem **[service]** (IAP decision first — api-contract.md)
- Panchang/muhurat/horoscope **[built panchang]**; birth profiles
  CRUD, kundli (chart rendering north/south, PDF share), matchmaking
  **[built basic kundli; service: rest]**
- AI Astro: conversation list/chat (labelled AI, usage/allowance,
  plans) with honest unavailable state **[service]**
- Live: room list, watch (video/chat/gifts), stories rail/viewer
  **[service]**
- e-Puja: catalog, service detail, booking flow, pay (wallet hold),
  confirm/dispute, booking history **[service]**
- Shop: catalog/search, product, cart, checkout (wallet/gateway/COD),
  orders/tracking/returns, wishlist, addresses **[service]**
- Courses: catalog, detail, enroll (wallet), my learning, lesson
  player (signed URLs), quiz, certificate **[service]**
- Membership: plans, purchase, status/cancel; coupons; referrals
  **[service]**
- Profile: edit, avatar, addresses, consents, security/MFA, devices,
  language, logout/logout-all, delete account **[built core]**

## Astrologer (same app, role-gated)
- Dashboard: online/busy/offline toggle, today's consultations,
  earnings summary **[service]**
- Consultation inbox: accept/reject, chat/call, end, earnings per
  session **[service]**
- Availability editor, application/KYC documents, profile edit
  **[service]**
- Earnings: balance, payout methods, withdraw, history **[service]**
- Live host: create/go-live/end, moderation (slow mode/restrict),
  gifts received; stories create **[service]**
- Provider/vendor/instructor dashboards (puja/shop/courses) reuse
  their service classes; build after customer flows **[service]**

## Design rules
Professional/human-designed, no emoji icons/floating badges/star
ratings as decoration (show rating only with real review count),
editorial lists over identical card grids, printed-menu style price
lists, real photos only. Gold is accent only on navy/ivory.
