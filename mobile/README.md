# Tabo mobile

One native app for existing customer, store and admin roles, using Expo and React Native. Laravel remains the authoritative service for pricing, fulfillment, access, payment and order transitions. All operational workspaces are mobile-only at v1.0 release; the website is a landing page.

## Current status

Customer Explore, store menu and cart use the Laravel catalog and order APIs. Explore is store-first; the welcome banner and up to four available stores form a manually swipeable carousel. Customer Orders now includes active/history lists, order details, payment status, protected wallet QR and transfer-reference reporting for existing eligible orders, and completed-order reviews. Messages includes a paginated inbox, order conversations, sending and read markers. Store order management and manual wallet verification are implemented, and eligible wallet checkout is enabled in source. Cash checkout uses the Laravel order API. Customer registration, email verification, password reset by pasting the original HTTPS link, onboarding and profile editing use existing Laravel endpoints. Bearer tokens and unresolved order payloads are stored in OS secure storage; public cart data uses local device storage. Pending requests are persisted before submission and retried with the same request ID. The original customer may also resolve an uncertain checkout: Laravel returns the existing order or atomically closes the unused request ID so a late request cannot create an order. The additive closed-order-request migration must be applied before use. Store workspace supports approved, onboarded stores: orders, payment decisions, menu editing, messaging, store settings, wallet QR upload, reviews and sign out. Store invitation registration and approved-store onboarding now have two-step native forms, with business document and required storefront image upload, optional wallet QR, and application-status refresh. Registration uses the private HTTPS invitation pasted into the app; email verification and administrator approval are still required by Laravel. Admin workspace now includes the live overview, paginated applications and stores, protected business-document preview, store approval/rejection/suspension, email search and read-only user details, private invitation generation and sharing, audit history, and account/sign out. PDF viewing requires a custom native development/release build (not Expo Go); documents use a temporary app-private cache removed on viewer exit and cleaned before any workspace is shown on app startup and on admin workspace startup. Automatic invitation/recovery-link opening, native device verification remains a release blocker. No fake data or direct MySQL connections.

## Setup

Use Node 22 and the Expo SDK 55-compatible dependency set. Install the reviewed lock with npm ci, copy .env.example to .env, set EXPO_PUBLIC_API_ORIGIN to the existing HTTPS Laravel origin, then run npm run typecheck and npm start. The package identifier is provisional until store registration.

## Integration boundaries

- Use the bearer token returned by Laravel login, store it in OS secure storage, and implement logout and expiry handling; enforce the existing verified-email and onboarding requirements server-side.
- Reuse the current versioned catalog, orders, shop, wallet, messages, reviews and admin endpoints. Introduce only the transport/authentication changes required for native access.
- Preserve single-store cart, pickup/store delivery, cash and manual QR verification, existing order status rules, store applications and admin review. No new operational features.
- Use a bottom contextual search/checkout control, large navigation items and direct next actions. Keep confirmation for money movement and irreversible decisions.
- Implement the existing admin dashboard, user listing, invitation and application review, private document access and audit log as native screens. Use server-authorized access, secure credential storage and explicit confirmation for consequential actions; do not persist private documents in shared device storage or logs.
- The operational web screens have been removed from source. The public landing page and technical account-link endpoints remain. Do not deploy or release until all three native workspaces and secure email/invitation/recovery handoffs pass end-to-end tests.
- The reviewed dependency candidate passed npm audit, Expo compatibility, TypeScript, Android/iOS exports and native Android release compilation. The exact tested lock and package manifest are committed. Real-device smoke tests and iOS native compilation remain unverified.

## Source structure

- `src/core/api/`: shared HTTPS endpoint configuration.
- `src/core/theme/` and `src/core/format/`: common design tokens and formatting.
- `src/features/catalog/`: catalog types, API adapter, state hook and Explore/store/cart screens.
- `src/features/customer/`: customer account, persistence, order and conversation screens using the shared API request helper. 
- `src/features/store/`: store enrollment and workspace using the same API and conversation component.
- `src/features/admin/`: administrator overview, store review, user listing, invitations, audit and private document viewer.

Android backup is disabled in the native configuration. The app overlays its content while backgrounded and closes private document viewers; verify actual native app-switcher behavior on Android/iOS. These are not guarantees against screenshots on a compromised device.

## Performance pass

Active store refreshes request the menu only on the Menu tab. The seller shop response includes its public cover URL, avoiding a separate application-status request for active stores; denied access falls back to the existing application-status endpoint. Opening ordinary detail screens uses already-loaded data; mutations and explicit refresh still revalidate with Laravel. The product list uses native virtualization. Independent local restore reads run concurrently. These are source-level improvements; measure actual startup, rendering, bundle size and production response latency in a native build before release.

## Verification workflow

The repository's manually dispatched Tabo verification workflow runs the locked Composer audit, PHP syntax, Laravel regression suite, isolated HTTP smoke test, npm audit, Expo compatibility and TypeScript checks, Android/iOS JS exports and Android release APK and AAB compilation. It does not deploy, use production credentials, or publish an APK. Download the evidence artifacts from the specific workflow run; the npm lockfile is committed, and future installs use npm ci. An export is not an iOS native build, and the verification APK contains a deliberately invalid API origin. Real device startup, API integration, and runtime performance remain separate release gates.

## Release polish

The first CI export contained every icon font even though only Ionicons is used. All six screen modules now import Ionicons directly. The isolated mobile-polish workflow evaluates patched glob, minimatch, zod and blob-util dependencies without downgrading Expo or upgrading React Native major versions. It generates a candidate lock and compares actual bundle sizes, then attempts release-mode APK/AAB compilation with a deliberately non-production API origin. Candidate dependency changes are not applied to the application until compatibility, audits and native builds are reviewed. No build from this workflow is distributed.

The successful mobile candidate run 48969018390 reported zero npm advisories, Android export 2,627,513 bytes (60.49% below baseline), iOS export 2,617,311 bytes (60.58% below baseline), Android release APK 82,786,087 bytes and AAB 54,770,560 bytes. The candidate manifest and lock were adopted byte-for-byte, verified by Git blob SHA. These builds are not signed distribution deliverables and use a non-production API origin. The three temporary dependency preparation/adoption workflows are removed after this adoption; the permanent verification workflow remains read-only.

## Signed Android release pipeline (Compi pattern)

Expo account/project: `@rreno35/tabo`; source destination `renoir35/tabo`; public assets only in `renoir35/tabo-releases`. GitHub runs EAS local compilation; Expo supplies remote credentials/version management. The manual `android-local.yml` workflow is intentionally gated to the new source repository. Configure Actions secret `EXPO_TOKEN`, repository variables `TABO_EXPO_PROJECT_ID` (existing project UUID), `TABO_API_ORIGIN` (actual HTTPS backend origin), `TABO_ANDROID_SIGNER_SHA256` (trusted Tabo certificate digest). Provision Tabo's own Android signing credential in Expo first. Never copy Compi credentials. A first release requires clean install and startup; subsequent releases require the most recent release tag and in-place upgrade verification, matching signer, increasing versionCode and clean installation. APK signature, ZIP integrity, 16 KB ZIP alignment and SHA-256 are checked. Manual `android-release.yml` publishes only a verified successful build to the separate initialized releases repository, with a fine-grained `TABO_RELEASE_TOKEN` scoped to that repository's Contents write. A verified build is not proof of functional integration or full Play Store compliance. Preview and production OTA profiles use separate EAS channels with fingerprint runtime compatibility. The OTA workflow is manual-only, restricted to the new source repository, gated by the matching GitHub environment and TABO_OTA_ENABLED=true. Set that variable only after the corresponding installed native build and OTA path have been verified; production requires separate approval. Set matching public TABO_EXPO_PROJECT_ID and EXPO_PUBLIC_API_ORIGIN in the corresponding EAS preview/production environments and GitHub variables before publishing. No builds or releases are triggered automatically by these workflows.

No native builds, releases or OTA publications are triggered by configuration changes. The existing verification workflow is manual-only while preparing release settings.

OTA preparation resolved and locked expo-updates 55.0.33 in run 48973331606. Expo compatibility, TypeScript and npm audit passed; no bundle export or native compilation was performed. The temporary dependency-lock preparation workflow was removed. Actual OTA operation requires a newly installed native build and explicit publish approval.

## Configuration-only preflight

After migration, manually run `Tabo configuration preflight (no build)` in `renoir35/tabo`. It checks setting presence and formats without printing credentials, installs the lock, audits and typechecks, verifies configured Expo identity and access, and checks read access to the initialized public releases repository. It never compiles, deploys, publishes OTA, or creates a release. Optional live API checks use only HTTPS GET requests to health/catalog/orders after deployment; a real catalog response validates a database-backed route. Certificate format and read access do not prove the remote keystore identity or release-token write permission. Validate those separately before distribution.
