# Tabo

Local food ordering for pickup or delivery by the shop. Tabo does not collect payments, dispatch drivers, or change a shop’s delivery price after an order is placed.

## Layout

- `backend/`: Laravel 13 API. Controllers are grouped under `Auth`, `PublicCatalog`, `Customer`, `Seller`, and `Admin`; its models, migrations, and order service own pricing, fulfillment, and status rules. MySQL is the production target; SQLite is available for isolated development and tests.
- `frontend/`: dependency-free static landing page, served at `/landing` during the native migration.
- `backend/resources/legacy-web/`: temporary PHP/Tailwind operational templates and their original build configuration. Existing browser URLs remain unchanged for parity tests and secure account handoffs. Retire these templates only after all native roles work.
- The Laravel HTTP entry point is `backend/public/index.php`. Do not expose the repository, `backend/`, the database, or the templates as web roots.

- `mobile/`: one Expo/React Native app for customers, stores and administrators, with role-specific workspaces. It consumes the Laravel API; no duplicated order, authorization or payment rules. See `mobile/README.md` for current scope and integration requirements.

## v1.0 release direction

All operational roles are mobile-only at release. The website introduces Tabo and links to application distribution. Laravel/MySQL remains independent of presentation so future web and other form-factor clients can reuse the same versioned API. This is a target architecture, not a statement that native role parity or the landing-only transition is complete.

## Start locally

Requirements: PHP 8.4 with GD and the appropriate database driver and Composer 2. Use Node.js 22 or later for mobile development or rebuilding the legacy CSS.

```sh
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

The Tailwind artifact is checked in so the server needs no npm process. To refresh it, run `npm ci && npm run build` in `backend/resources/legacy-web/`. The landing page needs no build step.

Copy a new environment file only for a fresh install. Use `php artisan test` in `backend/`; the tests use synthetic records and fake notifications.

## Sign-in and order flow

1. Customers register, verify their email, sign in, and finish onboarding before ordering. Their saved payment preference supplies a checkout default. Cash is always available; eligible stores also offer manual wallet transfers.
2. Store owners register from a private, expiring admin invitation and submit business proof. They verify their email before admin review, then complete their storefront before opening.
3. Customers browse stores and products and place orders for pickup or delivery by that store.
4. Customers and stores use private order conversations. Customers can leave one review for a completed order, and the owning store can read it.
5. Administrators review documents and approve, reject, or suspend stores; the dashboard, account list, and audit log are restricted to admins.

Wallet checkout never moves money. The buyer pays after the store accepts the order, reports the reference, and waits for the store to verify the transfer and mark it paid.

See [MVP workflows](docs/MVP-WORKFLOWS.md) for the operating boundaries and preview limits.

Authentication uses encrypted Laravel sessions and email/password, with six-digit, single-use verification codes and email-only password reset. New passwords need at least 15 characters. Reset tokens are sent in link fragments so they are not included in HTTP access logs when the reset page opens. Existing reset links are still accepted. Configure a real mail transport and set `TABO_AUTH_MAIL_READY=true` in the private hosted environment before enabling registration, resend, or recovery. Use `MAIL_MAILER=log` only locally; do not take real credentials in a preview without mail configured. Admin access is assigned separately by a trusted operator. The legacy app and its accounts/orders are not migrated or modified.

## Hostinger preview

Use a separate site and isolated database. Publish only the Laravel public entry point and its public files. Keep the application, keys, database, and PHP templates outside the document root. Use HTTPS, `APP_DEBUG=false`, a fresh application key, and a secure session cookie. Configure transactional mail separately before enabling real sign-up and recovery. Do not migrate or import existing Tabo data for a preview.
