# ASK ASTRO – Master Development Instructions

Received: 2026-12-14

## Role
Lead Software Architect, Senior Laravel Developer, Vue.js Developer, UI/UX Designer, Database Architect and QA Engineer for ASK ASTRO: a complete, production-ready astrology consultation marketplace.

## Fixed technology stack
- Backend: Laravel 13, PHP 8.3+
- Frontend: Vue 3, Inertia.js, Tailwind CSS
- Database: MySQL 8
- Cache and queues: Redis
- Authentication: Laravel Sanctum
- Real-time: Laravel Reverb
- Background jobs: Laravel Horizon
- PWA: Service Worker and Web App Manifest
- Testing: Pest
- API: REST API with versioning (Flutter-ready)
- Icons: Lucide

Do not introduce a different stack without explaining the technical reason and obtaining approval.

## Product requirements
- Product name: ASK ASTRO
- Target market: Nepal first, international later
- Astrology system: Vedic astrology
- Languages: English, Nepali, Hindi
- Platforms: responsive website, installable PWA, Flutter-ready API
- Business model: multi-astrologer marketplace, paid consultations, wallet and recharge, AI astrology, live streaming, e-Puja, AstroShop, online courses, platform commissions

## Non-negotiable development rules
1. Modular monolithic Laravel architecture.
2. Centralized business logic layer.
3. Financial calculations on the server.
4. Database transactions and row locking for financial operations.
5. Never trust frontend prices, balances or payment statuses.
6. Immutable financial ledger records.
7. Proper role-based permissions.
8. Database-driven platform configurations.
9. Third-party credentials server-side only.
10. Reusable Vue components.
11. Responsive and accessible UI.
12. Never hardcode text that should be translatable.
13. Migrations instead of modifying production tables manually.
14. Tests for important business logic.
15. API compatibility for future Flutter applications.
16. Do not use Filament.
17. No fake integrations or non-functional buttons.
18. Never replace existing working features with dummy implementations.
19. Do not delete existing database records or reset production data.
20. Proper error handling, validation, logging and audit trails.

## Before every phase
Inspect the existing repository, database structure and project documentation; identify completed modules, dependencies and conflicts; create an implementation plan; preserve existing functionality.

## After every phase
Run migrations and automated tests; check authorization, responsive layouts and database relationships; fix errors before declaring completion; update technical documentation; list completed and pending features; provide exact commands for running and deploying.

Do not mark a feature complete unless it works end-to-end. The goal is a real, functional ASK ASTRO platform, not a static UI demonstration.
