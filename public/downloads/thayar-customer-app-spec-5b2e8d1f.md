# Thaayar Cafe customer app: spec and test results (thayar.in)

Tested on the live storefront at https://thayar.in on 6 Dec 2026. Test orders went to the test database with the approved test phone. Items marked "not tested" were not run.

Change made during testing: the online minimum order was set to Rs 250.00 in the ERP delivery settings (branch 15, field min_order). It was 0 before.

## 1. What the storefront does

Pages:
- `/` home: hero, category tiles (with item counts), visit block, "Order now" and "View menu" links, footer WhatsApp link
- `/menu.html`: full menu with category sidebar, cuisine chips, search, item cards with Add button, cart drawer
- `/checkout.html`: cart review, details (delivery or takeaway), payment (UPI or cash on delivery), done screen
- `/account.html`: WhatsApp sign-in, profile, saved addresses, past orders

Server endpoints (all under `https://thayar.in/api/`):
- `menu.php`: GET, public menu feed (items, cuisines, `accepting` flag, min order, COD flag)
- `account.php?op=...`: account bridge to the ERP. Ops: `me`, `addresses`, `orders`, `code`, `verify`, `logout`, `profile`, `address`, `address_default`, `quote`, `place`, `reference`, `status`
- `geocode.php`: GET with `q=` (forward search) or `lat=&lng=` (reverse)
- `waitlist.php` and `soft-launch.php`: POST only (GET returns 405)

## 2. Test results

### Verified working

Home page
- Loads with no JavaScript errors.
- All category links point to `menu.html?cat=...`.

Menu page
- Loads 32 items, with 8 categories and their counts in the sidebar.
- Category filter: Dosas shows 12 cards, All shows 32.
- Search "idli" shows 4 matches. A non-matching search shows the empty message.
- Cuisine chip North Indian shows 5 cards.
- Add button adds the item; the header count updates to "Cart · 1".
- Cart drawer: + raises the line total (Rs 50 to Rs 100), − lowers it (back to Rs 50).
- Closed notice stays hidden while the feed says `accepting: true`.

Checkout, details step
- Empty Continue: "Please enter your name."
- Phone 12345: "Enter a valid 10-digit WhatsApp number that starts with 6 to 9."
- Delivery with no address: "Please enter the full delivery address."
- Delivery with no location: refused with "We cannot deliver to this address yet" (expected without a pin).
- Location pinned about 1.6 km from the branch: quote "Delivery fee Rs 20.00 · about 1.63 km".
- Delivery outside 8 km: "This address is outside our delivery range."
- Takeaway: hides the delivery fields and shows the pickup point.

Checkout, minimum order (minimum Rs 250.00)
- Cart of Rs 50: "Minimum order is Rs 250.00. Add Rs 200.00 more." Continue is disabled.
- Server refuses a Rs 50 place request with "Minimum order is 250.00."

Checkout, payment and done
- Delivery + cash on delivery, 50 item + 20 fee: payment step shows Rs 70. Order placed (ORD-JWYME88FD8).
- Takeaway + UPI: order placed (ORD-7KY7696HTB). UPI link amount is 100.00.
- Done screen shows the order number and total, a UPI QR, and a "UPI reference (12 digits)" box.
- Reference box: letters are removed, length is capped at 12, and "Send reference" returns "Reference received. We will confirm your payment shortly."
- Cart empties after an order is placed.

Account page (signed in with WhatsApp code to +91 •••• 6087)
- Code request sends to the test number. The code was entered through the masked prompt, not in chat.
- Sign-in works: header reads "Hello, Govindarajan". Tabs: Profile, Addresses, Past orders.
- Profile shows the name from the ERP account.
- Addresses: add a new address with a map pin ("Address saved."), set it as default ("Default address updated."), restore the original default, delete ("Address deleted.").
- Sign out returns to the sign-in view.
- Empty phone and 12345 both show "Enter a valid 10-digit mobile number that starts with 6 to 9."

Server checks
- `menu.php`: 200, 32 items, `accepting: true`, `min_order: 250`.
- `account.php?op=me` signed out: `{"signed_in": false}`.
- `addresses`, `orders`, `profile` (POST) signed out: 401 "Please sign in."
- `place` with empty cart: 422 "Your cart is empty."
- `place` with a bad phone: 422, phone "must be at least 8 characters."
- `place` under the minimum: 422 "Minimum order is 250.00."
- `reference` and `status` with no data: 422 with the missing field names.
- `quote` with empty cart: 200, "Share your location to get the delivery fee.", with min_order 250.
- `geocode.php?q=Chennai`: returns coordinates. `geocode.php?lat=&lng=`: returns a reverse-geocoded address. No parameters: 422 "Search or location is required."
- `waitlist.php` and `soft-launch.php` GET: 405.
- Missing page: 404.
- Pages `/`, `/menu.html`, `/checkout.html`, `/account.html`: 200.

### Bugs and gaps found

1. Fixed 6 Dec 2026: the payment step left out the packing charge (Rs 20 per bill). It now shows a "Packing charges" line and the total includes it. Verified: takeaway 5 idli = Rs 270 on the payment step, the done screen and the UPI amount; delivery 5 idli + Rs 20 fee = Rs 290 on all three. The packing comes from the ERP public menu feed (`packing_flat` and per-item `packing_charge`), which uses the same settings as checkout.
   - Before the fix, the payment step showed the food plus the delivery fee, but not the packing charge. The UPI amount and the done screen already included it.
   - Evidence: ORD-JWYME88FD8 has order total 70 (50 food + 20 packing), delivery fee 20 in the deliveries table, so the true amount due is 90. The done screen shows 90, which is correct. The payment step shows 70, which is wrong.
   - ORD-7KY7696HTB: food 80, packing 20, total 100. The payment step shows 80.
   - Fix: add the packing charge to the payment-step total, using the value the place endpoint returns.

2. Fixed: the minimum-order message no longer shows a negative amount. With the minimum at Rs 250.00, a Rs 50 cart shows "Add Rs 200.00 more." (It showed "Add Rs -50.00 more" when the minimum was 0.)

3. No "message me when ready" box on the takeaway done screen. Done screen has only the UPI reference box and the order status line.

4. Geolocation fails in headless browsers: the locate button stays on "Finding you…" until the 12-second timeout. Tested with a stubbed location. Real phones may behave differently.

5. Phone validation on the place endpoint is looser than the UI rule. The server accepts phones of at least 8 characters (the error text says "at least 8 characters"), while the checkout form requires exactly 10 digits starting with 6 to 9. A bad number sent straight to the API could be saved.

6. Past orders stayed empty after signing in, even though the same phone placed two orders as a guest (ORD-JWYME88FD8, ORD-7KY7696HTB). The page says "No orders yet." Check whether guest orders should link to the account by phone.

7. Address delete depends on window.confirm. In a headless browser the confirm dialog blocked the first delete. This is only a test-environment issue unless the confirm is missing on a real device.

### Not tested

- Mobile layout and touch behaviour.
- The order status page and status lookup with a real reference.
- Profile update (POST profile) while signed in.
- Waitlist and soft-launch POST bodies.
- Reference box with other invalid inputs beyond letters and length.

## 3. Customer app build notes

Build the customer app against the same endpoints the storefront uses:
- Menu: `GET /api/menu.php`. Use the item `images` sizes (`sm`, `lg`, `sq`) for display boxes. Read `min_order` from the feed.
- Quote: `POST /api/account.php?op=quote` with items and fulfilment. Delivery needs lat/lng or pincode.
- Place: `POST /api/account.php?op=place` with `items` (product_id and qty), `fulfilment`, `name`, `phone` (use 10 digits), `payment` (`upi` or `cod`), and address fields for delivery. Returns the order number and totals.
- Reference: `POST /api/account.php?op=reference` with the 12-digit UPI reference.
- Account: session-cookie based, through the storefront proxy. Sign-in is a WhatsApp code. Fetch the CSRF token before POSTs and refresh it on 419.
- Totals must match the server. Use the place response totals, not client math, until bug 1 is fixed.

## 4. Open items

- Fix bug 1 (payment-step total without the packing charge).
- Tighten the server phone rule to 10 digits (bug 5).
- Decide whether guest orders should appear under the account (bug 6).
- Decide whether the takeaway "message me when ready" box should exist (bug 3).
