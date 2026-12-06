# Dispatch Manager API Spec (TKRestOS, Delivery module)

Verified on the live server on 6 Dec 2026. Write endpoints were tested over HTTP with the admin account, then tokens were revoked. Items marked "from code" were read from the source and not called live.

## Base

- Base URL: https://erp.thayar.in/api/v1
- Every request: `Accept: application/json`
- Authenticated requests: `Authorization: Bearer <token>`
- CORS: all origins allowed, so a browser app on your PC can call the API directly.

## Response envelope

All responses use `{ "body": ..., "message": "...", "errors": {...} }`.

| Status | Meaning |
|---|---|
| 200 / 201 | Success (201 on create) |
| 401 | Missing or invalid token. Body: `{"message":"Unauthenticated."}` |
| 403 | Token is valid but lacks the permission for the route (from code) |
| 422 | Validation error, or a rule refused the change (for example an invalid status move). Errors are keyed by field, for example `errors.status`, `errors.rider_id`. |

## Login (from code)

1. `POST /auth/login` with `{ "identifier": "...", "password": "..." }`. Optional `employee` and `driver` booleans. Throttled.
2. If the account has 2FA, the response is a challenge (`two_factor_required`, `challenge_token`). Complete it with `POST /auth/two-factor/verify` with `{ "challenge_token": "...", "code": "..." }`.
3. Otherwise the response contains a token and `token_expires_at`. The login response shape was read from code, not checked live.

Use a staff account with delivery permissions. Never commit a token or password.

## Permissions

- Deliveries: `admin.deliveries.index`, `admin.deliveries.create`, `admin.deliveries.edit`
- Riders, pricing, financials: `admin.delivery_riders.index`, `.create`, `.edit`, `.destroy`

## Endpoints

List calls require `branch_id`. Without it you get 422. Branch 15 is the only branch on the server.

### Deliveries

| Method | Path | Body / query | Notes |
|---|---|---|---|
| GET | /deliveries | `branch_id` (required), `status`, `date` (Y-m-d), `q`, `paused` (bool) | Max 200 rows, newest first. Includes rider name and phone. |
| GET | /deliveries/{id} | | Includes rider and `events` (audit log). |
| POST | /deliveries | see below | Creates a pending delivery. Returns 201. |
| POST | /deliveries/{id}/assign | `{ "rider_id": int }` | Refused if paused, or if the rider is inactive or in another branch. |
| POST | /deliveries/{id}/status | `{ "status": "...", "cod_collected"?: number, "note"?: string }` | Must follow the transition table below. |
| POST | /deliveries/{id}/pause | `{ "note"?: string }` | Only when pending, assigned or picked_up, and not already paused. |
| POST | /deliveries/{id}/resume | none | Only when paused. Resuming a pending delivery re-broadcasts it to riders. |
| POST | /deliveries/{id}/retry | none | Only when pending or assigned. Clears the rider, returns to pending, increments `retry_count`. |
| GET | /deliveries/{id}/proof | | Drop-off photo. |

Create body:
- Required: `branch_id`, `order_id` (must exist, and may only have one delivery), `source` (`whatsapp`, `online`, `customer_app`, `pos`), `address`
- Optional: `customer_name`, `customer_phone`, `landmark`, `order_total`, `delivery_fee`, `is_cod`, `notes`

### Operations

| Method | Path | Notes |
|---|---|---|
| GET | /delivery-ops/dashboard?branch_id= | Today's counts by status, paused, retried, average minutes to deliver, fees, COD collected, drivers online, COD owed |
| GET | /delivery-ops/tracking?branch_id= | Riders with lat/lng, freshness flag, map URL, and their active deliveries |

### Riders

| Method | Path | Notes |
|---|---|---|
| GET | /delivery-riders?branch_id= | Status, online state, tier, rides count, onboarding progress, KYC |
| PATCH | /delivery-riders/{id} | Update rider fields |
| POST | /delivery-riders/{id}/approve | |
| POST | /delivery-riders/{id}/reject | |
| POST | /delivery-riders/{id}/send-stats | |
| DELETE | /delivery-riders/{id} | Requires `.destroy` permission |
| GET | /delivery-riders/{id}/documents/{type} | KYC document |

### Settings and pricing

- GET/PUT /delivery-settings (`?branch_id=`): fee mode, base km and fee, per-km fee, max km, minimum order, COD enabled, driver fee per delivery
- GET/PUT /delivery-incentives
- GET/POST/PUT/DELETE /delivery-pricing/zones and /delivery-pricing/surcharges
- GET/PUT/DELETE /delivery-message-templates, POST /delivery-message-templates/{key}/preview

### Financials (from code)

- GET /delivery-financials/summary, /riders/{riderId}, /analytics, /issues
- POST /delivery-financials/cod-handovers, /earnings/{id}/void, /payouts, /issues, /issues/{id}/resolve

## Status transitions

| From | Allowed next |
|---|---|
| pending | assigned, cancelled |
| assigned | pending, picked_up, cancelled |
| picked_up | delivered, cancelled, failed |
| failed | returned |
| delivered | (final) |
| cancelled | (final) |
| returned | (final) |

Assign and status moves that break this table return 422 with the message "A delivery that is X cannot move to Y."

## Customer WhatsApp messages

- A customer message is sent only when the status change comes from a rider (the server records the actor as `rider:<id>`).
- Status changes made with a staff token send nothing to the customer. A dispatch app must not expect a message after its own status changes.
- Messages go to `customer_phone`, or to the order's `notify_whatsapp` if no phone is set.

## Data shape notes

- Money fields come back as strings, for example `"100.00"`. Convert them to numbers in the client.
- Latitude and longitude come back as strings on deliveries and as floats on tracking.
- `cod_collected` is null until set on delivery.
- Timestamps come back as strings. The timezone was not checked; confirm it against a live response before relying on it.

## Live updates

There is no websocket channel for dispatch. Poll `/deliveries` and `/delivery-ops/tracking` every 5 to 15 seconds.

## Test data on the server

- Branch 15 (Main Branch) is the only branch.
- Rider 18 is active and online.
- Orders 112 (served) and 113 (cancelled) have no delivery now and can be reused for tests.
- Delivery 23 is an existing test record in the database.
- The test customer phone is saved in the operator's notes. Do not hard-code it in the app.

## Suggested build order

1. Login (including the 2FA branch) and token storage.
2. Branch-scoped board: deliveries list plus tracking poll.
3. Delivery detail with events.
4. Assign, pause, resume, retry actions with transition checks in the UI.
5. Rider list and rider approval.
6. Financials and settings screens, after the core board works.

## Verification notes

- Verified live: deliveries list, detail, create, assign, status, pause, resume, retry, validation 422s, 401 without a token, dashboard, tracking, riders list, settings, zones.
- From code only: financials, pricing writes, message templates, proof photo, rider approve or reject, DELETE rider.
