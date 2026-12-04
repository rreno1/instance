# Tabo

Local food ordering for pickup or delivery by the shop. Tabo does not collect payments, dispatch drivers, or change a shop’s delivery price after an order is placed.

## Layout

- `backend/`: Laravel 13 API. Controllers are grouped under `Api/V1`; its models, migrations, and order service own pricing, fulfillment, and status rules. MySQL is the production target; SQLite is available for isolated development and tests.
- `frontend/`: public PHP templates, flat customer/seller/admin pages, shared components, Tailwind, and page-specific vanilla JavaScript. Pages use the Laravel session and CSRF token through same-origin requests.
- The Laravel HTTP entry point is `backend/public/index.php`. Do not expose the repository, `backend/`, the database, or the templates as web roots.

## Start locally

Requirements: PHP 8.4 with the appropriate database driver and Composer 2. Use Node.js 22 or later only when rebuilding the CSS.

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

Copy a new environment file only for a fresh install. Use `php artisan test` in `backend/`; test data never comes from the original Supabase app.

## Sign-in and order flow

1. A seller signs in via Google, submits a shop, and adds menu items after approval.
2. An authorized administrator can review and approve the shop.
3. Customers browse open shops, sign in, and order from one shop at a time. Laravel checks menu items, prices, fulfillment, fees, and repeat submissions.
4. The seller sees fulfillment details for orders belonging to their own shop and advances each order through the allowed statuses. The buyer sees their own order history.

Set `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI` in the private backend environment. Register that exact callback with Google. Sign-in stays unavailable when credentials are not configured. There is no self-service admin provisioning or migration of Supabase users and orders in this branch of work.

## Hostinger preview

Use a separate site and isolated database. Publish only the Laravel public entry point and its public files. Keep the application, keys, database, and PHP templates outside the document root. Use HTTPS, `APP_DEBUG=false`, a fresh application key, and a secure session cookie. Configure Google separately when real preview logins are wanted. Do not migrate or import existing Tabo data for a preview.
