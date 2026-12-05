<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ?? 'Thayar Delivery' }}</title>
<style>
  :root{--green:#0f7a3d;--green-d:#0a4f28;--saffron:#ff9933;--saffron-d:#e0761a;--ink:#0b2016;--line:rgba(255,255,255,.28)}
  *{box-sizing:border-box}
  html,body{margin:0;min-height:100%}
  body{font-family:Inter,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#fff;
    background:
      radial-gradient(900px 480px at 8% -10%,rgba(47,191,107,.55),transparent 60%),
      radial-gradient(800px 460px at 105% 0%,rgba(255,153,51,.55),transparent 55%),
      linear-gradient(165deg,#0a4f28 0%,#0f7a3d 50%,#6d4313 100%);
    background-attachment:fixed}
  header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 22px;
    background:linear-gradient(145deg,rgba(255,255,255,.26),rgba(255,255,255,.05));border-bottom:1px solid var(--line);
    backdrop-filter:blur(16px);position:sticky;top:0;z-index:5;box-shadow:0 8px 24px rgba(0,0,0,.25),inset 0 1px 0 rgba(255,255,255,.5)}
  h1{font-size:20px;margin:0;letter-spacing:.2px;text-shadow:0 0 14px rgba(255,153,51,.6)}
  main{padding:22px;max-width:1400px;margin:0 auto}
  .glass{background:linear-gradient(145deg,rgba(255,255,255,.24),rgba(255,255,255,.06));border:1px solid var(--line);
    border-radius:18px;padding:16px;box-shadow:0 14px 34px rgba(0,0,0,.28),inset 0 1px 0 rgba(255,255,255,.55),0 0 22px rgba(255,153,51,.22);backdrop-filter:blur(14px)}
  .grid{display:grid;gap:16px;grid-template-columns:repeat(auto-fill,minmax(260px,1fr))}
  .col-title{display:flex;justify-content:space-between;align-items:center;margin:0 0 12px;font-size:14px;text-transform:uppercase;letter-spacing:1px;opacity:.9}
  .badge{display:inline-block;padding:3px 10px;border-radius:999px;background:linear-gradient(180deg,#ffc176,#ff9933);color:#2b1a00;font-weight:800;font-size:12px;box-shadow:0 0 12px rgba(255,153,51,.6)}
  .card{border-radius:16px;padding:14px;margin-bottom:12px;background:linear-gradient(160deg,rgba(255,255,255,.3),rgba(255,255,255,.08));border:1px solid var(--line);box-shadow:inset 0 1px 0 rgba(255,255,255,.6),0 6px 18px rgba(0,0,0,.2)}
  .card strong{font-size:15px}
  .muted{opacity:.8;font-size:13px;line-height:1.45}
  .btn{appearance:none;border:0;border-radius:12px;padding:10px 14px;font-weight:800;color:#2b1a00;cursor:pointer;
    background:linear-gradient(180deg,#ffc176,#ff9933 55%,#e0761a);box-shadow:inset 0 1px 0 rgba(255,255,255,.75),0 6px 16px rgba(255,153,51,.4);transition:transform .08s}
  .btn:active{transform:translateY(1px)}
  .btn.green{color:#fff;background:linear-gradient(180deg,#3fd47b,#0f7a3d 60%,#0a4f28);box-shadow:inset 0 1px 0 rgba(255,255,255,.5),0 6px 16px rgba(15,122,61,.5)}
  .btn.ghost{background:rgba(255,255,255,.14);color:#fff;box-shadow:inset 0 0 0 1px rgba(255,255,255,.4)}
  .btn.danger{background:linear-gradient(180deg,#ff8a7a,#d7361c);color:#fff}
  input,select{width:100%;padding:11px 12px;border-radius:12px;border:1px solid rgba(255,255,255,.45);background:rgba(255,255,255,.16);color:#fff;
    font-size:15px;box-shadow:inset 0 1px 6px rgba(0,0,0,.15)}
  input::placeholder{color:rgba(255,255,255,.6)}
  select option{color:#111}
  label{display:block;font-size:12px;opacity:.85;margin:0 0 5px;text-transform:uppercase;letter-spacing:.8px}
  .row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
  .toast{position:fixed;left:50%;bottom:22px;transform:translateX(-50%);padding:12px 18px;border-radius:14px;
    background:rgba(11,32,22,.85);border:1px solid rgba(255,255,255,.4);box-shadow:0 0 22px rgba(255,153,51,.5);display:none;max-width:90vw}
  .empty{opacity:.7;text-align:center;padding:24px 8px}
  @media (max-width:640px){header{padding:12px 14px}main{padding:14px}}
</style>
</head>
<body>
@yield('content')
</body>
</html>
