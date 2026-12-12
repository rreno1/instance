# Tabo mobile

One native app for existing customer, store and admin roles, using Expo and React Native. Laravel remains the authoritative service for pricing, fulfillment, access, payment and order transitions. All operational workspaces are mobile-only at v1.0 release; the website is a landing page.

## Current status

Customer Explore, store menu and cart are implemented against the real public catalog and order APIs. Explore is store-first; the welcome banner and up to four currently available stores form a manually swipeable carousel. Native customer sign-in is session-only in this UI pass; account recovery, durable secure session storage, complete orders/payment and messaging workspaces, and store/admin workspaces remain release blockers. Wallet selection is shown when supported by the store, but wallet order submission is intentionally blocked until reporting and verification screens exist. Cash checkout uses the actual Laravel order API. Cart and retry state are session-only; release requires durable recovery from interrupted submissions. No fake data or direct MySQL connections.

## Setup

Use Node 22 and the Expo SDK 55-compatible dependency set. Install dependencies, generate and commit the package lock, copy .env.example to .env, set EXPO_PUBLIC_API_ORIGIN to the existing HTTPS Laravel origin, then run npm run typecheck and npm start. The package identifier is provisional until store registration.

## Integration boundaries

- Use the bearer token returned by Laravel login, store it in OS secure storage, and implement logout and expiry handling; enforce the existing verified-email and onboarding requirements server-side.
- Reuse the current versioned catalog, orders, shop, wallet, messages, reviews and admin endpoints. Introduce only the transport/authentication changes required for native access.
- Preserve single-store cart, pickup/store delivery, cash and manual QR verification, existing order status rules, store applications and admin review. No new operational features.
- Use a bottom contextual search/checkout control, large navigation items and direct next actions. Keep confirmation for money movement and irreversible decisions.
- Implement the existing admin dashboard, user listing, invitation and application review, private document access and audit log as native screens. Use server-authorized access, secure credential storage and explicit confirmation for consequential actions; do not persist private documents in shared device storage or logs.
- The operational web screens have been removed from source. The public landing page and technical account-link endpoints remain. Do not deploy or release until all three native workspaces and secure email/invitation/recovery handoffs pass end-to-end tests.
- Dependencies, typecheck, native build and device smoke tests are not yet verified.

## Source structure

- `src/core/api/`: shared HTTPS endpoint configuration.
- `src/core/theme/` and `src/core/format/`: common design tokens and formatting.
- `src/features/catalog/`: catalog types, API adapter, state hook and native screen. Future customer, store, admin and authentication modules follow the same separation without duplicating Laravel rules.
