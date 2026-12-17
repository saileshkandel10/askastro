# Phase 9 — Courses / LMS

Status: **complete and verified** (2026-12-17). Instructor-led courses with
sections, video/PDF/text/assignment/quiz lessons, wallet-paid enrollment on
the Phase 3 ledger, progress tracking, certificates with public
verification, reviews and policy refunds. No courses are seeded — only
eight editable category names; approved instructors create real courses.

## Surfaces

- Public: `/courses` (search, category/instructor/difficulty/language/free
  filters, sort), `/courses/{slug}` detail with curriculum and free-preview
  lessons, `/courses/certificates/verify/{code}` public certificate check.
- Student (`courses.learn`): enroll (free or wallet), `/courses/my-learning`,
  `/courses/learn/{slug}` player (video embed/uploaded stream, PDF, text,
  quiz, assignment), progress, quiz attempts, assignment submission,
  enrolled-only review, policy refund, certificate PDF download.
- Instructor application: `/courses/instructor/apply` (any authenticated
  user). Instructor dashboard (`courses.instructor.operate`, granted only on
  approval): `/courses/instructor` — course builder (trilingual
  title/subtitle/description/outcomes/requirements, thumbnail, trailer
  upload or external URL, category, difficulty, language, paisa price,
  certificate config), sections/lessons, submit/publish/unpublish,
  enrollments, completion, quiz results, assignment grading, reviews,
  earnings, payout methods and withdrawals (Finance reuse).
- Admin: `/admin/courses` (reports, course review, categories, enrollments,
  refunds, review moderation, commission/refund settings),
  `/admin/courses/instructors` (application review, commission override).
- API v1 parity for all of the above under `/api/v1/courses/*` and
  `/api/v1/admin/courses/*` (97 course routes, 862 routes total).

## Domain rules

- Instructor onboarding states: `draft → submitted → under_review →
  needs_correction / approved / rejected`, plus `suspended` (role removed)
  and reactivation. KYC documents live on the private `local` disk; staff
  downloads are audit-logged. Payout details are encrypted at rest and only
  ever shown masked. Terms acceptance stores the accepted version. The
  `instructor` role (and `courses.instructor.operate`) is granted **on
  approval only**.
- Course states: `draft → submitted → under_review → changes_requested /
  approved / rejected`, then instructor `approved → published ↔
  unpublished`. Every transition is audit-logged and recorded in
  `course_review_events`. Submission requires a description, at least one
  section/lesson, uploaded files present for video/PDF lessons, and quizzes
  with ≥2 options and a correct answer per question. **Re-review policy:**
  editing course content or curriculum while `published` moves the course
  back to `submitted` (it leaves the public catalog until re-approved and
  re-published; already-enrolled students keep access). Editing while
  `approved`/`unpublished` returns it to `draft`; edits are refused while
  `submitted`/`under_review`.
- Lessons: `video_upload` (mp4/webm/mov, private disk), `video_external`
  (YouTube/Vimeo URL whitelist, https only, normalized to nocookie/player
  embeds), `pdf` (private disk), `text`, `assignment`, `quiz` — all with
  trilingual titles/content and a free-preview flag. Quiz questions
  (single/multiple/true-false, points, explanations) store correct answers
  server-side only; catalog/learn payloads never serialize them, and
  post-submit results reveal them only when the quiz allows it.
- Enrollment: free courses enroll instantly; paid courses debit the student
  wallet (promo first when `finance.promo_first`) in one balanced journal —
  credit instructor pending earnings (net) + platform commission (4000).
  Commission resolves instructor override → category override →
  `courses.commission_percent` (30) and is snapshotted on the enrollment
  (bps, scope, amounts) with an `AstrologerEarning` (`service=courses`,
  pending for `courses.earning_settlement_days`) and a `CommissionRecord`.
  Client-supplied prices are ignored; insufficient balance blocks with 422
  and posts nothing; re-enrollment and duplicate idempotency keys never
  double-charge. Gateway payment is by wallet recharge only (Phase 3) — no
  simulated success. Instructors cannot enroll in their own course.
- Lesson access: preview lessons of published courses are public; all other
  lessons need an active enrollment (or course ownership / catalog admin).
  Private video/PDF files are served through
  `/courses/lessons/{lesson}/file` behind an expiring signed URL
  (`courses.signed_url_minutes`, default 60) **plus** an access re-check,
  with HTTP Range support (206) for seeking. This is access control, not
  DRM — an authorized viewer can capture what they can play, and no DRM is
  claimed. External YouTube/Vimeo embeds are **not** access-controlled by
  ASK ASTRO; instructors must use provider-side privacy if needed (stated
  in the UI and here).
- Progress: per-lesson completion persisted; quiz lessons complete on a
  passing attempt, assignment lessons on grading — neither can be
  fake-completed through the progress endpoint. Course progress % is
  completed/total lessons; 100% marks the enrollment completed.
- Quizzes: scored server-side (exact correct-option-set match per question,
  weighted by points), pass % per quiz, optional max attempts, attempt
  history kept. Assignments: text and/or private file submission,
  instructor feedback/grade or needs-resubmission, IDOR-safe.
- Certificates: per-course config (enabled, minimum progress %, requires
  passing all quizzes). Issued automatically when eligible, with student /
  course / instructor snapshots and an `AA-CERT-…` verification code;
  branded navy/gold PDF via the dependency-free `PdfWriter`; public verify
  page + API; revoked on refund. Core PDF fonts are Latin-1, so Devanagari
  names may not render in the PDF — the verification page shows exact
  stored values (same documented limit as Phase 5 reports).
- Reviews: enrolled students only, one per user per course, editable;
  admin can hide/show. Ratings aggregate on catalog/detail.
- Refunds: student self-refund inside `courses.refund_window_days` (7) and
  at/below `courses.refund_max_progress_percent` (20); admin refund
  overrides policy. Reversal goes through
  `WalletService::refundConsultation`: customer credited to wallet,
  instructor pending earnings clawed back first (then available, shortfall
  to receivable account 1300), commission reversed, enrollment revoked,
  certificate revoked, duplicate refunds idempotent. Note the refund
  credits the available bucket even if part of the price was paid from
  promo (consistent with consultation/shop refunds).
- Permissions `courses.*` (10) are seeded and enforced server-side;
  student/instructor resources are IDOR-safe (other instructors' courses
  403, other students' enrollments/certificates 404). Notifications are
  in-app, localized en/ne/hi (2,874 `app.*` keys per locale).

## Settings (group `courses`, admin-editable)

`courses.enabled`, `courses.commission_percent` (30),
`courses.refund_window_days` (7), `courses.refund_max_progress_percent`
(20), `courses.earning_settlement_days` (7), `courses.signed_url_minutes`
(60), `courses.terms_version`, `courses.terms_text`.

## Verification

- Baseline before Phase 9: 295 tests / 3,698 assertions (SQLite).
- Phase 9 tests: `tests/Feature/Courses/CoursesLmsTest.php` — 20 tests
  covering catalog visibility/filters + locked-content/answer secrecy in
  detail payload, no seeded courses, instructor onboarding transitions +
  KYC privacy + masked payout + role on approval/suspension, course review
  workflow + published-edit re-review, external URL whitelist, paid
  enrollment ledger/commission snapshot/idempotency, commission override
  order, free enrollment + insufficient-funds block, lesson-access IDOR
  (non-enrolled 403, preview ok, signed-URL expiry, range streaming 206),
  progress persistence, quiz scoring + secrecy + retake limit, assignment
  grading IDOR, certificate eligibility + PDF `%PDF` + verify code,
  enrolled-only reviews + moderation, refund clawback + idempotency,
  refund policy window/progress + admin override, instructor permissions,
  API parity, earnings settlement + withdrawal reuse, notifications.
- Full suite SQLite: **315 tests / 4,034 assertions passed**.
- Full suite MySQL (`ask_astro_testing`): **315 tests / 4,034 assertions passed** (see commit
  report).
- Migrations + seeders run twice on fresh SQLite (8 categories, 0 courses,
  10 permissions) and on MySQL; `npm run build` passes.

## Run / test

```bash
php artisan migrate --seed          # idempotent; safe to re-run
php artisan test                    # SQLite suite
DB_CONNECTION=mysql DB_DATABASE=ask_astro_testing php artisan test
npm run build
```

Scheduler/Horizon must run for earning settlement (existing Finance jobs),
as with earlier phases.

## Honest limitations

- External YouTube/Vimeo lessons are embeds, not access-controlled; anyone
  with the provider URL can watch. Uploaded video has authorized streaming
  with range support but no DRM, transcoding, adaptive bitrate or duration
  probing (size/mime validation only); large files stream from the local
  private disk — production needs S3-compatible object storage (same as
  earlier phases), where range streaming should move to signed object URLs.
- Certificate PDF uses Latin-1 core fonts (Devanagari names/titles may be
  dropped in the PDF; verification page is exact). No QR code on the PDF.
- Quiz authoring in the instructor dashboard is a JSON editor (validated
  server-side); a visual question builder is future work. Lesson reorder is
  via `sort_order` fields, no drag-and-drop.
- No drip scheduling, cohort/live classes, discussion forums, course
  coupons/bundles, or instructor–student messaging in this phase.
- Refund credits the available wallet bucket even for promo-paid portions
  (platform-consistent); no partial refunds for courses.
- Gateway merchant credentials are still pending (Phase 3); paid enrollment
  requires a recharged wallet.
- Vercel preview remains ephemeral SQLite (migrate+seed on boot); it is a
  demo, not production — production still needs external MySQL/Redis, a
  worker/scheduler host, and object storage.
