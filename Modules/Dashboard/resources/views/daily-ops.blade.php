<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>TKRestOS Daily Operations</title>
<style>
  :root { --accent:#0E7A3E; --accent-deep:#075429; --saffron:#FF9933; --saffron-deep:#E67E00; --bg:#0B6B36; --card:#ffffff; --ink:#1B2A20; --muted:#5B6B60; --line:#CFE3D5; --ok:#1E8E4E; --warn:#C77700; --bad:#B3261E; }
  * { box-sizing:border-box; }
  html,body { margin:0; min-height:100%; font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; color:var(--ink); background:linear-gradient(180deg,#2BB35E 0%,var(--bg) 55%,var(--accent-deep) 100%); }
  body { min-height:100vh; }
  header { background:linear-gradient(180deg,#1FA055 0%,var(--accent) 55%,var(--accent-deep) 100%); color:#fff; padding:14px 22px; display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; }
  header h1 { margin:0; font-size:20px; font-weight:700; text-shadow:0 1px 2px rgba(0,0,0,.3); }
  header .sub { font-size:14px; opacity:.85; }
  .bar { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
  input, select, textarea { font:inherit; padding:8px 10px; border:1px solid var(--line); border-radius:8px; background:#fff; color:var(--ink); }
  button { font:inherit; cursor:pointer; border:0; border-radius:10px; padding:10px 16px; font-weight:700; background:linear-gradient(180deg,#FFB347 0%,var(--saffron) 50%,var(--saffron-deep) 100%); color:#1B2A20; }
  button.ghost { background:#fff; color:var(--accent-deep); border:2px solid var(--saffron); }
  button:disabled { opacity:.5; cursor:not-allowed; }
  main { padding:20px; max-width:1300px; margin:0 auto; }
  .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:14px; margin-bottom:18px; }
  .card { background:var(--card); border-radius:14px; padding:16px; box-shadow:0 4px 12px rgba(0,0,0,.18); }
  .card .k { font-size:12px; text-transform:uppercase; letter-spacing:.08em; color:var(--muted); }
  .card .v { font-size:26px; font-weight:800; margin-top:6px; }
  .card .n { font-size:12px; color:var(--muted); margin-top:4px; }
  .flag { display:inline-block; font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px; margin-left:6px; vertical-align:middle; }
  .flag.warn { background:#FFF1DB; color:var(--warn); }
  .flag.bad { background:#FBE3E1; color:var(--bad); }
  .flag.ok { background:#DDF4E6; color:var(--ok); }
  section.panel { background:var(--card); border-radius:14px; padding:16px; box-shadow:0 4px 12px rgba(0,0,0,.18); margin-bottom:18px; }
  section.panel h2 { font-size:17px; margin:0 0 10px; }
  table { width:100%; border-collapse:collapse; font-size:14px; }
  th, td { text-align:left; padding:7px 6px; border-bottom:1px solid var(--line); }
  th { color:var(--muted); font-weight:600; font-size:12px; text-transform:uppercase; letter-spacing:.05em; }
  td.num, th.num { text-align:right; }
  .scroll { max-height:340px; overflow:auto; }
  .empty { color:var(--muted); font-size:14px; padding:6px 0; }
  .login { max-width:360px; margin:60px auto; background:#fff; padding:24px; border-radius:16px; box-shadow:0 8px 24px rgba(0,0,0,.3); }
  .login h2 { margin:0 0 14px; font-size:20px; }
  .login label { display:block; font-size:13px; color:var(--muted); margin:10px 0 4px; }
  .login input { width:100%; }
  .err { color:var(--bad); font-size:14px; margin-top:10px; min-height:18px; }
  .note { font-size:13px; color:var(--muted); margin-top:8px; }
  .hidden { display:none !important; }
  .review { margin-top:12px; padding:12px; border:1px dashed var(--line); border-radius:10px; font-size:14px; }
  .review ul { margin:6px 0 0 18px; padding:0; }
  @media (max-width:640px) { .card .v { font-size:22px; } }
  /* Glossy, elegant theme */
  html,body { background:radial-gradient(1200px 600px at 10% -10%, rgba(120,255,180,.35), transparent 60%), radial-gradient(900px 500px at 100% 0%, rgba(255,210,140,.25), transparent 55%), linear-gradient(160deg,#0a4d2a 0%,#0b6b36 45%,#06331c 100%); background-attachment:fixed; }
  body { font-feature-settings:"ss01"; }
  header { position:sticky; top:0; z-index:5; background:linear-gradient(135deg, rgba(255,255,255,.22), rgba(255,255,255,.04)), linear-gradient(180deg,#1f9d57,#0a5d2e); backdrop-filter:blur(14px) saturate(160%); -webkit-backdrop-filter:blur(14px) saturate(160%); border-bottom:1px solid rgba(255,255,255,.22); box-shadow:0 10px 30px rgba(0,0,0,.25), inset 0 1px 0 rgba(255,255,255,.35); padding:16px 26px; }
  header h1 { font-family:Georgia,"Times New Roman",serif; font-size:24px; letter-spacing:.4px; background:linear-gradient(180deg,#ffffff,#d9f5e4); -webkit-background-clip:text; background-clip:text; color:transparent; text-shadow:none; }
  header .sub { font-size:13px; letter-spacing:.06em; text-transform:uppercase; color:rgba(255,255,255,.8); }
  input, select, textarea { border:1px solid rgba(255,255,255,.5); background:linear-gradient(180deg,#ffffff,#f1faf5); box-shadow:inset 0 1px 2px rgba(0,0,0,.06); border-radius:10px; }
  button { position:relative; overflow:hidden; border-radius:12px; box-shadow:0 6px 16px rgba(230,126,0,.35), inset 0 1px 0 rgba(255,255,255,.55); transition:transform .15s ease, box-shadow .2s ease, filter .2s ease; }
  button::after { content:""; position:absolute; inset:0 0 50% 0; background:linear-gradient(180deg, rgba(255,255,255,.55), rgba(255,255,255,0)); border-radius:12px 12px 0 0; pointer-events:none; }
  button:hover:not(:disabled) { transform:translateY(-1px); filter:brightness(1.05); box-shadow:0 10px 22px rgba(230,126,0,.4), inset 0 1px 0 rgba(255,255,255,.6); }
  button.ghost { background:linear-gradient(180deg,#ffffff,#eaf7ef); color:var(--accent-deep); border:1px solid rgba(255,153,51,.75); box-shadow:0 4px 12px rgba(0,0,0,.18); }
  main { padding:26px 22px 40px; }
  .grid { grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:16px; margin-bottom:22px; }
  .card { position:relative; overflow:hidden; border-radius:18px; padding:18px 18px 16px; background:linear-gradient(160deg,#ffffff 0%,#f6fcf8 55%,#e9f7ee 100%); border:1px solid rgba(255,255,255,.7); box-shadow:0 18px 40px rgba(0,0,0,.22), inset 0 1px 0 #fff; transition:transform .2s ease, box-shadow .25s ease; }
  .card::before { content:""; position:absolute; left:0; right:0; top:0; height:4px; background:linear-gradient(90deg,#FF9933,#0E7A3E,#FF9933); opacity:.9; }
  .card::after { content:""; position:absolute; top:-40%; left:-30%; width:60%; height:180%; background:linear-gradient(115deg, rgba(255,255,255,0) 40%, rgba(255,255,255,.55) 50%, rgba(255,255,255,0) 60%); transform:translateX(-120%); transition:transform .8s ease; pointer-events:none; }
  .card:hover { transform:translateY(-3px); box-shadow:0 26px 50px rgba(0,0,0,.28), inset 0 1px 0 #fff; }
  .card:hover::after { transform:translateX(260%); }
  .card .k { font-size:11px; letter-spacing:.14em; font-weight:700; color:#4d6b57; }
  .card .v { font-family:Georgia,"Times New Roman",serif; font-size:28px; font-weight:700; margin-top:8px; background:linear-gradient(180deg,#0B6B36,#063d20); -webkit-background-clip:text; background-clip:text; color:transparent; }
  .card .n { font-size:12px; color:#5b6b60; margin-top:6px; line-height:1.45; }
  section.panel { position:relative; border-radius:18px; padding:20px 20px 18px; background:linear-gradient(170deg, rgba(255,255,255,.97), rgba(243,251,246,.95)); border:1px solid rgba(255,255,255,.6); box-shadow:0 18px 40px rgba(0,0,0,.2), inset 0 1px 0 #fff; margin-bottom:22px; }
  section.panel h2 { font-family:Georgia,"Times New Roman",serif; font-size:18px; letter-spacing:.2px; color:var(--accent-deep); padding-bottom:10px; margin-bottom:12px; border-bottom:1px solid var(--line); display:flex; align-items:baseline; gap:8px; flex-wrap:wrap; }
  section.panel h2::before { content:""; width:6px; height:18px; border-radius:3px; background:linear-gradient(180deg,#FFB347,#E67E00); flex:0 0 auto; align-self:center; }
  th { background:linear-gradient(180deg,#f2faf5,#e6f4ec); position:sticky; top:0; z-index:1; color:#3f5a48; font-size:11px; border-bottom:2px solid var(--line); }
  td { color:#1B2A20; }
  tbody tr:nth-child(even) td { background:rgba(14,122,62,.04); }
  tbody tr:hover td { background:rgba(255,153,51,.10); }
  table tr:last-child th { background:linear-gradient(180deg,#e2f2e8,#d4ecdd); color:var(--accent-deep); font-weight:700; }
  .flag { border-radius:999px; font-size:11px; letter-spacing:.03em; box-shadow:inset 0 1px 0 rgba(255,255,255,.6); }
  .flag.ok { background:linear-gradient(180deg,#e7faee,#cdf0dc); }
  .flag.warn { background:linear-gradient(180deg,#fff6e6,#ffe7bf); }
  .flag.bad { background:linear-gradient(180deg,#fdeceb,#f9d2cf); }
  .login { background:linear-gradient(170deg,#ffffff,#eef9f2); border:1px solid rgba(255,255,255,.7); border-radius:20px; box-shadow:0 30px 60px rgba(0,0,0,.4), inset 0 1px 0 #fff; }
  .login h2 { font-family:Georgia,"Times New Roman",serif; color:var(--accent-deep); }
  .review { background:linear-gradient(180deg,#f7fdf9,#eef9f2); border:1px solid var(--line); border-radius:14px; box-shadow:inset 0 1px 0 #fff; }
  .scroll { scrollbar-width:thin; scrollbar-color:#9ccfb0 transparent; }
  .empty { font-style:italic; color:#6b7d70; }
  .note { color:#6b7d70; }
  .row3 { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:18px; align-items:stretch; margin-bottom:22px; }
  .row3 section.panel { margin-bottom:0; height:100%; }
  #outList, #lowList { max-height:320px; overflow:auto; }
  @media (max-width:1000px) { .row3 { grid-template-columns:1fr; } }
</style>
</head>
<body>

<div id="loginView" class="login hidden">
  <h2>Daily Operations sign-in</h2>
  <form id="loginForm">
    <label for="identifier">Email or username</label>
    <input id="identifier" name="identifier" autocomplete="username" required>
    <label for="password">Password</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required maxlength="20">
    <div style="margin-top:14px"><button type="submit" id="loginBtn">Sign in</button></div>
    <div class="err" id="loginErr"></div>
    <div class="note">Use your ERP login. Accounts with two-factor authentication must sign in through the main ERP for now.</div>
  </form>
</div>

<div id="appView" class="hidden">
  <header>
    <div>
      <h1>Daily Operations</h1>
      <div class="sub" id="subtitle">Main Branch</div>
    </div>
    <div class="bar">
      <select id="branchSelect" aria-label="Outlet" style="min-width:180px"></select>
      <input type="date" id="fromInput" aria-label="From date">
      <span class="sub">to</span>
      <input type="date" id="toInput" aria-label="To date">
      <button class="ghost" id="refreshBtn" type="button">Show</button>
      <button class="ghost" id="logoutBtn" type="button">Sign out</button>
    </div>
  </header>

  <main>
    <div class="grid">
      <div class="card"><div class="k">Sales</div><div class="v" id="kSales">–</div><div class="n" id="kSalesN"></div></div>
      <div class="card"><div class="k">COGS</div><div class="v" id="kCogs">–</div><div class="n" id="kCogsN"></div></div>
      <div class="card"><div class="k">Gross profit</div><div class="v" id="kGp">–</div><div class="n" id="kGpN"></div></div>
      <div class="card"><div class="k">Production cost</div><div class="v" id="kProd">–</div><div class="n" id="kProdN"></div></div>
      <div class="card"><div class="k">Stock value</div><div class="v" id="kStock">–</div><div class="n" id="kStockN"></div></div>
      <div class="card"><div class="k">Out of stock</div><div class="v" id="kOut">–</div><div class="n" id="kOutN"></div></div>
      <div class="card"><div class="k">Low stock</div><div class="v" id="kLow">–</div><div class="n" id="kLowN"></div></div>
      <div class="card"><div class="k">Day closing</div><div class="v" id="kClose">–</div><div class="n" id="kCloseN"></div></div>
    </div>

    <div class="grid" id="channels" style="margin-top:-6px"></div>

    <div class="row3">
      <section class="panel">
        <h2>Out of stock</h2>
        <div id="outList"></div>
      </section>

      <section class="panel">
        <h2>Low stock <span class="note">(at or below alert quantity)</span></h2>
        <div id="lowList"></div>
      </section>

      <section class="panel">
        <h2>Day-end closing</h2>
        <div id="closeInfo" class="note"></div>
        <div class="bar" style="margin-top:10px">
          <button type="button" id="reviewBtn" class="ghost">Review day</button>
          <button type="button" id="closeBtn" disabled>Close day</button>
        </div>
        <div id="reviewBox" class="review hidden"></div>
        <div class="err" id="closeErr"></div>
      </section>
    </div>

    <section class="panel">
      <h2>Product-wise sales</h2>
      <div class="bar" style="margin-bottom:10px">
        <input id="productSearch" type="search" list="productNames" placeholder="Search product name…" autocomplete="off" aria-label="Search product" style="min-width:260px">
        <datalist id="productNames"></datalist>
        <span class="note" id="productCount"></span>
      </div>
      <div class="scroll" id="products"></div>
    </section>

    <section class="panel">
      <h2>Final production list <span class="note">(quantity to make over the selected range)</span></h2>
      <div class="scroll" id="production"></div>
    </section>

    <section class="panel">
      <h2>Stock position <span class="note" id="stockNote"></span></h2>
      <div class="bar" style="margin-bottom:10px">
        <input id="stockSearch" type="search" list="stockNames" placeholder="Search ingredient name…" autocomplete="off" aria-label="Search ingredient" style="min-width:260px">
        <datalist id="stockNames"></datalist>
        <span class="note" id="stockCount"></span>
      </div>
      <div class="scroll"><table><thead><tr><th>Ingredient</th><th>Unit</th><th class="num">Qty</th><th class="num">Alert</th><th class="num">Cost/unit</th><th class="num">Value</th><th>Status</th></tr></thead><tbody id="stockBody"></tbody></table></div>
    </section>

  </main>
</div>

<script>
(() => {
  const TOKEN_KEY = 'tkrestos.dailyops.token';
  let BRANCH_ID = null;
  const BRANCH_KEY = 'tkrestos.dailyops.branch';
  const API = '/api/v1';
  const $ = (id) => document.getElementById(id);
  let review = null;

  const money = (n) => '₹' + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const token = () => sessionStorage.getItem(TOKEN_KEY);

  async function api(path, opts = {}) {
    const headers = { Accept: 'application/json', ...(opts.headers || {}) };
    if (token()) headers.Authorization = 'Bearer ' + token();
    if (opts.body) headers['Content-Type'] = 'application/json';
    const res = await fetch(API + path, { ...opts, headers });
    let json = null;
    try { json = await res.json(); } catch (_) {}
    if (res.status === 401) { signOut(); throw new Error('Session expired. Sign in again.'); }
    if (!res.ok) throw new Error((json && (json.message || json.error)) || ('Request failed (' + res.status + ')'));
    return json && json.body !== undefined ? json.body : json;
  }

  function show(view) {
    $('loginView').classList.toggle('hidden', view !== 'login');
    $('appView').classList.toggle('hidden', view !== 'app');
  }

  function signOut() {
    sessionStorage.removeItem(TOKEN_KEY);
    show('login');
  }

  function flag(text, kind) {
    return ' <span class="flag ' + kind + '">' + esc(text) + '</span>';
  }

  function setCard(id, value, note) {
    $(id).textContent = value;
    if (note !== undefined) $(id + 'N').innerHTML = note;
  }

  function renderSummary(d) {
    const s = d.sales, c = d.cogs, p = d.production_cost, st = d.stock;
    $('subtitle').textContent = ($('branchSelect').selectedOptions[0]?.textContent || 'Outlet') + ' · ' + d.from + (d.to !== d.from ? ' to ' + d.to : '');

    const chanLabel = { dine_in: 'Dine-in', takeaway: 'Takeaway', whatsapp: 'WhatsApp', swiggy: 'Swiggy', zomato: 'Zomato' };
    $('channels').innerHTML = d.channels.map((r) => '<div class="card"><div class="k">' + esc(chanLabel[r.channel] || r.channel) + '</div><div class="v">' + money(r.total) + '</div><div class="n">' + r.orders + ' orders' + (s.total > 0 ? ' · ' + Math.round((r.total / s.total) * 100) + '% of sales' : '') + '</div></div>').join('');

    productRows = d.products;
    $('productNames').innerHTML = [...new Set(d.products.map((r) => r.name))].map((n) => '<option value="' + esc(n) + '"></option>').join('');
    renderProducts();

    const dayKeys = [...new Set(d.products.flatMap((r) => Object.keys(r.by_day)))].sort();
    $('production').innerHTML = d.products.length
      ? '<table><thead><tr><th>Product</th>' + dayKeys.map((k) => '<th class="num">' + esc(k.slice(5)) + '</th>').join('') + '<th class="num">Make</th></tr></thead><tbody>' +
        d.products.map((r) => '<tr><td>' + esc(r.name) + '</td>' + dayKeys.map((k) => '<td class="num">' + (r.by_day[k] || '–') + '</td>').join('') + '<td class="num"><b>' + r.quantity + '</b></td></tr>').join('') +
        '</tbody></table>'
      : '<div class="empty">Nothing to produce for this range.</div>';


    setCard('kSales', money(s.total), s.orders + ' orders · ' + s.open_orders + ' open · ' + s.cancelled_orders + ' cancelled');
    const cogsNote = c.lines === 0
      ? 'No sold lines'
      : (c.costed_lines === 0 ? flag('not costed', 'bad') + ' ' + c.lines + ' lines have no cost' : c.costed_lines + '/' + c.lines + ' lines costed');
    setCard('kCogs', money(c.cost), cogsNote);
    setCard('kGp', c.gross_profit === null ? '–' : money(c.gross_profit), c.gross_profit === null ? flag('needs cost', 'warn') + ' no cost data yet' : 'Sales less COGS');
    setCard('kProd', money(p.cost), p.snapshot_rows === 0 ? flag('no snapshots', 'warn') + ' ingredient usage not recorded' : p.snapshot_rows + ' ingredient rows');
    setCard('kStock', money(st.total_value), st.items.length + ' ingredients');
    setCard('kOut', String(st.out_of_stock.length), st.out_of_stock.length ? flag('check', 'bad') : flag('none', 'ok'));
    setCard('kLow', String(st.low_stock.length), st.low_stock.length ? flag('reorder', 'warn') : flag('none', 'ok'));

    const dc = d.day_closing;
    setCard('kClose', dc.closed ? 'Closed' : 'Open', dc.closed ? esc(dc.reference_no) : (dc.closed === null ? 'Range view' : 'Not closed for this date'));


    const listRows = (rows) => rows.length
      ? '<table><thead><tr><th>Ingredient</th><th>Unit</th><th class="num">Qty</th><th class="num">Alert</th></tr></thead><tbody>' +
        rows.map((r) => '<tr><td>' + esc(r.name) + '</td><td>' + esc(r.unit) + '</td><td class="num">' + r.quantity + '</td><td class="num">' + r.alert_quantity + '</td></tr>').join('') +
        '</tbody></table>'
      : '<div class="empty">None.</div>';
    $('outList').innerHTML = listRows(st.out_of_stock);
    $('lowList').innerHTML = listRows(st.low_stock);

    stockItems = st.items;
    $('stockNames').innerHTML = [...new Set(st.items.map((r) => r.name))].map((n) => '<option value="' + esc(n) + '"></option>').join('');
    renderStock();
    const zeroCost = st.items.filter((r) => r.cost_per_unit === 0).length;
    $('stockNote').textContent = zeroCost ? zeroCost + ' ingredients have no cost set' : '';

    $('closeInfo').textContent = dc.closed
      ? 'Day already closed: ' + dc.reference_no + (dc.closed_at ? ' at ' + dc.closed_at : '')
      : 'Review the day first. Closing creates one permanent snapshot for this date.';
    $('closeBtn').disabled = true;
    review = null;
    $('reviewBox').classList.add('hidden');
  }

  let stockItems = [];
  let productRows = [];
  function renderProducts() {
    const q = $('productSearch').value.trim().toLowerCase();
    const rows = q ? productRows.filter((r) => String(r.name).toLowerCase().includes(q)) : productRows;
    $('products').innerHTML = rows.length
      ? '<table><thead><tr><th>Product</th><th class="num">Qty sold</th><th class="num">Sales</th><th class="num">COGS</th></tr></thead><tbody>' +
        rows.map((r) => '<tr><td>' + esc(r.name) + '</td><td class="num">' + r.quantity + '</td><td class="num">' + money(r.amount) + '</td><td class="num">' + (r.cost > 0 ? money(r.cost) : '–') + '</td></tr>').join('') +
        '</tbody></table>'
      : '<div class="empty">' + (productRows.length ? 'No product matches "' + esc(q) + '".' : 'No product sales for this range.') + '</div>';
    $('productCount').textContent = q ? rows.length + ' of ' + productRows.length : '';
  }
  $('productSearch').addEventListener('input', renderProducts);

  function renderStock() {
    const q = $('stockSearch').value.trim().toLowerCase();
    const rows = q ? stockItems.filter((r) => String(r.name).toLowerCase().includes(q)) : stockItems;
    const kindMap = { out: 'bad', low: 'warn', ok: 'ok' };
    const labelMap = { out: 'Out', low: 'Low', ok: 'OK' };
    $('stockBody').innerHTML = rows.length
      ? rows.map((r) => '<tr><td>' + esc(r.name) + '</td><td>' + esc(r.unit) + '</td><td class="num">' + r.quantity + '</td><td class="num">' + r.alert_quantity + '</td><td class="num">' + money(r.cost_per_unit) + '</td><td class="num">' + money(r.value) + '</td><td>' + flag(labelMap[r.status], kindMap[r.status]) + '</td></tr>').join('')
      : '<tr><td colspan="7" class="empty">' + (stockItems.length ? 'No ingredient matches "' + esc(q) + '".' : 'No ingredients.') + '</td></tr>';
    $('stockCount').textContent = q ? rows.length + ' of ' + stockItems.length : '';
  }
  $('stockSearch').addEventListener('input', renderStock);

  async function loadBranches() {
    const list = await api('/daily-ops/branches');
    const sel = $('branchSelect');
    if (!list.length) throw new Error('No outlet is available for this account.');
    sel.innerHTML = list.map((b) => '<option value="' + b.id + '">' + esc(b.name) + (b.is_main ? ' (main)' : '') + '</option>').join('');
    const saved = sessionStorage.getItem(BRANCH_KEY);
    const pick = list.find((b) => String(b.id) === saved) || list[0];
    sel.value = String(pick.id);
    BRANCH_ID = pick.id;
    sel.disabled = list.length < 2;
    sel.onchange = () => {
      BRANCH_ID = Number(sel.value);
      sessionStorage.setItem(BRANCH_KEY, sel.value);
      load();
    };
  }

  async function load() {
    if (BRANCH_ID === null) {
      try { await loadBranches(); } catch (e) { $('closeErr').textContent = e.message; return; }
    }
    const from = $('fromInput').value;
    const to = $('toInput').value || from;
    if (!from || to < from) { $('closeErr').textContent = 'Pick a valid date range.'; return; }
    $('kSales').textContent = '…';
    try {
      const d = await api('/daily-ops/summary?branch_id=' + BRANCH_ID + '&from=' + encodeURIComponent(from) + '&to=' + encodeURIComponent(to));
      renderSummary(d);
    } catch (e) {
      $('closeErr').textContent = e.message;
    }
  }

  async function doReview() {
    $('closeErr').textContent = '';
    const date = $('fromInput').value;
    if ($('toInput').value && $('toInput').value !== date) { $('closeErr').textContent = 'Day closing works on one date. Set both dates to the same day.'; return; }
    try {
      const r = await api('/daily-finance/closings/review?branch_id=' + BRANCH_ID + '&date=' + encodeURIComponent(date));
      review = r;
      const blockers = (r.blockers || []).map((b) => typeof b === 'string' ? b : (b.message || b.label || JSON.stringify(b)));
      $('reviewBox').innerHTML = 'Review for ' + esc(date) + ': ' +
        (r.closing ? 'already closed (' + esc(r.closing.reference_no) + ').' : (blockers.length ? '<b>blocked</b>' : 'ready to close.')) +
        (blockers.length ? '<ul>' + blockers.map((b) => '<li>' + esc(b) + '</li>').join('') + '</ul>' : '');
      $('reviewBox').classList.remove('hidden');
      $('closeBtn').disabled = !r.can_close;
    } catch (e) {
      $('closeErr').textContent = e.message;
    }
  }

  async function doClose() {
    if (!review || !review.can_close) return;
    if (!confirm('Close the day for ' + $('fromInput').value + '? This cannot be undone.')) return;
    $('closeErr').textContent = '';
    try {
      const r = await api('/daily-finance/closings', {
        method: 'POST',
        body: JSON.stringify({
          branch_id: BRANCH_ID,
          date: $('fromInput').value,
          request_key: crypto.randomUUID(),
          review_hash: review.review_hash,
        }),
      });
      $('closeInfo').textContent = 'Day closed: ' + (r.reference_no || '') ;
      await load();
    } catch (e) {
      $('closeErr').textContent = e.message;
    }
  }

  $('loginForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    $('loginErr').textContent = '';
    $('loginBtn').disabled = true;
    try {
      const res = await fetch(API + '/auth/login', {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ identifier: $('identifier').value, password: $('password').value }),
      });
      const json = await res.json().catch(() => ({}));
      const body = json.body || json;
      if (!res.ok || !body.token) {
        $('loginErr').textContent = body.two_factor_required ? 'This account needs two-factor sign-in. Use the main ERP.' : (json.message || 'Sign-in failed.');
        return;
      }
      sessionStorage.setItem(TOKEN_KEY, body.token);
      $('password').value = '';
      show('app');
      await load();
    } catch (e) {
      $('loginErr').textContent = 'Could not reach the server.';
    } finally {
      $('loginBtn').disabled = false;
    }
  });

  $('refreshBtn').addEventListener('click', load);
  $('fromInput').addEventListener('change', load);
  $('toInput').addEventListener('change', load);
  $('reviewBtn').addEventListener('click', doReview);
  $('closeBtn').addEventListener('click', doClose);
  $('logoutBtn').addEventListener('click', signOut);

  const todayIst = new Date(Date.now() + 5.5 * 3600 * 1000).toISOString().slice(0, 10);
  $('fromInput').value = todayIst;
  $('toInput').value = todayIst;
  if (token()) { show('app'); load(); } else { show('login'); }
})();
</script>
</body>
</html>
