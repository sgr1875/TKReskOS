<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#0f7a3d">
<title>Thayar Driver sign-up</title>
<style>
  :root{--line:rgba(255,255,255,.28)}
  *{box-sizing:border-box}
  body{margin:0;min-height:100vh;font-family:Inter,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#fff;
    background:radial-gradient(700px 420px at 0% -10%,rgba(47,191,107,.55),transparent 60%),radial-gradient(640px 400px at 110% 0%,rgba(255,153,51,.5),transparent 55%),linear-gradient(170deg,#0a4f28,#0f7a3d 55%,#6d4313);background-attachment:fixed}
  header{padding:16px 18px;background:linear-gradient(145deg,rgba(255,255,255,.26),rgba(255,255,255,.05));border-bottom:1px solid var(--line);backdrop-filter:blur(16px);position:sticky;top:0}
  h1{font-size:18px;margin:0;text-shadow:0 0 14px rgba(255,153,51,.6)}
  h2{font-size:17px;margin:0 0 8px}
  main{padding:16px;max-width:560px;margin:0 auto}
  .glass{background:linear-gradient(145deg,rgba(255,255,255,.24),rgba(255,255,255,.06));border:1px solid var(--line);border-radius:18px;padding:16px;margin-bottom:14px;box-shadow:0 14px 30px rgba(0,0,0,.28),inset 0 1px 0 rgba(255,255,255,.55);backdrop-filter:blur(14px)}
  .muted{opacity:.85;font-size:14px;line-height:1.45}
  .err{color:#ffd3cc;font-size:14px;margin:8px 0 0}
  .ok{color:#c8f7d9;font-size:14px}
  label{display:block;font-size:12px;opacity:.85;margin:0 0 6px;text-transform:uppercase;letter-spacing:.8px}
  input{width:100%;padding:14px;border-radius:14px;border:1px solid rgba(255,255,255,.45);background:rgba(255,255,255,.16);color:#fff;font-size:17px;margin-bottom:12px}
  input[type=file]{padding:12px;font-size:14px}
  input::placeholder{color:rgba(255,255,255,.6)}
  .btn{appearance:none;width:100%;border:0;border-radius:14px;padding:15px;font-size:17px;font-weight:800;color:#2b1a00;cursor:pointer;background:linear-gradient(180deg,#ffc176,#ff9933 55%,#e0761a);box-shadow:inset 0 1px 0 rgba(255,255,255,.75),0 6px 16px rgba(255,153,51,.4);margin-top:6px}
  .btn.ghost{background:rgba(255,255,255,.14);color:#fff;box-shadow:inset 0 0 0 1px rgba(255,255,255,.4)}
  .btn:disabled{opacity:.6}
  .steps{display:flex;gap:6px;margin-bottom:14px}
  .steps span{flex:1;height:6px;border-radius:6px;background:rgba(255,255,255,.25)}
  .steps span.on{background:#ffb35c;box-shadow:0 0 10px rgba(255,153,51,.6)}
  .hide{display:none}
  .toast{position:fixed;left:50%;bottom:20px;transform:translateX(-50%);padding:12px 18px;border-radius:14px;background:rgba(11,32,22,.92);border:1px solid rgba(255,255,255,.4);display:none;max-width:92vw;text-align:center}
  .link{background:none;border:0;color:#ffe2bd;text-decoration:underline;font-size:14px;padding:8px 0;cursor:pointer}
</style>
</head>
<body>
<header><h1>Thayar Driver sign-up</h1></header>
<main>
  <div class="steps"><span id="s1" class="on"></span><span id="s2"></span><span id="s3"></span></div>

  <!-- Step 1: details -->
  <section id="step-details" class="glass">
    <h2>Your details</h2>
    <p class="muted">We will send a 6-digit code to this number on WhatsApp to check it is yours.</p>
    <label for="name">Full name (as on Aadhaar)</label>
    <input id="name" autocomplete="name" placeholder="Name">
    <label for="gender">Gender</label>
    <select id="gender" style="width:100%;padding:14px;border-radius:14px;border:1px solid rgba(255,255,255,.45);background:rgba(255,255,255,.16);color:#fff;font-size:17px;margin-bottom:12px">
      <option value="" style="color:#000">Select</option>
      <option value="male" style="color:#000">Male</option>
      <option value="female" style="color:#000">Female</option>
      <option value="other" style="color:#000">Other</option>
    </select>
    <label for="phone">Mobile number (WhatsApp)</label>
    <input id="phone" inputmode="tel" autocomplete="tel" placeholder="98765 43210">
    <label for="pin">Choose a 4-digit PIN</label>
    <input id="pin" inputmode="numeric" maxlength="4" type="password" placeholder="4 digits" autocomplete="new-password">
    <p class="muted">You will use this phone and PIN to sign in to the driver app. You can reset the PIN later with WhatsApp.</p>
    <button class="btn" id="send-code" onclick="sendCode()">Send code on WhatsApp</button>
    <p class="err" id="err-details"></p>
  </section>

  <!-- Step 2: OTP -->
  <section id="step-otp" class="glass hide">
    <h2>Enter the code</h2>
    <p class="muted">We sent a 6-digit code to <span id="sent-to"></span> on WhatsApp. It expires in 10 minutes.</p>
    <label for="code">6-digit code</label>
    <input id="code" inputmode="numeric" maxlength="6" placeholder="------" autocomplete="one-time-code">
    <button class="btn" id="verify-code" onclick="verifyCode()">Verify</button>
    <div class="row" style="display:flex;justify-content:space-between;align-items:center">
      <button class="link" onclick="showStep('details')">Change number</button>
      <button class="link" id="resend" onclick="sendCode(true)">Resend code</button>
    </div>
    <p class="err" id="err-otp"></p>
  </section>

  <!-- Step 3: documents -->
  <section id="step-docs" class="hide">
    <div class="glass">
      <h2>Your documents</h2>
      <p class="muted">Clear photos only. Images must be JPG, PNG or WEBP, 5 MB or smaller. Your documents are kept private and used only for driver verification.</p>
      <p class="err" id="reject-note"></p>
    </div>
    <form class="glass" id="docs-form" onsubmit="return submitDocs(event)">
      <h2>Aadhaar</h2>
      <label for="aadhaar">Aadhaar number (12 digits)</label>
      <input id="aadhaar" inputmode="numeric" maxlength="14" placeholder="1234 5678 9012">
      <label for="aadhaar-img">Aadhaar photo (front)</label>
      <input id="aadhaar-img" type="file" accept="image/*">

      <h2 style="margin-top:12px">PAN</h2>
      <label for="pan">PAN number</label>
      <input id="pan" maxlength="10" placeholder="ABCDE1234F" style="text-transform:uppercase">
      <label for="pan-img">PAN card photo</label>
      <input id="pan-img" type="file" accept="image/*">

      <h2 style="margin-top:12px">Driving licence</h2>
      <label for="license">Licence number</label>
      <input id="license" maxlength="24" placeholder="MH12 20200001234" style="text-transform:uppercase">
      <label for="license-img">Licence photo</label>
      <input id="license-img" type="file" accept="image/*">

      <button class="btn" id="submit-docs" type="submit">Submit for review</button>
      <p class="err" id="err-docs"></p>
    </form>
  </section>

  <!-- Step 4: waiting -->
  <section id="step-wait" class="glass hide">
    <h2>Documents received</h2>
    <p class="muted" id="wait-text">The branch will check your documents. We will message you on WhatsApp once you are approved.</p>
    <p class="muted">After approval, open the driver app and sign in with your phone and PIN.</p>
    <a class="btn ghost" href="/rider" style="display:block;text-align:center;text-decoration:none;color:#fff">Go to driver app</a>
  </section>
</main>
<div class="toast" id="toast"></div>

<script>
const BRANCH_ID = {{ (int) $branchId }};
const KEY = 'thayar_driver_applicant';
let token = localStorage.getItem(KEY) || '';
let phone = '';

function toast(msg) {
  const t = document.getElementById('toast');
  t.textContent = msg; t.style.display = 'block';
  clearTimeout(window._tt); window._tt = setTimeout(() => t.style.display = 'none', 2800);
}
function showStep(name) {
  ['details', 'otp', 'docs', 'wait'].forEach(s => {
    const el = document.getElementById(s === 'details' ? 'step-details' : s === 'otp' ? 'step-otp' : s === 'docs' ? 'step-docs' : 'step-wait');
    el.classList.toggle('hide', s !== name);
  });
  const dots = { details: 1, otp: 1, docs: 2, wait: 3 };
  [1, 2, 3].forEach(n => document.getElementById('s' + n).classList.toggle('on', n <= dots[name]));
}
async function api(path, opts = {}) {
  const headers = { 'Accept': 'application/json' };
  if (opts.json !== false && !(opts.body instanceof FormData)) headers['Content-Type'] = 'application/json';
  if (token) headers['Authorization'] = 'Bearer ' + token;
  const r = await fetch('/api/v1/driver-onboarding' + path, {
    method: opts.method || 'GET',
    headers,
    body: opts.body instanceof FormData ? opts.body : (opts.body ? JSON.stringify(opts.body) : undefined),
  });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) {
    if (r.status === 401) { token = ''; localStorage.removeItem(KEY); }
    const first = j.errors ? Object.values(j.errors)[0] : null;
    throw new Error((Array.isArray(first) ? first[0] : null) || j.message || 'Something went wrong. Please try again.');
  }
  return j.body ?? j.data?.body ?? j.data ?? j;
}
function setErr(id, msg) { document.getElementById(id).textContent = msg || ''; }

let resendTimer = null;
function startResendCooldown() {
  const btn = document.getElementById('resend');
  let left = 60; btn.disabled = true;
  clearInterval(resendTimer);
  resendTimer = setInterval(() => {
    left--; btn.textContent = left > 0 ? `Resend in ${left}s` : 'Resend code';
    if (left <= 0) { clearInterval(resendTimer); btn.disabled = false; }
  }, 1000);
  btn.textContent = `Resend in ${left}s`;
}

async function sendCode(isResend = false) {
  setErr('err-details', ''); setErr('err-otp', '');
  const name = document.getElementById('name').value.trim();
  const gender = document.getElementById('gender').value;
  const p = document.getElementById('phone').value.trim();
  const pin = document.getElementById('pin').value.trim();
  if (!isResend) {
    if (name.length < 2) return setErr('err-details', 'Enter your full name.');
    if (!gender) return setErr('err-details', 'Select your gender.');
    if (!/^\+?[\d\s-]{10,16}$/.test(p)) return setErr('err-details', 'Enter a valid mobile number.');
    if (!/^\d{4}$/.test(pin)) return setErr('err-details', 'PIN must be 4 digits.');
  }
  const body = isResend ? { branch_id: BRANCH_ID, name: sentName, gender: sentGender, phone: sentPhone, pin: sentPin } : { branch_id: BRANCH_ID, name, gender, phone: p, pin };
  const btn = document.getElementById(isResend ? 'resend' : 'send-code');
  btn.disabled = true;
  try {
    await api('/signup', { method: 'POST', body });
    sentName = body.name; sentGender = body.gender; sentPhone = body.phone; sentPin = body.pin;
    phone = body.phone;
    document.getElementById('sent-to').textContent = body.phone;
    showStep('otp'); startResendCooldown();
    document.getElementById('code').focus();
    toast('Code sent on WhatsApp.');
  } catch (e) {
    const target = isResend ? 'err-otp' : 'err-details';
    setErr(target, e.message);
  } finally {
    if (!isResend) btn.disabled = false;
  }
}
let sentName = '', sentGender = '', sentPhone = '', sentPin = '';

async function verifyCode() {
  setErr('err-otp', '');
  const code = document.getElementById('code').value.trim();
  if (!/^\d{6}$/.test(code)) return setErr('err-otp', 'Enter the 6-digit code.');
  const btn = document.getElementById('verify-code'); btn.disabled = true;
  try {
    const res = await api('/signup/verify', { method: 'POST', body: { branch_id: BRANCH_ID, phone: sentPhone, code } });
    token = res.token; localStorage.setItem(KEY, token);
    await refreshStatus();
  } catch (e) {
    setErr('err-otp', e.message);
  } finally { btn.disabled = false; }
}

async function refreshStatus() {
  if (!token) return showStep('details');
  try {
    const s = await api('/status');
    if (s.status === 'pending_review') {
      document.getElementById('wait-text').textContent = 'The branch will check your documents. We will message you on WhatsApp once you are approved.';
      return showStep('wait');
    }
    if (s.status === 'rejected') {
      document.getElementById('reject-note').textContent = 'Your last application was not approved' + (s.rejection_reason ? ': ' + s.rejection_reason : '') + '. Please upload the documents again.';
    }
    showStep('docs');
  } catch (e) {
    token = ''; localStorage.removeItem(KEY);
    showStep('details');
  }
}

function digitsOnly(v) { return v.replace(/\s+/g, ''); }

async function submitDocs(ev) {
  ev.preventDefault();
  setErr('err-docs', '');
  const fd = new FormData();
  fd.append('aadhaar_number', digitsOnly(document.getElementById('aadhaar').value));
  fd.append('pan_number', document.getElementById('pan').value.trim().toUpperCase());
  fd.append('license_number', document.getElementById('license').value.trim().toUpperCase());
  const files = { aadhaar_image: 'aadhaar-img', pan_image: 'pan-img', license_image: 'license-img' };
  for (const [field, id] of Object.entries(files)) {
    const f = document.getElementById(id).files[0];
    if (!f) return setErr('err-docs', 'Add all three photos.');
    fd.append(field, f);
  }
  const btn = document.getElementById('submit-docs'); btn.disabled = true; btn.textContent = 'Uploading...';
  try {
    await api('/documents', { method: 'POST', body: fd });
    document.getElementById('wait-text').textContent = 'The branch will check your documents. We will message you on WhatsApp once you are approved.';
    showStep('wait');
  } catch (e) {
    setErr('err-docs', e.message);
  } finally { btn.disabled = false; btn.textContent = 'Submit for review'; }
}

refreshStatus();
</script>
</body>
</html>
