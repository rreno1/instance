# Tabo

Local food ordering for pickup or delivery by the shop. Tabo does not collect payments, dispatch drivers, or change a shop’s delivery price after an order is placed.

## Locked v1.0 architecture

Keep Tabo close to a fresh Laravel installation: Laravel 13, MySQL in production (SQLite for isolated tests), and one Expo/React Native application.

- `backend/database/migrations/` and `database/seeders/`: schema and seed data.
- `backend/app/Models/`: data and relationships.
- `backend/app/Http/Controllers/`: request validation, authorization where appropriate, transactions and business operations. Group by existing roles or related operations only.
- `backend/app/Http/Middleware/`: authentication and access gates.
- `backend/config/cors.php`: explicit stateless CORS policy; native clients use the HTTPS API with bearer tokens, not browser sessions.
- `backend/routes/api.php`: the only application route file. Keep existing paths and API contracts, including the landing page and technical account-link handoffs.
- `backend/resources/views/landing.blade.php`: public landing page only; CSS in `backend/public/`. Serve only `backend/public/` as the web root.
- `mobile/`: one Expo app with customer, store and admin workspaces. Consume Laravel APIs; never duplicate authoritative pricing, fulfillment, payment, status or access rules.

Request flow: mobile → API routes → middleware → controllers → models/database → JSON response.

No service layer, repository pattern, redundant abstractions, additional application route files, starter kits or separate operational web frontend. Retain necessary Laravel infrastructure, security, notifications, migrations and tests. Do not add features or change the existing business rules during structural cleanup.

**Consolidation status:** The seven legacy service classes have been consolidated into their responsible controllers and models. The landing and session response handlers now reside in controllers, and `config/cors.php` is explicit. Existing routes, transactions, security rules, migrations and data structures are retained; regression execution remains required before release.

## v1.0 release direction

All operational roles are mobile-only at release. The website introduces Tabo and links to application distribution. Laravel/MySQL remains independent of presentation so future web and other form-factor clients can reuse the same versioned API. The browser workspace has been removed from source; all three native workspaces are implemented in source, with end-to-end verification pending. Do not deploy this revision as a production replacement until the mobile workflows are implemented and tested.

## Start locally

Requirements: PHP 8.4 with GD and the appropriate database driver and Composer 2. Use Node.js 22 or later for mobile development.

```sh
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

The landing page needs no build step.

Copy a new environment file only for a fresh install. Use `php artisan test` in `backend/`; the tests use synthetic records and fake notifications.

## Sign-in and order flow

1. Customers register, verify their email, sign in, and finish onboarding before ordering. Their saved payment preference supplies a checkout default. Cash is always available; eligible stores also offer manual wallet transfers.
2. Store owners register from a private, expiring admin invitation and submit business proof. They verify their email before admin review, then complete their storefront before opening.
3. Customers browse stores and products and place orders for pickup or delivery by that store.
4. Customers and stores use private order conversations. Customers can leave one review for a completed order, and the owning store can read it.
5. Administrators review documents and approve, reject, or suspend stores; the dashboard, account list, and audit log are restricted to admins.

Wallet checkout never moves money. The buyer pays after the store accepts the order, reports the reference, and waits for the store to verify the transfer and mark it paid.

See [MVP workflows](docs/MVP-WORKFLOWS.md) for the operating boundaries and preview limits.

Authentication uses revocable, hashed, 30-day bearer tokens and email/password, with six-digit, single-use verification codes and email-only password reset. New passwords need at least 15 characters. Reset tokens are sent in link fragments so they are not included in HTTP access logs when the reset page opens. Existing reset links are still accepted. Configure a real mail transport and set `TABO_AUTH_MAIL_READY=true` in the private hosted environment before enabling registration, resend, or recovery. Use `MAIL_MAILER=log` only locally; do not take real credentials in a preview without mail configured. Admin access is assigned separately by a trusted operator. Existing migrations and business records remain intact; old browser sessions are no longer accepted. The native app uses secure credential storage and manual account-link entry; automatic app-link handoff and runtime verification remain outstanding.

## Hostinger preview

Use a separate site and isolated database. Publish only the Laravel public entry point and its public files. Keep the application, keys, database, and PHP templates outside the document root. Use HTTPS, `APP_DEBUG=false`, a fresh application key, and a securely configured API. Configure transactional mail separately before enabling real sign-up and recovery. Do not migrate or import existing Tabo data for a preview.

## Security baseline

The API applies no-store headers to private responses and errors, with public catalog caching retained. The private disk has no generic signed serving route. Store approvals require the underlying document to exist. Password reset attempts are limited by normalized email and IP; order creation and invitations have dedicated rate limits. Cross-origin browser access is denied by default; set `TABO_CORS_ORIGINS` only to explicitly trusted origins if needed. Debug output is permitted only in local/testing environments. Production must still enforce HTTPS at the host, keep `backend/public` as the sole document root, protect and back up the database/private storage, use real mail, and run dependency advisories, authorization regressions and native-device checks before release.
