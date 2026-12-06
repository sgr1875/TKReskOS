# Offline POS, phase 1 spec

Status: scoped, not built. Branch `offline-pos-kiosk`.

## Decisions (owner-confirmed)

- Pricing mode: mirror server pricing in the browser from a menu snapshot; server re-prices on sync; any mismatch goes to a review list and is never auto-corrected.
- Scope: POS register only (kiosk is phase 2).
- Order types offline: dine-in and takeaway.
- Offline payment: static UPI ID QR (`upi://pay?pa=...&am=...&cu=INR`) from the `upi_id` setting; staff enter the 12-digit UTR; recorded as paid with the UTR and synced later. No aggregator gateway offline.
- Disabled offline, applied only on sync: coupons, discounts, loyalty gifts, free-reward lines, delivery orders, serving-window items, spin/prize wheels, frequent-customer awards, stock deduction.

## Pricing mirror (phase 1 subset)

Mirrored in JavaScript, with the same cases run against PHP (shared fixture):
- Product unit price with option price deltas.
- Per-product tax: inclusive and exclusive, compound on exclusive.
- Global taxes configured for the branch (inclusive and exclusive, compound flag).
- Takeaway packing: per-product packing charge x qty, plus `takeaway_packing_flat`, only when `packing_enabled` is true.
- Rounding to the currency precision used by `Money`.

Anything outside this subset (see disabled list) blocks offline checkout with a message to go online.

Source of truth for the mirror: `Modules/Order/app/Pricing/Pricing.php`, `PricingItem.php`, `PricingTax.php`, `Modules/Order/app/Services/Checkout/CheckoutPricing.php`.

## Local queue

- IndexedDB store `offline_orders`: client key (UUID), full payload, created_at, price snapshot id, status (`pending`, `syncing`, `review`, `done`).
- Removed only after a 2xx from sync. Sync replays in creation order; the client key is the server's uniqueness check so retries return the existing order.

## Menu snapshot

- Stored per branch and menu with a refresh timestamp; shown on screen with its age.
- Prices older than the snapshot age limit are re-priced on sync and warned about on screen.

## Printing

- Default: browser print dialog per KOT and receipt (one click per ticket). Not yet confirmed by owner; switch to a local print agent if preferred.

## Build order and verification

1. Local queue with idempotency key; verify survives reload.
2. Menu snapshot with timestamp.
3. Pricing mirror plus shared fixture; both PHP and JS must pass the same cases.
4. Offline order screen (dine-in/takeaway, blocked-item messages).
5. UPI QR and UTR entry.
6. Sync worker: replay, idempotent server check, mismatch review list.
7. Test with the network offline (DevTools offline mode): take an order, reload, restore network, confirm exactly one server order.

## Not yet tested

Nothing in phase 1 is implemented or tested yet.

## Verification status (pricing mirror)

- Shared fixture: Modules/Pos/resources/assets/js/services/offlinePricing.fixture.json, 10 cases: plain, exclusive and inclusive product tax, global inclusive and compound tax, order-type filter, percent and fixed options, takeaway packing with flat charge, packing switch off, fractional prices.
- JS mirror: offlinePricing.parity.test.ts, 10/10 passing; offlinePricing.test.ts, 9/9 passing.
- PHP real engine: Modules/Order/tests/Feature/OfflinePricingParityTest.php runs each case through CheckoutPricing::calculate (the checkout entry point, which adds takeaway packing). Passing with 50 assertions in a scratch copy with phpunit.
- Totals are compared unrounded. The stored order total on create is the unrounded pricing total, so rounding to paise is still an open question for the screen and the DB column.
- Not yet covered: multiple options on one line, required-option rules, a product with several categories, and any discount or loyalty path (out of phase 1 scope).
