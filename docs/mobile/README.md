# ASK ASTRO Mobile Package (Phase 12)

Flutter/Dart SDK was **not available** in the build environment, so the
app in `../../mobile/` is an **unverified scaffold**: real core screens
+ typed API services, never compiled, analyzed, or run. This folder is
the handover package for the developer who picks it up with an SDK.

- `architecture.md` — app architecture, state, storage, flavors decision
- `api-contract.md` — verified endpoint inventory mapped to screens,
  auth/token lifecycle, realtime + payment rules
- `openapi.yaml` — curated OpenAPI 3.1 for core mobile endpoints
- `screen-spec.md` — screen-by-screen spec, customer + astrologer
- `localization.md` — en/ne/hi plan
- `push-deeplinks.md` — FCM/APNs + universal/app links plan and TODOs
- `store-release-checklist.md` — Play/App Store metadata, privacy,
  signing, screenshots, review risks (payments/IAP, astrology claims)
