# ASK ASTRO – Phase 5 (Vedic Astrology Engine) Report

Date: 2026-12-14 · Status: **implemented and verified locally; built-in engine is the
default provider. External-provider live use remains pending purchased credentials and
trial-account endpoint verification** (see Pending).

## Verification

- **210 Pest tests passed (2,588 assertions) on SQLite.**
- **210 Pest tests passed (2,588 assertions) on MySQL 8.**
- Phase 5 added 23 tests covering astronomy reference values, ayanamsa, lagna,
  nakshatra/pada, divisional-chart rules, Vimshottari dasha sequence/sums,
  Ashtakoota categories and bounds, panchang/sunrise sanity, historical dates,
  leap day, DST conversion, coordinate/timezone validation, unknown birth time,
  reproducibility, provider failure behaviour, authorization, paid-report wallet
  debit, PDF output, and horoscope editorial labelling/empty state.
- `php artisan migrate --seed --force` was run twice successfully against MySQL and
  twice against a fresh SQLite file database. The Phase 5 migration and seeders are
  idempotent and safe for the Vercel preview entrypoint, which migrates and seeds an
  ephemeral SQLite database on boot.
- `npm run build` passed. Existing large-chunk warnings remain; the Agora SDK is a
  separate lazy-loaded chunk.
- Route list checked: **399 routes** in total, including the new web, admin, and
  API v1 astrology routes.
- Translation parity checked: **1,564 keys each** in English, Nepali, and Hindi.
- Local smoke checks returned HTTP 200 for `/`, `/panchang?date=2024-01-01`,
  `/horoscope/daily/aries`, `/login`, `/register`, `/api/v1/health`,
  `/api/v1/panchang?date=2024-01-01`, and `/api/v1/horoscope/daily/aries`.
  Local health reported both database and Redis as `ok`.

## Provider decision

The full evaluation is in `docs/astrology/provider-evaluation.md`. It compares
Prokerala, AstrologyAPI.com, VedicAstroAPI, FreeAstrologyAPI, and Swiss Ephemeris on
licensing, coverage, pricing model, language support, and risk.

**Recommendation:** buy credentials for **VedicAstroAPI first**, beginning with its
reported 14-day free trial and then the smallest Vedic Complete tier if the trial
passes. The main reason is that it was the only evaluated hosted provider listing
Nepali (`ne`) alongside Hindi and English. It also uses flat per-call pricing rather
than per-endpoint credits. Reported pricing must be re-confirmed at checkout because
the vendor pricing page was JavaScript-rendered during research and some figures came
from dated third-party readings.

Swiss Ephemeris was not selected for Phase 5. It is a calculation library rather than
a complete Vedic service, and the free edition's AGPL-3.0 licence is not compatible
with a closed-source SaaS unless Astrodienst's commercial licence is purchased.

### Provider architecture

`AstrologyProviderInterface` defines:

- `generateKundli()`
- `getPlanetPositions()`
- `getAscendant()`
- `getDivisionalCharts()`
- `getDasha()`
- `getNakshatra()`
- `getYogas()`
- `getDoshas()`
- `getMatchmaking()`
- `getPanchang()`
- `getMuhurat()`
- `getHoroscope()`

The contract requires real calculated results or an `AstrologyProviderException`.
Fabricated planetary positions, scores, dashas, or horoscopes are forbidden.

The **built-in PHP astronomical engine** is the default provider, so kundli,
matchmaking, panchang, muhurat, and PDF reports work end-to-end without purchased
credentials. The VedicAstroAPI adapter sits behind the same interface. Its API key is
stored server-side through the existing encrypted Settings system and is never sent
to Vue or exposed in admin responses. If the external provider is selected but not
configured, requests return an honest unavailable error. If it is configured and
fails, the failure is logged and an error is returned; the platform falls back to the
built-in engine only when an administrator explicitly enables that setting.

The external adapter currently maps planet details, ascendant/nakshatra derivation,
dasha, Mangal dosha, matchmaking, panchang, and choghadiya-style calls. Divisional
charts and yogas through the external adapter deliberately return a provider error
until their endpoint mappings are verified on a trial account. Endpoint paths and
response fields must be re-verified against the vendor's trial account/Postman
collection before enabling the external provider in production.

## Completed

### Birth profiles

Customers can create, edit, and delete multiple birth profiles for themselves and
family members. Each profile stores:

- name and optional gender;
- birth date and optional birth time;
- birth-time accuracy: exact, approximate, or unknown;
- birth place, optional country, latitude, and longitude;
- IANA timezone;
- primary-profile flag.

Validation enforces a non-future birth date after 1800-01-01, latitude from -90 to
90, longitude from -180 to 180, and a valid IANA timezone. Local birth date/time is
converted to UTC through the timezone database, including DST rules.

If birth time is unknown, the platform uses **local noon** as a documented convention,
clears the stored time, marks accuracy as unknown, and attaches prominent warnings
that lagna, houses, and time-sensitive results are unreliable. Approximate times also
carry a caution warning. Unknown-time results are never presented as exact.

### Built-in astronomical engine

The built-in engine performs real astronomical calculations in PHP:

- Julian day and Julian centuries from J2000;
- mean obliquity;
- GMST and local sidereal time;
- ascendant/lagna from local sidereal time, latitude, and obliquity;
- Sun and Moon from Meeus truncated series;
- Mercury, Venus, Mars, Jupiter, and Saturn from JPL Keplerian elements and rates,
  converted from heliocentric to geocentric ecliptic longitude;
- mean Rahu and Ketu;
- retrograde status from longitude derivative, with Sun/Moon never retrograde and
  mean Rahu/Ketu treated as retrograde;
- sidereal conversion with configurable ayanamsa:
  - Lahiri (default),
  - Raman,
  - KP,
  - Fagan-Bradley;
- whole-sign houses.

Expected accuracy is documented honestly as **arcminute-class** for most outputs.
The Sun is approximately 0.01 degrees in the implemented low-precision series; the
Moon is accurate to a few arcminutes; planetary positions are arcminute-class, with
Jupiter and Saturn potentially several arcminutes off near conjunctions because
perturbation terms are not included. ΔT is ignored, which shifts the Moon by less
than about one arcminute in the current era. This is suitable for the platform's
current reports, but it is not a substitute for a high-precision ephemeris where
sub-arcminute accuracy is contractually required.

### Kundli

Kundli generation produces and persists a reproducible report snapshot containing:

- birth summary and time-accuracy warnings;
- provider, ayanamsa name, and ayanamsa degrees;
- lagna/ascendant sign, degree, lord, nakshatra, and pada;
- planetary tropical and sidereal longitudes, sign, degree in sign, house,
  nakshatra, pada, retrograde status, and dignity;
- twelve whole-sign houses and occupants;
- divisional charts D1, D2, D3, D7, D9, D10, D12, D16, D20, D24, D27, D30, D40,
  D45, and D60;
- Moon nakshatra details;
- Vimshottari dasha;
- rule-based yogas and doshas;
- structured interpretation translation keys for lagna, Moon, and Sun;
- calculation methodology and accuracy notes.

North Indian and South Indian chart styles are supported in the web UI and PDF.
Chart style can be selected for a report and configured as the platform default.
Vue components render server-provided chart data only; astrology calculations are
not hardcoded in Vue.

Divisional-chart rules are implemented in the backend chart calculator, including
hora, drekkana, saptamsa, navamsa, dasamsa, dvadasamsa, shodasamsa, vimsamsa,
chaturvimsamsa, bhamsa, unequal Trimsamsa, D40, D45, and sequential D60 rules. D60
deity labels are not included.

### Vimshottari dasha

Dasha is calculated from the Moon's nakshatra and traversed fraction. One dasha year
is documented as 365.25 days. The result includes balance at birth, mahadasha periods
with start/end dates, antardashas for each mahadasha, and pratyantardashas for the
current antardasha to keep report payloads bounded. Current mahadasha, antardasha,
and pratyantardasha are identified with their end dates.

### Yogas and doshas

Rule-based yogas currently include Gaja Kesari, Budha-Aditya, Chandra-Mangala, the
Pancha Mahapurusha set (Ruchaka, Bhadra, Hamsa, Malavya, Sasa), Kemadruma with its
implemented cancellation rule, a simple kendra-lord/trikona-lord Raja yoga, and a
simple 2nd/11th-lord Dhana yoga. Each result carries translation keys for its name
and explanation.

Dosha analysis includes:

- Mangal/Kuja dosha from lagna, Moon, and Venus, using Mars in houses 1, 2, 4, 7,
  8, and 12, with severity by reference count and cancellation when Mars is in its
  own or exaltation sign;
- Kaal Sarp, based on all seven grahas falling on one side of the Rahu-Ketu axis;
- Sade Sati phase from the current transiting Saturn sign relative to natal Moon,
  including rising, peak, and setting phases and an `as_of` timestamp.

These are documented rule implementations, not a claim to cover every classical
exception or school-specific interpretation.

### Matchmaking

Matchmaking accepts two owned birth profiles and produces a persisted snapshot with:

- Ashtakoota total out of 36;
- all eight categories: Varna, Vashya, Tara, Yoni, Graha Maitri, Gana, Bhakoot,
  and Nadi;
- partner Moon sign, nakshatra, and pada;
- Mangal dosha comparison;
- compatibility verdict and summary translation keys;
- unknown/approximate birth-time warnings;
- downloadable PDF report.

Partner A takes the classical groom role and Partner B the bride role in asymmetric
tables. Vashya uses sign-level groups; half-sign refinements are not implemented.
Provider results are preserved in the saved snapshot rather than recalculated in the
frontend.

### Panchang and muhurat

Panchang is location- and date-specific. It calculates:

- tithi and paksha;
- vara/weekday;
- Moon nakshatra, pada, and lord;
- yoga;
- karana;
- sunrise, sunset, and solar noon using NOAA-style solar calculations;
- Rahu Kaal, Yamaganda, and Gulika;
- Abhijit window, with Wednesday marked to avoid;
- day and night Choghadiya with quality labels;
- auspicious windows derived from Abhijit and good daytime Choghadiya.

Panchang elements are computed at local sunrise, or 06:00 for polar day/night cases.
Muhurat evaluation scores tithi, nakshatra, vara, yoga, karana, and auspicious
windows, then returns an auspicious/mixed/avoid verdict with factor details. It is a
general date/location evaluation, not an event-specific astrologer-selected muhurat.

### Horoscope

Horoscope is **editorial content only**. Administrators and content managers can
create, edit, publish, and delete daily, weekly, monthly, and yearly content for all
twelve signs in English, Nepali, and Hindi. Public SEO pages are available at
`/horoscope/{period}/{sign}` with metadata and clear editorial labelling.

No fabricated predictions are seeded. If no current published content exists, the
page and API return an honest empty state. Editorial horoscope content is marked
`editorial: true` and `calculated: false`, clearly distinguishing it from calculated
kundli, matchmaking, panchang, and muhurat results.

### PDF reports

Kundli and matchmaking PDFs are generated by a dependency-free PDF writer. Reports
include ASK ASTRO branding, birth or partner details, warnings, charts where
applicable, planetary/category tables, dasha information, yoga/dosha or Mangal
analysis, interpretation/summary, report date, report ID, provider, ayanamsa,
methodology, accuracy note, and disclaimer. Language selection supports English,
Nepali, and Hindi.

PDF limitation: the writer uses core PDF fonts without Devanagari glyphs. Nepali and
Hindi text is transliterated when PHP's ICU `Transliterator` is available; otherwise
Devanagari characters are stripped. Full Devanagari PDF rendering requires an
embedded TTF font and remains future work.

### Persistence, caching, pricing, and logs

New tables:

- `birth_profiles`
- `astrology_reports`
- `astrology_calculation_logs`
- `horoscope_contents`

Saved kundli and matchmaking reports store the owner, profile references, report
type, provider, ayanamsa, chart style, input hash, input JSON, result JSON, price in
integer paisa, currency, and timestamps. This makes reports reproducible and keeps
the exact provider result that was shown to the customer.

Kundli and panchang calculations are cached by provider and input hash with an
admin-configurable TTL. Calculation successes, failures, cache hits, and explicit
fallbacks are logged with provider, operation, status, input hash, error, and
duration where available.

Report pricing is database-driven and stored as integer paisa. Kundli and
matchmaking are free by default. If an administrator sets a price above zero, the
wallet is debited server-side before the report is created through the existing
Finance ledger. The debit uses row locking, promotional funds first when that
finance setting is enabled, an idempotency key based on the report UUID, and ledger
account `4020` for platform service revenue. Insufficient balance blocks report
creation; no payment is simulated.

### Admin, permissions, frontend, and API

Admin astrology settings cover provider selection, encrypted external API key,
external base URL, ayanamsa, chart style, cache TTL, explicit fallback behaviour,
report template, and kundli/matchmaking prices. The admin page also shows calculation
usage by provider, failures, recent failures, and recent calculation logs. Settings
changes and horoscope content mutations are audit-logged.

New permissions:

- `astrology.use`
- `astrology.admin.view`
- `astrology.admin.update`
- `horoscope.view`
- `horoscope.create`
- `horoscope.update`
- `horoscope.delete`

Permissions are seeded and enforced server-side. Customers can access only their own
birth profiles and reports. Content Manager receives horoscope content permissions;
customer-facing roles receive `astrology.use` according to the role matrix.

Frontend pages were added for birth profiles, kundli, matchmaking, panchang/muhurat,
horoscope, admin astrology settings/logs, and admin horoscope content. Customer and
admin navigation are permission-filtered. The design system, Lucide icons, responsive
layouts, and English/Nepali/Hindi translation parity are preserved.

API v1 parity includes public panchang, muhurat, and horoscope endpoints; authenticated
birth-profile CRUD; kundli and matchmaking creation, retrieval, and PDF download; and
admin astrology settings/logs plus horoscope content CRUD. API errors distinguish
insufficient balance, unconfigured provider, and unavailable provider without
returning fabricated data.

## Pending (honest)

- Purchase/start the VedicAstroAPI trial, verify endpoint paths, response fields,
  Nepali output quality, ayanamsa behaviour, caching/storage terms, and current
  pricing before enabling the external provider in production.
- External-provider divisional-chart and yoga mappings are not enabled until verified
  on a trial account.
- Full Devanagari PDF glyph rendering requires an embedded font.
- Built-in engine accuracy is arcminute-class, not sub-arcminute ephemeris accuracy.
- Dasha pratyantardashas are included for the current antardasha only.
- Yoga/dosha rules do not cover every classical exception or school-specific variant.
- Vashya matchmaking uses sign-level groups without half-sign refinements.
- Muhurat scoring is general-purpose, not event-specific.
- Browser runtime QA for responsive layouts should still receive a manual pass on
  real mobile and desktop browsers.
- Existing platform decisions/credentials remain pending: production hosting/worker
  path, payment gateway merchant credentials, Agora credentials, real mail provider,
  SMS/OTP provider, social-login credentials, AI provider, push notifications,
  private S3-compatible storage, logo, and domain.

## Run

```bash
cd ~/workspace/ask-astro
php artisan migrate --seed
php artisan serve
npm run dev                  # or npm run build
php artisan horizon
php artisan schedule:work
php artisan reverb:start     # realtime features; needs REVERB_* keys
php vendor/bin/pest
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php vendor/bin/pest
```

Useful Phase 5 URLs after starting the web server:

```text
/birth-profiles
/kundli
/matchmaking
/panchang
/muhurat
/horoscope/daily/aries
/admin/astrology
/admin/horoscope
/api/v1/health
/api/v1/panchang?date=2024-01-01
/api/v1/horoscope/daily/aries
```

## Deploy

Pushing to GitHub `main` auto-deploys the Vercel preview:

```bash
cd ~/workspace/ask-astro
git push origin main
curl -fsS https://askastro-saileshkandel10.vercel.app/api/v1/health
curl -fsS 'https://askastro-saileshkandel10.vercel.app/panchang?date=2024-01-01' >/dev/null
curl -fsS https://askastro-saileshkandel10.vercel.app/horoscope/daily/aries >/dev/null
```

The Vercel deployment is an ephemeral SQLite demo. Its entrypoint runs
`migrate --seed` on boot; data, uploads, and sessions reset when the container is
replaced. It has no production MySQL, Redis, Horizon worker, scheduler, or Reverb
service, so it must not be used for real users or real payments. Production still
requires external MySQL/Redis plus a worker host, or a single small VPS running the
web process, Horizon, scheduler, Reverb, MySQL, and Redis. See
`docs/DEPLOY_VERCEL.md`.
