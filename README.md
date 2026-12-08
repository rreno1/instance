# Tabo

Local food ordering for pickup or delivery by the shop. Tabo does not collect payments, dispatch drivers, or change a shop’s delivery price after an order is placed.

## Layout

- `backend/`: Laravel 13 API. Controllers are grouped under `Auth`, `PublicCatalog`, `Customer`, `Seller`, and `Admin`; its models, migrations, and order service own pricing, fulfillment, and status rules. MySQL is the production target; SQLite is available for isolated development and tests.
- `frontend/`: public PHP templates, flat customer/seller/admin pages, shared components, Tailwind, and page-specific vanilla JavaScript. The frontend renders its navigation from the Laravel session; page scripts call the versioned API with session cookies and a CSRF token for writes.
- The Laravel HTTP entry point is `backend/public/index.php`. Do not expose the repository, `backend/`, the database, or the templates as web roots.

- `mobile/`: Expo/React Native customer and store app foundation. It consumes the Laravel API; no duplicated order or payment rules. See `mobile/README.md` for current scope and integration requirements.

## Start locally

Requirements: PHP 8.4 with GD and the appropriate database driver and Composer 2. Use Node.js 22 or later only when rebuilding the CSS.

```sh
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

The Tailwind artifact is checked in so the server needs no npm process. To refresh it, run `npm ci && npm run build` in `frontend/`.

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
