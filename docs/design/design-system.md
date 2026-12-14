# ASK ASTRO — Design System

**Date:** 2026-12-14 · **Phase:** 0 (Architecture & Design) · **Status:** Living document
**Applies to:** Responsive website + installable PWA (Nepal first; English / Nepali / Hindi), future Flutter apps via the same API and token values.

> This document defines the visual language. It does not by itself claim any page is built.
> Implementation status per page lives in [`page-specifications.md`](./page-specifications.md);
> phase scope lives in [`../development/development-roadmap.md`](../development/development-roadmap.md).

---

## 1. Brand identity

ASK ASTRO is a premium Vedic astrology consultation marketplace. The design must feel like a
trusted professional service — closer to a private clinic or a fine jeweller than to a
fortune-telling novelty site.

| Attribute | Expression |
|---|---|
| Premium | Deep midnight surfaces, restrained gold, generous whitespace, serif display headings |
| Trustworthy | Clear pricing, real names/photos/credentials, plain-language policies, no dark patterns |
| Calm | Ivory content surfaces, soft shadows, slow subtle motion, no flashing or auto-playing decoration |
| Professional marketplace | Scannable cards, consistent prices/ratings/presence, predictable navigation |
| Culturally grounded | Devanagari typography treated as first-class, subtle celestial motifs, respectful imagery of puja/ritual |

### Voice
- Warm, knowledgeable, unhurried. Explain astrology terms on first use; never promise outcomes
  ("guaranteed results", "100% accurate" are prohibited in UI copy and astrologer profiles).
- Prices, durations and refund terms are stated before commitment, in the user's language.
- Errors explain what happened and what to do next; they never blame the user.

### Design principles
1. **Elegant, not decorative.** One gold accent per view is usually enough. Decoration never
   competes with price, presence, or the primary action.
2. **Mobile first, truly.** Design at 360px first; desktop adds columns, not new concepts.
3. **One component, everywhere.** If a pattern appears twice it becomes a `ui/` component.
4. **Honest UI.** No fake data, no dead buttons, no placeholder integrations. A feature that is
   not built is not rendered (or is clearly labelled as coming in a named phase in internal docs only).
5. **Accessible by default.** WCAG 2.2 AA is the target, not an afterthought (see §13).

---

## 2. Colour

### 2.1 Core brand colours

| Token | Hex | Role |
|---|---|---|
| Midnight navy | `#11152C` | Primary dark surface, headings on light, hero background |
| Royal purple | `#292448` | Secondary dark surface, gradient partner, admin sidebar |
| Premium gold | `#C49A52` | Accent: hairlines, icons, badges, focus ring, key figures on dark |
| Warm ivory | `#F6F1E8` | Default page background (content surfaces) |
| White | `#FFFFFF` | Cards on ivory, text on dark |

### 2.2 Derived scales (Tailwind 4 `@theme` tokens)

Scales are derived from the core colours so hover/active/disabled states stay in-family.
Token names are `--color-navy-*`, `--color-royal-*`, `--color-gold-*`, `--color-ivory-*`
(see §16 for implementation).

**Navy** — text and dark surfaces
`50 #EEF0F7 · 100 #D8DCEC · 200 #B3BAD6 · 300 #858FB8 · 400 #5A6594 · 500 #3D4670 · 600 #2B3357 · 700 #202643 · 800 #171C36 · 900 #11152C · 950 #0B0E1E`

**Royal** — secondary dark, selected states, gradients
`50 #F0EEF7 · 100 #DED9ED · 200 #BFB4DB · 300 #9C8AC2 · 400 #7A63A6 · 500 #5C4688 · 600 #45336B · 700 #352856 · 800 #292448 · 900 #1E1B38 · 950 #141126`

**Gold** — accent only
`50 #FBF6EC · 100 #F5E9D2 · 200 #EBD5A8 · 300 #DEC07E · 400 #D2AC62 · 500 #C49A52 · 600 #A87F3E · 700 #866330 · 800 #664C26 · 900 #4A371C`

**Ivory** — warm neutrals for light surfaces and borders
`50 #FDFBF7 · 100 #F6F1E8 · 200 #EDE3D3 · 300 #E0D0B8 · 400 #CBB691 · 500 #B0966E`

**Neutral text grey** (derived from navy, for secondary text on light): `#5A5F7A` (≈ navy-400 darkened for contrast).

### 2.3 Semantic colours

| Meaning | Base | Dark text variant (on light) | Light tint (background) | Use |
|---|---|---|---|---|
| Success | `#1E7A4C` | `#17603B` | `#E5F3EB` | Paid, completed, online presence dot |
| Warning | `#B7791F` | `#8A5A12` | `#FBF1DC` | Low balance, busy presence, pending review |
| Danger | `#B3261E` | `#8C1D18` | `#FBE9E7` | Errors, failed payment, destructive actions |
| Info | `#2B5EA7` | `#21497F` | `#E7EFF8` | Notices, scheduled/upcoming |

Semantic colour is never the only signal (§13): pair with an icon and text label.

### 2.4 Surface / text / border roles

| Role | Light (content) | Dark (premium) |
|---|---|---|
| Page background | ivory-100 `#F6F1E8` | navy-900 `#11152C` |
| Card / panel | white | royal-800 `#292448` or navy-800 |
| Raised / hover | ivory-50 | royal-700 |
| Primary text | navy-900 | white |
| Secondary text | `#5A5F7A` | navy-200 `#B3BAD6` |
| Muted / caption | navy-400 (large/decorative only) | navy-300 |
| Border | ivory-200 `#EDE3D3` | white/10 |
| Strong border / divider | ivory-300 | gold-500/40 (hairline accent) |
| Link | royal-600, underline on hover | gold-300 |
| Focus ring | gold-500, 2px, 2px offset | gold-400, 2px, 2px offset |

**Dark premium surfaces** are used for: hero, footer, auth side panel, admin sidebar,
live-streaming room chrome, consultation call chrome, and marketing bands.
**Ivory content surfaces** are used for: listings, dashboards' main area, forms, articles,
checkout — anywhere the user reads, compares, or enters data for more than a moment.
Do not put long-form text or dense tables on dark surfaces.

### 2.5 Usage ratio
Approximately **60% ivory/white, 30% navy/royal, 10% gold** on marketing pages;
**80/15/5** inside dashboards and checkout. If gold exceeds ~10% of a viewport, remove some.

### 2.6 Contrast (computed, WCAG relative luminance)

| Pair | Ratio | Verdict |
|---|---|---|
| Navy-900 on ivory-100 | **15.99 : 1** | AAA — primary body text |
| White on navy-900 | **17.99 : 1** | AAA — body text on dark |
| White on royal-800 | **14.58 : 1** | AAA — body text on royal |
| Ivory-100 on navy-900 | **15.99 : 1** | AAA |
| Royal-800 on ivory-100 | **12.96 : 1** | AAA — headings/links on ivory |
| Gold-500 on navy-900 | **6.93 : 1** | AA (normal text) — gold text/icons allowed on navy |
| Navy-900 on gold-500 | **6.93 : 1** | AA — navy text on gold buttons/badges |
| Secondary grey `#5A5F7A` on ivory-100 | **5.57 : 1** | AA — secondary text |
| Secondary grey `#5A5F7A` on white | **6.26 : 1** | AA |
| Gold-500 on white | **2.60 : 1** | **Fails** — never body text, links, or essential icons on white |
| Gold-500 on ivory-100 | **2.31 : 1** | **Fails** — decorative hairlines/large motifs only |
| White on gold-500 | **2.60 : 1** | **Fails** — never white text on a gold button; use navy text |

**Gold rule:** gold is an accent. On light surfaces it may appear as hairlines, dividers,
large decorative motifs, and filled badges with navy text. Gold *text* on light requires
gold-700 `#866330` or darker and must still pass 4.5:1 — prefer navy/royal text instead.

---

## 3. Typography

### 3.1 Families
| Token | Family | Use |
|---|---|---|
| `--font-display` | **Playfair Display** (500, 600, 700; italic 500 for pull-quotes) | Premium headings, hero, section titles, prices in marketing contexts |
| `--font-sans` | **Inter** (400, 500, 600, 700) | All UI: body, labels, tables, buttons, dashboards |
| (in sans stack) | **Noto Sans Devanagari** (400, 500, 600, 700) | Nepali/Hindi text; automatic fallback per-glyph |

Font loading: self-hosted via `@fontsource` packages (no Google Fonts CDN — privacy, offline
PWA, and Nepal network reliability). `font-display: swap`. Preload only the weights used above
the fold on the homepage; Devanagari subsets load when locale is `ne`/`hi` or content requires it.

Fallback stacks:
```css
--font-display: "Playfair Display", "Noto Serif Devanagari", Georgia, serif;
--font-sans: "Inter", "Noto Sans Devanagari", ui-sans-serif, system-ui, "Segoe UI", Roboto, sans-serif;
```

### 3.2 Scale (mobile → desktop)

| Style | Size / line-height | Weight | Family | Notes |
|---|---|---|---|---|
| Display | 40/44 → 64/68 | 600 | Playfair | Hero only, one per page |
| H1 | 32/38 → 44/50 | 600 | Playfair | Page title |
| H2 | 26/32 → 34/40 | 600 | Playfair | Section heading |
| H3 | 20/26 → 24/30 | 600 | Playfair or Inter 600 | Card group / sub-section |
| H4 | 16/22 → 18/24 | 600 | Inter | Card title, panel title |
| Body large | 17/28 | 400 | Inter | Article, marketing copy |
| Body | 15/24 → 16/26 | 400 | Inter | Default |
| Body small | 14/21 | 400 | Inter | Secondary, table cells |
| Caption | 12.5/18 | 500 | Inter | Meta, timestamps, footnotes |
| Overline | 11.5/16, tracking +0.12em, uppercase | 600 | Inter | Eyebrow labels above headings (gold-700 on light, gold-400 on dark) |
| Button | 15/20 | 600 | Inter | Never Playfair |
| Price | 18–24, tabular numbers | 600–700 | Inter (Playfair in hero/marketing only) | Always `font-variant-numeric: tabular-nums` in tables/wallet |

### 3.3 Rules
- Playfair is for headings and short premium moments. Never for body, forms, tables, buttons,
  error messages, or anything longer than ~2 lines.
- Devanagari (Nepali/Hindi): increase line-height by ~15% vs Latin at the same size
  (e.g. body 16/30), never use letter-spacing or uppercase transforms on Devanagari,
  never italicise Devanagari. Headings in `ne`/`hi` use Noto Sans Devanagari 600
  (Playfair has no Devanagari glyphs — the fallback stack handles this; do not force it).
- Minimum body size 14px; captions 12px floor. No text below 12px anywhere.
- Line length 60–75 characters for articles; left-aligned (no justified text, esp. Devanagari).
- Numbers: Latin digits for money/OTP/phone in all locales unless a locale decision changes
  this; currency formatted server-side (NPR, integer paisa) and rendered as provided.

---

## 4. Spacing, containers, breakpoints

### 4.1 Spacing scale (4px base)
`0, 1(4), 2(8), 3(12), 4(16), 5(20), 6(24), 8(32), 10(40), 12(48), 16(64), 20(80), 24(96)` — Tailwind defaults.
Component padding: cards 20–24px desktop / 16px mobile; page gutters 16px mobile, 24px `sm`, 32px `lg`.
Section vertical rhythm: 48px mobile / 80–96px desktop between marketing sections; 24–32px in dashboards.

### 4.2 Containers
| Container | Max width | Use |
|---|---|---|
| `container-wide` | 1280px | Header, footer, listings, dashboards |
| `container` | 1152px | Marketing sections |
| `container-narrow` | 768px | Articles, policy pages, forms |
| `container-form` | 480px | Auth, checkout steps, OTP |

### 4.3 Breakpoints (Tailwind defaults, mobile-first)
`sm 640 · md 768 · lg 1024 · xl 1280 · 2xl 1536`.
- Base styles target 360×640. Every layout must work at 320px without horizontal scroll.
- Listing grids: 1 col → `sm:` 2 → `lg:` 3 → `xl:` 4 (astrologer cards min ~280px).
- Admin sidebar: hidden off-canvas below `lg`, persistent ≥ `lg` (see page specs).
- Tables below `md`: card-per-row transformation or horizontal scroll with sticky first column —
  never shrink text below 14px to fit.
- **Bottom navigation (mobile):** for logged-in customers a fixed bottom bar (Home, Astrologers,
  Consultations, Wallet, Account) is specified for Phase 2+ when those destinations exist.
  Until then, do not render a bottom bar with dead items. When introduced: 56px + safe-area
  inset, Lucide icon + 11px label, active state gold indicator + navy text, content padded
  `pb-[calc(56px+env(safe-area-inset-bottom))]`.

---

## 5. Radius, borders, shadows, gradients

| Token | Value | Use |
|---|---|---|
| `rounded-sm` | 6px | Inputs, small badges |
| `rounded-md` | 10px | Buttons, inputs (default) |
| `rounded-lg` | 14px | Cards |
| `rounded-xl` | 20px | Hero panels, dialogs, feature cards |
| `rounded-full` | pill | Presence dots, chips, avatar |

Borders: 1px ivory-200 on light, white/10 on dark. Gold hairline: 1px gold-500/60,
used as a divider under section headings (48px wide, not full-bleed) and above footer.

Shadows (soft, navy-tinted, never pure black):
- `shadow-sm`: `0 1px 2px rgb(17 21 44 / .06)` — inputs, table container
- `shadow-md`: `0 4px 16px rgb(17 21 44 / .08)` — cards at rest
- `shadow-lg`: `0 12px 32px rgb(17 21 44 / .14)` — hover lift, dropdowns
- `shadow-xl`: `0 24px 48px rgb(17 21 44 / .20)` — dialogs, sheets
Cards lift on hover only where the whole card is a link (`translateY(-2px)` + shadow-lg, 200ms).

Gradients:
- **Hero / premium:** `linear-gradient(135deg, #11152C 0%, #292448 55%, #352856 100%)`
  (navy → royal), optionally with a radial gold glow at ≤12% opacity in one corner.
- **Gold sheen (sparingly):** `linear-gradient(90deg, #A87F3E, #C49A52, #DEC07E)` for
  hairlines and premium badge fills — never for large backgrounds or text.
- No rainbow, no neon, no animated gradient backgrounds.

---

## 6. Iconography
- **Lucide only** (`lucide-vue-next`), consistent stroke width 1.75–2.
- Sizes: 16px inline/meta, 18–20px buttons/nav, 24px feature/empty states, 32px+ illustration accents.
- Icons inherit `currentColor`; gold icons only on dark surfaces or as large decorative marks.
- Every icon-only button has an `aria-label` (translated) and a ≥44×44px touch target.
- Domain icon mapping (keep consistent): chat `MessageCircle`, audio `Phone`, video `Video`,
  live `Radio`, kundli `ChartWheel`→ fallback `Sparkles` if unavailable, panchang `CalendarDays`,
  muhurat `Clock`, matchmaking `HeartHandshake`, e-Puja `Flame`, shop `ShoppingBag`,
  courses `GraduationCap`, wallet `Wallet`, verified `BadgeCheck`, rating `Star` (filled gold-500 on light is decorative-only beside a numeric rating).

## 7. Imagery & illustration
- Real photography of astrologers (consented, consistent crop, neutral background) — trust is the product.
- No cheesy stock: no crystal balls, purple smoke, pointing-at-stars models, or AI-generated faces.
- Celestial motifs (thin gold line-work: zodiac ring, moon phases, constellation dots) as subtle
  background texture at ≤8% opacity on dark surfaces; never behind body text at readable contrast risk.
- Puja/temple imagery: respectful, documentary style; no deity imagery used as decoration behind prices/CTAs.
- All images: meaningful `alt` (translated where content-bearing), lazy-loaded below fold,
  responsive `srcset`, aspect-ratio reserved to prevent layout shift.

## 8. Motion
- Durations: 120ms micro (hover/press), 200ms standard (dropdowns, cards), 320ms panels/dialogs.
  Easing: `cubic-bezier(0.22, 1, 0.36, 1)` (ease-out) entering; ease-in exiting.
- Page transitions: none by default (Inertia visits are instant-feeling); skeleton shimmer only.
- Presence pulse (online dot) and live badge pulse are the only looping animations.
- `@media (prefers-reduced-motion: reduce)`: disable transforms, pulses, shimmer, smooth scroll.

---

## 9. Component inventory (`resources/js/Components/ui/`)

Implemented in Phase 0 unless marked *specified*. All components: translated strings via props/i18n
(no hardcoded copy), keyboard accessible, focus-visible gold ring, disabled state visibly muted
**and** non-interactive.

### 9.1 `AppButton`
Variants: `primary` (navy-900 bg, white text; on dark surfaces gold-500 bg, navy-900 text),
`secondary` (white bg, navy text, ivory-300 border), `ghost` (transparent, navy/royal text),
`danger` (danger bg, white text), `link` (royal-600, underline on hover).
Sizes: `sm` 36px, `md` 44px (default), `lg` 52px height; horizontal padding 16/20/28.
States: hover (darken one step), active, focus-visible ring, disabled (40% opacity + `aria-disabled`
or `disabled`), loading (spinner `LoaderCircle` + label kept, width locked, `aria-busy`).
Optional leading/trailing Lucide icon. Renders `<button>` or Inertia `<Link>` via `href` prop.
A button that cannot act yet must not be rendered — no disabled "coming soon" buttons in production UI.

### 9.2 `AppCard`
White (or dark variant royal-800), `rounded-lg`, border ivory-200, shadow-md, padding slots:
`header`, default, `footer`. Variants: `default`, `interactive` (whole-card link, hover lift),
`premium` (dark gradient + gold hairline), `flat` (no shadow, for dense dashboard grids).

### 9.3 `AppBadge`
Pill, caption size, semibold. Variants: `gold` (gold-100 bg, gold-800 text), `navy`, `royal`,
`success`, `warning`, `danger`, `info`, `neutral` (ivory-200 bg, navy-700 text), `outline`.
Domain badges:
- **Presence:** online = success dot + "Online"; busy = warning dot + "Busy"; offline = grey dot + "Offline".
  Dot + text always (never dot alone).
- **Verified:** `BadgeCheck` icon + "Verified" in royal/gold; tooltip/aria explains verification meaning.
- **Live:** danger bg, white text, pulsing dot (reduced-motion safe) + viewer count when real.

### 9.4 `SectionHeading`
Overline (optional) + H2 Playfair + gold hairline (48px) + optional description and action link.
Alignments: `left` (default, dashboards/listings), `center` (marketing).

### 9.5 `StatCard`
Label (caption, uppercase), value (24–32px Inter 700, tabular), optional delta (success/danger
with arrow icon + text), optional Lucide icon in gold-100/royal-50 chip. Used in admin/astrologer/
customer dashboards with **real values only** — never render a stat whose data source doesn't exist.

### 9.6 `EmptyState`
Centred: Lucide icon (32px, navy-300) in ivory-100 circle, H4 title, body-small explanation,
optional single primary action (only if the action exists). Examples: no consultations yet,
no search results, offline. Never a bare "No data".

### 9.7 `PageHeader`
Breadcrumb (optional) + H1/H2 + description + actions slot (right on desktop, stacked on mobile).
Used by dashboards and admin pages.

### 9.8 `ConfirmDialog`
Modal (native `<dialog>` semantics or equivalent focus trap): title, consequence description,
cancel (`secondary`) + confirm (`primary` or `danger` for destructive). Destructive confirms name
the object ("Delete product '…'?"). For irreversible financial actions, require typing or an
explicit checkbox only where policy demands it. Esc/backdrop = cancel. Focus returns to trigger.

### 9.9 `DataTable`
Props-driven columns; sticky header (ivory-50 bg), row hover ivory-50, right-aligned numeric
columns with tabular numbers, row actions menu, sortable headers (`aria-sort`), loading skeleton
rows, empty state slot, responsive card mode below `md`. Selection checkboxes only where bulk
actions exist. Server-side pagination/sort/filter via Inertia query params — never fake client data.

### 9.10 `Pagination`
Prev/next + page numbers with ellipsis, "Showing X–Y of Z" (translated, plural-aware),
44px targets on mobile (prev/next + current/total only below `sm`).

### 9.11 `FormField` (+ existing `AuthField`, `LanguageSwitcher`)
Label (14px, 500, required asterisk in danger with sr-only "(required)"), control slot,
hint text (caption, secondary), error text (danger, `role="alert"` / `aria-describedby`,
icon `CircleAlert`). Error summary at top of long forms with anchor links to fields.
- **Input:** 44px height, white bg, ivory-300 border, `rounded-md`, focus: royal-500 border + gold ring;
  error: danger border. Prefix/suffix slots (currency, phone country code, password visibility toggle).
- **Select:** native `<select>` styled to match (better mobile/AT behaviour than custom listboxes);
  custom only where search is required, then full ARIA combobox pattern.
- **Checkbox / radio:** 20px control, 44px label hit area, royal-600 checked, gold focus ring.
- **Textarea:** min 3 rows, character count where a limit exists.
- **Date/time:** native inputs initially; kundli birth date/time fields must accept historical
  dates and clearly label timezone/place inputs (Phase 5).

### 9.12 Specified cards (built in their phases, designed now)
- **AstrologerCard:** photo (4:5 or square), name + verified badge, specialisations (max 3 chips),
  languages, experience, rating (star + number + review count), price/min per mode (chat/audio/video),
  presence badge, primary CTA "Chat"/"Call" only when actually available; whole card links to profile.
- **ServiceCard** (e-Puja / consultation type): image, title, duration, price, what's included (2–3 bullets).
- **ProductCard** (AstroShop): image 1:1, title, price + compare-at price if real, stock state, add-to-cart.
- **CourseCard:** cover 16:9, title, instructor, lessons/duration, level, price, progress bar if enrolled.
All: price from server data, never hardcoded; skeleton version for loading.

### 9.13 Navigation patterns
- **Public header:** navy-900 bar; logo left; links (Astrologers, Horoscope, Kundli, Live, Shop,
  Courses, Blog — only those built); language switcher; Login / Register or account menu;
  mobile hamburger → full-height navy sheet. Sticky, shrinks on scroll (optional, reduced-motion safe).
- **Customer:** public header + account menu; mobile bottom nav when destinations exist (§4.3).
- **Astrologer:** dedicated shell (sidebar ≥ `lg`, top bar + bottom nav on mobile) — see page specs.
- **Admin:** `AdminLayout` — royal/navy sidebar (grouped, permission-filtered) + header with
  global search, language, account menu. Implemented in Phase 0 (see page specs §Admin).
- Active nav item: gold left bar / gold text on dark, royal-50 bg + navy text on light; `aria-current="page"`.

### 9.14 Feedback states
- **Loading:** skeleton blocks matching final layout (ivory-200 shimmer), `aria-busy`; spinners
  only inside buttons / small inline waits. Never a full-page spinner for Inertia visits.
- **Empty:** `EmptyState` (§9.6) with a real next action where one exists.
- **Error:** inline field errors; page-level `EmptyState`-style panel with retry (real retry);
  toast (success/info/danger, auto-dismiss 5s, pause on hover/focus, `role="status"`) for
  completed actions. Toasts never carry the only copy of critical financial information.
- **Offline (PWA):** dedicated offline page (implemented) + inline banner when connectivity drops
  mid-session; queued actions are only promised if actually implemented.

---

## 10. Internationalisation & text rendering
- Locales: `en`, `ne`, `hi`. All UI strings from `lang/{en,ne,hi}/app.php` + `auth.php`, shared
  to Vue via Inertia. **No hardcoded translatable text** in components.
- Layouts must tolerate +35% string expansion (Nepali/Hindi) without truncation of actions;
  buttons wrap or grow, never clip. Test key screens in all three locales.
- No RTL requirement (all three languages are LTR); still use logical CSS properties
  (`ms-`, `me-`, `ps-`, `pe-`, `text-start`) so a future RTL locale is not a rewrite.
- Dates/times/numbers formatted per locale server-side or via `Intl` with the active locale;
  timezone Asia/Kathmandu by default for Nepal, stored/displayed explicitly for consultations.
- Devanagari rendering checks: conjuncts, matras above/below baseline not clipped by
  `line-height` or `overflow:hidden`; inputs need ≥1.6 line-height.

## 11. Accessibility (WCAG 2.2 AA target)
- Contrast per §2.6; text ≥4.5:1 (≥3:1 large), UI components/focus ≥3:1.
- Focus visible everywhere: 2px gold ring + 2px offset, never `outline: none` without replacement.
- Touch targets ≥44×44px (WCAG 2.5.8 AA minimum 24px is a floor, not our standard).
- Semantic landmarks (`header/nav/main/footer`), one H1 per page, heading order without skips.
- Forms: labels programmatically associated, errors announced and linked, autocomplete attributes
  (`name`, `email`, `tel`, `current-password`, …), no placeholder-as-label.
- Colour never alone: presence, status, deltas, and validation all carry icon + text.
- Dialogs trap focus, return focus, labelled by title; menus support arrow keys/Esc.
- Images alt text; decorative motifs `aria-hidden`. Video/live (later phases): captions plan,
  keyboard-operable controls, no autoplay with sound.
- Test: keyboard-only pass + screen reader spot-check (NVDA/VoiceOver) per phase exit criteria.

## 12. Do / Don't
| Do | Don't |
|---|---|
| Gold hairlines and accents on navy | Gold body text on white/ivory |
| Ivory surfaces for reading and forms | Long text or tables on dark gradients |
| Real photos, real prices, real presence | Stock mysticism, fake ratings, fake "online" |
| Playfair headings, Inter UI | Playfair buttons, tables, or paragraphs |
| One primary action per view | Competing CTAs, dead/disabled teaser buttons |
| Subtle celestial line-work ≤8% opacity | Zodiac clip-art, glitter, animated stars |
| 44px targets, visible gold focus | Hover-only actions, focus outline removal |
| Translate everything, test Devanagari | Hardcoded English strings, clipped matras |

## 13. Token implementation reference
Tailwind CSS 4, CSS-first configuration in `resources/css/app.css`:

```css
@import "tailwindcss";
/* @fontsource imports: Playfair Display, Inter, Noto Sans Devanagari */

@theme {
  --font-display: "Playfair Display", "Noto Serif Devanagari", Georgia, serif;
  --font-sans: "Inter", "Noto Sans Devanagari", ui-sans-serif, system-ui, sans-serif;

  --color-navy-50: #EEF0F7;  /* …through… */  --color-navy-900: #11152C; --color-navy-950: #0B0E1E;
  --color-royal-50: #F0EEF7; /* …through… */  --color-royal-800: #292448; --color-royal-950: #141126;
  --color-gold-50: #FBF6EC;  /* …through… */  --color-gold-500: #C49A52;  --color-gold-900: #4A371C;
  --color-ivory-50: #FDFBF7; /* …through… */  --color-ivory-100: #F6F1E8; --color-ivory-500: #B0966E;
  --color-success-*: …; --color-warning-*: …; --color-danger-*: …; --color-info-*: …;
}
```
Usage: `bg-navy-900 text-white`, `bg-ivory-100 text-navy-900`, `font-display`, `ring-gold-500`.
Components in `resources/js/Components/ui/` consume tokens only — no raw hex in Vue files
(except documented gradient stops). The same token values are the source for the future
Flutter theme; changing a token here requires updating both.
