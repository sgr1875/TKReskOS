# Swiggy / Zomato aggregator intake

Status: intake built against a local simulator. Not yet connected to any platform.

## What exists
- `POST /api/v1/aggregators/{swiggy|zomato}/webhook`: public, HMAC-SHA256 over the raw body in header `X-Aggregator-Signature`. Secrets: `SWIGGY_WEBHOOK_SECRET`, `ZOMATO_WEBHOOK_SECRET` in `.env`. Without a secret the webhook returns 503.
- Idempotency: `aggregator_events` is unique on (platform, event_id). A repeat returns the existing order.
- Item mapping: `aggregator_item_maps`. Set with `php artisan aggregator:map <platform> <external_item_id> <product_id>`. An unmapped item rejects the event (422) and the order is not created.
- Order creation reuses the kiosk checkout path (`KioskOrderService::place`). The order gets `source` = platform, `type` = takeaway (no new order type), status confirmed (goes to the kitchen), payment unpaid.
- `php artisan aggregator:simulate <platform> <branch_id>` sends a test order through the same intake.

## Event contract (assumed, replace with partner docs)
`event_id`, `type` (`order.new` creates an order; others are stored as ignored), `platform_order_id`, `outlet_id` (branch id), `items: [{external_item_id, qty}]`.

## Not built yet
1. Platform status callbacks (accept, reject, preparing, ready, picked up).
2. Payment and settlement: platform orders are unpaid in the POS. Needs a platform-settlement receivable and commission postings, reviewed with accounting.
3. Menu and sold-out sync to the platforms.
4. Admin screens for the item map and the event log.
5. Real signatures, payload shapes and endpoints from Swiggy / Zomato once partner access is granted.

## Switch to live
Partner access gives the base URL and key. Replace the assumed event contract with the partner payloads inside `AggregatorOrderService`. Nothing else in the intake changes.
