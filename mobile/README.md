# Tabo mobile

One native app for existing customer and store roles, using Expo and React Native. Laravel remains the authoritative service for pricing, fulfillment, access, payment and order transitions. The admin stays in the browser.

## Current status

Initial native foundation only: a read-only paginated public catalog, bottom search, loading/error/retry states, and safe-area layout. No mock checkout, fake accounts, admin screens, new features, or direct MySQL connections.

## Setup

Use Node 22 and the Expo SDK 55-compatible dependency set. Install dependencies, generate and commit the package lock, copy .env.example to .env, set EXPO_PUBLIC_API_ORIGIN to the existing HTTPS Laravel origin, then run npm run typecheck and npm start. The package identifier is provisional until store registration.

## Integration boundaries

- Do not replicate the web session cookie or bypass CSRF. Design and test native authentication with revocable credentials stored in OS secure storage; enforce the existing verified-email and onboarding requirements server-side.
- Reuse the current versioned catalog, orders, shop, wallet, messages and reviews endpoints. Introduce only the transport/authentication changes required for native access.
- Preserve single-store cart, pickup/store delivery, cash and manual QR verification, existing order status rules, store applications and admin review. No new operational features.
- Use a bottom contextual search/checkout control, large navigation items and direct next actions. Keep confirmation for money movement and irreversible decisions.
- Do not remove the existing web screens until the mobile workflows have passed end-to-end tests. The intended final web scope is landing and admin.
- Dependencies, typecheck, native build and device smoke tests are not yet verified.
