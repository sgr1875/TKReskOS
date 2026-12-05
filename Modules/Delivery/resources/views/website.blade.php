<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#0B5D3B">
<meta name="description" content="Order online from {{ $brand }}.">
<title>{{ $brand }} · Order online</title>
<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
<style>
  :root { --accent:#0B5D3B; --accent-deep:#042A1A; --saffron:#F4A300; --saffron-deep:#D98E00; --saffron-light:#FFC94D; --accent-ink:#ffffff; --card:#ffffff; --ink:#1B2A20; --muted:#5B6B60; --line:rgba(11,93,59,.18); --bad:#B42318; --ok:#2F7D4F; }
  * { box-sizing:border-box; }
  html,body { margin:0; min-height:100%; font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; color:var(--ink); -webkit-tap-highlight-color:transparent;
    background:radial-gradient(1100px 650px at 8% -8%, rgba(244,163,0,.34), transparent 60%), radial-gradient(1000px 780px at 108% 108%, rgba(20,136,79,.55), transparent 60%), linear-gradient(160deg, #042A1A 0%, #0B5D3B 55%, #0A4A30 100%);
    background-attachment:fixed; }
  body { display:flex; flex-direction:column; min-height:100vh; }
  body::before { content:""; position:fixed; inset:0; pointer-events:none; z-index:0; background:linear-gradient(115deg, rgba(255,255,255,.09) 0%, transparent 35%, transparent 65%, rgba(255,255,255,.05) 100%); }
  header, main, footer { position:relative; z-index:1; }
  header { background:linear-gradient(180deg, rgba(255,255,255,.26) 0%, rgba(255,255,255,.04) 48%, rgba(0,0,0,.08) 100%), linear-gradient(180deg, #14884F 0%, #0B5D3B 60%, #042A1A 100%); color:var(--accent-ink); padding:14px 22px; display:flex; align-items:center; justify-content:space-between; gap:12px; border-bottom:2px solid var(--saffron-light); box-shadow:0 0 26px rgba(244,163,0,.35), 0 6px 18px rgba(0,0,0,.35), inset 0 1px 0 rgba(255,255,255,.45); }
  header h1 { margin:0; font-size:22px; letter-spacing:.02em; text-shadow:0 1px 2px rgba(0,0,0,.3); }
  header small { display:block; opacity:.85; font-size:13px; margin-top:2px; }
  .pill { display:inline-block; padding:6px 14px; border-radius:999px; font-size:14px; font-weight:700; background:rgba(255,255,255,.16); border:1px solid rgba(255,255,255,.35); }
  main { flex:1; padding:18px; max-width:1280px; width:100%; margin:0 auto; }
  .notice { margin:0 0 14px; padding:12px 14px; border-radius:12px; background:#fff; color:var(--ink); border-left:5px solid var(--saffron); font-size:15px; line-height:1.5; }
  .notice.bad { border-left-color:var(--bad); color:var(--bad); }
  .notice.ok { border-left-color:var(--ok); }
  .hidden { display:none !important; }
  /* step bar */
  .steps { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px; }
  .steps button { flex:1; min-width:120px; padding:10px 12px; border-radius:999px; border:1px solid rgba(255,255,255,.4); background:rgba(255,255,255,.12); color:#fff; font:inherit; font-weight:700; cursor:pointer; transition:background .2s ease, box-shadow .2s ease; }
  .steps button:hover:not(:disabled) { background:rgba(255,255,255,.22); }
  .steps button.on { background:linear-gradient(180deg,#FFE08A,#F4A300 55%,#D98E00); color:#1B2A20; border-color:#FFE08A; box-shadow:0 0 20px rgba(244,163,0,.55); }
  .steps button:disabled { opacity:.45; cursor:not-allowed; }
  /* menu */
  .menu-body { display:flex; gap:18px; align-items:flex-start; }
  .cats { width:210px; flex-shrink:0; display:flex; flex-direction:column; gap:6px; padding:10px; border-radius:16px; position:sticky; top:10px;
    background:linear-gradient(180deg, rgba(255,255,255,.22), rgba(255,255,255,.06)); border:1px solid rgba(255,255,255,.34);
    backdrop-filter:blur(18px) saturate(160%); -webkit-backdrop-filter:blur(18px) saturate(160%);
    box-shadow:0 18px 36px rgba(0,0,0,.3), inset 0 1px 0 rgba(255,255,255,.3); }
  .tab { border:1px solid rgba(255,255,255,.4); border-radius:10px; text-align:left; font-size:17px; min-height:52px; padding:12px 14px; cursor:pointer; font-family:inherit; color:#fff;
    background:linear-gradient(180deg, rgba(255,255,255,.24), rgba(255,255,255,.08)); box-shadow:inset 0 1px 0 rgba(255,255,255,.3); transition:background .2s ease, box-shadow .2s ease; }
  .tab:hover { background:rgba(255,255,255,.14); box-shadow:0 0 14px rgba(244,163,0,.3), inset 0 1px 0 rgba(255,255,255,.3); }
  .tab.on { background:linear-gradient(180deg,#FFE08A,#F4A300 55%,#D98E00); color:#1B2A20; border-color:#FFE08A; font-weight:700; box-shadow:0 0 20px rgba(244,163,0,.55), inset 0 1px 0 rgba(255,255,255,.6); }
  .menu-main { flex:1; min-width:0; padding-right:196px; }
  .products { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; }
  .prod { position:relative; overflow:hidden; display:flex; flex-direction:column; gap:10px; min-height:140px; padding:16px; border-radius:18px;
    background:linear-gradient(165deg, rgba(255,255,255,1) 0%, rgba(255,255,255,.92) 40%, rgba(236,248,241,.95) 100%);
    border:1px solid rgba(255,255,255,.7); border-top:3px solid var(--saffron-light);
    box-shadow:0 14px 28px rgba(0,0,0,.3), inset 0 1px 0 rgba(255,255,255,1), 0 0 0 1px rgba(255,255,255,.12);
    transition:transform .25s ease, box-shadow .25s ease; }
  .prod::after { content:""; position:absolute; top:0; left:-60%; width:40%; height:100%; pointer-events:none; background:linear-gradient(100deg, transparent, rgba(255,255,255,.55), transparent); transform:skewX(-18deg); }
  .prod:hover { transform:translateY(-4px); box-shadow:0 20px 36px rgba(0,0,0,.34), 0 0 28px rgba(244,163,0,.35), inset 0 1px 0 #fff; }
  .prod:hover::after { left:120%; transition:left .8s ease; }
  .prod img { width:100%; height:120px; object-fit:cover; border-radius:12px; background:#F4F5F6; box-shadow:0 4px 10px rgba(0,0,0,.18); }
  .prod .ph { width:100%; height:120px; border-radius:12px; background:linear-gradient(160deg,#EAF6EE,#CFE3D5); display:grid; place-items:center; font-size:42px; font-weight:800; color:var(--accent); }
  .prod .name { font-size:18px; font-weight:600; line-height:1.25; color:#1B2A20; }
  .prod .price { color:#0B5D3B; font-weight:700; font-size:16px; }
  .prod .stepper, .prod > .btn { margin-top:auto; }
  .btn { appearance:none; border:0; border-radius:12px; padding:12px 16px; font-size:16px; font-weight:700; color:#1B2A20; cursor:pointer; font-family:inherit;
    background:linear-gradient(180deg, rgba(255,255,255,.55) 0%, rgba(255,255,255,0) 48%), linear-gradient(145deg, #FFE08A 0%, #F4A300 52%, #D98E00 100%);
    box-shadow:0 0 0 1px rgba(255,255,255,.5) inset, 0 10px 24px rgba(0,0,0,.3), 0 0 26px rgba(244,163,0,.45); transition:transform .2s ease, box-shadow .2s ease; }
  .btn:hover:not(:disabled) { transform:translateY(-2px); box-shadow:0 0 0 1px rgba(255,255,255,.6) inset, 0 14px 30px rgba(0,0,0,.35), 0 0 40px rgba(244,163,0,.6); }
  .btn:active:not(:disabled) { transform:scale(.98); }
  .btn:disabled { opacity:.5; cursor:not-allowed; }
  .btn.small { padding:8px 16px; min-height:40px; }
  .btn.ghost { color:#fff; background:linear-gradient(180deg, rgba(255,255,255,.32), rgba(255,255,255,.1)); border:1px solid rgba(255,255,255,.5); box-shadow:inset 0 1px 0 rgba(255,255,255,.35), 0 8px 18px rgba(0,0,0,.25); backdrop-filter:blur(10px); -webkit-backdrop-filter:blur(10px); }
  .btn.ghost:hover:not(:disabled) { border-color:var(--saffron-light); box-shadow:inset 0 1px 0 rgba(255,255,255,.4), 0 0 22px rgba(244,163,0,.45); }
  .btn.light { color:#0B5D3B; background:#fff; border:2px solid var(--line); box-shadow:none; }
  .btn.light:hover:not(:disabled) { border-color:var(--saffron); box-shadow:0 0 16px rgba(244,163,0,.35); }
  .btn.block { width:100%; }
  .stepper { display:flex; align-items:center; justify-content:space-between; border:2px solid #0B5D3B; border-radius:12px; overflow:hidden; background:#fff; box-shadow:0 4px 10px rgba(0,0,0,.2); }
  .stepper button { width:44px; height:40px; border:0; background:linear-gradient(180deg,#fff,#EEF7F1); color:#0B5D3B; font-size:22px; font-weight:800; cursor:pointer; transition:background .15s ease; }
  .stepper button:hover { background:linear-gradient(180deg,#FFE08A,#F4A300); }
  .stepper span { font-size:18px; font-weight:800; min-width:36px; text-align:center; }
  .msg { color:var(--muted); padding:20px; }
  /* floating cart (menu step only) */
  .fcart { position:fixed; right:18px; top:50%; transform:translateY(-50%); z-index:6; width:178px; }
  .fcart[hidden] { display:none; }
  .fc-btn { width:100%; border:0; border-radius:22px; padding:16px 12px 14px; cursor:pointer; color:#1B2A20; display:flex; flex-direction:column; align-items:center; gap:6px; background:linear-gradient(180deg,#FFB347 0%,#FF9933 50%,#E67E00 100%); box-shadow:0 16px 30px rgba(0,0,0,.4), inset 0 1px 0 rgba(255,255,255,.6); transition:transform .2s ease; font-family:inherit; }
  .fc-btn:hover { transform:scale(1.04); }
  .fc-btn:active { transform:scale(.97); }
  .fc-btn.bump { animation:fcBump .55s ease; }
  @keyframes fcBump { 0%{transform:scale(1)} 30%{transform:scale(1.2)} 60%{transform:scale(.94)} 100%{transform:scale(1)} }
  .fc-icon { width:44px; height:44px; border-radius:50%; background:#0E7A3E; display:flex; align-items:center; justify-content:center; box-shadow:0 4px 10px rgba(0,0,0,.3); }
  .fc-icon svg { width:24px; height:24px; fill:none; stroke:#fff; stroke-width:2.2; stroke-linecap:round; stroke-linejoin:round; }
  .fc-count { font-size:15px; font-weight:700; }
  .fc-count b { display:inline-block; min-width:26px; padding:2px 8px; border-radius:999px; background:#fff; color:var(--accent-deep); margin-right:4px; }
  .fc-label { font-size:12px; text-transform:uppercase; letter-spacing:.08em; opacity:.8; }
  .fc-total { font-size:28px; font-weight:800; line-height:1.1; }
  .fc-go { font-size:14px; font-weight:700; color:#fff; background:linear-gradient(180deg,#1FA055,var(--accent-deep)); border-radius:12px; padding:7px 10px; width:100%; box-sizing:border-box; }
  .flyer { position:fixed; z-index:30; width:70px; height:70px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,#FFB347,#FF9933); border:3px solid #fff; box-shadow:0 8px 18px rgba(0,0,0,.4); pointer-events:none; }
  /* checkout views (same page) */
  .view { max-width:760px; margin:0 auto; }
  .view h2 { margin:0 0 14px; font-size:26px; color:#fff; text-shadow:0 1px 2px rgba(0,0,0,.35); }
  .card { background:#fff; color:var(--ink); border-radius:18px; padding:16px 18px; box-shadow:0 14px 28px rgba(0,0,0,.3); margin-bottom:14px; }
  .cart-row { display:grid; grid-template-columns:minmax(0,1fr) auto 96px 74px; gap:10px; align-items:center; padding:8px 0; border-bottom:1px solid var(--line); white-space:nowrap; }
  .cart-row:last-child { border-bottom:0; }
  .cart-row .info { min-width:0; overflow:hidden; text-overflow:ellipsis; }
  .cart-row .n { font-weight:700; font-size:15px; overflow:hidden; text-overflow:ellipsis; }
  .cart-row .u { display:inline; color:var(--muted); font-size:12px; margin-left:6px; }
  .cart-row .stepper button { width:36px; height:34px; font-size:18px; }
  .cart-row .stepper span { min-width:30px; font-size:15px; }
  .cart-row .t { font-weight:800; text-align:right; font-size:15px; }
  .trash { border:0; background:transparent; color:var(--bad); font-size:13px; font-weight:700; cursor:pointer; padding:6px 8px; border-radius:10px; white-space:nowrap; }
  .trash:hover { background:#FDECEA; }
  .line { display:flex; justify-content:space-between; gap:10px; padding:10px 0; border-bottom:1px solid var(--line); font-size:15px; }
  .line:last-child { border-bottom:0; }
  .line.total { font-size:18px; font-weight:800; color:var(--accent-deep); }
  .actions { display:flex; gap:10px; justify-content:space-between; flex-wrap:wrap; margin-top:6px; }
  .fulfil,.opts { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
  .opt { padding:14px; border-radius:14px; cursor:pointer; background:#fff; border:2px solid var(--line); font-weight:700; text-align:center; color:var(--ink); margin:0; }
  .opt input { display:none; }
  .opt.on { background:var(--accent); color:#fff; border-color:var(--accent); }
  .opt.off { opacity:.5; cursor:not-allowed; }
  label.lbl { display:block; font-size:12px; letter-spacing:.8px; text-transform:uppercase; color:var(--muted); margin:12px 0 6px; }
  input,textarea { width:100%; padding:12px 14px; border-radius:12px; border:2px solid var(--line); background:#fff; color:var(--ink); font:inherit; font-size:16px; }
  input:focus,textarea:focus { outline:none; border-color:var(--accent); }
  .qr { display:flex; flex-direction:column; align-items:center; gap:10px; margin:14px 0; }
  .qr .box { padding:14px; background:#fff; border-radius:14px; border:1px solid var(--line); }
  .toast { position:fixed; top:18px; left:50%; transform:translateX(-50%); z-index:60; padding:12px 18px; border-radius:14px; background:var(--accent-deep); color:#fff; display:none; max-width:92vw; box-shadow:0 10px 24px rgba(0,0,0,.3); }
  footer { text-align:center; color:#fff; opacity:.75; font-size:13px; padding:20px 12px 28px; }
  @media (max-width:1000px) { .products { grid-template-columns:repeat(3,minmax(0,1fr)); } }
  @media (max-width:760px) {
    .products { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .menu-body { flex-direction:column; }
    .cats { width:100%; flex-direction:row; overflow-x:auto; position:static; }
    .cats .tab { white-space:nowrap; }
    .menu-main { padding-right:0; padding-bottom:170px; }
    .fcart { top:auto; bottom:14px; right:14px; transform:none; width:150px; }
    .fc-total { font-size:22px; }
    .cart-row { grid-template-columns:minmax(0,1fr) auto 84px 64px; }
    .cart-row .u { display:none; }
    .steps button { min-width:0; font-size:14px; padding:9px 6px; }
  }
  .prof-head { display:flex; align-items:center; gap:14px; flex-wrap:wrap; }
  .prof-avatar { width:56px; height:56px; border-radius:50%; flex:0 0 auto; display:flex; align-items:center; justify-content:center;
    font-size:24px; font-weight:800; color:#FFE08A; background:linear-gradient(145deg,var(--accent),var(--accent-deep)); box-shadow:0 6px 16px rgba(4,42,26,.35); }
  .prof-who { flex:1; min-width:140px; }
  .prof-name { font-size:20px; font-weight:800; color:var(--ink); word-break:break-word; }
  .prof-phone { font-size:14px; color:var(--muted); margin-top:2px; }
  .prof-stats { display:grid; grid-template-columns:repeat(2,1fr); gap:10px; margin:14px 0; }
  .prof-stat { border-radius:14px; padding:12px 14px; display:flex; flex-direction:column; color:#1B2A20;
    background:linear-gradient(145deg,#FFE08A,#F4A300 60%,#D98E00); box-shadow:0 6px 16px rgba(244,163,0,.3); }
  .prof-stat.alt { background:rgba(11,93,59,.08); border:1px solid var(--line); box-shadow:none; color:var(--accent-deep); }
  .prof-num { font-size:26px; font-weight:800; line-height:1; }
  .prof-lbl { font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; margin-top:4px; }
  .prof-tabs { display:flex; gap:6px; background:rgba(11,93,59,.08); border-radius:14px; padding:5px; margin:4px 0 14px; }
  .prof-tab { flex:1; border:0; background:transparent; border-radius:10px; padding:10px 8px; font:inherit; font-weight:700; font-size:14px; color:var(--accent); cursor:pointer; }
  .prof-tab.on { background:#fff; color:var(--accent-deep); box-shadow:0 4px 12px rgba(0,0,0,.12); }
</style>
</head>
<body>

<header>
  <div>
    <h1>{{ $brand }}</h1>
    <small>{{ $address ?: 'Online ordering' }}{{ $phone ? ' · '.$phone : '' }}</small>
  </div>
  <button type="button" class="pill" id="acct-btn" style="cursor:pointer;font:inherit;color:#fff">Sign in</button>
</header>

<main>
  <nav class="steps" id="steps" aria-label="Checkout steps">
    <button type="button" data-step="menu">1 · Menu</button>
    <button type="button" data-step="cart">2 · Cart</button>
    <button type="button" data-step="address">3 · Address</button>
    <button type="button" data-step="pay">4 · Payment</button>
  </nav>

  <!-- 1. Menu -->
  <section id="view-menu">
    <div class="notice">
      {{ $codEnabled ? 'UPI or cash on delivery' : 'UPI payment' }}
      · Minimum order Rs {{ number_format($minOrder, 0) }}
      · Delivery fee {{ $feeMode === 'km' ? 'by distance' : 'by area' }}
    </div>
    <div class="menu-body">
      <aside class="cats" id="cats"></aside>
      <div class="menu-main">
        <div class="products" id="products"></div>
      </div>
    </div>
  </section>

  <!-- 2. Cart: review, change quantity, remove -->
  <section id="view-cart" class="view hidden">
    <h2>Your cart</h2>
    <div class="card" id="cart-lines"></div>
    <div class="card">
      <div class="line total"><span>Subtotal</span><span id="cart-sub">Rs 0.00</span></div>
      <p style="margin:8px 0 0;color:var(--muted);font-size:13px">Delivery fee is added at the address step.</p>
    </div>
    <div class="notice bad hidden" id="cart-msg"></div>
    <div class="actions">
      <button type="button" class="btn light" data-go="menu">Add more items</button>
      <button type="button" class="btn" id="to-address">Continue to address</button>
    </div>
  </section>

  <!-- 3. Address: delivery or takeaway details -->
  <section id="view-address" class="view hidden">
    <h2>Delivery details</h2>
    <div class="notice" id="guest-note" style="margin-bottom:14px">
      <span id="guest-text">Sign in to earn points and coupons, or continue as a guest.</span>
      <div style="margin-top:8px"><button type="button" class="btn small light" id="guest-signin">Sign in</button></div>
    </div>
    <div class="card">
      <div class="fulfil">
        <label class="opt on" id="ful-delivery"><input type="radio" name="ful" value="delivery" checked>Delivery</label>
        <label class="opt" id="ful-takeaway"><input type="radio" name="ful" value="takeaway">Takeaway</label>
      </div>

      <div id="ident-line" class="notice ok hidden" style="margin:0 0 12px"></div>
      <div id="saved-addr" class="hidden" style="margin-bottom:12px"></div>
      <div id="delivery-fields">
        <div id="deliv-ident">
          <label class="lbl">Name</label><input id="f-name" autocomplete="name" placeholder="Your name">
          <label class="lbl">Phone</label><input id="f-phone" inputmode="tel" autocomplete="tel" maxlength="10" placeholder="10-digit mobile"> <span id="f-phone-tick" class="phone-tick"></span>
        </div>
        <label class="lbl">Delivery address</label><textarea id="f-address" rows="2" placeholder="House no, street, area"></textarea>
        <label class="lbl">Pincode</label><input id="f-pincode" inputmode="numeric" maxlength="6" placeholder="6-digit pincode">
        <label class="lbl">Landmark (optional)</label><input id="f-landmark" placeholder="Near temple, opposite school">
        <div style="margin-top:12px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
          <button type="button" class="btn light" id="use-location">Use my location</button>
          <span style="font-size:13px;color:var(--muted)" id="loc-state">Location not shared yet</span>
        </div>
      </div>

      <div id="takeaway-fields" class="hidden">
        <div id="take-ident">
          <label class="lbl">Name</label><input id="t-name" autocomplete="name" placeholder="Your name">
          <label class="lbl">Phone</label><input id="t-phone" inputmode="tel" autocomplete="tel" maxlength="10" placeholder="10-digit mobile"> <span id="t-phone-tick" class="phone-tick"></span>
        </div>
        <div class="notice" style="margin:12px 0 0">Pick up from {{ $brand }}{{ $address ? ' · '.$address : '' }}. We will let you know when it is ready.
          <div id="pickup-map" style="margin-top:6px"></div>
        </div>
      </div>

      <div class="notice hidden" id="quote-note" style="margin:14px 0 0"></div>
      <div id="save-addr-row" class="hidden" style="margin-top:12px;font-size:14px"><label style="display:flex;gap:8px;align-items:center;text-transform:none;letter-spacing:0;margin:0;color:var(--ink)"><input type="checkbox" id="save-addr" checked style="width:auto">Save this address to my account</label></div>
    </div>
    <div class="actions">
      <button type="button" class="btn light" data-go="cart">Back to cart</button>
      <button type="button" class="btn" id="to-pay">Continue to payment</button>
    </div>
  </section>

  <!-- 4. Payment: summary, method, place order -->
  <section id="view-pay" class="view hidden">
    <h2>Payment</h2>
    <div class="card">
      <div class="line"><span>Items</span><span id="p-count">0</span></div>
      <div class="line"><span>Subtotal</span><span id="s-sub">Rs 0.00</span></div>
      <div class="line" id="fee-row"><span>Delivery fee</span><span id="s-fee">Rs 0.00</span></div>
      <div class="line total"><span>Total</span><span id="s-total">Rs 0.00</span></div>
    </div>
    <div class="card">
      <label class="lbl" style="margin-top:0">Pay with</label>
      <div class="opts">
        <label class="opt on" id="pay-upi"><input type="radio" name="pay" value="upi" checked>UPI</label>
        <label class="opt {{ $codEnabled ? '' : 'off' }}" id="pay-cod"><input type="radio" name="pay" value="cod" {{ $codEnabled ? '' : 'disabled' }}>Cash on delivery{{ $codEnabled ? '' : ' (not available)' }}</label>
      </div>
      <p style="margin:12px 0 0;color:var(--muted);font-size:13px" id="pay-hint"></p>
    </div>
    <div class="actions">
      <button type="button" class="btn light" data-go="address">Back to address</button>
      <button type="button" class="btn" id="place">Place order</button>
    </div>
  </section>

  <!-- Account: sign in with a WhatsApp code, points and rewards. Guests can skip this. -->
  <section id="view-account" class="view hidden">
    <h2>My account</h2>
    <div class="card" id="acct-out">
      <p style="margin:0 0 6px">Sign in with the mobile number you order with. We send a 6-digit code on WhatsApp.</p>
      <p style="margin:0 0 6px;color:var(--muted);font-size:14px">Earn points on every completed order and redeem them for coupons.</p>
      <label class="lbl" style="margin-top:12px">Mobile number</label>
      <div style="display:flex">
        <span style="background:#fff;color:#111;font-weight:700;padding:12px;border:2px solid var(--accent);border-right:0;border-radius:12px 0 0 12px">+91</span>
        <input id="acct-phone" inputmode="numeric" maxlength="10" autocomplete="tel-national" placeholder="10-digit mobile" style="border-radius:0 12px 12px 0" oninput="this.value=this.value.replace(/\D/g,'')">
      </div>
      <div id="acct-name-row" class="hidden">
        <label class="lbl">Your name (new account)</label>
        <input id="acct-name" autocomplete="name" placeholder="Your name">
      </div>
      <div id="acct-code-row" class="hidden">
        <label class="lbl">6-digit code from WhatsApp</label>
        <input id="acct-code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="6-digit code" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" style="letter-spacing:4px;text-align:center;font-weight:700">
      </div>
      <div class="actions">
        <button type="button" class="btn light" data-acct-back>Back</button>
        <button type="button" class="btn" id="acct-send">Send code</button>
        <button type="button" class="btn hidden" id="acct-verify">Verify and sign in</button>
      </div>
    </div>
    <div class="card hidden" id="acct-in">
      <div class="prof-head">
        <div class="prof-avatar" id="prof-avatar" aria-hidden="true">?</div>
        <div class="prof-who">
          <div class="prof-name" id="acct-hello"></div>
          <div class="prof-phone" id="prof-phone"></div>
        </div>
        <button type="button" class="btn small light" id="acct-logout">Sign out</button>
      </div>
      <div class="prof-stats">
        <div class="prof-stat"><span class="prof-num" id="acct-points">0</span><span class="prof-lbl">Points</span></div>
        <div class="prof-stat alt"><span class="prof-num" id="prof-rewards">0</span><span class="prof-lbl">Rewards available</span></div>
      </div>
      <div class="prof-tabs" role="tablist">
        <button type="button" class="prof-tab on" data-tab="points" role="tab">Rewards</button>
        <button type="button" class="prof-tab" data-tab="addresses" role="tab">Addresses</button>
        <button type="button" class="prof-tab" data-tab="orders" role="tab">Orders</button>
      </div>
      <div id="pane-points">
        <div class="notice ok hidden" id="acct-result" style="margin:0 0 12px"></div>
        <label class="lbl" style="margin-top:0">Redeem points for coupons</label>
        <div id="acct-rewards"></div>
      </div>
      <div id="pane-addresses" class="hidden">
        <div id="addr-list"></div>
        <label class="lbl">Add or edit an address</label>
        <input id="addr-label" maxlength="40" placeholder="Label (Home, Work)" style="margin-bottom:8px">
        <textarea id="addr-text" rows="2" placeholder="House no, street, area" style="margin-bottom:8px"></textarea>
        <input id="addr-landmark" maxlength="120" placeholder="Landmark (optional)" style="margin-bottom:8px">
        <input id="addr-pincode" inputmode="numeric" maxlength="6" placeholder="6-digit pincode" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" style="margin-bottom:8px">
        <label class="lbl">Pin on map (for an accurate delivery)</label>
        <div id="addr-map" style="height:260px;border-radius:12px;border:2px solid var(--line);margin-bottom:8px"></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:8px">
          <button type="button" class="btn small light" id="addr-locate">Use my location</button>
          <button type="button" class="btn small light" id="addr-pin-clear">Remove pin</button>
          <span id="addr-pin-state" style="font-size:13px;color:var(--muted)">No pin yet. Tap the map to place it.</span>
        </div>
        <label style="display:flex;gap:8px;align-items:center;text-transform:none;letter-spacing:0;margin:6px 0;color:var(--ink)"><input type="checkbox" id="addr-default" style="width:auto"> Make this my default address</label>
        <div class="actions">
          <button type="button" class="btn light" id="addr-clear">Clear</button>
          <button type="button" class="btn" id="addr-save">Save address</button>
        </div>
      </div>
      <div id="pane-orders" class="hidden">
        <div id="order-list"></div>
      </div>
      <div class="actions">
        <button type="button" class="btn" data-acct-back>Back to order</button>
      </div>
    </div>
  </section>

  <!-- 5. Done: order number, UPI QR and reference, status -->
  <section id="view-done" class="view hidden">
    <h2>Thank you!</h2>
    <div class="card">
      <div class="notice ok" id="done-msg"></div>
      <div id="wa-ready" class="hidden" style="margin:12px 0">
        <label class="lbl" style="margin-top:0">Send me a WhatsApp message when my takeaway order is ready (optional)</label>
        <div style="display:flex">
          <span style="background:#fff;color:#111;font-weight:700;padding:12px;border:2px solid var(--accent);border-right:0;border-radius:12px 0 0 12px">+91</span>
          <input id="wa-number" inputmode="numeric" maxlength="10" autocomplete="off" placeholder="10-digit mobile number" style="border-radius:0 12px 12px 0" oninput="this.value=this.value.replace(/\D/g,'')">
        </div>
        <div style="margin-top:10px"><button type="button" class="btn light" id="save-wa">Save WhatsApp number</button></div>
      </div>
      <div class="qr hidden" id="qr-wrap">
        <div class="box" id="qr"></div>
        <div style="text-align:center;font-size:14px;line-height:1.5">Scan with any UPI app and pay <b id="qr-amount"></b>.<br>After paying, enter the 12-digit UPI reference below.</div>
        <input id="utr" inputmode="numeric" maxlength="12" placeholder="12-digit UPI reference" autocomplete="off" oninput="this.value=this.value.replace(/\D/g,'').slice(0,12)" style="max-width:320px;text-align:center;letter-spacing:1px">
        <button type="button" class="btn" id="send-utr">Send reference</button>
        <div class="notice hidden" id="utr-result" style="margin:12px 0 0;width:100%;max-width:360px"></div>
      </div>
      <div class="notice" id="status-msg" style="margin-top:12px">Checking your order…</div>
    </div>
    <div class="actions">
      <button type="button" class="btn light" id="order-more">Order more</button>
    </div>
  </section>
</main>

<aside id="fcart" class="fcart" hidden>
  <button type="button" id="fcBtn" class="fc-btn" title="View cart">
    <span class="fc-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.4 11.2a1.5 1.5 0 0 0 1.5 1.2h7.9a1.5 1.5 0 0 0 1.5-1.1L20 8H6.2"/><circle cx="10" cy="20" r="1.4"/><circle cx="17" cy="20" r="1.4"/></svg></span>
    <span class="fc-count"><b id="fcCount">0</b>items</span>
    <span class="fc-label">Subtotal</span>
    <span class="fc-total" id="fcTotal">Rs 0.00</span>
    <span class="fc-go">View cart →</span>
  </button>
</aside>

<div class="toast" id="toast"></div>
<footer>{{ $brand }} · {{ $phone ? 'Call '.$phone : '' }}</footer>

<script src="{{ asset('vendor/qrcode-generator/qrcode.js') }}"></script>
<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
<script>
const BRANCH = {{ $branchId }};
let CSRF = document.querySelector('meta[name="csrf-token"]').content;
const ITEMS = @json($items);
const CATEGORIES = @json($categories);
const UPI_OK = @json($upiId !== '');
const MIN_ORDER = {{ $minOrder }};
const MAP_LAT = @json($mapLat);
const MAP_LNG = @json($mapLng);
const ACCEPTING = @json($accepting);
const CLOSED_MSG = @json($closedMessage);
const CART_KEY = 'tk_cart_' + BRANCH;
let cart = JSON.parse(localStorage.getItem(CART_KEY) || '{}');
// Cart handed over from thayar.in: ?cart=<base64url JSON {product_id: qty}>. Only ids on the orderable list are kept.
let startStep = 'menu';
(function takeCartFromUrl() {
  const raw = new URLSearchParams(location.search).get('cart');
  if (!raw) return;
  try {
    const wanted = JSON.parse(atob(raw.replace(/-/g, '+').replace(/_/g, '/')));
    const fresh = {};
    ITEMS.forEach(it => {
      const q = Math.min(20, Math.max(0, parseInt(wanted[it.product_id], 10) || 0));
      if (q > 0) fresh[it.product_id] = q;
    });
    if (Object.keys(fresh).length) { cart = fresh; save(); startStep = 'cart'; }
  } catch (e) { /* malformed: ignore and keep the saved cart */ }
  history.replaceState(null, '', location.pathname + (location.search.includes('branch_id') ? '?branch_id=' + BRANCH : ''));
})();
let loc = { lat: null, lng: null };
let quote = null;
let orderRef = null, orderPhone = null, poller = null;
let fulfilment = 'delivery';
let catId = null;
let step = 'menu';

const money = n => 'Rs ' + Number(n || 0).toFixed(2);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function toast(msg, ok = true) {
  const t = document.getElementById('toast');
  t.textContent = msg; t.style.display = 'block'; t.style.borderColor = ok ? 'transparent' : '#ff9a8a';
  clearTimeout(window._tt); window._tt = setTimeout(() => t.style.display = 'none', 3000);
}
// Sends a request with the current security token. Signing in or out changes the session, so a page
// opened before that can hold a stale token (419). Fetch a fresh token and retry once.
async function fetchWithCsrf(path, init) {
  const send = () => fetch(path, Object.assign({
    credentials: 'same-origin',
    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' },
  }, init));
  let r = await send();
  if (r.status === 419) {
    try {
      const j = await (await fetch('/order/api/csrf', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })).json();
      CSRF = j.token;
      document.querySelector('meta[name="csrf-token"]').content = CSRF;
      r = await send();
    } catch (e) { /* keep the 419 response */ }
  }
  return r;
}
async function api(path, body) {
  const r = await fetchWithCsrf(path, { method: 'POST', body: JSON.stringify(body) });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) {
    const first = j.errors ? Object.values(j.errors)[0]?.[0] : null;
    throw new Error(first || j.message || 'Something went wrong. Please try again.');
  }
  return j;
}
function subtotal() { return ITEMS.reduce((s, it) => s + (cart[it.product_id] || 0) * it.price, 0); }
function count() { return Object.values(cart).reduce((a, b) => a + b, 0); }
function save() { localStorage.setItem(CART_KEY, JSON.stringify(cart)); }
function feeNow() { return fulfilment === 'delivery' && quote && quote.deliverable ? Number(quote.fee) : 0; }

// ---- Steps: the whole checkout stays on this page ----
const VIEWS = { menu: 'view-menu', cart: 'view-cart', address: 'view-address', pay: 'view-pay', done: 'view-done', account: 'view-account' };
function show(name) {
  if (name !== 'menu' && name !== 'done' && name !== 'account' && count() === 0) name = 'menu';
  step = name;
  Object.entries(VIEWS).forEach(([key, id]) => document.getElementById(id).classList.toggle('hidden', key !== name));
  document.querySelectorAll('#steps button').forEach(b => {
    const key = b.dataset.step;
    b.classList.toggle('on', key === name);
    b.disabled = key !== 'menu' && count() === 0;
  });
  document.getElementById('steps').classList.toggle('hidden', name === 'done');
  document.getElementById('fcart').hidden = name !== 'menu' || count() === 0 || !ACCEPTING;
  if (name === 'cart') renderCartView();
  if (name === 'address') scheduleQuote();
  if (name === 'pay') renderPayView();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
document.querySelectorAll('#steps button').forEach(b => b.addEventListener('click', () => show(b.dataset.step)));
document.querySelectorAll('[data-go]').forEach(b => b.addEventListener('click', () => show(b.dataset.go)));
document.getElementById('fcBtn').addEventListener('click', () => show('cart'));
document.getElementById('order-more').addEventListener('click', () => {
  orderRef = null; if (poller) { clearInterval(poller); poller = null; }
  show('menu');
});

// ---- Menu: category sidebar + product grid ----
function tabButton(label, on, onClick) {
  const b = document.createElement('button');
  b.type = 'button'; b.className = 'tab' + (on ? ' on' : ''); b.textContent = label; b.onclick = onClick;
  return b;
}
function renderCategories() {
  const box = document.getElementById('cats'); box.innerHTML = '';
  box.appendChild(tabButton('All', catId === null, () => { catId = null; renderMenu(); }));
  CATEGORIES.forEach(c => box.appendChild(tabButton(c.name, catId === c.id, () => { catId = c.id; renderMenu(); })));
}
function qtyControl(item) {
  const qty = cart[item.product_id] || 0;
  if (!ACCEPTING) {
    const off = document.createElement('button'); off.type = 'button'; off.className = 'btn small'; off.disabled = true; off.textContent = 'Closed';
    return off;
  }
  if (qty === 0) {
    const add = document.createElement('button'); add.type = 'button'; add.className = 'btn small'; add.textContent = 'ADD';
    add.onclick = () => changeQty(item.product_id, 1);
    return add;
  }
  return stepper(qty, () => changeQty(item.product_id, -1), () => changeQty(item.product_id, 1));
}
function stepper(qty, onMinus, onPlus) {
  const box = document.createElement('div'); box.className = 'stepper';
  const minus = document.createElement('button'); minus.type = 'button'; minus.textContent = '−'; minus.setAttribute('aria-label', 'Remove one'); minus.onclick = onMinus;
  const num = document.createElement('span'); num.textContent = qty;
  const plus = document.createElement('button'); plus.type = 'button'; plus.textContent = '+'; plus.setAttribute('aria-label', 'Add one'); plus.onclick = onPlus;
  box.append(minus, num, plus);
  return box;
}
function renderMenu() {
  renderCategories();
  const box = document.getElementById('products'); box.innerHTML = '';
  const list = ITEMS.filter(it => catId === null || (it.category_ids || []).includes(catId));
  if (!list.length) { box.innerHTML = '<div class="msg">No items in this category.</div>'; return; }
  list.forEach(it => {
    const card = document.createElement('div'); card.className = 'prod'; card.dataset.pid = it.product_id;
    if (it.image) { const img = document.createElement('img'); img.src = it.image; img.alt = it.name; img.loading = 'lazy'; card.appendChild(img); }
    else { const ph = document.createElement('div'); ph.className = 'ph'; ph.textContent = (it.name || '?').charAt(0); card.appendChild(ph); }
    const name = document.createElement('div'); name.className = 'name'; name.textContent = it.name;
    const price = document.createElement('div'); price.className = 'price'; price.textContent = money(it.price);
    card.append(name, price, qtyControl(it));
    box.appendChild(card);
  });
}
// Fly a copy of the product image from its card into the floating cart, then bump the cart.
function flyToCart(pid) {
  const card = document.querySelector('.prod[data-pid="' + pid + '"]');
  const target = document.getElementById('fcBtn');
  if (!card || document.getElementById('fcart').hidden) return;
  const photo = card.querySelector('img') || card.querySelector('.ph') || card;
  const from = photo.getBoundingClientRect();
  const to = target.getBoundingClientRect();
  const el = card.querySelector('img') ? document.createElement('img') : document.createElement('div');
  if (el.tagName === 'IMG') el.src = card.querySelector('img').src;
  el.className = 'flyer';
  const size = 70;
  const sx = from.left + from.width / 2 - size / 2, sy = from.top + from.height / 2 - size / 2;
  el.style.left = sx + 'px'; el.style.top = sy + 'px';
  document.body.appendChild(el);
  const dx = to.left + to.width / 2 - (sx + size / 2), dy = to.top + to.height / 2 - (sy + size / 2);
  const anim = el.animate([
    { transform: 'translate(0,0) scale(1) rotate(0deg)', opacity: 1, offset: 0 },
    { transform: `translate(${dx * 0.5}px, ${dy * 0.5 - 140}px) scale(0.8) rotate(200deg)`, opacity: 1, offset: 0.5 },
    { transform: `translate(${dx}px, ${dy}px) scale(0.18) rotate(420deg)`, opacity: 0.35, offset: 1 },
  ], { duration: 820, easing: 'cubic-bezier(.45,.05,.55,.95)' });
  anim.onfinish = () => {
    el.remove();
    target.classList.remove('bump'); void target.offsetWidth; target.classList.add('bump');
  };
}
function changeQty(id, delta) {
  if (!ACCEPTING) return;
  const q = (cart[id] || 0) + delta;
  if (q > 0) cart[id] = q; else delete cart[id];
  save(); renderCart();
  if (delta > 0) flyToCart(id);
}
function removeLine(id) {
  const name = (ITEMS.find(it => it.product_id == id) || {}).name || 'Item';
  delete cart[id];
  save(); renderCart();
  toast(name + ' removed from your cart.');
}

// ---- Cart: refresh totals, the menu grid and the step views after any change ----
function renderCart() {
  const n = count(), sub = subtotal();
  document.getElementById('fcCount').textContent = n;
  document.getElementById('fcTotal').textContent = money(sub);
  renderMenu();
  if (n === 0 && step !== 'menu' && step !== 'done') return show('menu');
  if (step === 'cart') renderCartView();
  if (step === 'address') scheduleQuote();
  if (step === 'pay') renderPayView();
  document.getElementById('fcart').hidden = step !== 'menu' || n === 0 || !ACCEPTING;
  document.querySelectorAll('#steps button').forEach(b => { if (b.dataset.step !== 'menu') b.disabled = n === 0; });
}
function renderCartView() {
  const box = document.getElementById('cart-lines');
  const lines = ITEMS.filter(it => cart[it.product_id]);
  box.innerHTML = '';
  if (!lines.length) {
    box.innerHTML = '<div class="msg" style="color:var(--ink);padding:0">Your cart is empty. Add some items from the menu.</div>';
  } else {
    lines.forEach(it => {
      const q = cart[it.product_id];
      const row = document.createElement('div'); row.className = 'cart-row';
      const info = document.createElement('div'); info.className = 'info';
      const nm = document.createElement('span'); nm.className = 'n'; nm.textContent = it.name;
      const un = document.createElement('span'); un.className = 'u'; un.textContent = '@ ' + money(it.price);
      info.append(nm, un);
      const total = document.createElement('div'); total.className = 't'; total.textContent = money(it.price * q);
      const rm = document.createElement('button'); rm.type = 'button'; rm.className = 'trash'; rm.textContent = 'Remove';
      rm.setAttribute('aria-label', 'Remove ' + it.name + ' from cart');
      rm.onclick = () => removeLine(it.product_id);
      row.append(info, stepper(q, () => changeQty(it.product_id, -1), () => changeQty(it.product_id, 1)), total, rm);
      box.appendChild(row);
    });
  }
  const sub = subtotal();
  document.getElementById('cart-sub').textContent = money(sub);
  const belowMin = MIN_ORDER > 0 && sub < MIN_ORDER;
  const msg = document.getElementById('cart-msg');
  msg.classList.toggle('hidden', !belowMin);
  if (belowMin) msg.textContent = 'Minimum order is Rs ' + MIN_ORDER.toFixed(0) + '. Add a few more items to continue.';
  document.getElementById('to-address').disabled = lines.length === 0 || !ACCEPTING || belowMin;
}
// Online ordering switched off in the ERP: show the notice and block adding dishes and checkout.
if (!ACCEPTING) {
  const notice = document.createElement('div');
  notice.className = 'notice bad';
  notice.textContent = CLOSED_MSG;
  document.getElementById('view-menu').prepend(notice);
}
document.getElementById('to-address').addEventListener('click', () => show('address'));

// ---- Address step ----
document.getElementById('use-location').addEventListener('click', () => {
  if (!navigator.geolocation) return toast('Location is not available on this device.', false);
  document.getElementById('loc-state').textContent = 'Finding you…';
  navigator.geolocation.getCurrentPosition(p => {
    loc = { lat: p.coords.latitude, lng: p.coords.longitude };
    document.getElementById('loc-state').textContent = 'Location shared ✓';
    scheduleQuote();
  }, () => { document.getElementById('loc-state').textContent = 'Could not get location. Use pincode instead.'; }, { enableHighAccuracy: true, timeout: 12000 });
});
document.querySelectorAll('input[name=ful]').forEach(r => r.addEventListener('change', () => {
  fulfilment = document.querySelector('input[name=ful]:checked').value;
  document.getElementById('ful-delivery').classList.toggle('on', fulfilment === 'delivery');
  document.getElementById('ful-takeaway').classList.toggle('on', fulfilment === 'takeaway');
  document.getElementById('delivery-fields').classList.toggle('hidden', fulfilment !== 'delivery');
  document.getElementById('takeaway-fields').classList.toggle('hidden', fulfilment !== 'takeaway');
  scheduleQuote();
}));
document.getElementById('f-pincode').addEventListener('input', scheduleQuote);

let qt = null;
function scheduleQuote() { clearTimeout(qt); qt = setTimeout(runQuote, 250); }
async function runQuote() {
  const sub = subtotal();
  const note = document.getElementById('quote-note');
  if (sub <= 0 || fulfilment !== 'delivery') { quote = null; note.classList.add('hidden'); return; }
  try {
    const q = await api('/order/api/quote', {
      branch_id: BRANCH, subtotal: sub, fulfilment,
      lat: loc.lat, lng: loc.lng,
      pincode: document.getElementById('f-pincode').value.trim() || null,
    });
    quote = q;
    note.classList.remove('hidden', 'ok', 'bad');
    if (!q.deliverable) { note.classList.add('bad'); note.textContent = q.reason || 'We cannot deliver to this address yet.'; }
    else { note.classList.add('ok'); note.textContent = (q.distance_km !== null ? 'About ' + q.distance_km + ' km away. ' : '') + (q.area ? 'Area: ' + q.area + '. ' : '') + 'Delivery fee ' + money(q.fee) + '.'; }
  } catch (e) { quote = null; note.classList.remove('hidden', 'ok'); note.classList.add('bad'); note.textContent = e.message; }
}
// Returns the first problem with the address step, or null when it can continue.
function addressError() {
  const isTake = fulfilment === 'takeaway';
  const { name, phone } = identity();
  if (!name) return 'Please enter your name.';
  if (!/^[6-9]\d{9}$/.test(phone.replace(/\D/g, ''))) return 'Enter your 10-digit mobile number.';
  if (isTake) return null;
  if (!document.getElementById('f-address').value.trim()) return 'Please enter your delivery address.';
  if (!quote || !quote.deliverable) return quote && quote.reason ? quote.reason : 'We cannot deliver to this address yet.';
  return null;
}
// WhatsApp check for the checkout number: a green tick when the number has a WhatsApp account (Evolution).
const PHONE_TICK = { 'f-phone': 'f-phone-tick', 't-phone': 't-phone-tick' };
const phoneCheckTimers = {};
function phoneDigits(id) { return document.getElementById(id).value.replace(/\D/g, ''); }
function showPhoneTick(id, text, color) {
  const t = document.getElementById(PHONE_TICK[id]);
  t.textContent = text;
  t.style.color = color;
  t.style.fontWeight = '700';
  t.style.fontSize = '13px';
}
function checkPhone(id) {
  const digits = phoneDigits(id);
  clearTimeout(phoneCheckTimers[id]);
  if (digits.length !== 10 || !/^[6-9]/.test(digits)) { showPhoneTick(id, '', ''); return; }
  phoneCheckTimers[id] = setTimeout(async () => {
    showPhoneTick(id, 'Checking WhatsApp…', 'var(--muted)');
    try {
      const r = await api('/order/api/verify-phone', { branch_id: BRANCH, phone: digits });
      if (phoneDigits(id) !== digits) return; // the number was edited while the check ran
      if (r.on_whatsapp === true) showPhoneTick(id, '✓ On WhatsApp', '#0B5D3B');
      else if (r.on_whatsapp === false) showPhoneTick(id, 'Not on WhatsApp', '#b42318');
      else showPhoneTick(id, '', '');
    } catch (e) {
      showPhoneTick(id, '', '');
    }
  }, 400);
}
for (const id of Object.keys(PHONE_TICK)) {
  const input = document.getElementById(id);
  input.addEventListener('input', () => {
    input.value = input.value.replace(/\D/g, '').slice(0, 10);
    checkPhone(id);
  });
}
document.getElementById('to-pay').addEventListener('click', () => {
  const err = addressError();
  if (err) return toast(err, false);
  show('pay');
});

// ---- Payment step ----
function renderPayView() {
  const n = count();
  document.getElementById('p-count').textContent = n + (n === 1 ? ' item' : ' items');
  document.getElementById('fee-row').classList.toggle('hidden', fulfilment !== 'delivery');
  document.getElementById('pay-hint').textContent = fulfilment === 'takeaway'
    ? 'Pay with UPI now, or at the counter. A UPI QR code appears after you place the order.'
    : 'Pay with UPI now (QR after you place the order), or cash to the rider on delivery.';
  const sub = subtotal(), fee = feeNow();
  document.getElementById('s-sub').textContent = money(sub);
  document.getElementById('s-fee').textContent = money(fee);
  document.getElementById('s-total').textContent = money(sub + fee);
  document.getElementById('place').disabled = !ACCEPTING;
}
document.querySelectorAll('input[name=pay]').forEach(r => r.addEventListener('change', () => {
  const v = document.querySelector('input[name=pay]:checked').value;
  document.getElementById('pay-upi').classList.toggle('on', v === 'upi');
  document.getElementById('pay-cod').classList.toggle('on', v === 'cod');
}));

document.getElementById('place').addEventListener('click', async () => {
  const btn = document.getElementById('place');
  if (count() === 0) return show('menu');
  const err = addressError();
  if (err) { show('address'); return toast(err, false); }
  const isTake = fulfilment === 'takeaway';
  const { name, phone } = identity();
  const payment = document.querySelector('input[name=pay]:checked').value;
  btn.disabled = true; btn.textContent = 'Placing order…';
  try {
    const items = ITEMS.filter(it => cart[it.product_id]).map(it => ({ product_id: it.product_id, qty: cart[it.product_id] }));
    const res = await api('/order/api/place', {
      branch_id: BRANCH, fulfilment, items, name, phone,
      address: isTake ? null : document.getElementById('f-address').value.trim(),
      pincode: document.getElementById('f-pincode').value.trim() || null,
      landmark: document.getElementById('f-landmark').value.trim() || null,
      lat: isTake ? null : loc.lat, lng: isTake ? null : loc.lng, payment,
      save_address: !!(account.signed_in && document.getElementById('save-addr').checked),
    });
    cart = {}; save(); quote = null;
    showDone(res);
  } catch (e) { toast(e.message, false); }
  finally { btn.disabled = false; btn.textContent = 'Place order'; }
});

// ---- Done: order number, UPI QR, reference and status ----
function showDone(res) {
  orderRef = res.reference; orderPhone = res.phone;
  document.getElementById('done-msg').innerHTML = `Order <b>${esc(res.reference)}</b> placed (${res.fulfilment === 'takeaway' ? 'takeaway' : 'delivery'}). Total ${money(res.grand_total)}${res.payment === 'cod' ? (res.fulfilment === 'takeaway' ? ' — pay at the counter.' : ' — pay the rider in cash.') : '.'}`;
  document.getElementById('wa-ready').classList.toggle('hidden', res.fulfilment !== 'takeaway');
  document.getElementById('wa-number').value = String(res.phone || '').replace(/\D/g, '').slice(-10);
  if (res.payment === 'upi' && res.upi_link && UPI_OK) {
    document.getElementById('qr-wrap').classList.remove('hidden');
    document.getElementById('qr-amount').textContent = money(res.grand_total);
    const q = qrcode(0, 'M'); q.addData(res.upi_link); q.make();
    document.getElementById('qr').innerHTML = q.createImgTag(5, 8);
  } else {
    document.getElementById('qr-wrap').classList.add('hidden');
  }
  show('done');
  pollStatus();
  if (poller) clearInterval(poller);
  poller = setInterval(pollStatus, 15000);
}
// Pickup point: the branch pin, opened in OpenStreetMap.
if (MAP_LAT !== null && MAP_LNG !== null) {
  const a = document.createElement('a');
  a.href = `https://www.openstreetmap.org/?mlat=${MAP_LAT}&mlon=${MAP_LNG}#map=17/${MAP_LAT}/${MAP_LNG}`;
  a.target = '_blank'; a.rel = 'noopener';
  a.textContent = '📍 Open pickup point on map';
  a.style.fontWeight = '700'; a.style.color = '#0B5D3B';
  document.getElementById('pickup-map').appendChild(a);
}
document.getElementById('save-wa').addEventListener('click', async () => {
  const wa = document.getElementById('wa-number').value.trim();
  if (wa.length !== 10) return toast('Enter the 10-digit mobile number.', false);
  try {
    const r = await api('/order/api/notify', { branch_id: BRANCH, reference: orderRef, phone: orderPhone, whatsapp: wa });
    orderPhone = r.phone;
    toast(r.message);
  } catch (e) { toast(e.message, false); }
});
document.getElementById('send-utr').addEventListener('click', async () => {
  const utr = document.getElementById('utr').value.trim();
  const out = document.getElementById('utr-result');
  out.className = 'notice'; out.classList.remove('hidden');
  if (utr.length !== 12) { out.classList.add('bad'); out.textContent = 'Enter the 12-digit UPI reference.'; return; }
  const btn = document.getElementById('send-utr');
  btn.disabled = true;
  try {
    const r = await api('/order/api/reference', { branch_id: BRANCH, phone: orderPhone, utr });
    out.classList.add('ok'); out.textContent = '✓ ' + (r.message || 'Reference accepted.');
    document.getElementById('utr').value = '';
  } catch (e) { out.classList.add('bad'); out.textContent = e.message; }
  finally { btn.disabled = false; }
});
async function pollStatus() {
  if (!orderRef) return;
  try {
    const r = await fetch(`/order/api/status?ref=${encodeURIComponent(orderRef)}&phone=${encodeURIComponent(orderPhone)}`, { headers: { 'Accept': 'application/json' } });
    const j = await r.json();
    if (r.ok) document.getElementById('status-msg').textContent = j.label + (j.payment_status === 'paid' ? ' Payment confirmed.' : '');
  } catch (e) { /* keep the last message */ }
}

// ---- Customer account: WhatsApp code sign-in, points and rewards (guests can skip) ----
let account = { signed_in: false };
let codeSent = false;
function renderAccountBadge() {
  document.getElementById('acct-btn').textContent = account.signed_in ? (account.name || 'Account').split(' ')[0] + ' · ' + account.points + ' pts' : 'Sign in';
  document.getElementById('guest-text').textContent = account.signed_in
    ? 'Signed in as ' + account.name + '. Your order will earn points.'
    : 'Sign in to earn points and coupons, or continue as a guest.';
  document.getElementById('guest-signin').classList.toggle('hidden', !!account.signed_in);
  document.getElementById('save-addr-row').classList.toggle('hidden', !account.signed_in);
  renderIdentity();
}
// Name and phone: a signed-in customer's account details, otherwise the form fields for the chosen fulfilment.
function identity() {
  if (account.signed_in) return { name: account.name || '', phone: String(account.phone || '').replace(/\D/g, '').slice(-10) };
  const isTake = fulfilment === 'takeaway';
  return {
    name: (isTake ? document.getElementById('t-name') : document.getElementById('f-name')).value.trim(),
    phone: (isTake ? document.getElementById('t-phone') : document.getElementById('f-phone')).value.trim(),
  };
}
function renderIdentity() {
  const signed = !!account.signed_in;
  document.getElementById('deliv-ident').classList.toggle('hidden', signed);
  document.getElementById('take-ident').classList.toggle('hidden', signed);
  const line = document.getElementById('ident-line');
  line.classList.toggle('hidden', !signed);
  if (signed) line.textContent = 'Ordering as ' + account.name + ' · ' + String(account.phone || '').replace(/\D/g, '').slice(-10);
}
async function loadAccount() {
  try { account = await (await fetch('/order/api/account', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })).json(); }
  catch (e) { account = { signed_in: false }; }
  renderAccountBadge();
  if (account.signed_in) { prefillFromAccount(); loadAddresses(); }
}
function prefillFromAccount() {
  const name = document.getElementById('f-name'), phone = document.getElementById('f-phone');
  if (!name.value) name.value = account.name || '';
  if (!phone.value) phone.value = String(account.phone || '').replace(/\D/g, '').slice(-10);
}
function renderAccount() {
  const signed = !!account.signed_in;
  document.getElementById('acct-out').classList.toggle('hidden', signed);
  document.getElementById('acct-in').classList.toggle('hidden', !signed);
  if (!signed) return;
  const name = (account.name || '').trim() || 'Customer';
  const digits = String(account.phone || '').replace(/\D/g, '').slice(-10);
  document.getElementById('acct-hello').textContent = name;
  document.getElementById('prof-avatar').textContent = name.charAt(0).toUpperCase();
  document.getElementById('prof-phone').textContent = digits.length === 10 ? '+91 ' + digits.slice(0, 5) + ' ' + digits.slice(5) : '';
  document.getElementById('acct-points').textContent = account.points;
  document.getElementById('prof-rewards').textContent = (account.rewards || []).length;
  showTab('points');
  const box = document.getElementById('acct-rewards'); box.innerHTML = '';
  if (!account.rewards.length) { box.innerHTML = '<div class="msg" style="color:var(--ink);padding:0">No rewards are available right now.</div>'; return; }
  account.rewards.forEach(r => {
    const row = document.createElement('div'); row.className = 'cart-row';
    const n = document.createElement('div'); n.className = 'n'; n.textContent = r.name;
    const c = document.createElement('div'); c.className = 'u'; c.style.display = 'inline'; c.textContent = r.points_cost + ' pts';
    const b = document.createElement('button'); b.type = 'button'; b.className = 'btn small'; b.textContent = 'Redeem';
    b.disabled = !r.can_redeem; b.onclick = () => redeemReward(r.id);
    row.append(n, c, b);
    box.appendChild(row);
  });
}
function resetCodeForm() {
  codeSent = false;
  document.getElementById('acct-code-row').classList.add('hidden');
  document.getElementById('acct-verify').classList.add('hidden');
  document.getElementById('acct-code').value = '';
}
document.getElementById('acct-btn').addEventListener('click', () => {
  if (step !== 'account') accountReturn = step;
  renderAccount();
  show('account');
});
document.getElementById('guest-signin').addEventListener('click', () => {
  accountReturn = 'address';
  renderAccount();
  show('account');
});
document.querySelectorAll('[data-acct-back]').forEach(b => b.addEventListener('click', () => show(accountReturn === 'account' ? 'menu' : accountReturn)));
let accountReturn = 'menu';
document.getElementById('acct-send').addEventListener('click', async () => {
  const phone = document.getElementById('acct-phone').value.trim();
  const name = document.getElementById('acct-name').value.trim();
  try {
    const r = await api('/order/api/account/code', { branch_id: BRANCH, phone, name: name || null });
    codeSent = true;
    document.getElementById('acct-code-row').classList.remove('hidden');
    document.getElementById('acct-verify').classList.remove('hidden');
    toast(r.known ? 'Code sent on WhatsApp.' : 'Code sent on WhatsApp. Enter it to create your account.');
  } catch (e) {
    // A new number needs a name: show the name box and say why.
    document.getElementById('acct-name-row').classList.remove('hidden');
    toast(e.message, false);
  }
});
document.getElementById('acct-verify').addEventListener('click', async () => {
  const phone = document.getElementById('acct-phone').value.trim();
  const code = document.getElementById('acct-code').value.trim();
  if (code.length !== 6) return toast('Enter the 6-digit code.', false);
  try {
    account = await api('/order/api/account/verify', { branch_id: BRANCH, phone, code });
    account.signed_in = true;
    resetCodeForm();
    renderAccountBadge(); prefillFromAccount(); renderAccount(); loadAddresses();
    toast('Signed in. Welcome, ' + account.name.split(' ')[0] + '!');
    if (accountReturn !== 'account') show(accountReturn === 'address' ? 'address' : 'menu');
    else renderAccount();
  } catch (e) { toast(e.message, false); }
});
document.getElementById('acct-logout').addEventListener('click', async () => {
  try { await api('/order/api/account/logout', {}); } catch (e) { /* signed out locally anyway */ }
  account = { signed_in: false };
  renderAccountBadge(); renderAccount(); renderSavedChips(); renderAddressList();
  document.getElementById('acct-result').classList.add('hidden');
  toast('Signed out.');
});
async function redeemReward(rewardId) {
  const out = document.getElementById('acct-result');
  try {
    const r = await api('/order/api/account/redeem', { branch_id: BRANCH, reward_id: rewardId });
    account = Object.assign({}, r, { signed_in: true });
    renderAccountBadge(); renderAccount();
    out.classList.remove('hidden', 'bad'); out.classList.add('ok');
    out.textContent = 'Coupon code: ' + (r.redeemed.code || '(see your account)') + '. Show it at the counter.';
  } catch (e) {
    out.classList.remove('hidden', 'ok'); out.classList.add('bad');
    out.textContent = e.message;
  }
}

// ---- Saved addresses and past orders (signed-in customers) ----
let addresses = [];
let addrEditId = null;
let addrCoords = null;
async function apiCall(method, path, body) {
  const r = await fetchWithCsrf(path, { method, body: body ? JSON.stringify(body) : undefined });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) {
    const first = j.errors ? Object.values(j.errors)[0]?.[0] : null;
    throw new Error(first || j.message || 'Something went wrong. Please try again.');
  }
  return j;
}
async function loadAddresses() {
  if (!account.signed_in) { addresses = []; renderSavedChips(); return; }
  try { addresses = (await apiCall('GET', '/order/api/account/addresses')).addresses; } catch (e) { addresses = []; }
  renderSavedChips(); renderAddressList();
}
// Checkout: tap a saved address to fill the delivery fields.
function renderSavedChips() {
  const box = document.getElementById('saved-addr'); box.innerHTML = '';
  if (!account.signed_in || !addresses.length) { box.classList.add('hidden'); return; }
  box.classList.remove('hidden');
  const t = document.createElement('div'); t.className = 'lbl'; t.style.marginTop = '0'; t.textContent = 'Use a saved address';
  box.appendChild(t);
  const row = document.createElement('div'); row.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap';
  addresses.forEach(a => {
    const b = document.createElement('button'); b.type = 'button'; b.className = 'btn small light';
    b.textContent = a.label + (a.is_default ? ' ★' : '');
    b.onclick = () => {
      document.getElementById('f-address').value = a.address;
      document.getElementById('f-landmark').value = a.landmark || '';
      document.getElementById('f-pincode').value = a.pincode || '';
      if (a.lat != null && a.lng != null) loc = { lat: Number(a.lat), lng: Number(a.lng) };
      scheduleQuote();
      toast(a.label + ' address filled in.');
    };
    row.appendChild(b);
  });
  box.appendChild(row);
}
function clearAddrForm() {
  addrEditId = null;
  ['addr-label', 'addr-text', 'addr-landmark', 'addr-pincode'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('addr-default').checked = false;
  clearPin();
}
function renderAddressList() {
  const box = document.getElementById('addr-list'); box.innerHTML = '';
  if (!addresses.length) { box.innerHTML = '<div class="msg" style="color:var(--ink);padding:0 0 10px">No saved addresses yet. Add one below, or tick "Save this address" when you order.</div>'; return; }
  addresses.forEach(a => {
    const card = document.createElement('div'); card.className = 'cart-row'; card.style.gridTemplateColumns = 'minmax(0,1fr) auto';
    const info = document.createElement('div'); info.style.minWidth = '0';
    const top = document.createElement('div'); top.className = 'n';
    top.textContent = a.label + (a.is_default ? ' · Default' : '');
    const txt = document.createElement('div'); txt.className = 'u'; txt.style.display = 'block'; txt.style.whiteSpace = 'normal';
    txt.textContent = [a.address, a.landmark, a.pincode].filter(Boolean).join(', ');
    info.append(top, txt);
    const acts = document.createElement('div'); acts.style.cssText = 'display:flex;gap:4px;flex-wrap:wrap';
    const mk = (label, fn) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'trash'; b.textContent = label; b.onclick = fn; return b; };
    acts.append(mk('Edit', () => editAddress(a)));
    if (!a.is_default) acts.append(mk('Make default', () => setDefaultAddress(a.id)));
    acts.append(mk('Delete', () => deleteAddress(a.id)));
    card.append(info, acts);
    box.appendChild(card);
  });
}
function editAddress(a) {
  addrEditId = a.id;
  addrCoords = a.lat != null ? { lat: a.lat, lng: a.lng } : null;
  document.getElementById('addr-label').value = a.label;
  document.getElementById('addr-text').value = a.address;
  document.getElementById('addr-landmark').value = a.landmark || '';
  document.getElementById('addr-pincode').value = a.pincode || '';
  document.getElementById('addr-default').checked = !!a.is_default;
  ensureAddrMap();
  if (a.lat != null && a.lng != null) { addrMap.setView([a.lat, a.lng], 17); setPin(a.lat, a.lng); } else clearPin();
  document.getElementById('addr-text').focus();
}
async function setDefaultAddress(id) {
  try { addresses = (await apiCall('POST', '/order/api/account/addresses/' + id + '/default')).addresses; renderAddressList(); renderSavedChips(); toast('Default address updated.'); }
  catch (e) { toast(e.message, false); }
}
async function deleteAddress(id) {
  if (!confirm('Delete this address?')) return;
  try { addresses = (await apiCall('DELETE', '/order/api/account/addresses/' + id)).addresses; renderAddressList(); renderSavedChips(); toast('Address deleted.'); }
  catch (e) { toast(e.message, false); }
}
document.getElementById('addr-save').addEventListener('click', async () => {
  const address = document.getElementById('addr-text').value.trim();
  if (!address) return toast('Enter the address.', false);
  const body = {
    label: document.getElementById('addr-label').value.trim() || 'Home',
    address,
    landmark: document.getElementById('addr-landmark').value.trim() || null,
    pincode: document.getElementById('addr-pincode').value.trim() || null,
    is_default: document.getElementById('addr-default').checked,
  };
  if (addrEditId) body.id = addrEditId;
  if (addrCoords) { body.lat = addrCoords.lat; body.lng = addrCoords.lng; }
  try {
    addresses = (await apiCall('POST', '/order/api/account/addresses', body)).addresses;
    clearAddrForm(); renderAddressList(); renderSavedChips();
    toast('Address saved.');
  } catch (e) { toast(e.message, false); }
});
// Pin on the map for a saved address (OpenStreetMap tiles, free). Starts at the branch pin when there is one.
let addrMap = null, addrMarker = null;
const MAP_START = (MAP_LAT !== null && MAP_LNG !== null) ? [MAP_LAT, MAP_LNG] : [13.0827, 80.2707];
function ensureAddrMap() {
  if (typeof L === 'undefined') return;
  if (addrMap) { addrMap.invalidateSize(); return; }
  addrMap = L.map('addr-map').setView(addrCoords ? [addrCoords.lat, addrCoords.lng] : MAP_START, addrCoords ? 17 : 15);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(addrMap);
  addrMap.on('click', e => setPin(e.latlng.lat, e.latlng.lng));
  if (addrCoords) setPin(addrCoords.lat, addrCoords.lng);
  setTimeout(() => addrMap.invalidateSize(), 150);
}
function setPin(lat, lng) {
  if (!addrMap) return;
  addrCoords = { lat: Number(lat.toFixed(7)), lng: Number(lng.toFixed(7)) };
  if (!addrMarker) {
    addrMarker = L.marker([addrCoords.lat, addrCoords.lng], { draggable: true }).addTo(addrMap);
    addrMarker.on('dragend', e => { const p = e.target.getLatLng(); setPin(p.lat, p.lng); });
  } else {
    addrMarker.setLatLng([addrCoords.lat, addrCoords.lng]);
  }
  document.getElementById('addr-pin-state').textContent = 'Pinned at ' + addrCoords.lat.toFixed(5) + ', ' + addrCoords.lng.toFixed(5) + '. Drag the pin to adjust.';
}
function clearPin() {
  addrCoords = null;
  if (addrMarker) { addrMarker.remove(); addrMarker = null; }
  const s = document.getElementById('addr-pin-state');
  if (s) s.textContent = 'No pin yet. Tap the map to place it.';
}
document.getElementById('addr-pin-clear').addEventListener('click', clearPin);
document.getElementById('addr-locate').addEventListener('click', () => {
  if (!navigator.geolocation) return toast('Location is not available on this device.', false);
  navigator.geolocation.getCurrentPosition(p => {
    ensureAddrMap();
    addrMap.setView([p.coords.latitude, p.coords.longitude], 17);
    setPin(p.coords.latitude, p.coords.longitude);
  }, () => toast('Could not get your location. Tap the map instead.', false), { enableHighAccuracy: true, timeout: 12000 });
});
document.getElementById('addr-clear').addEventListener('click', clearAddrForm);

// Past orders from the website, newest first.
async function loadOrders() {
  const box = document.getElementById('order-list');
  box.innerHTML = '<div class="msg" style="color:var(--ink);padding:0">Loading your orders…</div>';
  try {
    const orders = (await apiCall('GET', '/order/api/account/orders')).orders;
    box.innerHTML = '';
    if (!orders.length) { box.innerHTML = '<div class="msg" style="color:var(--ink);padding:0">No orders yet. Your website orders will appear here.</div>'; return; }
    orders.forEach(o => {
      const card = document.createElement('div'); card.className = 'card'; card.style.margin = '0 0 10px'; card.style.padding = '12px 14px';
      const head = document.createElement('div'); head.className = 'line'; head.style.borderBottom = '0'; head.style.padding = '0';
      const left = document.createElement('div'); left.innerHTML = '<b></b><div class="u" style="font-size:13px;color:var(--muted)"></div>';
      left.querySelector('b').textContent = '#' + o.reference;
      left.querySelector('.u').textContent = o.date + ' · ' + o.fulfilment + ' · ' + o.status;
      const right = document.createElement('b'); right.textContent = money(o.total);
      head.append(left, right);
      const items = document.createElement('div'); items.style.cssText = 'margin-top:8px;font-size:14px;color:var(--ink)';
      items.textContent = o.items.map(i => i.name + ' × ' + i.qty).join(', ');
      card.append(head, items);
      box.appendChild(card);
    });
  } catch (e) { box.innerHTML = ''; toast(e.message, false); }
}
function showTab(t) {
  document.querySelectorAll('[data-tab]').forEach(b => b.classList.toggle('on', b.dataset.tab === t));
  document.getElementById('pane-points').classList.toggle('hidden', t !== 'points');
  document.getElementById('pane-addresses').classList.toggle('hidden', t !== 'addresses');
  document.getElementById('pane-orders').classList.toggle('hidden', t !== 'orders');
  if (t === 'addresses') { renderAddressList(); ensureAddrMap(); }
  if (t === 'orders') loadOrders();
}
document.querySelectorAll('[data-tab]').forEach(b => b.addEventListener('click', () => showTab(b.dataset.tab)));

renderMenu();
renderCart();
show(startStep);
loadAccount();
</script>
</body>
</html>
