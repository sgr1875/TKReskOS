# ADR-0003: Payment provider is PhonePe Standard Checkout (v2)

- **Status:** Accepted for sandbox integration. Production go-live waits for PhonePe UAT sign-off.
- **Date:** 2026-11-23
- **Decision ID:** D-22 (TKRestOS Master Prompt, section 36)
- **Decided by:** Product owner

## Context

The kiosk must complete orders with UPI. Forkiva has no payment-provider code and no webhook handling. The plan requires that the front end never declares payment success, and that webhooks are verified and replay-safe (PAYMENT-001, UPI-VERIFY-001).

## Decision

Use PhonePe Standard Checkout v2 (the `/checkout/v2/pay` API), starting with the sandbox environment.

Documented integration facts used by this ADR (source: developer.phonepe.com, checked 2026-11-23):

- **Authorization:** `POST /apis/pg-sandbox/v1/oauth/token` (sandbox) with `client_id`, `client_version`, `client_secret` and `grant_type=client_credentials`. Returns `access_token`, `expires_at` (epoch seconds) and `token_type` `O-Bearer`. Refresh before `expires_at`.
- **Create payment:** `POST /apis/pg-sandbox/checkout/v2/pay` (sandbox) with header `Authorization: O-Bearer <token>`. Amount is in paise. `merchantOrderId` is unique, at most 63 characters, letters, digits, `_` and `-` only.
- **Order status (fallback):** the Order Status API, used when no webhook arrives.
- **Webhook events:** `checkout.order.completed` and `checkout.order.failed`. Use the root-level `payload.state` and the `event` field, not strict deserialisation. Expect duplicate deliveries and make handling idempotent. The endpoint must use HTTPS and reply with 2xx within 3 to 5 seconds.
- **Production base URLs:** `https://api.phonepe.com/apis/identity-manager/v1/oauth/token` and `https://api.phonepe.com/apis/pg/checkout/v2/pay`.

## Open items (blocking)

1. **Webhook signature algorithm.** The docs say PhonePe signs the plain-text payload with the webhook Checksum Secret Key and sends `x-phonepe-checksum-key-id` and `phonepe-checksum-signature` headers. They do not name the algorithm. Do not implement verification until PhonePe confirms it, or a sandbox sample is available to test against.
2. **Sandbox credentials.** `client_id`, `client_version`, `client_secret`, and the HMAC webhook secret from the PhonePe Business Dashboard (Developer Settings, Test Mode on). These go in `.env` by the owner. They must not be sent in chat.
3. **Production approval.** PhonePe UAT and go-live steps.

## Consequences

- Forkiva never stores card or UPI credentials. The payment page is hosted by PhonePe, so the card data scope stays with PhonePe.
- An order is marked paid only from a verified webhook or a successful Order Status check. The kiosk shows success only after the server has that confirmation.
- The fire gate (FIRE-001) applies to kiosk orders. Payment confirmation releases the order to the kitchen automatically.
- Printing happens on the paid transition, through the existing print agent.
- Amounts are stored as decimal money in rupees. Paise appear only at the PhonePe boundary.
