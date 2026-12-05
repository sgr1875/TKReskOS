@extends('delivery::layout')
@section('content')
<header>
  <h1>Drivers</h1>
  <div class="row">
    <a class="btn ghost" href="{{ route('delivery.dispatch') }}">Dispatch</a>
    <button class="btn ghost" onclick="load()">Refresh</button>
  </div>
</header>
<main>
  <div class="grid" style="grid-template-columns:minmax(280px,380px) 1fr">
    <section class="glass">
      <div class="col-title"><span>Add driver</span></div>
      <div style="display:grid;gap:12px">
        <div><label>Name</label><input id="f-name" placeholder="Driver name"></div>
        <div><label>Phone</label><input id="f-phone" placeholder="+91 98765 43210" inputmode="tel"></div>
        <div><label>4-digit PIN</label><input id="f-pin" placeholder="4 digits" inputmode="numeric" maxlength="4"></div>
        <button class="btn green" onclick="add()">Add driver</button>
        <p class="muted">The driver signs in to the driver app at <strong>/rider</strong> with this phone and PIN.</p>
      </div>
    </section>
    <section class="glass">
      <div class="col-title"><span>Drivers</span><span class="badge" id="count">0</span></div>
      <div id="list"></div>
    </section>
  </div>
  <section class="glass" style="margin-top:16px">
    <div class="col-title"><span>Delivery fee and website</span><span class="badge" id="mode-badge">-</span></div>
    <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:12px">
      <div><label>Fee charged by</label>
        <select id="s-mode"><option value="km">Kilometres (from branch)</option><option value="area">Area (by pincode)</option></select></div>
      <div><label>Minimum order (Rs)</label><input id="s-min" type="number" min="0" step="1"></div>
      <div class="km-only"><label>Base distance (km)</label><input id="s-base-km" type="number" min="0" step="0.5"></div>
      <div class="km-only"><label>Base fee (Rs)</label><input id="s-base-fee" type="number" min="0" step="1"></div>
      <div class="km-only"><label>Extra per km (Rs)</label><input id="s-per-km" type="number" min="0" step="1"></div>
      <div class="km-only"><label>Maximum delivery distance (km)</label><input id="s-max-km" type="number" min="0.5" step="0.5"></div>
      <div><label>Cash on delivery on website</label>
        <select id="s-cod"><option value="0">Off (UPI only)</option><option value="1">On</option></select></div>
    </div>
    <div class="area-only" style="margin-top:12px">
      <label>Areas: one per line, "Area name | pincode, pincode | fee"</label>
      <textarea id="s-areas" rows="5" style="width:100%;padding:12px;border-radius:14px;border:1px solid rgba(255,255,255,.45);background:rgba(255,255,255,.16);color:#fff;font:inherit"></textarea>
    </div>
    <div class="row" style="margin-top:14px"><button class="btn green" onclick="saveSettings()">Save delivery settings</button>
      <a class="btn ghost" href="/order" target="_blank" rel="noopener">Open website</a></div>
    <p class="muted">Distance is the straight-line distance from the branch times 1.3 for roads, so it is an estimate. Areas are used only when the fee is charged by area.</p>
  </section>
</main>
<div class="toast" id="toast"></div>

<script>
const BRANCH = {{ $branchId }};
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function toast(msg, ok = true) {
  const t = document.getElementById('toast');
  t.textContent = msg; t.style.display = 'block'; t.style.borderColor = ok ? 'rgba(255,255,255,.4)' : '#ff8a7a';
  clearTimeout(window._tt); window._tt = setTimeout(() => t.style.display = 'none', 2800);
}
async function api(path, opts = {}) {
  const r = await fetch('/api/v1' + path, {
    method: opts.method || 'GET', credentials: 'same-origin',
    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' },
    body: opts.body ? JSON.stringify(opts.body) : undefined,
  });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(j.message || (j.errors && Object.values(j.errors)[0]?.[0]) || ('Request failed (' + r.status + ')'));
  return j.body ?? j.data?.body ?? j.data ?? j;
}
async function load() {
  try {
    const riders = await api(`/delivery-riders?branch_id=${BRANCH}`);
    document.getElementById('count').textContent = riders.length;
    document.getElementById('list').innerHTML = riders.map(r => `
      <div class="card" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <div><strong>${esc(r.name)}</strong><div class="muted">${esc(r.phone)}</div></div>
        <div class="row">
          <span class="badge" style="${r.is_active ? '' : 'background:#ddd'}">${r.is_active ? 'Active' : 'Off duty'}</span>
          <button class="btn ghost" onclick="toggle(${r.id}, ${!r.is_active})">${r.is_active ? 'Set off duty' : 'Set active'}</button>
          <button class="btn ghost" onclick="newPin(${r.id})">Change PIN</button>
        </div>
      </div>`).join('') || '<div class="empty">No drivers yet</div>';
  } catch (e) { toast(e.message, false); }
}
async function add() {
  const body = { branch_id: BRANCH, name: document.getElementById('f-name').value.trim(), phone: document.getElementById('f-phone').value.trim(), pin: document.getElementById('f-pin').value.trim() };
  if (!body.name || !body.phone || !/^\d{4}$/.test(body.pin)) return toast('Enter name, phone and a 4-digit PIN.', false);
  try {
    await api('/delivery-riders', { method: 'POST', body });
    ['f-name', 'f-phone', 'f-pin'].forEach(id => document.getElementById(id).value = '');
    toast('Driver added'); load();
  } catch (e) { toast(e.message, false); }
}
async function toggle(id, active) {
  try { await api(`/delivery-riders/${id}`, { method: 'PATCH', body: { is_active: active } }); toast(active ? 'Driver active' : 'Driver off duty'); load(); }
  catch (e) { toast(e.message, false); }
}
async function newPin(id) {
  const pin = prompt('New 4-digit PIN for this driver:');
  if (pin === null) return;
  if (!/^\d{4}$/.test(pin)) return toast('PIN must be 4 digits.', false);
  try { await api(`/delivery-riders/${id}`, { method: 'PATCH', body: { pin } }); toast('PIN changed'); }
  catch (e) { toast(e.message, false); }
}
async function loadSettings() {
  try {
    const s = await api(`/delivery-settings?branch_id=${BRANCH}`);
    document.getElementById('s-mode').value = s.fee_mode;
    document.getElementById('s-min').value = s.min_order;
    document.getElementById('s-base-km').value = s.base_km;
    document.getElementById('s-base-fee').value = s.base_fee;
    document.getElementById('s-per-km').value = s.per_km_fee;
    document.getElementById('s-max-km').value = s.max_km;
    document.getElementById('s-cod').value = s.cod_enabled ? '1' : '0';
    document.getElementById('s-areas').value = (s.areas || []).map(a => `${a.name} | ${a.pincodes} | ${a.fee}`).join('\n');
    document.getElementById('mode-badge').textContent = s.fee_mode === 'km' ? 'By km' : 'By area';
    applyMode();
  } catch (e) { toast(e.message, false); }
}
function applyMode() {
  const area = document.getElementById('s-mode').value === 'area';
  document.querySelectorAll('.km-only').forEach(el => el.style.display = area ? 'none' : '');
  document.querySelector('.area-only').style.display = area ? '' : 'none';
}
document.getElementById('s-mode').addEventListener('change', applyMode);
function parseAreas(text) {
  return text.split('\n').map(l => l.trim()).filter(Boolean).map(line => {
    const [name, pincodes, fee] = line.split('|').map(x => (x || '').trim());
    return { name, pincodes, fee: Number(fee) };
  });
}
async function saveSettings() {
  const body = {
    branch_id: BRANCH,
    fee_mode: document.getElementById('s-mode').value,
    min_order: Number(document.getElementById('s-min').value || 0),
    base_km: Number(document.getElementById('s-base-km').value || 0),
    base_fee: Number(document.getElementById('s-base-fee').value || 0),
    per_km_fee: Number(document.getElementById('s-per-km').value || 0),
    max_km: Number(document.getElementById('s-max-km').value || 0),
    cod_enabled: document.getElementById('s-cod').value === '1',
    areas: parseAreas(document.getElementById('s-areas').value),
  };
  if (body.fee_mode === 'area' && body.areas.some(a => !a.name || !a.pincodes || !(a.fee >= 0))) return toast('Each area needs a name, pincodes and a fee.', false);
  try { await api('/delivery-settings', { method: 'PUT', body }); toast('Delivery settings saved'); loadSettings(); }
  catch (e) { toast(e.message, false); }
}
loadSettings();
load();
</script>
@endsection
