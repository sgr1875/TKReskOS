<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#0f7a3d">
<link rel="manifest" href="data:application/json;base64,eyJuYW1lIjoiVGhheWFyIERyaXZlciIsInNob3J0X25hbWUiOiJEcml2ZXIiLCJzdGFydF91cmwiOiIvcmlkZXIiLCJkaXNwbGF5Ijoic3RhbmRhbG9uZSIsImJhY2tncm91bmRfY29sb3IiOiIjMGE0ZjI4IiwidGhlbWVfY29sb3IiOiIjMGY3YTNkIn0=">
<title>Thayar Driver</title>
<style>
  :root{--green:#0f7a3d;--saffron:#ff9933;--line:rgba(255,255,255,.28)}
  *{box-sizing:border-box}
  body{margin:0;min-height:100vh;font-family:Inter,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#fff;
    background:radial-gradient(700px 420px at 0% -10%,rgba(47,191,107,.55),transparent 60%),radial-gradient(640px 400px at 110% 0%,rgba(255,153,51,.5),transparent 55%),linear-gradient(170deg,#0a4f28,#0f7a3d 55%,#6d4313);background-attachment:fixed}
  header{padding:16px 18px;display:flex;justify-content:space-between;align-items:center;background:linear-gradient(145deg,rgba(255,255,255,.26),rgba(255,255,255,.05));border-bottom:1px solid var(--line);backdrop-filter:blur(16px);position:sticky;top:0}
  h1{font-size:18px;margin:0;text-shadow:0 0 14px rgba(255,153,51,.6)}
  main{padding:16px;max-width:560px;margin:0 auto}
  .glass{background:linear-gradient(145deg,rgba(255,255,255,.24),rgba(255,255,255,.06));border:1px solid var(--line);border-radius:18px;padding:16px;margin-bottom:14px;box-shadow:0 14px 30px rgba(0,0,0,.28),inset 0 1px 0 rgba(255,255,255,.55),0 0 22px rgba(255,153,51,.2);backdrop-filter:blur(14px)}
  .card{border-radius:16px;padding:14px;margin-bottom:12px;background:linear-gradient(160deg,rgba(255,255,255,.3),rgba(255,255,255,.08));border:1px solid var(--line);box-shadow:inset 0 1px 0 rgba(255,255,255,.6),0 6px 18px rgba(0,0,0,.2)}
  .muted{opacity:.8;font-size:14px;line-height:1.45}
  .badge{display:inline-block;padding:3px 10px;border-radius:999px;background:linear-gradient(180deg,#ffc176,#ff9933);color:#2b1a00;font-weight:800;font-size:12px;box-shadow:0 0 12px rgba(255,153,51,.6)}
  label{display:block;font-size:12px;opacity:.85;margin:0 0 6px;text-transform:uppercase;letter-spacing:.8px}
  input{width:100%;padding:14px;border-radius:14px;border:1px solid rgba(255,255,255,.45);background:rgba(255,255,255,.16);color:#fff;font-size:17px;margin-bottom:12px}
  input::placeholder{color:rgba(255,255,255,.6)}
  .btn{appearance:none;width:100%;border:0;border-radius:14px;padding:15px;font-size:17px;font-weight:800;color:#2b1a00;cursor:pointer;background:linear-gradient(180deg,#ffc176,#ff9933 55%,#e0761a);box-shadow:inset 0 1px 0 rgba(255,255,255,.75),0 6px 16px rgba(255,153,51,.4);margin-top:6px}
  .btn.green{color:#fff;background:linear-gradient(180deg,#3fd47b,#0f7a3d 60%,#0a4f28);box-shadow:inset 0 1px 0 rgba(255,255,255,.5),0 6px 16px rgba(15,122,61,.5)}
  .btn.ghost{background:rgba(255,255,255,.14);color:#fff;box-shadow:inset 0 0 0 1px rgba(255,255,255,.4)}
  .btn:disabled{opacity:.6}
  .row{display:flex;gap:10px}
  .row .btn{margin-top:10px}
  .toast{position:fixed;left:50%;bottom:20px;transform:translateX(-50%);padding:12px 18px;border-radius:14px;background:rgba(11,32,22,.9);border:1px solid rgba(255,255,255,.4);box-shadow:0 0 22px rgba(255,153,51,.5);display:none;max-width:92vw;text-align:center}
  .hide{display:none}
</style>
</head>
<body>
<header>
  <h1>Thayar Driver</h1>
  <div class="row" style="margin:0" id="who"></div>
</header>
<main>
  <section id="login" class="glass hide">
    <label>Phone</label>
    <input id="phone" inputmode="tel" placeholder="+91 98765 43210" autocomplete="tel">
    <label>PIN</label>
    <input id="pin" inputmode="numeric" maxlength="4" placeholder="4 digits" type="password" autocomplete="one-time-code">
    <label style="display:flex;align-items:center;gap:8px;margin:0 0 12px;font-size:15px;cursor:pointer">
      <input id="remember" type="checkbox" checked style="width:auto;margin:0;transform:scale(1.2)">
      Remember me on this device
    </label>
    <button class="btn green" id="signin" onclick="signin()">Sign in</button>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px">
      <button class="btn ghost" style="width:auto;padding:10px 14px;font-size:14px;margin:0" onclick="openReset()">Forgot PIN?</button>
      <a href="/rider/join" style="color:#ffe2bd;font-size:14px">New driver? Sign up</a>
    </div>
  </section>

  <section id="reset" class="glass hide">
    <h2 style="margin:0 0 8px;font-size:17px">Reset your PIN</h2>
    <div id="reset-step-phone">
      <p class="muted">Enter your registered phone. We will send a code to its WhatsApp.</p>
      <label>Phone</label>
      <input id="rphone" inputmode="tel" placeholder="98765 43210" autocomplete="tel">
      <button class="btn green" onclick="requestResetCode()">Send code</button>
    </div>
    <div id="reset-step-code" class="hide">
      <p class="muted">Enter the 6-digit code sent to your WhatsApp and choose a new 4-digit PIN.</p>
      <label>Code</label>
      <input id="rcode" inputmode="numeric" maxlength="6" placeholder="------" autocomplete="one-time-code">
      <label>New PIN</label>
      <input id="rpin" inputmode="numeric" maxlength="4" type="password" placeholder="4 digits" autocomplete="new-password">
      <label>Confirm new PIN</label>
      <input id="rpin2" inputmode="numeric" maxlength="4" type="password" placeholder="4 digits" autocomplete="new-password">
      <button class="btn green" onclick="confirmReset()">Change PIN</button>
    </div>
    <button class="btn ghost" onclick="closeReset()">Back to sign in</button>
  </section>

  <section id="work" class="hide">
    <div id="stats"></div>
    <div id="orders" class="hide" style="margin-bottom:12px"></div>
    <div id="jobs"></div>
    <button class="btn ghost" style="margin-top:14px" onclick="signout()">Log out</button>
  </section>
</main>
<div class="toast" id="toast"></div>

<script>
const KEY = 'thayar_rider_token';
const PHONE_KEY = 'thayar_rider_phone';
// "Remember me" keeps the token in localStorage (survives closing the browser).
// Without it the token lives in sessionStorage and is gone when the tab closes.
let token = localStorage.getItem(KEY) || sessionStorage.getItem(KEY) || '';
const savedPhone = localStorage.getItem(PHONE_KEY);
if (savedPhone) document.getElementById('phone').value = savedPhone;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money = n => 'Rs ' + Number(n || 0).toFixed(2);
function toast(msg, ok = true) {
  const t = document.getElementById('toast');
  t.textContent = msg; t.style.display = 'block'; t.style.borderColor = ok ? 'rgba(255,255,255,.4)' : '#ff8a7a';
  clearTimeout(window._tt); window._tt = setTimeout(() => t.style.display = 'none', 2800);
}
async function api(path, opts = {}) {
  const r = await fetch('/api/v1' + path, {
    method: opts.method || 'GET',
    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', ...(token ? { 'Authorization': 'Bearer ' + token } : {}) },
    body: opts.body ? JSON.stringify(opts.body) : undefined,
  });
  const j = await r.json().catch(() => ({}));
  if (r.status === 401) { signout(); throw new Error('Please sign in again.'); }
  if (!r.ok) throw new Error(j.message || (j.errors && Object.values(j.errors)[0]?.[0]) || ('Request failed (' + r.status + ')'));
  return j.body ?? j.data?.body ?? j.data ?? j;
}
function show(which) {
  document.getElementById('login').classList.toggle('hide', which !== 'login');
  document.getElementById('work').classList.toggle('hide', which !== 'work');
}
async function signin() {
  const phone = document.getElementById('phone').value.trim();
  const pin = document.getElementById('pin').value.trim();
  if (!phone || !/^\d{4}$/.test(pin)) return toast('Enter your phone and 4-digit PIN.', false);
  const btn = document.getElementById('signin'); btn.disabled = true;
  try {
    const res = await api('/rider/login', { method: 'POST', body: { phone, pin } });
    token = res.token;
    const remember = document.getElementById('remember').checked;
    localStorage.removeItem(KEY); sessionStorage.removeItem(KEY);
    (remember ? localStorage : sessionStorage).setItem(KEY, token);
    if (remember) localStorage.setItem(PHONE_KEY, phone); else localStorage.removeItem(PHONE_KEY);
    setWho(res.rider);
    show('work'); load();
  } catch (e) { toast(e.message, false); }
  finally { btn.disabled = false; }
}
function signout() { token = ''; localStorage.removeItem(KEY); sessionStorage.removeItem(KEY); document.getElementById('who').innerHTML = ''; show('login'); }
const BRANCH_ID = {{ (int) $branchId }};
let resetPhone = '';
function openReset() {
  document.getElementById('login').classList.add('hide');
  document.getElementById('reset').classList.remove('hide');
  document.getElementById('reset-step-phone').classList.remove('hide');
  document.getElementById('reset-step-code').classList.add('hide');
  document.getElementById('rphone').value = document.getElementById('phone').value;
}
function closeReset() {
  document.getElementById('reset').classList.add('hide');
  document.getElementById('login').classList.remove('hide');
}
async function publicPost(path, body) {
  const r = await fetch('/api/v1/driver-onboarding' + path, {
    method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ branch_id: BRANCH_ID, ...body }),
  });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0]?.[0]) || j.message || 'Request failed.');
  return j;
}
async function requestResetCode() {
  resetPhone = document.getElementById('rphone').value.trim();
  if (!/^\+?[\d\s-]{10,16}$/.test(resetPhone)) return toast('Enter your registered phone number.', false);
  try {
    const j = await publicPost('/pin/request', { phone: resetPhone });
    toast(j.message || 'If this number is registered, we sent a code.');
    document.getElementById('reset-step-phone').classList.add('hide');
    document.getElementById('reset-step-code').classList.remove('hide');
  } catch (e) { toast(e.message, false); }
}
async function confirmReset() {
  const code = document.getElementById('rcode').value.trim();
  const pin = document.getElementById('rpin').value.trim();
  const pin2 = document.getElementById('rpin2').value.trim();
  if (!/^\d{6}$/.test(code)) return toast('Enter the 6-digit code.', false);
  if (!/^\d{4}$/.test(pin)) return toast('PIN must be 4 digits.', false);
  if (pin !== pin2) return toast('The two PINs do not match.', false);
  try {
    const j = await publicPost('/pin/reset', { phone: resetPhone, code, pin });
    toast(j.message || 'PIN changed.');
    document.getElementById('pin').value = '';
    document.getElementById('phone').value = resetPhone;
    closeReset();
  } catch (e) { toast(e.message, false); }
}
function statsCard(s) {
  const p = s.progress;
  const golden = p.tier === 'golden';
  const tierName = golden ? 'Golden Rider Partner' : 'Silver Rider Partner';
  const tierBg = golden ? 'linear-gradient(180deg,#ffe07a,#d9a400)' : 'linear-gradient(180deg,#eef2f6,#9aa6b2)';
  const rows = ['daily', 'weekly', 'monthly'].filter(k => p[k].target > 0).map(k => {
    const x = p[k];
    return `<div style="margin-top:12px">
      <div class="row" style="justify-content:space-between;margin:0"><span>${esc(x.label)}</span><strong>${Number(x.orders)} / ${Number(x.target)}${x.achieved ? ' ✓' : ''}</strong></div>
      <div style="height:8px;border-radius:8px;background:rgba(255,255,255,.25);margin:6px 0"><div style="height:8px;border-radius:8px;width:${Number(x.percent)}%;background:${accentGrad()}"></div></div>
      <div class="muted">${x.achieved ? 'Bonus earned: ' + money(x.bonus) : 'Bonus at target: ' + money(x.bonus)}</div>
    </div>`;
  }).join('');
  const tint = riderGender === 'female' ? 'background:linear-gradient(160deg,rgba(255,179,222,.45),rgba(255,255,255,.12));border-color:rgba(255,143,199,.7)' : '';
  return `<div class="glass" style="${tint}">
    <div class="row" style="justify-content:space-around;margin:0;text-align:center">
      <div><button onclick="toggleOrders()" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;text-align:center"><div style="font-size:22px;font-weight:800;text-decoration:underline dotted">${Number(s.shift.orders)}</div><div class="muted">This shift ▾</div></button></div>
      <div><div style="font-size:22px;font-weight:800">${money(s.shift.earned)}</div><div class="muted">Shift earnings</div></div>
    </div>
    <div style="margin-top:12px"><span class="badge" style="background:${tierBg};color:#2b1a00">${tierName}</span></div>
    ${rows}
    <div class="muted" style="margin-top:12px">${esc(p.message)}</div>
  </div>`;
}
function job(d) {
  const cod = d.is_cod ? `<span class="badge">Collect ${money(Number(d.order_total || 0) + Number(d.delivery_fee || 0))} cash</span>` : `<span class="badge" style="background:#bff3d2">Prepaid</span>`;
  const phone = d.customer_phone ? `<a href="tel:${esc(d.customer_phone)}" class="btn ghost" style="display:block;text-align:center;text-decoration:none;color:#fff">Call customer</a>` : '';
  const map = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(d.address + ' ' + (d.landmark || ''))}`;
  let act = '';
  if (d.status === 'assigned') act = `<button class="btn" onclick="move(${d.id},'picked_up')">Picked up</button>`;
  if (d.status === 'picked_up') act = `<button class="btn green" onclick="deliver(${d.id},${d.is_cod},${Number(d.order_total || 0) + Number(d.delivery_fee || 0)})">Delivered</button>`;
  return `<div class="card">
    <div class="row" style="justify-content:space-between;margin:0"><strong>#${d.order_id} · ${esc(d.customer_name || 'Customer')}</strong>${cod}</div>
    <div class="muted" style="margin-top:8px">${esc(d.address)}${d.landmark ? '<br>Landmark: ' + esc(d.landmark) : ''}</div>
    ${d.notes ? `<div class="muted">Note: ${esc(d.notes)}</div>` : ''}
    <div class="row" style="flex-direction:column;margin:0">
      <a class="btn ghost" style="display:block;text-align:center;text-decoration:none;color:#fff" href="${map}" target="_blank" rel="noopener">Open map</a>
      ${phone}${act}
    </div>
  </div>`;
}
async function load() {
  try {
    const st = await api('/rider/stats');
    if (st.rider) setWho(st.rider);
    document.getElementById('stats').innerHTML = statsCard(st);
  } catch (e) { /* stats are optional; jobs still load */ }
  try {
    const rows = await api('/rider/deliveries');
    lastRows = rows; renderOrders();
    const active = rows.filter(d => d.status !== 'delivered');
    const done = rows.filter(d => d.status === 'delivered');
    document.getElementById('jobs').innerHTML =
      (active.map(job).join('') || '<div class="glass muted" style="text-align:center">No deliveries assigned right now.</div>') +
      (done.length ? `<div class="muted" style="margin:14px 2px">Delivered today: ${done.length}</div>` : '');
  } catch (e) { toast(e.message, false); }
}
async function move(id, status, body = {}) {
  try { await api(`/rider/deliveries/${id}/status`, { method: 'POST', body: { status, ...body } }); toast('Updated'); load(); }
  catch (e) { toast(e.message, false); }
}
function deliver(id, isCod, total) {
  if (!isCod) return move(id, 'delivered');
  const amount = prompt('Cash collected from customer (Rs):', String(total));
  if (amount === null) return;
  move(id, 'delivered', { cod_collected: Number(amount) });
}
let riderGender = '';
let lastRows = [];
let ordersOpen = false;
function accentGrad() {
  return riderGender === 'female' ? 'linear-gradient(90deg,#ffb3de,#e84393)' : 'linear-gradient(90deg,#ffc176,#ff9933)';
}
function setWho(r) {
  riderGender = r.gender || '';
  const pink = riderGender === 'female' ? 'background:#ff8fc7;color:#4a0a2e' : '';
  document.getElementById('who').innerHTML = `<span class="badge" style="${pink}">${esc(r.name)}</span>`;
}
function toggleOrders() { ordersOpen = !ordersOpen; renderOrders(); }
function renderOrders() {
  const el = document.getElementById('orders');
  if (!ordersOpen) { el.classList.add('hide'); el.innerHTML = ''; return; }
  const done = lastRows.filter(d => d.status === 'delivered');
  el.classList.remove('hide');
  el.innerHTML = done.length
    ? done.map(d => `<div class="card">
        <div class="row" style="justify-content:space-between;margin:0"><strong>#${esc(d.order_id)} · ${esc(d.customer_name || 'Customer')}</strong><span class="badge">${money(d.order_total)}</span></div>
        <div class="muted" style="margin-top:6px">${esc(d.address)}</div>
        <div class="muted">${d.delivered_at ? 'Delivered ' + new Date(d.delivered_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : ''}${d.is_cod ? ' · Cash collected ' + money(d.cod_collected) : ' · Prepaid'}</div>
      </div>`).join('')
    : '<div class="glass muted" style="text-align:center">No completed orders yet.</div>';
}
if (token) { show('work'); load(); setInterval(load, 20000); } else { show('login'); }
if ('serviceWorker' in navigator) { /* no offline cache yet */ }
</script>
</body>
</html>
