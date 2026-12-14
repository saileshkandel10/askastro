# ASK ASTRO — Page Specifications

**Date:** 2026-12-14 · **Phase:** 0 (Architecture & Design) · Companion: [`design-system.md`](./design-system.md)

## How to read this document

- **Status** is honest and binding: **Implemented** = built and working end-to-end now;
  **Specified-only** = designed here, **not built**, must not be linked/rendered in production UI
  until its phase ships it. No fake integrations, no dead buttons, no fake data anywhere.
- Routes are *proposed* unless marked implemented. All routes are locale-aware via the existing
  i18n mechanism (en/ne/hi strings from `lang/{en,ne,hi}/`, shared to Vue via Inertia).
- Common rules for every page: mobile-first (360px base), WCAG 2.2 AA, gold focus ring,
  44px targets, skeleton loading (not full-page spinners), `EmptyState` for empty,
  inline + summary form errors, offline page/banner from the PWA shell, no hardcoded copy.
- Money is always server-calculated (integer paisa, NPR for Nepal) and rendered as provided;
  the frontend never computes prices, balances, or payment status.

### Status summary

| Area | Status |
|---|---|
| Home, Login, Register, Offline | **Implemented** (Phase 1, restyled Phase 0) |
| Customer dashboard `/dashboard` | **Implemented** (Phase 0, real account data) |
| Astrologer dashboard `/astrologer/dashboard` | **Implemented shell** (Phase 0, role-gated, honest onboarding-pending state) |
| Admin `/admin`, Configuration centre `/admin/settings` | **Implemented** (Phase 0, real counts/search/audit) |
| Everything else below | **Specified-only**, phase noted per page |

---

# Part A — Public pages

## A1. Homepage — `/` · **Implemented (restyled Phase 0)**
- **Purpose/audience:** Explain ASK ASTRO, build trust, route visitors to what actually exists
  today (register/login, dashboards). Later phases add astrologer discovery as primary CTA.
- **Layout:** Mobile single column; desktop wide container. Dark navy→royal hero, ivory content below.
- **Sections:** Public header; hero (Playfair display heading, sub-copy, primary CTA to Register,
  secondary to Login, subtle celestial motif); trust strip (languages, Nepal-first, secure account —
  only claims true today); "How it works" (3 steps, generic to the platform model);
  services overview cards **only for built capabilities** (future services appear when their phase ships,
  not as dead cards); language switcher; footer with only live links.
- **Primary actions:** Register, Login, switch language. No "Chat now"/"Book" until Phases 2/4.
- **States:** Static content; offline served by PWA offline page.
- **Data/API:** Inertia shared props (auth, locale, translations, site settings). No fake stats/testimonials.
- **i18n/SEO:** Full en/ne/hi; `<title>`/meta description per locale, OG tags, canonical, hreflang
  (en/ne/hi), Organization JSON-LD. H1 once.

## A2. Astrologer listing — `/astrologers` · Specified-only (Phase 2)
- **Purpose/audience:** Public discovery/comparison; primary marketplace entry.
- **Layout:** Mobile: search + filter button opening a bottom sheet, 1-col cards, sticky sort bar.
  Desktop: left filter rail (280px) + 3-col card grid, toolbar with result count + sort.
- **Sections/components:** `PageHeader`, search input, filters (specialisation, language, mode
  chat/audio/video, price range, rating, online-now toggle, experience), sort (recommended,
  rating, price ↑/↓, experience), `AstrologerCard` grid, `Pagination`.
- **Primary actions:** Open profile; filter/sort/search (URL query state, shareable); favourite
  (logged-in only, Phase 2 if built — otherwise omit).
- **States:** Skeleton cards; empty = `EmptyState` + "Clear filters" (real); error = retry panel.
- **Data/API:** `GET /api/v1/astrologers` (paginated, filterable) + Inertia equivalent; presence
  from Reverb channel; prices per mode from server.
- **i18n/SEO:** Filter labels translated; indexable with canonical + hreflang; noindex on deep filter combos.

## A3. Astrologer details — `/astrologers/{slug}` · Specified-only (Phase 2; booking actions Phase 4)
- **Purpose/audience:** Evaluate one astrologer; convert to consultation when Phase 4 exists.
- **Layout:** Mobile: photo header, sticky bottom action bar (price + CTA). Desktop: 2-col —
  main content + sticky booking card (320px).
- **Sections:** Photo, name, verified badge, presence, rating summary, specialisations, languages,
  experience, about (rich text, moderated), services/prices per mode, availability (Phase 4),
  reviews list (real, paginated, Phase 4 data), similar astrologers.
- **Primary actions:** Phase 2: none beyond navigation/favourite if built — **no dead "Chat now"**.
  Phase 4: Start chat / audio / video (wallet balance check server-side), book slot if scheduling built.
- **States:** Offline astrologer → CTA replaced by honest "Currently offline" + notify option only if built.
- **Data/API:** `GET /api/v1/astrologers/{slug}`, reviews endpoint, presence channel.
- **i18n/SEO:** Profile content per locale where provided (fallback labelled); Person/ProfilePage
  JSON-LD, OG image = astrologer photo.

## A4. Chat consultation — `/consultations/{id}/chat` · Specified-only (Phase 4)
- **Purpose/audience:** Paid per-minute text consultation; customer + astrologer (role-gated, participant-only).
- **Layout:** Mobile full-screen chat; desktop chat column + side panel (astrologer card, timer,
  balance, kundli summary if shared). Header: presence, elapsed timer, remaining balance (server-driven).
- **Sections/components:** Message list (text; image/file only if moderation/storage decided),
  composer, typing indicator, system messages (started, low-balance warning, ended), end-session
  `ConfirmDialog`, post-session rating + review prompt, receipt summary.
- **Primary actions:** Send message, end session, recharge (link to wallet when low), rate.
- **States:** Connecting/reconnecting banner (Reverb), astrologer left, insufficient balance →
  grace-period warning then auto-end per policy; offline → messages queued only if truly implemented.
- **Data/API:** Reverb private channels, server-side billing ticks + immutable ledger, message
  persistence, `POST /api/v1/consultations…`. Timer displayed from server timestamps, never client-trusted.
- **i18n:** System messages translated; user content untouched. No SEO (noindex, auth).

## A5. Audio / video consultation — `/consultations/{id}/call` · Specified-only (Phase 4)
- **Purpose/audience:** Paid per-minute voice/video; participant-only.
- **Layout:** Dark premium chrome; video full-bleed with self-view PiP (draggable on desktop,
  fixed corner mobile); audio mode = avatar + waveform-less calm screen. Controls bar: mute,
  camera, speaker, chat toggle (if in-call chat built), end call (danger).
- **Sections:** Pre-join check (camera/mic permission, device pickers, price/min + balance),
  in-call timer/balance, connection quality indicator, post-call summary + rating.
- **Primary actions:** Join, mute/camera toggles, end call.
- **States:** Permission denied (guidance per browser), peer reconnecting, low balance warning,
  call failed → no charge beyond connected time per policy, support link.
- **Data/API:** Provider SDK (Agora/Daily/LiveKit — decision pending, roadmap §decisions),
  server-issued tokens, billing/ledger as A4, recording only with explicit consent + policy.
- **i18n:** Controls labelled + aria; captions plan required before launch of video. No SEO.

## A6. Daily horoscope — `/horoscope` and `/horoscope/{sign}` · Specified-only (Phase 5)
- **Purpose/audience:** Free public content; acquisition + daily habit.
- **Layout:** Sign picker grid (12 signs, glyph + name + dates); article column (narrow container).
- **Sections:** Today/tomorrow/weekly tabs (only ranges actually generated), love/career/health/money
  sub-sections if content model supports them, lucky number/colour only if part of the content source,
  CTA to astrologers (when Phase 2 live).
- **States:** Content not yet published → honest empty, never recycled fake text.
- **Data/API:** CMS/admin-authored or generated content with source + review workflow; cached.
- **i18n/SEO:** Fully localised sign names/content; indexable, Article JSON-LD, hreflang.

## A7. Kundli (birth chart) — `/kundli` (+ result `/kundli/{id}`) · Specified-only (Phase 5)
- **Purpose/audience:** Free/paid Vedic birth chart; public form, saved charts for logged-in users.
- **Layout:** Mobile stacked form → chart; desktop form left, chart right.
- **Sections:** Birth details form (name, date, time with "time unknown" option, birth place with
  geocoded timezone), chart diagram (North/South Indian style toggle if engine supports both),
  planetary positions table, dasha summary, interpretation sections, save/share/download PDF
  (only if generated server-side), CTA to consultation.
- **States:** Validation (impossible dates, missing place), calculation failure retry,
  approximate-time disclaimer when time unknown.
- **Data/API:** Calculation engine decision pending (library vs API, ayanamsa — roadmap);
  `POST /api/v1/kundli`; birth data is sensitive — privacy notice, delete-my-chart control.
- **i18n/SEO:** Planet/house terms translated with Sanskrit term retained; landing indexable,
  personal result pages noindex + unguessable ids.

## A8. Matchmaking (Kundli Milan) — `/matchmaking` · Specified-only (Phase 5)
- **Purpose/audience:** Compatibility report for two birth charts (Ashtakoota/Guna Milan).
- **Layout:** Two-person form (side-by-side desktop, stacked mobile with person tabs), score
  visual (36-point), koota breakdown table, dosha notes (Manglik etc. with careful, non-alarmist copy),
  detailed report (paid unlock only if pricing decided), CTA to astrologer.
- **States/data/i18n/SEO:** As A7; results noindex; copy reviewed to avoid deterministic claims.

## A9. Panchang — `/panchang` · Specified-only (Phase 5)
- **Purpose/audience:** Daily Vedic calendar (tithi, nakshatra, yoga, karana, sunrise/sunset,
  Rahu Kaal etc.) for a chosen date + location (default Kathmandu).
- **Layout:** Date/location picker, summary cards (`StatCard`-style), timeline of auspicious/
  inauspicious periods, month view toggle if built.
- **Data/API:** Same calculation source as A7; location → timezone/lat-long server-side; cached per day.
- **i18n/SEO:** Terms translated; indexable daily page with date in title; Nepali calendar (BS)
  display alongside AD where relevant — conversion source must be verified, not hand-rolled.

## A10. Muhurat — `/muhurat` · Specified-only (Phase 5)
- **Purpose/audience:** Auspicious timings by activity (marriage, griha pravesh, business start, etc.).
- **Layout:** Activity picker, month/range filter, list of muhurat windows with quality notes,
  detail expansion, CTA to book e-Puja/consultation when those exist.
- **Data/API:** Calculation source as A7/A9; activity rules documented and reviewable by an astrologer.
- **i18n/SEO:** Indexable per activity; no guaranteed-outcome language.

## A11. AI Astro — `/ai-astro` · Specified-only (Phase 5)
- **Purpose/audience:** AI chat for general astrology questions; logged-in (quota/billing per pricing decision).
- **Layout:** Chat UI reusing A4 patterns, clearly branded "AI" (never impersonating a human astrologer),
  suggested prompts, optional birth-details context form, disclaimer banner, escalation CTA to human astrologer.
- **States:** Quota exhausted → honest message + options; provider error → retry, no charge for failed generations.
- **Data/API:** AI provider decision pending; server-side keys, prompt guardrails (no medical/financial/
  deterministic predictions, crisis-safe responses), conversation storage + delete control, cost tracking.
- **i18n:** Must answer in user's language (en/ne/hi quality verified before launch). No SEO for chat;
  landing section indexable.

## A12. Live streaming — list `/live`, room `/live/{id}` · Specified-only (Phase 6)
- **Purpose/audience:** Public astrologer live sessions; gifts/paid entry only if policy + payments support them.
- **Layout:** List: live-now cards (thumbnail, LIVE badge, viewer count real, astrologer) + upcoming
  schedule. Room: dark chrome, video main, chat column (desktop) / overlay sheet (mobile),
  astrologer card, follow/notify if built.
- **States:** Stream ended → recording only if actually stored + consented; chat moderation
  (slow mode, block/report), reconnecting.
- **Data/API:** Same provider decision as A5 (live mode), Reverb chat, viewer counts from provider/server.
- **i18n/SEO:** List indexable; rooms noindex while live.

## A13. e-Puja — catalogue `/e-puja`, detail/booking `/e-puja/{slug}` · Specified-only (Phase 6)
- **Purpose/audience:** Book puja services performed by priests/astrologers, with sankalp details.
- **Layout:** Catalogue grid (`ServiceCard`: image, duration, price, deity/occasion tags, filters).
  Detail: description, what's included, priest, duration, required details form (names, gotra optional,
  occasion, preferred date/muhurat link), price summary, booking CTA.
- **Primary actions:** Book + pay (wallet/gateway, Phase 3 dependency), reschedule/cancel per policy.
- **States:** Date unavailable, booking pending confirmation, completed → prasad/recording delivery
  only as actually offered.
- **Data/API:** Services, slots/capacity, orders, payments, notifications.
- **i18n/SEO:** Catalogue/detail indexable; respectful imagery per design system §7.

## A14. AstroShop — catalogue `/shop`, product `/shop/{slug}`, cart `/shop/cart`, checkout `/shop/checkout` · Specified-only (Phase 6)
- **Purpose/audience:** Physical/digital products (gemstones, rudraksha, yantras, books…).
- **Layout:** Catalogue: filter rail/sheet + `ProductCard` grid (category, price, availability).
  Product: gallery, price, variants, stock, delivery estimate (real zones), authenticity notes,
  reviews if built. Cart: line items, quantity, server-recalculated totals. Checkout: address,
  delivery method, payment (wallet/gateway), order summary, place order.
- **States:** Out of stock (no fake "notify me" unless built), cart empty, payment failure with
  order preserved, address validation (Nepal provinces/districts).
- **Data/API:** Products/inventory/orders server-side; prices never trusted from client; order
  tracking page in customer dashboard.
- **i18n/SEO:** Product JSON-LD, indexable catalogue/product; cart/checkout noindex.
  Gemstone/health claims must comply with advertising policy — no guaranteed effects.

## A15. Courses — catalogue `/courses`, detail `/courses/{slug}`, lesson player `/courses/{slug}/lessons/{id}` · Specified-only (Phase 6)
- **Purpose/audience:** Astrology learning; free/paid enrolment.
- **Layout:** Catalogue `CourseCard` grid (level, language, price). Detail: syllabus accordion,
  instructor, outcomes, enrol CTA. Player: video/content main, lesson list rail, progress,
  mark-complete, notes/downloads only if built, certificate only if genuinely issued.
- **States:** Not enrolled → locked lessons preview only as configured; progress resume; video errors.
- **Data/API:** Courses/lessons/enrolments/progress; video hosting decision (storage/CDN, roadmap).
- **i18n/SEO:** Course JSON-LD; lesson pages noindex unless free preview.

## A16. Blog — list `/blog`, article `/blog/{slug}` · Specified-only (Phase 6)
- **Layout:** Featured + card grid, category filter, search if built. Article: narrow container,
  Playfair H1, author, date, hero image, body typography (body-large), related articles, CTA band.
- **Data/API:** CMS in admin (Phase 6/7), per-locale content, draft/review workflow.
- **i18n/SEO:** Article JSON-LD, OG, hreflang, sitemap inclusion.

## A17. Static & policy pages · Specified-only (content Phase 2, legal finalisation before payments/launch)
Routes: `/about`, `/contact`, `/terms`, `/privacy`, `/refund-policy`, `/consultation-policy`
(+ `/faq` if content exists). Narrow container, `PageHeader`, last-updated date, table of contents
for long policies. Contact: real form (stored + emailed, spam protection) and/or real contact
details from settings — never a form that goes nowhere. Policies must match actual billing/refund
behaviour before Phase 3/4 launch; indexable except where legal advises otherwise.

## A18. Auth — `/login`, `/register` · **Implemented (restyled Phase 0)**
- Email/password (Sanctum), `AuthField`, validation + error summary, language switcher,
  dark premium side panel on desktop / stacked mobile, redirect by role after login
  (customer → `/dashboard`, astrologer → `/astrologer/dashboard`, admin roles → `/admin`).
- OTP/social login: **not built** — not rendered until SMS/email provider decision + phase.
- No SEO (noindex). Password reset only when email provider is configured end-to-end.

## A19. Offline — `/offline` · **Implemented**
PWA offline fallback: brand, explanation in active locale, retry/reload action, cached-page note.
No links to uncached dynamic actions.

---

# Part B — Dashboards

## B1. Customer dashboard — `/dashboard` · **Implemented (Phase 0 scope)**
- **Audience:** `customer` role (authenticated). Others redirected to their own dashboard.
- **Layout:** Public header + account area; content in wide container; cards grid
  (1 col mobile → 2–3 desktop). Mobile bottom nav arrives with Phase 2 destinations.
- **Implemented now (real data only):** Greeting with account name, account summary card
  (name, email, role, member since, locale), language switcher, logout. Nothing else is rendered
  until its data exists.
- **Future widgets (each ships with its phase, never as placeholders):**
  wallet balance + recharge (Phase 3), upcoming/recent consultations + history/receipts (Phase 4),
  saved kundlis/reports (Phase 5), orders (Phase 6), enrolled courses + progress (Phase 6),
  favourites (Phase 2), notifications, profile/settings (name, phone, birth details, password,
  notification prefs, delete account).
- **Navigation (target):** Overview, Consultations, Wallet, My Kundli, Orders, Courses,
  Favourites, Notifications, Settings — items appear only when built; permission = own data only.
- **States:** Empty widgets use `EmptyState` with real next action (e.g. "Browse astrologers"
  once Phase 2 exists). No SEO.

## B2. Astrologer dashboard — `/astrologer/dashboard` · **Implemented shell (Phase 0)**
- **Audience:** `astrologer` role only (role-gated; others 403/redirect).
- **Layout:** Dedicated shell: sidebar ≥ `lg` (royal/navy), top bar + compact nav on mobile.
- **Implemented now:** Honest **onboarding-pending** state — explains profile verification is
  not yet open/complete, shows account identity, language, logout. **No fake earnings, ratings,
  or consultation counts.**
- **Future (by phase):** Profile editor + KYC documents (Phase 2), presence toggle online/busy/
  offline + pricing per mode (Phases 2/4), incoming consultation requests + chat/call entry
  (Phase 4), earnings ledger + payout requests (Phases 3/4, server-calculated, commission shown),
  reviews, schedule/availability, live sessions (Phase 6), courses taught (Phase 6).
- **Navigation (target):** Overview, Consultations, Earnings, Profile, Availability, Reviews,
  Live, Settings — permission-filtered, added as built.
- **States:** Pending/rejected verification states with reason + resubmit when Phase 2 workflow exists.

## B3. Admin dashboard — `/admin` · **Implemented (Phase 0 scope)**
- **Audience:** `super_admin`, `admin` (full); `support_agent`/`finance_manager` see only permitted areas
  as those areas are built (matrix in Part C).
- **Layout:** `AdminLayout` — sidebar + header (Part C), ivory content area, `PageHeader`,
  stat grid, recent-activity panel.
- **Implemented now (real data):** Counts of users by role, settings count, audit entries count
  (`StatCard`), recent audit activity list, global search over **users + settings** (real results,
  keyboard accessible), link to configuration centre.
- **Future widgets:** Revenue/commission (Phase 3+), consultation volume (Phase 4), pending
  astrologer approvals (Phase 2), pending payouts/refunds (Phase 3/4), orders (Phase 6) —
  each only with its real data source.

---

# Part C — Admin UI architecture

## C1. Shell
- **Sidebar (≥ `lg` persistent, < `lg` off-canvas drawer with backdrop):** navy-900/royal gradient,
  logo, grouped nav, user chip + logout at bottom. Collapsible to icon rail on desktop (optional).
- **Header:** page context/breadcrumb, **global search**, language switcher, account menu.
  Sticky; content scrolls beneath.
- **Content:** ivory-100 background, wide container, `PageHeader` + cards/tables per design system.

## C2. Sidebar structure (grouped, permission-based)
Items render **only** if the role has permission **and** the module is built.

| Group | Items (phase) |
|---|---|
| Overview | Dashboard ✅, Global search ✅ (header) |
| People | Users (P2), Astrologers + approvals/KYC (P2), Customers (P2), Support tickets (P7) |
| Marketplace | Consultations (P4), Live sessions (P6), e-Puja (P6), AstroShop products/orders (P6), Courses (P6), Blog/content (P6) |
| Finance | Wallet/ledger (P3), Payments (P3), Payouts (P3/4), Refunds (P3), Commissions (P3) |
| Platform | Configuration centre `/admin/settings` ✅, Audit log (view P2, data ✅ now), Roles & permissions (P7), Notifications/templates (P7) |

## C3. Global search
- **Implemented:** searches users (name/email/role) and settings (key/label); grouped results,
  keyboard navigation, Enter opens, Esc closes, empty state honest.
- **Future entities** added per phase: astrologers, consultations, orders, products, courses,
  transactions — each result shows type badge + key identifier; search respects permissions
  (finance results hidden from support, etc.). Engine: DB queries first; Meilisearch only if
  scale demands it (roadmap decision).

## C4. Dashboard cards
`StatCard` grid (2 cols mobile, 4 desktop), real values, delta only with a real comparison
period, click-through only to built pages. Charts (later phases) use navy/royal/gold series,
labelled axes, data-table alternative for accessibility; no chart without real data.

## C5. Tables pattern
`DataTable` + filter bar (search input, select filters, date range where relevant, clear-all),
server-side sort/filter/pagination via query params (shareable URLs), `Pagination` with totals,
row actions (view/edit/…), bulk actions only where implemented, export only if generated
server-side and permission-gated. Mobile: card-per-row. Every list page: loading skeleton,
empty `EmptyState`, error retry.

## C6. Forms pattern
`FormField` everywhere; sections in `AppCard`s; sticky save bar on long forms (mobile);
server validation errors mapped to fields + summary; success toast + audit entry;
optimistic UI **never** for financial/settings changes — wait for server confirmation.
Settings forms show current value, type-appropriate control, and last-changed-by/at where audited.

## C7. Confirmation dialogs
`ConfirmDialog` for destructive/irreversible actions (delete, refund, payout approval,
role change, settings with platform-wide effect). Names the object and consequence;
danger variant for destructive; financial confirms show amount + recipient from server data.

## C8. Detail views
Header (title, status badge, key actions), tabbed or sectioned cards (overview, related records,
audit history), related tables reuse C5 pattern. Deep-linkable URLs (`/admin/users/{id}` etc.).

## C9. Configuration centre — `/admin/settings` · **Implemented**
- Database-driven platform settings grouped (general, localisation, and later: payments,
  commissions, consultation, notifications…) — groups appear as their settings exist.
- Each setting: label + description (translated), typed control, validation, save per group,
  audit-logged change (who/when/old/new). Secrets (gateway/API keys) are **never** shown in
  plain text in the UI; they live server-side (env/vault) with only non-secret config in settings.
- Permission: `super_admin`/`admin` edit; other roles no access unless explicitly granted.

## C10. Permission matrix (admin areas)

| Area | super_admin | admin | support_agent | finance_manager | astrologer/customer |
|---|---|---|---|---|---|
| Dashboard (own scope) | ✅ | ✅ | ◐ support widgets | ◐ finance widgets | — (own dashboards) |
| Users / roles | ✅ | ✅ (not super_admin) | view (limited) | — | — |
| Astrologer approvals/KYC | ✅ | ✅ | view | — | — |
| Consultations | ✅ | ✅ | view + assist | view amounts | own only |
| Wallet/ledger/payments | ✅ | view/act per policy | — | ✅ | own only |
| Payouts/refunds | ✅ | approve per policy | — | ✅ | own requests |
| Shop/orders/courses/blog | ✅ | ✅ | view orders | view amounts | own only |
| Configuration centre | ✅ | ✅ | — | — | — |
| Audit log | ✅ | ✅ | — | finance entries | — |

✅ full · ◐ scoped · — no access. Enforced server-side (policies/gates) on every route and API
endpoint; hiding nav items is UX, not security. Matrix is finalised per module in its phase
with Pest authorization tests.

---

## Cross-page requirements
- **SEO (public only):** per-locale title/meta, canonical, hreflang en/ne/hi, OG/Twitter cards,
  sitemap + robots, structured data as noted; auth/dashboard/admin/checkout/results = noindex.
- **PWA:** installable, offline page, cached shell/static assets; dynamic/financial data never
  served stale from cache.
- **Performance:** LCP image prioritised, lazy below-fold, font subsetting, route-level code
  splitting; target mid-range Android on Nepali mobile networks.
- **Analytics:** only with privacy policy + consent decision; no third-party trackers by default.
