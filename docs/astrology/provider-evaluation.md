# ASK ASTRO — Vedic Astrology Calculation Provider Evaluation (Phase 5)

**Date:** 14 December 2026 · **Scope:** Nepal-first marketplace (English / Nepali / Hindi),
Laravel 13, closed-source commercial SaaS.
**Method:** Vendor pricing/documentation pages were read directly where accessible;
where a vendor page is JavaScript-rendered and its figures could not be extracted,
figures are attributed to dated third-party checks of that vendor's own page and
flagged as such. Several comparison pages in this market are published by competing
vendors; they are used only for figures they attribute to the vendor's own site, and
are labelled. **No price in this document should be treated as a quote — confirm at
checkout before purchasing.** Anything not verified is stated explicitly.

---

## 1. Executive summary and recommendation

**Recommendation: buy credentials for VedicAstroAPI first** — start with its 14-day
free trial (no card), validate Nepali output quality and endpoint coverage against
our built-in engine, then subscribe to the smallest **Vedic Complete** tier if the
trial passes.

Why this one, for ASK ASTRO specifically:

1. **It is the only evaluated provider that lists Nepali (`ne`) output.** Its pricing
   page lists 21 languages including नेपाली, हिन्दी and English [1], and its
   WordPress plugin listing enumerates the same set including `ne (Nepali)`,
   `hi (Hindi)` [2]. Prokerala's Vedic languages are en/hi/ta/ml/te [3];
   AstrologyAPI.com's documented response languages are en/hi/ma/bn/ta/te/ml/kn [4];
   FreeAstrologyAPI claims "20+ languages" but Nepali support could **not be
   verified** from its public pages [5]. For a Nepal-first product, this is decisive.
2. **Flat per-call pricing** (one call = one unit) instead of per-endpoint credits.
   Prokerala meters 10–20,000 credits per call and doubles the cost for non-English
   responses [3], which makes Hindi/Nepali usage and cost forecasting painful.
   AstrologyAPI.com's per-endpoint credit costs are not published on its pricing
   page, so per-chart cost cannot be computed in advance [6][7].
3. **Coverage matches Phase 5 needs in one plan:** kundli/charts, divisional charts,
   multi-level dasha (Mahadasha/Antardasha/Paryantar, Char, Yogini), panchang,
   choghadiya/hora muhurat timings, ashtakavarga, doshas, predictions/horoscope,
   and PDF reports [2]. The "Vedic Complete" tier is reported to include all 100+
   APIs, versus 20+ on "Vedic Limited" [8][9] — buy Complete, not Limited, so
   matchmaking/muhurat endpoints are not paywalled behind a plan change mid-build.
4. **Generous published rate limits** (20 req/s on base plans, up to 500 req/s on
   the highest) [10], well above Nepal-MVP traffic.

Caveats: VedicAstroAPI does not document a per-request ayanamsa parameter (sample
responses show Lahiri) [11], publishes no OpenAPI spec (Postman collection only)
[10][11], and its exact current tier prices could not be extracted from its own
JS-rendered pricing page during this review — the rupee figures below come from
dated third-party readings of that page (Oct–Nov 2026) and must be re-confirmed
at purchase [8][9][11].

**Swiss Ephemeris is not recommended as the Phase 5 path.** It is a library, not a
Vedic API: it gives planetary positions only (no dasha, panchang, matchmaking,
horoscope, or language output — all of that would still be ours to build), and its
free licence is AGPL-3.0, which is incompatible with a closed-source SaaS unless we
buy Astrodienst's Professional License (CHF 700, 6-year term per the September 2026
contract edition) [12]. See §5. It remains a legitimate *future* option if we ever
want sub-arcsecond positions in-house and are willing to sign the contract.

### Chosen platform architecture (applies regardless of provider)

- The **built-in PHP astronomical engine is the default provider**: real
  calculations, arcminute-class accuracy, no per-call cost, no external dependency,
  works offline/in the Vercel preview, and is the fallback that keeps Phase 5
  features alive if a vendor is down, rate-limited, or not yet purchased.
- Any external API is an **optional adapter behind the same provider interface**
  (selected by database-driven platform configuration, credentials server-side
  only, feature-flagged), used to enrich/validate — e.g. Nepali-language report
  text, PDF reports, or cross-checking positions — never as a hard dependency.
- **Never fabricate data on provider failure.** If the external provider errors,
  times out, or is unconfigured, the adapter returns a typed failure; the platform
  either falls back to the built-in engine (and records which provider produced
  the result) or surfaces an honest error/unavailable state. No simulated
  positions, dashas, scores, or horoscopes, consistent with the platform rule
  against fake integrations.
- Provider responses that are stored (e.g. a saved kundli) must record provider,
  ayanamsa, and calculation timestamp for auditability, subject to the vendor's
  terms on caching/storage (to be confirmed — see §6).

---

## 2. Comparison table

Prices are as published/observed Oct–Dec 2026; see per-provider notes for sourcing
and confidence. "Not verified" means it could not be confirmed from public pages
during this review.

| Criterion | Prokerala | AstrologyAPI.com | **VedicAstroAPI** | FreeAstrologyAPI | Swiss Ephemeris |
|---|---|---|---|---|---|
| Type | Hosted REST API | Hosted REST API | Hosted REST API | Hosted REST API | C library (self-host) |
| Kundli / charts | Yes (basic/advanced) [3] | Yes [6] | Yes, incl. divisional + SVG chart images [2] | Yes, D1–D60 chart info + SVG [5] | Positions/houses only; charts are DIY |
| Dasha | Yes, 200 credits/call [3] | Yes (in Vedic suite) [6] | Yes, multi-level + Char/Yogini [2] | Vimshottari maha/antar [5] | No — DIY |
| Ashtakoota matchmaking | Yes, 50/200 credits [3] | Yes, ashtakoota + manglik/rajju/vedha report [13] | Matching reported in catalogue; endpoint detail to confirm in trial [8] | Ashtakoot Score endpoint only [5] | No — DIY |
| Panchang | Yes, 10/100 credits [3] | Yes [6] | Yes, incl. choghadiya/hora [2] | Yes, detailed timings; complete panchang on paid tier [5] | No — DIY (rise/set primitives exist) |
| Muhurat | Auspicious/inauspicious periods [3] | Muhurta in Vedic suite [6] | Choghadiya/hora muhurat timings [2]; dedicated muhurat-finder not verified | Abhijit/Brahma/Rahu etc. timings [5]; finder not verified | No — DIY |
| Horoscope | Daily etc., ~250 credits [3] | Daily–yearly feeds, separate suite from ₹3,500/mo [6] | Daily/weekly/yearly predictions [2] | Not verified as a feed product | No |
| Ayanamsa | Per-request: 1=Lahiri, 3=Raman, 5=KP [14] | Fixed per endpoint; separate endpoint returns 6 values (Lahiri, KP, Yukteshwar, Raman, JN Bhasin, Fagan-Bradley) [15] | Not a documented parameter; samples show Lahiri [11] | Per-request `config.ayanamsha`: tropical/sayana/lahiri [16][17] | Full sidereal-mode set incl. Lahiri, Raman, KP, Fagan-Bradley [18] |
| Languages en/ne/hi | en + hi (no ne); non-English = 2× credits [3] | en + hi (no ne found) [4] | **en + hi + ne** (21 total) [1][2] | en + others claimed; **ne not verified** [5] | None (numbers only) |
| Auth / style | OAuth2 client-credentials, 1-hour bearer token, GET + query params [14] | Basic Auth (user ID + API key); `x-astrologyapi-key` token on newer suites; POST JSON [4][19] | API key as request parameter; GET JSON/PDF; Postman docs, no OpenAPI [10][11] | API key, POST JSON; Postman docs, no OpenAPI found [17] | Native C / bindings; PHP integration is DIY |
| Pricing model | Credits, varies 10–20,000/call, 2× non-English [3] | Credit wallet + optional suites; per-endpoint cost not on pricing page [6] | Flat calls/month by tier [8][9] | Flat requests by tier [5][20] | Free (AGPL) or CHF 700 / 6 yrs [12] |
| Entry paid price | Ruby $19/mo (100k credits); ₹999/mo in India [21] | Indian suite from ₹1,500/mo (~$29) [6] | Vedic Limited ₹1,499/mo, 30k calls; Complete from ₹2,499/mo, 75k calls [8][9] | Vedic Mercury ₹1,000/mo, 50k req (also quoted $15/mo) [20][22] | CHF 700 one-off per 6-year term [12] |
| Free tier | 5,000 credits/mo, 5 req/min [21] | 150 credits on signup [6] | 14-day trial, no card [8][11] | 500 req/day, 1 req/s [20][22] | AGPL edition free |
| Rate limits | 5 / 60 / 120 / 300 req/min by plan [21] | Not published (trial ~100 calls/day reported) [23] | 20–500 req/s by plan [10] | 1 / 10 / 100 / 1,000 req/s by plan [22] | None (local) |
| SLA / data residency | Not verified | Not verified | Not verified | Not verified | N/A (runs on our servers) |

---

## 3. Per-provider evaluation

### 3.1 Prokerala Astrology API

- **Licensing:** Commercial hosted API; paid plans are the commercial route.
  Detailed terms (caching, storage, white-labelling, attribution) were not
  reviewed here and must be read before purchase. No open-source licence issue.
- **Coverage:** Broad and mature — birth chart, kundli (basic 50 / advanced 300
  credits), doshas, dasha periods (200), yogas, ashtakavarga, kundali matching
  (50/200), panchang (10/100), auspicious/inauspicious periods, choghadiya,
  horoscopes (~250), KP, calendars, PDF reports (min. 6,000 credits) [3].
  Ayanamsa is selectable per request (1=Lahiri, 3=Raman, 5=KP) [14] — the
  cleanest ayanamsa control of the hosted options.
- **Pricing model:** Credit-metered, credits reset monthly and do not roll over;
  non-English responses cost double [3]. Plans reported at Free 5,000 credits/mo,
  Ruby $19 (100k), Emerald $49 (350k), Sapphire $99 (1M), promotional vs. list
  $39/$99/$199; Indian pricing ₹999/₹2,499/₹4,999 excl. GST [21]. Worked example:
  one Hindi advanced kundli (600) + dasha (400) + matching (400) ≈ 1,400 credits,
  so Ruby's 100k credits ≈ 70 such full sessions/month — expensive at scale, and
  the doubling penalises exactly our hi/ne audience (and Nepali isn't offered).
- **Integration notes:** OAuth2 client-credentials → 1-hour bearer token, then
  GET requests with query parameters (`ayanamsa`, `coordinates`, ISO `datetime`)
  [14]. Token caching/refresh logic required; credentials must stay server-side.
  A PHP SDK is mentioned in their docs [14].
- **Risks:** No Nepali; credit economics degrade for rich, non-English usage;
  promotional pricing may revert to list; per-endpoint credit table can change.

### 3.2 AstrologyAPI.com (Vedic Rishi)

- **Licensing:** Commercial hosted API, credit wallet + optional suites.
  White-label PDF reports are advertised [6]. Caching/storage/resale terms not
  reviewed here — confirm before purchase.
- **Coverage:** Very broad catalogue (300+ endpoints claimed): kundli, panchang,
  muhurta, matchmaking (ashtakoota report incl. manglik, rajju, vedha dosha
  [13]), KP/Varshaphal/Lal Kitab as premium APIs, D1–D60 vargas, ashtakavarga,
  horoscope feeds, PDF reports [6][7]. Ayanamsa is **not selectable per request**
  (fixed per endpoint, Lahiri in samples); a dedicated endpoint returns six
  ayanamsha values for auditing [15][23].
- **Pricing model:** Unified credit wallet (credits reportedly never expire)
  plus optional monthly suites — Indian from ₹1,500/mo, Western ₹2,999, Horoscope
  ₹3,500; 20% annual discount; 150 free credits on signup [6]. The pricing page
  does **not** publish per-endpoint credit costs or call allowances, so unit
  economics cannot be modelled before signup [6][7]; one competitor check
  reported ₹1,500/mo = 50,000 requests with ₹20/1,000 overage [23] — treat as
  unverified until seen in-account.
- **Integration notes:** POST JSON; Basic Auth (user ID + API key) on core
  endpoints, `x-astrologyapi-key` access token on newer suites; language via
  `Accept-Language` (en/hi/ma/bn/ta/te/ml/kn — no Nepali) [4][19]. Server-side
  only (no CORS) [19], which suits our adapter. No public OpenAPI spec found;
  Postman collections instead [23].
- **Risks:** No Nepali; opaque pricing until inside the dashboard; two auth
  schemes to support; horoscope content is a separately priced suite.

### 3.3 VedicAstroAPI — recommended first purchase

- **Licensing:** Commercial hosted API; GST invoices for Indian businesses are
  advertised, prices exclude GST [11]. For a Nepal-based buyer, payment method,
  invoicing, and tax treatment need confirming at checkout. Caching/storage/
  white-label terms not reviewed here — confirm before purchase (see §6).
- **Coverage:** 100+ Vedic endpoints on Complete (20+ on Limited) [8][9]:
  kundli with planet details, divisional charts, ashtakavarga, chart images
  (SVG), Mahadasha/Antardasha/Paryantar/Char/Yogini dashas, panchang with
  choghadiya & hora muhurat, moon phases, sunrise/sunset, doshas, sade sati,
  daily/weekly/yearly predictions, numerology, PDF reports [2]. Matchmaking is
  part of the published Vedic catalogue in roundups [8]; the exact ashtakoota
  endpoint/response shape should be confirmed during the trial, as should any
  dedicated muhurat-finder (timings are documented; a finder is not verified).
- **Pricing model:** Flat monthly call quotas — reported Oct–Nov 2026 as Vedic
  Limited ₹1,499/mo for 30,000 calls, Vedic Complete ₹2,499–₹11,499/mo for
  75,000–1.5M calls, top-up 10,000 calls for ₹350, PDFs ₹2–₹45/report, yearly
  billing with 2 months free [8][9][11]. At ₹2,499/75,000 that is ~₹0.03/call
  regardless of endpoint or language — predictable, and Nepali/Hindi cost no
  extra. **These figures could not be extracted from the vendor's own pricing
  page in this review (JS-rendered; only the language list and annual-billing
  note were readable [1]) — re-confirm the exact tier price at checkout.**
- **Integration notes:** REST GET JSON (and PDF) at `api.vedicastroapi.com`,
  API key passed as a request parameter [10] — note keys in query strings can
  leak into logs; our adapter must redact them from logs/audit trails.
  Documentation is a Postman collection; no OpenAPI spec found [10][11], so the
  Laravel client is hand-written against the adapter interface (acceptable —
  we only need the Phase 5 subset). Rate limits 20 req/s base → 500 req/s top
  [10]. Ayanamsa: not a documented parameter; samples show Lahiri [11] — we
  must verify in the trial that results match our Lahiri built-in engine within
  tolerance, and record the assumption in stored results.
- **Risks:** Nepali translation quality is unproven until trialled (machine-
  translated report text is a real possibility — validate with a native reader
  before exposing to users); no published SLA or data-residency statement found;
  AI chat product is labelled experimental beta [10] and is out of scope;
  vendor is India-focused (INR/GST), so Nepal payment/invoicing needs checking.

### 3.4 FreeAstrologyAPI

- **Licensing:** Commercial hosted API despite the name; free plan is for
  learning/testing/small projects, paid plans for commercial use [16]. Note the
  similarly named but distinct "FreeAstroAPI" (freeastroapi.com) — do not
  confuse the two when purchasing; this evaluation covers freeastrologyapi.com.
- **Coverage:** Focused calculation API (~100+ endpoints claimed): planets/rasi
  and extended info, divisional chart info D2–D60 plus SVG chart images,
  panchang components and timings (tithi, nakshatra, yoga, karana, hora,
  choghadiya, Abhijit/Brahma/Rahu/Gulika etc.; "complete panchang" on paid
  tier), Vimshottari maha/antar dasha, shadbala, geo/timezone helpers, and a
  single **Ashtakoot Score** matchmaking endpoint [5]. No horoscope-feed or
  report-text product was verified; output is structured data for our own UI.
- **Pricing model:** Flat tiers — free 500 req/day at 1 req/s; Vedic Mercury
  ₹1,000/mo for 50,000 requests, up to ₹6,500/mo for 500,000 (Oct 2026 check)
  [20]; USD equivalents quoted elsewhere as $15/$40/$75 for
  50k/200k/500k [17]. ~18% annual saving; prices excl. GST [5][16]. Cheapest
  per-request option evaluated.
- **Integration notes:** POST JSON with API-key auth and a `config` object;
  ayanamsha selectable per request (`tropical`/`sayana`/`lahiri`) [16][17];
  language parameter exists and all packages include all supported languages
  [5], but **whether Nepali is among them could not be verified**. Rate limits
  1/10/100/1,000 req/s by plan [22]. No public OpenAPI spec found [22].
- **Risks:** Narrower product (score-only matchmaking, no verified horoscope/
  report content, muhurat finder not verified); Nepali unverified; smaller/
  younger vendor (operating since Feb 2023 per its homepage [5]) with no
  published SLA found. Good as a cheap calculation cross-check, weak as the
  primary content provider for a Nepali marketplace.

---

## 4. Cross-cutting notes

- **Data residency / reliability:** None of the four hosted vendors publishes a
  verifiable SLA, uptime history, or data-residency commitment on the public
  pages reviewed — this is **not verified** for any of them. Birth date/time/
  place sent to a vendor is personal data: our adapter should send the minimum
  (no name/account identifiers), disclose third-party processing in the privacy
  policy, and keep the built-in engine as the default so vendor outages degrade
  enrichment, not core features.
- **Accuracy claims:** Vendors variously claim Swiss-Ephemeris-based calculation
  (FreeAstrologyAPI is described as such by a competitor [17]); independent
  accuracy verification was out of scope. The trial must diff vendor output
  against our engine and known reference charts (same ayanamsa, house system,
  timezone) before any user-facing use.
- **Nepal specifics:** Nepal Time is UTC+5:45 — verify each vendor handles the
  45-minute offset and historical timezone rules correctly during the trial;
  AstrologyAPI.com advertises DST-safe timezone handling [6], others are silent.
  Bikram Sambat calendar output was not verified for any vendor; assume we
  handle BS conversion ourselves.
- **Cost shape at MVP scale:** With the built-in engine as default and caching
  of panchang/horoscope by date+location, external call volume should stay in
  the low tens of thousands/month, i.e. entry tiers suffice for every vendor.
  The differentiators are language (Nepali), pricing predictability, and
  coverage — not headline quota.

---

## 5. Swiss Ephemeris licensing analysis

Swiss Ephemeris (Astrodienst AG) is the industry-standard ephemeris **library**:
planetary/lunar positions derived from NASA JPL data, houses, sidereal modes
including Lahiri, Raman, Krishnamurti (KP) and Fagan-Bradley [18]. It is not a
Vedic product — dasha, panchang, ashtakoota, muhurat, horoscope and all language
output would remain ours to build and maintain, and PHP integration (FFI/native
extension or a sidecar service) is non-trivial on typical Laravel hosting.

**Dual licensing.** Astrodienst offers the library under (a) the GNU AGPL-3.0, or
(b) the paid Swiss Ephemeris Professional License [12][24].

**Why AGPL is a problem for ASK ASTRO.** The AGPL's distinguishing feature is
§13, the network clause: if users interact with a modified AGPL program over a
network, they must be offered the complete corresponding source code under the
AGPL. A closed-source commercial SaaS that links Swiss Ephemeris and serves
charts over the web would, on the standard reading, have to offer its users the
source of the combined service — not merely the ephemeris code [24][25]. That is
incompatible with ASK ASTRO's proprietary marketplace (payments, commissions,
consultation logic), would deter partners/investors, and cannot be "undone" for
versions already served. Internal-only use during development is a different
matter, but shipping it in production under AGPL is not viable for us. (This is
an engineering summary, not legal advice; take counsel before any AGPL use.)

**What the commercial license changes.** The Professional License removes the
source-disclosure obligation and permits closed-source commercial use, including
server/SaaS deployment, for an unlimited number of projects [12]. Per the
**September 2026 contract edition** published by Astrodienst, the price is
**CHF 700** and the term is **6 years**, after which it must be renewed or use in
web services/distributed software must stop [12]. Note: some secondary sources
still describe CHF 700 as a one-time/99-year licence [24][25] — that appears to
reflect older contract editions; **the current contract PDF (6 years) is the
authority, and terms must be re-read before signing.** Other contract points to
note: it is a signed contract with Astrodienst AG (Zollikon, Switzerland),
payment via their online shop, licence valid only after complete payment; if we
ever offered a public API built on Swiss Ephemeris to third-party businesses,
each such third party would need its own licence and our API docs would have to
say so [12] — relevant if ASK ASTRO ever sells API access. There is no warranty
of calculation correctness and support is community-based [24].

**Verdict:** CHF 700/6 years is cheap *if* we decide we need sub-arcsecond
in-house positions, but it buys positions only and adds native-library
operations. Phase 5 does not need it: the built-in arcminute-class engine is
the default, and VedicAstroAPI covers enrichment/content. Revisit only if
astrologer feedback shows position precision is a real complaint, or if we
productise a public API.

---

## 6. Decision needed from owner

1. **Approve VedicAstroAPI as the first external provider** and authorise
   creating the account for the 14-day free trial (no card). Trial exit
   criteria: Nepali output reviewed by a native reader; kundli/dasha/panchang/
   matchmaking responses diffed against the built-in engine (Lahiri, UTC+5:45);
   ashtakoota endpoint shape confirmed.
2. **Approve the first paid tier** after a successful trial: smallest
   **Vedic Complete** plan (reported ₹2,499/mo for 75,000 calls [8][9] —
   confirm exact price, currency, payment method from Nepal, and GST/tax
   treatment at checkout before paying). This unlocks: all 100+ Vedic
   endpoints incl. Nepali/Hindi report text, divisional charts, multi-level
   dasha, panchang/muhurat timings, matchmaking, and per-report PDFs.
3. **Confirm vendor terms before purchase** (owner or counsel): commercial use
   in a paid marketplace, caching/storing responses (saved kundlis), displaying
   provider text to paying users, white-labelling, attribution requirements,
   and data-processing/privacy terms for birth data sent to the vendor.
4. **Decide horoscope content source:** VedicAstroAPI predictions (included
   above) vs. AstrologyAPI.com's separate horoscope suite (from ₹3,500/mo [6])
   vs. astrologer-written content. Default assumption: vendor predictions
   behind the adapter, clearly labelled, until editorial content exists.
5. **No Swiss Ephemeris purchase now.** Revisit the CHF 700 Professional
   License [12] only on evidence of a precision need; do not ship AGPL
   Swiss Ephemeris in production.

If the VedicAstroAPI trial fails (Nepali quality, ayanamsa mismatch, payment
from Nepal impossible), the fallback order is: Prokerala (best ayanamsa control
and maturity, no Nepali, credit costs) → AstrologyAPI.com (broadest catalogue,
opaque pricing, no Nepali) → FreeAstrologyAPI (cheapest calculations, narrowest
content). In all cases the built-in engine remains the default provider and no
feature depends on a vendor being configured.

---

## Sources

[1] VedicAstroAPI pricing page (21 languages incl. नेपाली; annual billing note) —
https://vedicastroapi.com/pricing/
[2] VedicAstroAPI WordPress plugin listing (features, dashas, panchang, 21
languages incl. `ne`) — https://wordpress.org/plugins/vedicastroapi/
[3] Prokerala API credits table (per-endpoint credits, languages, 2× non-English) —
https://api.prokerala.com/api-credits
[4] AstrologyAPI.com API reference (auth header, `Accept-Language` en/hi/ma/bn/ta/te/ml/kn) —
https://astrologyapi.com/developers/v1/vedic/varshaphal_details
[5] FreeAstrologyAPI pricing page (endpoint catalogue, ashtakoot score, panchang,
dasha, languages claim) — https://freeastrologyapi.com/pricing
[6] AstrologyAPI.com pricing page (suites from ₹1,500/₹2,999/₹3,500, 150 free
credits, credit wallet) — https://astrologyapi.com/pricing
[7] FreeAstroAPI vs AstrologyAPI comparison, verified 11 Nov 2026 (competitor-
published; AstrologyAPI per-endpoint costs not published) —
https://www.freeastroapi.com/guide/freeastroapi-vs-astrologyapi
[8] Vedika, "Best Astrology APIs in 2026", vendor prices read 24 Oct 2026
(competitor-published) — https://vedika.io/blog/top-astrology-apis-ranked-2026
[9] VedAstro, "Best Vedic Astrology APIs 2026", verified May 2026 (competitor-
published) — https://vedastro.org/blog/5-Best-Vedic-Astrology-APIs.html
[10] VedicAstroAPI Postman documentation (API-key auth, 20–500 req/s, AI chat beta) —
https://documenter.getpostman.com/view/16788527/VUjMq6ts
[11] AstroNode vs VedicAstroAPI, checked 26 Nov 2026 (competitor-published;
₹1,499/30k, GST, ayanamsa not a parameter, no OpenAPI) —
https://www.astronode.dev/compare/vedicastroapi
[12] Swiss Ephemeris Professional License contract, edition September 2026
(CHF 700, 6-year term, server use, third-party API exclusion) —
https://www.astro.com/swisseph/secont_e_2609.pdf?lang=i&nhor=77
[13] AstrologyAPI.com match-making report reference (ashtakoota, manglik, rajju,
vedha) — https://astrologyapi.com/developers/v1/vedic/match_making_report
[14] Prokerala API documentation (OAuth2 client-credentials, 1-hour token,
ayanamsa 1=Lahiri/3=Raman/5=KP, PHP SDK) — https://prokerala.apidocumentation.com/
[15] AstrologyAPI.com ayanamsha reference (six systems incl. Lahiri) —
https://astrologyapi.com/developers/v1/vedic/ayanamsha
[16] FreeAstrologyAPI FAQ (free plan scope, Lahiri/Sayana ayanamsha, GST, annual
saving) — https://freeastrologyapi.com/faq
[17] Astrology-API.io vs Free Astrology API, verified 10 May 2026 (competitor-
published; USD tiers, REST/API-key, Swiss-Ephemeris-based claim) —
https://astrology-api.io/blog/astrology-api-vs-free-astrology-api
[18] Swiss Ephemeris documentation (sidereal ephemerides, Lahiri/Krishnamurti
ayanamshas) —
https://raw.githubusercontent.com/dimmastro/swisseph/ab160e381423495e47403b139f26af778c5ec6df/doc/swisseph.pdf
[19] AstrologyAPI.com llms.txt (Basic Auth vs `x-astrologyapi-key`, server-side/no
CORS, 300+ endpoints) — https://astrologyapi.com/llms.txt
[20] Vedika roundup entry for FreeAstrologyAPI (₹1,000/50k, free 500/day), prices
read 24 Oct 2026 — https://vedika.io/blog/top-astrology-apis-ranked-2026
[21] FreeAstroAPI vs Prokerala comparison, verified 11 Nov 2026 (competitor-
published; Prokerala plan prices and rate limits) —
https://www.freeastroapi.com/guide/freeastroapi-vs-prokerala
[22] AstroNode vs FreeAstrologyAPI, checked 1 Dec 2026 (competitor-published;
₹1,000/50k, rate limits, ayanamsha parameter) —
https://www.astronode.dev/compare/freeastrologyapi
[23] AstroNode vs AstrologyAPI.com, checked 1 Dec 2026 (competitor-published;
auth schemes, ayanamsa fixed, rate limits not published) —
https://www.astronode.dev/compare/astrologyapi-com
[24] Open Ephemeris vs Swiss Ephemeris (competitor-published; AGPL §13 summary,
CHF 700 licence — note older 99-year description, superseded by [12]) —
https://embed.openephemeris.com/vs/swiss-ephemeris
[25] RoxyAPI, "Swiss Ephemeris Explained" (competitor-published; AGPL network
clause summary) — https://roxyapi.com/blogs/swiss-ephemeris-explained-developers
