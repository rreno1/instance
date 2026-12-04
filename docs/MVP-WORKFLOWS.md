# Tabo MVP workflows

Laravel and MySQL are authoritative. The PHP/Tailwind frontend uses the Laravel session and a versioned, same-origin API with CSRF for mutations. Local tests and the isolated preview can use SQLite; no real records or business documents are copied into the preview.

## Customer

1. Register with email/password. Registration does not sign in the user.
2. Verify the email with a six-digit code, then sign in.
3. Complete the customer profile and choose cash or e-wallet as an order-payment preference. This is not a payment: Tabo never asks for card numbers, wallet credentials or PINs and never processes charges.
4. Open the storefront, browse products and place a single-store order. A store sets pickup and may offer its own delivery. Tabo does not assign riders or manage delivery in this MVP.
5. Use order history and the private order thread. A completed order is eligible for one store review.

## Store

1. Contact the operator outside Tabo. An administrator creates and shares a dedicated expiring invitation; there is no public store sign-up.
2. Register from the invitation and submit the requested business proof. The proof is private and is not an image in the public store profile.
3. Verify the email, then wait for approval. A pending or rejected store cannot publish products. A suspended store cannot take new orders.
4. After approval, finish the store profile before opening the store: use a profile image, cover image, and a pickup or store-delivery setting. Add products in the store workspace.
5. Use the inbox for order messages and unread counts; see reviews received. Chats are scoped to the buyer and store on the same order, not the general public. Tabo does not send SMS, push alerts, or payments in this phase.

## Admin

- Dashboard: simple counts for customer accounts, orders, and store statuses.
- Users: review account roles and verification status; no easy-to-misuse impersonation or deletion.
- Stores: create invitations, review documents, approve or reject verified applications, and suspend an approved store. Store status changes are written to the audit log.
- Audit log: administrative actions, actor and target identifiers, and timestamps. Verification codes, invitation secrets, document contents, and private order messages do not belong in audit entries.

## Preview limits

Configure a real transactional email transport before enabling live registration and recovery. Do not collect real business documents or enable accepting real orders until private-file access, MySQL backup/restore, and deployment readiness are verified.
