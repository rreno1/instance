# Tabo MVP workflows

Laravel and MySQL are authoritative. The native application uses the versioned Laravel API over HTTPS with revocable bearer credentials. Local tests and the isolated preview can use SQLite; no real records or business documents are copied into the preview.

## Customer

1. Register with email/password. Registration does not sign in the user.
2. Enter the six-digit email code on the same registration screen, then sign in. If you leave before verifying, sign in with the password you chose to resume.
3. Complete the customer profile and choose cash or e-wallet as an order-payment preference. This is not a payment: Tabo never asks for card numbers, wallet credentials or PINs and never processes charges.
4. Open the storefront, browse products, then place a single-store order from Cart. A store sets pickup and may offer its own delivery. Tabo does not assign riders or manage delivery in this MVP.
5. Use order history and the private order thread. A completed order from an approved store is eligible for one store review. An uncertain checkout can be retried with the same request ID, or resolved by the original customer; the server recovers an existing order or closes that request ID before cart editing resumes.

## Store

1. Contact the operator outside Tabo. An administrator creates and shares a dedicated expiring invitation; there is no public store sign-up.
2. Register from the invitation and submit the requested business proof. The proof is private and is not an image in the public store profile.
3. Enter the six-digit email code on the same application screen, then sign in to see the approval status. A pending or rejected store cannot publish products. A suspended store cannot take new orders.
4. After approval, finish the store profile before opening the store: use a profile image, cover image, and a pickup or store-delivery setting. Add products in the store workspace.
5. Use the inbox for order messages and unread counts; see reviews received. Chats are scoped to the buyer and store on the same order, not the general public. Tabo does not send SMS, push alerts, or payments in this phase.

## Admin

- Dashboard: simple counts for customer accounts, orders, and store statuses.
- Users: review account roles and verification status; no easy-to-misuse impersonation or deletion.
- Stores: create invitations, review documents, approve or reject verified applications, and suspend an approved store. Store status changes are written to the audit log.
- Audit log: administrative actions, actor and target identifiers, and timestamps. Verification codes, invitation secrets, document contents, and private order messages do not belong in audit entries.

## Preview limits

Configure a real transactional email transport before enabling live registration and recovery. Do not collect real business documents or enable accepting real orders until private-file access, MySQL backup/restore, and deployment readiness are verified.

## Manual wallet payment

- Sellers can add a reusable, amount-free Philippine wallet QR during onboarding or in Manage shop. Cash remains available. Tabo validates and recreates the QR image but does not verify ownership; the seller attests that the receiving account belongs to the store.
- Checkout offers wallet only when a store has a configured QR. The order captures the QR version and exact peso total. It is visible only to the buyer and only once the store accepts the order. Replacing a store QR applies to new orders only.
- The buyer transfers in their own wallet app, then reports the transaction reference. An unread system notification appears in the selling store's Messages inbox; reported transfers also surface at the top of Seller Orders. Reporting never marks an order paid.
- The seller checks the exact amount and reference in their own wallet before confirming. Otherwise the seller can mark the transfer not found and the buyer can correct and resubmit the reference without paying again. A confirmed reference cannot be used for another order at the same store.
- Wallet orders cannot move to preparation until the selling store confirms payment. Tabo does not initiate payments, hold money, or issue refunds. Cash orders do not use the QR payment workflow.

## v1.0 operational scope lock

Keep the existing customer, store and admin roles and workflows above. The release direction is one mobile-only application for customer, store and admin roles, with a public landing page as the only web product surface. Do not introduce new services, dispatch, payment processing or additional operational roles. Prioritize existing workflow correctness, authorization, safe retries, actionable orders before history, performance, accessible touch targets and fewer interactions. This direction is not a claim that native apps are already implemented.

All roles keep their existing responsibilities; the native interface presents the next relevant action and hides unrelated role controls. Prioritize three taps or fewer for routine actions, but retain necessary confirmations and private-document protections for administrative and payment decisions. Admin invitations, document review, account listings and audit history must achieve native parity before release. Server-side authorization is mandatory regardless of the UI. Keep secure email verification, invitation and account-recovery handoffs working; technical link endpoints are not web workspaces. The operational browser screens have been removed from source; do not deploy until native replacements pass end-to-end tests. Laravel remains the reusable backend for future clients.
