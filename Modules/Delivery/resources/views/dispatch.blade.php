@extends('delivery::layout')
@section('content')
<header>
  <h1>Dispatch</h1>
  <div class="row">
    <span class="badge" id="clock"></span>
    <a class="btn ghost" href="{{ route('delivery.drivers') }}">Drivers</a>
    <button class="btn ghost" onclick="load()">Refresh</button>
  </div>
</header>
<main>
  <div class="grid" style="grid-template-columns:repeat(4,minmax(220px,1fr))">
    <section class="glass"><div class="col-title"><span>Waiting for rider</span><span class="badge" id="n-pending">0</span></div><div id="col-pending"></div></section>
    <section class="glass"><div class="col-title"><span>Assigned</span><span class="badge" id="n-assigned">0</span></div><div id="col-assigned"></div></section>
    <section class="glass"><div class="col-title"><span>On the way</span><span class="badge" id="n-picked_up">0</span></div><div id="col-picked_up"></div></section>
    <section class="glass"><div class="col-title"><span>Delivered today</span><span class="badge" id="n-delivered">0</span></div><div id="col-delivered"></div></section>
  </div>
</main>
<div class="toast" id="toast"></div>

<script>
const BRANCH = {{ $branchId }};
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
let riders = [];
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money = n => 'Rs ' + Number(n || 0).toFixed(2);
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
function card(d) {
  const rider = d.rider ? `<div class="muted">Rider: ${esc(d.rider.name)}</div>` : '';
  const cod = d.is_cod ? `<span class="badge">COD ${money(Number(d.order_total || 0) + Number(d.delivery_fee || 0))}</span>` : `<span class="badge" style="background:#bff3d2">Prepaid</span>`;
  let actions = '';
  if (d.status === 'pending') {
    actions = `<select id="r-${d.id}">${riders.filter(r => r.is_active).map(r => `<option value="${r.id}">${esc(r.name)}</option>`).join('')}</select>
      <div class="row" style="margin-top:8px"><button class="btn green" onclick="assign(${d.id})">Assign rider</button><button class="btn danger" onclick="setStatus(${d.id},'cancelled')">Cancel</button></div>`;
  } else if (d.status === 'assigned') {
    actions = `<div class="row"><button class="btn" onclick="setStatus(${d.id},'picked_up')">Picked up</button><button class="btn danger" onclick="setStatus(${d.id},'cancelled')">Cancel</button></div>`;
  } else if (d.status === 'picked_up') {
    actions = `<div class="row"><button class="btn green" onclick="deliver(${d.id},${d.is_cod ? 'true' : 'false'},${Number(d.order_total || 0) + Number(d.delivery_fee || 0)})">Delivered</button></div>`;
  }
  return `<div class="card">
    <div class="row" style="justify-content:space-between"><strong>#${d.order_id} · ${esc(d.customer_name || 'Customer')}</strong>${cod}</div>
    <div class="muted">${esc(d.customer_phone || '')}</div>
    <div class="muted" style="margin-top:6px">${esc(d.address)}${d.landmark ? ' · ' + esc(d.landmark) : ''}</div>
    <div class="muted">Source: ${esc(d.source)} · Fee ${money(d.delivery_fee)}</div>
    ${rider}
    <div style="margin-top:10px">${actions}</div>
  </div>`;
}
async function load() {
  const today = new Date().toISOString().slice(0, 10);
  try {
    const [rows, rs] = await Promise.all([
      api(`/deliveries?branch_id=${BRANCH}&date=${today}`),
      api(`/delivery-riders?branch_id=${BRANCH}`),
    ]);
    riders = rs;
    const groups = { pending: [], assigned: [], picked_up: [], delivered: [] };
    rows.forEach(d => { if (groups[d.status]) groups[d.status].push(d); });
    for (const k of Object.keys(groups)) {
      document.getElementById('col-' + k).innerHTML = groups[k].map(card).join('') || '<div class="empty">Nothing here</div>';
      document.getElementById('n-' + k).textContent = groups[k].length;
    }
  } catch (e) { toast(e.message, false); }
}
async function assign(id) {
  const rider = document.getElementById('r-' + id)?.value;
  if (!rider) return toast('Add a rider first on the Drivers page.', false);
  try { await api(`/deliveries/${id}/assign`, { method: 'POST', body: { rider_id: Number(rider) } }); toast('Rider assigned'); load(); }
  catch (e) { toast(e.message, false); }
}
async function setStatus(id, status) {
  if (status === 'cancelled' && !confirm('Cancel this delivery?')) return;
  try { await api(`/deliveries/${id}/status`, { method: 'POST', body: { status } }); toast('Updated'); load(); }
  catch (e) { toast(e.message, false); }
}
async function deliver(id, isCod, total) {
  let body = { status: 'delivered' };
  if (isCod) {
    const amount = prompt('Cash collected from customer (Rs):', String(total));
    if (amount === null) return;
    body.cod_collected = Number(amount);
  }
  try { await api(`/deliveries/${id}/status`, { method: 'POST', body }); toast('Marked delivered'); load(); }
  catch (e) { toast(e.message, false); }
}
setInterval(() => document.getElementById('clock').textContent = new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' }), 1000);
load(); setInterval(load, 20000);
</script>
@endsection
