# ASK ASTRO — Database / ERD (summary)

MySQL 8, utf8mb4, migrations only (idempotent), ~160 tables. Detail:
`architecture/database-design.md` and the migration files.

Core groups (key relations):

- Identity: `users` 1—n `user_roles` n—1 `roles` n—n `permissions`
  (`role_permissions`); `user_profiles`, `user_addresses`,
  `user_devices`, `user_consents`, `otp_challenges`, MFA columns on
  `users` (encrypted secret/recovery hashes, Phase 11).
- Settings/platform: `settings` (+`setting_groups`, encrypted values),
  `feature_flags`, `countries`, `currencies`, `locales`,
  `translations`, `audit_logs`, `notification_templates`.
- Marketplace: `astrologer_profiles` (1—1 user) 1—n pricing,
  schedules, availability, reviews, favorites; `specializations`,
  `pricing_rules`, `pricing_snapshots`, slot reservations.
- Finance: `wallets` 1—n `wallet_transactions`, `wallet_holds`;
  `journal_entries` 1—n `journal_lines` n—1 `ledger_accounts`
  (immutable double-entry); `payments`, `payment_webhooks`,
  `payment_refunds`, `coin_packages/transactions`,
  `commission_rules/records`, `astrologer_earnings`,
  `withdrawal_requests`, `invoices`, FX rates.
- Consultations: `consultation_requests` 1—1 `consultation_sessions`
  1—n participants, `chat_messages` (+attachments), call
  sessions/events, `session_billing_logs`, summaries, reviews,
  disputes.
- Astrology/AI/live: `birth_profiles`, `astrology_reports`,
  calculation logs, `horoscope_contents`; `ai_conversations/messages`,
  subscriptions, usage logs; `live_sessions/viewers/chat/bans`,
  `gifts/gift_transactions`, `stories/views/reactions`.
- Puja/shop/courses: categories/services/packages/addons, providers,
  bookings (+addons/assignments/events/evidence); vendors, products
  (+variants/images), carts, orders (+sub-orders/items/reservations/
  inventory logs/returns/refunds), coupons/redemptions; instructors,
  courses/sections/lessons/quizzes, enrollments, progress, attempts,
  certificates, reviews, refunds.
- CMS/marketing/support: `cms_pages` (+versions), blog
  categories/tags/posts, banners; referral codes/referrals,
  membership plans/memberships; notification preferences/deliveries,
  `push_subscriptions`; support categories/tickets/messages/
  attachments.

Phase 11 hot-path indexes: see migration
`2026_12_17_000005_phase11_mfa_and_indexes.php` and `PHASE_11.md`.
