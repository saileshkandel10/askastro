# Store Release Checklist (Play + App Store)

Nothing here is done yet: no store accounts, signing, or SDK build
exist. Work top-down; legal/policy items gate submission.

## Accounts & identity
- [ ] Google Play Console account (organization), Apple Developer
      Program enrollment (organization; D-U-N-S if required)
- [ ] Final package/bundle ID (scaffold assumes `com.askastro.app`),
      app name "ASK ASTRO", support email/phone, privacy policy URL
      (legal-reviewed, production domain — readiness B-03/B-17)
- [ ] Production API domain + TLS; app must not point at Vercel
      preview/ephemeral SQLite

## Signing & build
- [ ] Flutter SDK installed; `flutter create` platform folders;
      `flutter analyze` + `flutter test` green (first verification)
- [ ] Android: upload keystore (backed up, passwords in vault),
      Play App Signing enrolled, target SDK per current Play policy,
      AAB release build, R8/obfuscation decision
- [ ] iOS: distribution certificate + provisioning, Xcode archive,
      TestFlight internal → external beta
- [ ] Fill `.well-known` TODOs (Team ID, Play signing SHA-256),
      verify universal/app links on devices
- [ ] Push: Firebase project, APNs key, sender implemented + tested
- [ ] Agora mobile SDK integrated + call QA (needs credentials B-04)

## Metadata (en + ne; hi optional)
- [ ] Title, short/long description (no guaranteed-prediction or
      healing claims; astrology disclaimer), keywords (iOS)
- [ ] Icon 1024×1024 from brand mark; feature graphic (Play)
- [ ] Screenshots from real devices/builds only (phone + tablet if
      supported): home, astrologers, panchang, kundli, wallet,
      consultation — no fabricated UI/data
- [ ] Category (Lifestyle), content rating questionnaire, target
      audience (adults; astrology + payments), ads declaration (none)

## Privacy & policy disclosures
- [ ] Play Data Safety + Apple Privacy Nutrition Labels matching
      reality: account (name/email/phone), birth details (sensitive —
      date/time/place), payment history, device/push token, chat
      content, diagnostics. Data encrypted in transit; deletion
      in-app (`DELETE /profile/account`) + web deletion URL for Play
- [ ] Account deletion tested end-to-end (store reviewers check)
- [ ] Permissions with rationale: camera/mic (calls/live),
      notifications, photos (avatar/attachments/KYC)
- [ ] **Payments/IAP decision** (api-contract.md): digital goods
      (coins/membership/AI/courses) vs external gateways; implement
      IAP + server receipt verification if required; declare in review
      notes. Physical goods/real-world services documented as exempt
- [ ] Astrology/fortune-telling policy: entertainment/disclaimer
      wording, no medical/financial certainty claims, AI labelled
- [ ] UGC moderation (live chat/stories/reviews): report/block flow
      and moderation SLA for store review
- [ ] Reviewer demo account (customer + astrologer) with seeded
      balance/content on staging; review notes explaining wallet,
      consultations, and any unavailable features honestly

## Release process
- [ ] Closed testing track (Play) / TestFlight with real astrologers
- [ ] Crash reporting (Sentry/Firebase Crashlytics, PII scrubbed),
      staged rollout %, force-update gate tested
      (`mobile.min_supported_version_*` settings)
- [ ] Rollback plan: halt rollout + server feature flags/maintenance
