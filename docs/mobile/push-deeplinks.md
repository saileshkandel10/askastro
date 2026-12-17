# Push Notifications & Deep Links

## Push — backend ready, sender not built
Done (Phase 12): `mobile_devices` table + `POST/PUT/DELETE/GET
/api/v1/devices` (platform, push token/provider, app/build version,
OS, model, locale, timezone, notifications_enabled). Push tokens are
never echoed back; a token re-registered to another account detaches
from the old one; logout/logout-all/delete remove registrations.

Not done (needs accounts): FCM project (Android + iOS via APNs key),
APNs auth key (.p8) + bundle ID, `firebase_messaging` in the app,
server sender (FCM HTTP v1 with service-account OAuth; prune
UNREGISTERED tokens; respect notification preferences + marketing
opt-in exactly like `NotificationDeliveryService`; log deliveries
honestly — never mark sent without provider 2xx). Web push (Phase 11)
is a separate channel and stays.

Payload contract (proposed): `{title, body, data:{type, id, route}}`
where `route` is an in-app path from the deep-link table below.
Categories mirror existing preferences: account, consultation, puja,
shop, courses, membership, support, marketing, general. Consultation
incoming-request pushes are time-sensitive: use high priority +
Android full-screen-intent only if policy allows; otherwise rely on
in-app Reverb/polling while foregrounded.

## Deep links
Custom scheme (works without store accounts): `askastro://`
- `askastro://astrologers/{slug}`, `askastro://consultations/{uuid}`,
  `askastro://wallet`, `askastro://panchang`, `askastro://kundli`,
  `askastro://live/{id}`, `askastro://puja/{slug}`,
  `askastro://shop/{slug}`, `askastro://courses/{slug}`,
  `askastro://support/{uuid}`, `askastro://notifications`

Universal Links (iOS) / App Links (Android) on the production domain
for the same paths as web URLs (`/astrologers/*`, `/e-puja/*`,
`/shop/*`, `/courses/*`, `/blog/*`, `/live/*`, `/pages/*`).
Placeholder files are committed at `public/.well-known/
apple-app-site-association` and `public/.well-known/assetlinks.json`
with TODO markers (Apple Team ID, Play signing SHA-256, final
package/bundle ID `com.askastro.app`). They will not verify until
those values are real — that is expected. Serve AASA as
`application/json` without redirect; verify with Apple's validator
and `adb shell pm get-app-links` after signing exists.
Auth-required links: store pending route, complete login, then navigate.
