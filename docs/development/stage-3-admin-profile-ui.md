# Stage 3 — Admin Panel UI + Profile UI + Navigation

Date: 2026-12-14 · Builds on Stage 2 backend. Stage 4 = docs/verification.

## Admin panel (`/admin`, permission-filtered sidebar, per-route `permission:` middleware)

- Dashboard: extended real counts (users by role/status, recent users/audit,
  feature-flag state, settings completeness). Global search now covers users,
  roles, settings, countries, currencies, locales and feature flags, each
  section only when the actor holds its view permission; results link to real
  detail/index pages.
- Users (`admin.users.*`): server search/filter/sort/pagination, create,
  detail (profile/devices/consents/audit), edit (role sync, status, optional
  password), delete with confirm. Protections: no self-delete or
  self-suspend, last super_admin cannot be deleted/suspended/stripped, only a
  super_admin can grant/edit/delete super_admin access. Deletion is a hard
  delete — all user-owned tables cascade, audit actor is nullOnDelete,
  tokens/notifications/sessions cleaned explicitly. **Revisit when wallet/
  ledger records exist: users with financial history will need
  deactivate-only handling.**
- Roles (`admin.roles.*`): counts, create/edit with grouped permission
  checkboxes, detail with users. System roles: slug immutable, delete
  protected; roles with users delete-protected. Admin lacks `roles.delete`
  and `permissions.update` per the seeded matrix (unchanged).
- Permissions (`admin.permissions.*`): grouped/searchable index with roles
  holding each permission; edit name/group/description only, slug immutable.
- Countries / Currencies / Languages (`admin.countries|currencies|locales.*`):
  generic reference CRUD (shared controller + Vue pages driven by field
  definitions), search + active filter + pagination, unique-code validation
  (codes upper-cased before validation). Delete protected when referenced
  (country in profiles/addresses, currency in countries/settings, locale in
  users) or default. Set-default is transactional with row locking, exactly
  one default, and syncs `platform.default_currency` /
  `platform.default_locale` settings.
- Configuration center (`/admin/settings`): rebuilt on `groupedSettings` —
  group tabs, typed inputs (toggle, number, selects for locale/currency/
  timezone/date+time format/mailer/encryption/default role, logo/favicon
  upload with preview + remove, encrypted write-only masked, textarea/JSON,
  colour pickers), save per group, confirm dialog when maintenance/
  registration toggles change, validation errors shown, read-only mode for
  `settings.view`-only staff (e.g. finance_manager). Setting labels are
  i18n keys (`app.admin.setting_*`); group descriptions come from the DB.
- Feature flags (`admin.feature-flags.*`): state/rollout list, toggle switch
  with confirm, create/edit, delete. Seeded flags (FeatureFlagSeeder keys)
  are delete-protected and key-immutable; custom flags are deletable.
- Audit logs (`admin.audit-logs.*`): read-only index (search, actor, action,
  subject type, date range) + detail (changes/context JSON, IP, user agent).
- Notification templates (`admin.notification-templates.*`): filter by
  key/locale/channel, create/edit/delete, duplicate key+locale+channel
  rejected, preview rendered with sample placeholders.
- Translations (`admin.translations.*`): browse app/auth lang-file keys per
  locale (search, source filter, pagination), file vs DB-override indicator,
  edit override inline, remove override to restore the file value.
- Admin profile (`/admin/profile`, `/admin/profile/devices`): same profile
  pages/backend in AdminLayout, incl. devices section.
- Every admin mutation is audit-logged via `AdminManagementService`
  (`app/Modules/Admin/Services/`), shared by web + API.

## API parity

Added `/api/v1/admin/users`, `/roles`, `/feature-flags` (incl. toggle) and
`/audit-logs` (read-only) with the standard envelope and per-route permission
middleware, reusing the same form requests + audited service as the web panel.
Not yet mirrored in the API (web-only for now): permissions, countries,
currencies, locales, notification templates. Settings + translations API
already existed from Stage 2.

## Customer / astrologer UI

- Profile page: personal details (avatar upload+preview, locale/timezone/
  country selects, gender, DOB, bio), addresses CRUD (add/edit/delete/set
  default with confirm dialogs; also standalone `/profile/addresses`),
  consents (marketing/cookies/data-processing toggles; terms/privacy shown
  read-only with version), change password, devices link (admin profile
  embeds the device manager). Devices page: revoke with confirm,
  logout-other-devices behind a password-confirm modal.
- Layouts: AdminLayout nav is permission-filtered; Customer/Astrologer nav =
  dashboard/profile/addresses/devices (+ cross-links when permitted); public
  header admin link is permission-based, mobile menu includes profile links;
  sidebar scrolls for long admin nav. Flash messages extracted to
  `Components/ui/FlashMessages.vue` (shared `flash` prop). Tables reuse
  DataTable + Pagination with server-side props.

## i18n

All new labels in `lang/{en,ne,hi}/app.php` (+ device strings in `auth.php`);
parity verified (464 app keys, 98 auth keys per locale). No hardcoded
user-facing strings in the new Vue pages (proper nouns/codes excepted;
setting group descriptions and permission/role names are DB data with i18n
fallbacks for seeded slugs).

## Tests / verification

New: `AdminPanelTest` (permission matrix across all admin sections for
customer/support_agent/content_manager/admin/super_admin, users/roles/
permissions CRUD + protections + audit, dashboard/search),
`AdminReferenceDataTest` (countries/currencies/locales/flags/templates/
translations/audit/settings), `AdminApiTest`, `ProfileUiTest` (ownership,
set-default, avatar/password/consents, device revoke, layout props).
Full suite: **108 passed (1,458 assertions)** on SQLite and on MySQL 8
(`ask_astro_testing`). `npm run build` succeeds. Smoke via `php artisan
serve`: guest `/admin` → 302 `/login`, `/login` 200, `/` 200,
`/api/v1/health` ok (DB+Redis).

## Pending / notes for Stage 4

- API parity for permissions/reference-data/templates (above) if desired.
- Setting group descriptions + permission names/descriptions are English DB
  data; translate if the admin UI must be fully localized.
- User hard-delete must be revisited before financial records ship.
- JS bundle >500 kB warning (eager page glob from Phase 1) — consider lazy
  page imports in a later phase.
