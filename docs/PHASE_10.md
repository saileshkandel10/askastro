# Phase 10 — CMS / SEO / Marketing / Support

Status: **complete and verified** (2026-12-17). CMS pages, blog, homepage
banners, SEO, full coupon engine, referrals, memberships, multi-channel
notification delivery, support tickets and admin analytics. No blog posts,
banners or coupons are seeded as real content.

## Surfaces

- Public: `/about` `/contact` `/faq` `/terms` `/privacy` `/refund-policy`
  `/disclaimer` `/pages/{slug}`, `/blog` (+ category/tag/search filters),
  `/blog/{slug}` (related posts), `/blog/feed.xml` (RSS), `/membership`,
  `/sitemap.xml`, `/robots.txt`. Contact form (guest or signed-in) creates a
  support ticket — stored + admin inbox, **no fake email send**.
- Account: `/membership` purchase/cancel, `/referrals` (code/link/stats),
  `/support` tickets/reply/attachments/rating, `/notifications`
  (in-app list, per-channel/category preferences, push subscribe),
  `POST /coupons/quote`.
- Admin (`/admin/...`, permission-guarded): CMS pages, blog, banners,
  marketing coupons/referrals/memberships, support inbox, analytics,
  notification deliveries. Content managers draft/submit; `blog.publish` /
  `cms.publish` (admin) approves/publishes/schedules.
- API v1 parity: public `cms/pages`, `blog`, `homepage`, `seo`,
  `membership/plans`, `contact`; account membership/coupons/referrals/
  support/notifications; admin CMS/blog/banners/marketing/support/
  analytics/deliveries (975 routes total).

## Domain rules

- **CMS**: trilingual pages, slug, draft/published/archived, version
  snapshots on every save/publish, audit log. Seeded policy pages
  (terms/privacy/refund/disclaimer) are honest **drafts**:
  `needs_legal_review=true`, body starts "DRAFT — legal review required",
  and a banner shows on the page + admin until an admin publishes with
  `legal_reviewed=true`. They are not final legal advice. FAQ page has an
  accordion from `faq_items` (trilingual). System slugs cannot be renamed.
- **Blog**: categories/tags/authors, trilingual posts, workflow
  `draft → in_review → approved → published/scheduled → archived`
  (invalid transitions 422; approve/publish/schedule need `blog.publish`).
  Scheduled posts go public at `scheduled_at` (scope + 5-min scheduler).
  Featured image + SEO fields, related posts (same category), RSS.
- **Homepage banners**: announcement bar (shared Inertia prop), hero
  banners and ordered sections, localized text, CTA validation (internal
  path or https only), visibility window. Empty state = previous homepage.
- **SEO**: per-page/post meta title/description/canonical/OG/Twitter/
  robots in the **initial HTML head** (SeoMiddleware → blade; Inertia
  `<Head>` also set), JSON-LD Organization/WebSite everywhere, Article on
  blog posts, FAQPage on FAQ, Product/Course on detail pages.
  `sitemap.xml` cached 1h (invalidated on content save) with public URLs:
  static, CMS, blog, astrologers, e-Puja services, shop products, courses,
  horoscope period/sign. `robots.txt` disallows private areas + `/api/`.
  Private paths get `noindex,nofollow` meta **and** `X-Robots-Tag` header.
  Inertia SSR is not used (documented; meta is server-rendered in blade).
- **Coupons** (`CouponEngine`, extends Phase 8): scopes
  shop/puja/courses/consultation/ai/membership/all (legacy coupons default
  shop-only), fixed/percent, min spend, max discount, window, global +
  per-user limits, first-time-only (no prior paid activity/redemption),
  country, currency, eligible user list, campaign. **Single coupon only**
  (no stacking; checkout paths accept one code). Server-side calc under
  row lock; redemption records with scope/reference/gross; release on
  unpaid puja cancel / shop cancel (existing). Integrated redemption:
  shop (existing), **puja booking** (discount reduces held total),
  **course enrollment** (discount reduces charged price; commission on
  discounted price), **membership purchase**. Consultation/AI scopes are
  validated by the quote API but not yet redeemed in those flows.
  Ledger effect: the discount reduces the amount captured through the
  existing ledger paths (vendor/instructor/provider net computed on the
  discounted total, consistent with Phase 8 vendor-funded policy); no
  separate journal is posted for the discount — redemption rows are the
  audit trail.
- **Referrals**: per-user code/link (`/register?ref=CODE`, 30-day cookie +
  code field on register form + API `referral_code`). Attribution at
  registration; self-referral recorded `void`; same-IP as referrer flags
  for admin approval (same-device flagging optional setting); reward on
  qualifying event (`referrals.qualifying_event` = first_paid | recharge |
  any, minimum paisa) via promo credits (`grantPromo`, 5000 → 2020),
  idempotent, per-referrer cap setting. Hooks: verified recharge
  (PaymentCompleted listener), course enrollment, puja payment, membership
  purchase. Admin approve (flagged) / void (voiding a rewarded referral
  does not claw back spent promo — documented policy) + reports.
- **Memberships** Free/Premium/VIP: admin CRUD plans (price paisa,
  duration, benefits JSON: `ai_daily_allowance`, `ai_total_allowance`,
  consultation/course/shop discount %, free reports/month). Purchase/renew
  via wallet ledger (4020, promo-first, idempotent, stacks after current
  end; coupon scope membership). Cancel keeps benefits until `ends_at`;
  **no auto-renew charge exists** (`auto_renew` is a stored preference,
  renewal is explicit). Hourly expiry job flips status + notifies.
  Benefit enforcement: **AI allowance** (bridged into AiChatService —
  free daily → membership → Phase 6 subscription → paid; messages carry
  `membership_id`, charge_source `membership`) and **course discount**
  (when no coupon; single discount source). Shop/consultation discount
  percents are stored/reported but not yet applied in those checkouts.
  Seeded plan prices (Premium NPR 499, VIP NPR 999 / 30d) are
  admin-editable placeholders.
- **Notifications**: `NotificationDeliveryService` channels in_app
  (database), email (Laravel mail), SMS (generic HTTP POST adapter,
  bearer key from encrypted settings), push (subscriptions + VAPID keys
  stored; **no web-push sender library installed, so push delivery fails
  honestly** with that error until one is added). Templates are
  admin-editable `notification_templates` rows en/ne/hi (seeded for
  support/membership/referral keys, all channels) with lang fallback.
  Every attempt logs a delivery row: `sent | failed |
  skipped_unconfigured | skipped_preference` — unconfigured providers are
  **never** reported sent. User preferences per channel/category with
  consent timestamp; marketing requires explicit opt-in; account
  in_app/email cannot be disabled. Admin delivery log + retry.
  Channels ship disabled (`notifications.*_enabled=false`).
- **Support**: categories with SLA hours (priority caps SLA), tickets
  (guest contact + account), replies, private attachments (local disk,
  authorized download), agent assignment/status/priority, **internal
  notes never serialized to customers** (incl. attachment guard),
  first-response/resolved timestamps, satisfaction rating after
  resolve/close, notifications on create/reply/status.
- **Analytics** (`/admin/analytics`, `analytics.view`): registrations,
  activation (email verified), conversion (registered → any paid
  activity), revenue by module (consultation/puja/shop/courses/AI/gifts/
  membership gross captured), refunds by module, simple retention cohorts
  (registration month → wallet activity in later month), membership
  churn, coupon/campaign/referral performance, support stats, daily
  registrations. Date-range filter; real DB queries only.
- Permissions `cms.* blog.* marketing.* support.* analytics.view
  notifications.deliveries.view` (18) seeded (config catalog +
  RolePermissionSeeder matrix + Phase10Seeder), enforced server-side.
  i18n: `app.phase10.*` keys at parity en/ne/hi (3,018 `app.*` keys each).

## Settings (admin-editable)

Groups `marketing` + `notifications`: `referrals.enabled`,
`referrals.referrer_reward_paisa` (10000), `referrals.referee_reward_paisa`
(5000), `referrals.qualifying_event`, `referrals.min_qualifying_paisa`,
`referrals.max_rewards_per_referrer`, `referrals.flag_same_device`,
`membership.enabled`, `support.enabled`, `seo.sitemap_enabled`,
`notifications.email_enabled`, `notifications.sms_enabled/endpoint/
api_key (encrypted)/sender`, `notifications.push_enabled/
push_vapid_public_key/push_vapid_private_key (encrypted)/subject`.

## Verification

- Baseline before Phase 10: 315 tests / 4,034 assertions (SQLite).
- Phase 10 tests: `tests/Feature/Phase10/Phase10Test.php` — 17 tests
  covering draft-policy marking, CMS publish permissions/versions,
  contact→ticket, blog workflow/schedule/RSS, banners/CTA validation,
  sitemap/robots/meta/JSON-LD/noindex, coupon scopes/edges/abuse,
  puja+course coupon integration, referral attribution/self/flag/reward,
  membership lifecycle/AI allowance/course discount, notification
  unconfigured logging + preferences, support internal-note secrecy,
  analytics permissions, seeder idempotency.
- Full suite SQLite and MySQL: see commit report.
- Migrations + seeders idempotent (7 CMS pages, 5 blog categories,
  8 support categories, 3 membership plans, 0 posts/banners/coupons);
  `npm run build` passes.

## Run / test

```bash
php artisan migrate --seed
php artisan test
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php artisan test
npm run build
```

Scheduler must run for membership expiry + scheduled blog publishing
(existing Horizon/scheduler requirement).

## Honest limitations

- Policy page text is draft placeholder pending legal review (banner
  until admin publishes reviewed version).
- Web-push dispatch needs a sender library/provider; subscriptions and
  VAPID config are in place and failures are logged honestly.
- SMS/email channels ship disabled until provider config is set.
- Coupon scopes consultation/ai and membership shop/consultation
  discounts are validated/stored but not redeemed in those checkouts yet.
- No Inertia SSR; SEO meta is server-rendered in the blade head.
