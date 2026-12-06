<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>TKRestOS Kiosk</title>
<style>
  :root { --accent:#0E7A3E; --accent-deep:#075429; --saffron:#FF9933; --saffron-deep:#E67E00; --accent-ink:#ffffff; --bg:#0B6B36; --card:#ffffff; --ink:#1B2A20; --muted:#5B6B60; --line:#CFE3D5; --ok:#2F7D4F; --bad:#B42318; }
  * { box-sizing:border-box; }
  html,body { margin:0; min-height:100%; font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; color:var(--ink); background:radial-gradient(circle at 20% 0%, #2BB35E 0%, var(--bg) 55%, var(--accent-deep) 100%); background-attachment:fixed; -webkit-tap-highlight-color:transparent; }
  body { display:flex; flex-direction:column; min-height:100vh; }
  .clock { font-family:"Consolas","Courier New",monospace; font-size:20px; font-weight:700; letter-spacing:1px; background:rgba(0,0,0,.28); color:#fff; padding:4px 12px; border-radius:6px; font-variant-numeric:tabular-nums; }
  header { background:linear-gradient(180deg, #1FA055 0%, var(--accent) 55%, var(--accent-deep) 100%); color:var(--accent-ink); padding:14px 22px; display:flex; align-items:center; justify-content:space-between; border-bottom:3px solid var(--saffron); box-shadow:0 4px 14px rgba(0,0,0,.25), inset 0 1px 0 rgba(255,255,255,.35); }
  header h1 { text-shadow:0 1px 2px rgba(0,0,0,.3); }
  header .kiosk-logo { height:56px; width:auto; display:block; border-radius:10px; box-shadow:0 2px 8px rgba(0,0,0,.35); }
  .sr-only { position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; }
  header h1 { font-size:20px; margin:0; font-weight:700; }
  header .step { font-size:14px; opacity:.85; }
  main { flex:1; padding:22px; max-width:1400px; width:100%; margin:0 auto; }
  h2 { font-size:26px; margin:6px 0 18px; }
  button { font:inherit; cursor:pointer; border:0; border-radius:12px; }
  .btn { background:linear-gradient(180deg, #FFB347 0%, var(--saffron) 50%, var(--saffron-deep) 100%); color:#1B2A20; padding:18px 26px; font-size:19px; font-weight:700; min-height:64px; min-width:140px; box-shadow:0 6px 14px rgba(0,0,0,.25), inset 0 1px 0 rgba(255,255,255,.6); text-shadow:0 1px 0 rgba(255,255,255,.35); }
  .btn.ghost { background:linear-gradient(180deg,#fff,#EEF7F1); color:var(--accent-deep); border:2px solid var(--saffron); box-shadow:0 4px 10px rgba(0,0,0,.2); }
  .btn.small { min-height:44px; min-width:0; padding:8px 16px; font-size:16px; }
  .btn:disabled { opacity:.4; cursor:not-allowed; }
  .row { display:flex; gap:14px; flex-wrap:wrap; align-items:center; }
  .between { display:flex; gap:14px; justify-content:space-between; margin-top:20px; flex-wrap:wrap; }
  .grid-2 { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:18px; }
  .tile { background:var(--card); border:2px solid var(--line); border-radius:16px; min-height:160px; font-size:24px; font-weight:700; color:var(--accent); }
  .tile:hover { border-color:var(--accent); }
  .tile-img { padding:0; min-height:0; aspect-ratio:2.5/1; overflow:hidden; border-width:0; background:transparent; border-radius:16px; cursor:pointer; }
  .tile-img img { width:100%; height:100%; object-fit:contain; display:block; }
  .tile-img:hover { box-shadow:0 0 0 3px var(--accent); border-radius:16px; }
  .tabs { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:14px; }
  .menu-body { display:flex; gap:18px; align-items:flex-start; }
  .cats { width:210px; flex-shrink:0; display:flex; flex-direction:column; gap:6px; background:linear-gradient(180deg,#ffffff,#EAF6EE); border:1px solid var(--line); border-radius:16px; padding:10px; position:sticky; top:10px; box-shadow:0 8px 18px rgba(0,0,0,.22); }
  .cats .tab { border:0; border-radius:10px; text-align:left; font-size:17px; min-height:52px; padding:12px 14px; background:transparent; color:var(--ink); }
  .cats .tab.on { background:var(--accent); color:#fff; }
  .menu-main { flex:1; min-width:0; }
  @media (max-width: 700px) {
    .products { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .menu-body { flex-direction:column; }
    .cats { width:100%; flex-direction:row; overflow-x:auto; position:static; }
    .cats .tab { white-space:nowrap; }
  }
  .tab { background:#fff; border:2px solid var(--line); color:var(--ink); padding:10px 16px; border-radius:999px; font-size:16px; font-weight:600; min-height:48px; }
  .tab.on { background:linear-gradient(180deg,#1FA055,var(--accent-deep)); color:#fff; border-color:var(--saffron); box-shadow:inset 0 1px 0 rgba(255,255,255,.3); }
  .products { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; }
  .prod { background:linear-gradient(180deg,#ffffff 0%,#F3FAF5 100%); border:1px solid var(--line); border-top:3px solid var(--saffron); border-radius:16px; padding:16px; display:flex; flex-direction:column; gap:10px; min-height:140px; box-shadow:0 8px 18px rgba(0,0,0,.22), inset 0 1px 0 rgba(255,255,255,.9); }
  .prod img { width:100%; height:120px; object-fit:cover; border-radius:10px; background:#F4F5F6; }
  .prod .name { font-size:18px; font-weight:600; line-height:1.25; }
  .prod .price { color:var(--muted); font-size:16px; }
  .prod .tag { font-size:13px; color:var(--muted); }
  .prod button { margin-top:auto; }
  .stepper { margin-top:auto; display:flex; align-items:center; justify-content:space-between; border:2px solid var(--accent); border-radius:12px; overflow:hidden; }
  .stepper button { background:#fff; color:var(--accent); width:48px; height:46px; font-size:24px; font-weight:700; border-radius:0; }
  .stepper span { min-width:44px; text-align:center; font-size:18px; font-weight:700; }
  .cart { background:var(--card); border:1px solid var(--line); border-radius:14px; padding:6px 18px; }
  .line { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:14px 0; border-bottom:1px solid var(--line); font-size:18px; }
  .line:last-child { border-bottom:0; }
  .line .sub { color:var(--muted); font-size:15px; margin-top:4px; }
  .qty { display:flex; align-items:center; gap:10px; }
  .qty button { background:#fff; border:2px solid var(--accent); color:var(--accent); width:44px; height:44px; font-size:22px; font-weight:700; border-radius:10px; }
  .qty span { min-width:24px; text-align:center; font-size:18px; font-weight:700; }
  .total { font-size:30px; font-weight:800; }
  .pad { display:grid; grid-template-columns:repeat(3,96px); gap:12px; margin:18px 0; }
  .pad button { background:#fff; border:2px solid var(--line); height:82px; font-size:30px; font-weight:700; border-radius:14px; color:var(--ink); }
  .pad button.blank { visibility:hidden; }
  .dots { display:flex; gap:12px; margin:8px 0 6px; }
  .dots span { width:18px; height:18px; border-radius:50%; border:2px solid var(--accent); }
  .dots span.on { background:var(--accent); }
  .msg { margin-top:14px; font-size:17px; min-height:24px; }
  .msg.err { color:var(--bad); }
  .pay-progress { margin-top:14px; }
  .pay-progress[hidden] { display:none; }
  .pay-progress__label { font-size:17px; font-weight:700; color:#fff; text-shadow:0 1px 2px rgba(0,0,0,.35); margin-bottom:10px; }
  .pay-progress__track { position:relative; height:14px; border-radius:999px; overflow:hidden; background:#E3EFE7; box-shadow:inset 0 1px 3px rgba(0,0,0,.15); }
  .pay-progress__bar { position:absolute; inset-block:0; left:0; width:40%; border-radius:999px; background:linear-gradient(90deg,#FFB347,var(--saffron),var(--saffron-deep)); box-shadow:0 0 10px rgba(232,89,12,.45); animation:payRun 1.2s ease-in-out infinite; }
  @keyframes payRun { 0%{ transform:translateX(-100%); } 100%{ transform:translateX(250%); } }
  @media (prefers-reduced-motion: reduce) { .pay-progress__bar { animation-duration:3s; } }
  .notice { background:#FFF7E0; border:1px solid #E7C35A; padding:14px 16px; border-radius:12px; font-size:16px; margin-bottom:16px; }
  .center { text-align:center; }
  .big-num { font-size:44px; font-weight:800; margin:10px 0; }
  /* 80 mm thermal receipt: 80 mm wide on screen and in print. */
  .receipt { width:80mm; max-width:100%; margin:14px auto 6px; background:#fff; color:#000; padding:4mm 4mm; font-family:"Consolas","Courier New",monospace; font-size:12px; line-height:1.35; text-align:left; box-shadow:0 2px 10px rgba(0,0,0,.25); }
  .receipt .c { text-align:center; }
  .receipt .b { font-weight:700; }
  .receipt .hr { border-top:1px dashed #000; margin:4px 0; }
  .receipt .row { display:flex; justify-content:space-between; gap:8px; }
  .receipt .big { font-size:18px; font-weight:800; }
  /* Frequent-customer award: gold panel with a pulsing golden glow. */
  .award-glow { max-width:460px; margin:18px auto 6px; padding:16px 20px; border-radius:16px; color:#3b2600; background:linear-gradient(135deg,#FFF6C8 0%,#FFD86B 45%,#F5B82E 100%); border:3px solid #E0A526; box-shadow:0 0 0 4px rgba(255,214,90,.35), 0 0 18px 6px rgba(255,200,60,.65), 0 0 46px 14px rgba(255,190,40,.45); animation:awardGlow 2.4s ease-in-out infinite; }
  .award-glow .award-title { font-size:22px; font-weight:800; margin-bottom:6px; text-shadow:0 1px 0 rgba(255,255,255,.6); }
  .award-glow .award-text { font-size:18px; font-weight:600; }
  @keyframes awardGlow { 0%,100% { box-shadow:0 0 0 4px rgba(255,214,90,.35), 0 0 18px 6px rgba(255,200,60,.65), 0 0 46px 14px rgba(255,190,40,.45); } 50% { box-shadow:0 0 0 6px rgba(255,226,120,.5), 0 0 30px 12px rgba(255,210,80,.85), 0 0 70px 24px rgba(255,190,40,.6); } }
  @media (prefers-reduced-motion: reduce) { .award-glow { animation:none; } }
  /* Surprise wheel */
  .spin-box { max-width:460px; margin:12px auto; padding:14px 18px; border-radius:16px; text-align:center; color:#3b2600; background:linear-gradient(135deg,#FFF6C8,#FFD86B 55%,#F5B82E); border:3px solid #E0A526; }
  .spin-box button { margin-top:8px; }
  .spin-modal { position:fixed; inset:0; z-index:61; background:radial-gradient(circle at 50% 30%,rgba(60,40,0,.55),rgba(0,0,0,.8)); display:flex; align-items:center; justify-content:center; padding:20px; }
  .spin-card { position:relative; max-width:480px; width:100%; padding:26px 26px 22px; border-radius:24px; text-align:center; color:#2a1d05; background:linear-gradient(160deg,#fffdf5,#fbf1d2 60%,#f6e3a8); border:3px solid transparent; background-clip:padding-box; box-shadow:0 0 0 3px #d4a83a, 0 0 0 6px #fff3c4, 0 24px 60px rgba(0,0,0,.55); font-family:Georgia,'Times New Roman',serif; }
  .spin-card::before { content:""; position:absolute; inset:0; border-radius:24px; background:linear-gradient(115deg,rgba(255,255,255,.7) 0%,rgba(255,255,255,0) 35%,rgba(255,255,255,0) 65%,rgba(255,255,255,.45) 100%); pointer-events:none; }
  .spin-card h2 { margin:0 0 4px; font-size:26px; letter-spacing:.5px; color:#6b4a06; text-shadow:0 1px 0 #fff; }
  .spin-sub { margin:0 0 10px; font-size:15px; font-style:italic; color:#6b5a2a; }
  .spin-close { position:absolute; top:10px; right:12px; width:34px; height:34px; border-radius:50%; border:1px solid #c9a24a; background:#fff8e1; color:#6b4a06; font-size:20px; line-height:30px; cursor:pointer; }
  .wheel-wrap { position:relative; width:350px; height:350px; margin:8px auto 4px; }
  .wheel-rim { position:absolute; inset:0; border-radius:50%; padding:14px; background:conic-gradient(#fff3c4,#c9962b 12%,#fff8dc 25%,#b07a1c 38%,#f5deb0 50%,#c9962b 62%,#fff8dc 75%,#a86f16 88%,#fff3c4);
    box-shadow:0 14px 34px rgba(0,0,0,.45), inset 0 2px 4px rgba(255,255,255,.9), inset 0 -3px 6px rgba(90,55,0,.45); }
  .wheel-rim::after { content:""; position:absolute; top:8px; left:12%; width:76%; height:42%; border-radius:50%; background:linear-gradient(180deg,rgba(255,255,255,.85),rgba(255,255,255,.05)); pointer-events:none; }
  .wheel { position:absolute; inset:14px; border-radius:50%; overflow:hidden; box-shadow:inset 0 0 0 2px rgba(255,255,255,.55), inset 0 0 18px rgba(0,0,0,.25); transition:transform 4s cubic-bezier(.17,.67,.12,.99); }
  .wheel::after { content:""; position:absolute; inset:0; border-radius:50%; background:radial-gradient(circle,rgba(255,255,255,0) 52%,rgba(0,0,0,.18) 100%); pointer-events:none; }
  .wheel .wl { position:absolute; left:50%; top:50%; width:0; height:0; }
  .wheel .wl span { position:absolute; left:-66px; top:-112px; width:132px; text-align:center; color:#fff; font-weight:700; font-size:15px; letter-spacing:.3px; text-transform:uppercase; text-shadow:0 1px 2px rgba(0,0,0,.6); }
  .wheel-hub { position:absolute; left:50%; top:50%; width:64px; height:64px; margin:-32px 0 0 -32px; border-radius:50%; background:radial-gradient(circle at 35% 30%,#fff8dc,#d4a83a 60%,#8a5d12); border:3px solid #fff7d6; box-shadow:0 4px 10px rgba(0,0,0,.45); z-index:3; display:flex; align-items:center; justify-content:center; color:#5a3b06; font-size:22px; }
  .wheel-pointer { position:absolute; top:-6px; left:50%; transform:translateX(-50%); width:0; height:0; border-left:18px solid transparent; border-right:18px solid transparent; border-top:36px solid #b8860b; filter:drop-shadow(0 3px 3px rgba(0,0,0,.45)); z-index:4; }
  .wheel-pointer::after { content:""; position:absolute; top:-40px; left:-9px; width:0; height:0; border-left:9px solid transparent; border-right:9px solid transparent; border-top:0; }
  @media print {
    @page { size: 80mm auto; margin: 0; }
    body * { visibility: hidden; }
    #receipt, #receipt * { visibility: visible; }
    #receipt { position: absolute; left: 0; top: 0; margin: 0; box-shadow: none; }
  }

  /* floating cart (menu step) */
  .fcart { position:fixed; right:18px; top:50%; transform:translateY(-50%); z-index:6; width:178px; }
  .menu-main { padding-right:196px; }
  .fcart[hidden] { display:none; }
  .fc-btn { width:100%; border:0; border-radius:22px; padding:16px 12px 14px; cursor:pointer; color:#1B2A20; display:flex; flex-direction:column; align-items:center; gap:6px; background:linear-gradient(180deg,#FFB347 0%,#FF9933 50%,#E67E00 100%); box-shadow:0 16px 30px rgba(0,0,0,.4), inset 0 1px 0 rgba(255,255,255,.6); transition:transform .2s ease; }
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
  @media (max-width: 900px) {
    .fcart { top:auto; bottom:14px; right:14px; transform:none; width:150px; }
    .fc-total { font-size:22px; }
    .menu-main { padding-right:0; padding-bottom:170px; }
  }
  /* floating notification */
  #toast { position:fixed; top:90px; left:50%; transform:translateX(-50%); z-index:50; max-width:min(560px,92vw); background:#B42318; color:#fff; font-size:20px; font-weight:700; padding:16px 22px; border-radius:14px; box-shadow:0 14px 30px rgba(0,0,0,.45); cursor:pointer; text-align:center; animation:toastIn .25s ease; }
  #toast[hidden] { display:none; }
  @keyframes toastIn { from { opacity:0; transform:translate(-50%,-12px); } to { opacity:1; transform:translate(-50%,0); } }
  /* option sheet */
  #sheet { position:fixed; inset:0; background:rgba(33,37,41,.55); display:flex; align-items:flex-end; justify-content:center; z-index:10; }
  #sheet[hidden] { display:none; }
  .sheet-box { background:#fff; width:100%; max-width:760px; max-height:88vh; overflow:auto; border-radius:20px 20px 0 0; padding:22px 24px 26px; }
  .opt { margin:16px 0; }
  .opt h3 { font-size:18px; margin:0 0 10px; }
  .opt h3 small { color:var(--bad); font-weight:600; font-size:14px; margin-left:6px; }
  .choices { display:flex; flex-wrap:wrap; gap:10px; }
  .choice { background:#fff; border:2px solid var(--line); color:var(--ink); padding:12px 16px; border-radius:12px; font-size:17px; min-height:52px; }
  .choice.on { background:var(--accent); color:#fff; border-color:var(--accent); }
  .choice .plus { font-size:13px; opacity:.8; margin-left:6px; }
  [hidden] { display:none !important; }

  /* ---- Theme: deep green + saffron, glossy glass, glowing edges (matches thayar.in) ---- */
  :root { --accent:#0B5D3B; --accent-deep:#042A1A; --saffron:#F4A300; --saffron-deep:#D98E00; --saffron-light:#FFC94D; --bg:#0B5D3B; --line:rgba(11,93,59,.18); }
  html,body { background:
      radial-gradient(1100px 650px at 8% -8%, rgba(244,163,0,.34), transparent 60%),
      radial-gradient(1000px 780px at 108% 108%, rgba(20,136,79,.55), transparent 60%),
      linear-gradient(160deg, #042A1A 0%, #0B5D3B 55%, #0A4A30 100%);
    background-attachment:fixed; }
  body::before { content:""; position:fixed; inset:0; pointer-events:none; z-index:0;
    background:linear-gradient(115deg, rgba(255,255,255,.09) 0%, transparent 35%, transparent 65%, rgba(255,255,255,.05) 100%); }
  main, header, #toast, #hoursChip { position:relative; z-index:1; }
  .fcart { z-index:6; }

  /* header: glossy metallic bar with a saffron edge glow */
  header { background:
      linear-gradient(180deg, rgba(255,255,255,.26) 0%, rgba(255,255,255,.04) 48%, rgba(0,0,0,.08) 100%),
      linear-gradient(180deg, #14884F 0%, #0B5D3B 60%, #042A1A 100%);
    border-bottom:2px solid var(--saffron-light);
    box-shadow:0 0 26px rgba(244,163,0,.35), 0 6px 18px rgba(0,0,0,.35), inset 0 1px 0 rgba(255,255,255,.45); }
  header h1 { letter-spacing:.02em; }
  .clock { background:rgba(4,42,26,.55); border:1px solid rgba(255,201,77,.45); box-shadow:inset 0 1px 0 rgba(255,255,255,.2), 0 0 14px rgba(244,163,0,.25); }

  /* primary buttons: saffron gloss with a glowing rim */
  .btn { background:
      linear-gradient(180deg, rgba(255,255,255,.55) 0%, rgba(255,255,255,0) 48%),
      linear-gradient(145deg, #FFE08A 0%, #F4A300 52%, #D98E00 100%);
    color:#1B2A20;
    box-shadow:0 0 0 1px rgba(255,255,255,.5) inset, 0 10px 24px rgba(0,0,0,.3), 0 0 26px rgba(244,163,0,.45);
    transition:transform .2s ease, box-shadow .2s ease; }
  .btn:hover:not(:disabled) { transform:translateY(-2px); box-shadow:0 0 0 1px rgba(255,255,255,.6) inset, 0 14px 30px rgba(0,0,0,.35), 0 0 40px rgba(244,163,0,.6); }
  .btn:active:not(:disabled) { transform:scale(.98); }
  .btn.ghost { background:linear-gradient(180deg, rgba(255,255,255,.32), rgba(255,255,255,.1)); color:#fff; border:1px solid rgba(255,255,255,.5);
    box-shadow:inset 0 1px 0 rgba(255,255,255,.35), 0 8px 18px rgba(0,0,0,.25); backdrop-filter:blur(10px); -webkit-backdrop-filter:blur(10px); }
  .btn.ghost:hover:not(:disabled) { border-color:var(--saffron-light); box-shadow:inset 0 1px 0 rgba(255,255,255,.4), 0 0 22px rgba(244,163,0,.45); }

  /* category rail and pills: frosted glass */
  .cats { background:linear-gradient(180deg, rgba(255,255,255,.22), rgba(255,255,255,.06)); border:1px solid rgba(255,255,255,.34);
    backdrop-filter:blur(18px) saturate(160%); -webkit-backdrop-filter:blur(18px) saturate(160%);
    box-shadow:0 18px 36px rgba(0,0,0,.3), inset 0 1px 0 rgba(255,255,255,.3); }
  .cats .tab { color:#fff; }
  .cats .tab:hover { background:rgba(255,255,255,.12); }
  .cats .tab.on { background:linear-gradient(180deg,#FFE08A,#F4A300 55%,#D98E00); color:#1B2A20; font-weight:700;
    box-shadow:0 0 18px rgba(244,163,0,.5), inset 0 1px 0 rgba(255,255,255,.6); }
  .tab { background:linear-gradient(180deg, rgba(255,255,255,.24), rgba(255,255,255,.08)); color:#fff; border:1px solid rgba(255,255,255,.4);
    box-shadow:inset 0 1px 0 rgba(255,255,255,.3); backdrop-filter:blur(10px); -webkit-backdrop-filter:blur(10px); }
  .tab.on { background:linear-gradient(180deg,#FFE08A,#F4A300 55%,#D98E00); color:#1B2A20; border-color:#FFE08A; font-weight:700;
    box-shadow:0 0 20px rgba(244,163,0,.55), inset 0 1px 0 rgba(255,255,255,.6); }

  /* product cards: glossy white glass, saffron top edge, soft glow on hover */
  .prod { background:
      linear-gradient(165deg, rgba(255,255,255,1) 0%, rgba(255,255,255,.92) 40%, rgba(236,248,241,.95) 100%);
    border:1px solid rgba(255,255,255,.7); border-top:3px solid var(--saffron-light);
    border-radius:18px; box-shadow:0 14px 28px rgba(0,0,0,.3), inset 0 1px 0 rgba(255,255,255,1), 0 0 0 1px rgba(255,255,255,.12);
    position:relative; overflow:hidden; transition:transform .25s ease, box-shadow .25s ease; }
  .prod::after { content:""; position:absolute; top:0; left:-60%; width:40%; height:100%; pointer-events:none;
    background:linear-gradient(100deg, transparent, rgba(255,255,255,.55), transparent); transform:skewX(-18deg); }
  .prod:hover { transform:translateY(-4px); box-shadow:0 20px 36px rgba(0,0,0,.34), 0 0 28px rgba(244,163,0,.35), inset 0 1px 0 #fff; }
  .prod img { border-radius:12px; box-shadow:0 4px 10px rgba(0,0,0,.18); }
  .prod .price { color:#0B5D3B; font-weight:700; }
  .prod .name { color:#1B2A20; }
  .stepper { border:2px solid #0B5D3B; box-shadow:0 4px 10px rgba(0,0,0,.2); }
  .stepper button { background:linear-gradient(180deg,#fff,#EEF7F1); color:#0B5D3B; }
  .qty button { background:linear-gradient(180deg,#fff,#EEF7F1); border-color:#0B5D3B; color:#0B5D3B; }
  .tile { background:linear-gradient(165deg,#fff,#EEF7F1); border:1px solid rgba(255,255,255,.7); border-top:3px solid var(--saffron-light);
    box-shadow:0 14px 28px rgba(0,0,0,.3), inset 0 1px 0 #fff; }
  .tile:hover { box-shadow:0 18px 34px rgba(0,0,0,.34), 0 0 26px rgba(244,163,0,.35); }
  .tile-img:hover { box-shadow:0 0 0 3px var(--saffron-light), 0 0 24px rgba(244,163,0,.55); }

  /* cart and totals: glossy panel */
  .cart { background:linear-gradient(180deg, rgba(255,255,255,1), rgba(240,248,243,.96)); border:1px solid rgba(255,255,255,.7);
    box-shadow:0 14px 28px rgba(0,0,0,.28), inset 0 1px 0 #fff; }
  .notice { background:linear-gradient(180deg,#FFF9E6,#FFF1C2); border:1px solid #F4A300; box-shadow:0 0 18px rgba(244,163,0,.3); color:#4a3500; }
  .total { color:#0B5D3B; text-shadow:0 0 18px rgba(244,163,0,.25); }
  .pad button { background:linear-gradient(180deg,#FFFFFF,#EEF7F1); border:1px solid rgba(255,255,255,.8);
    box-shadow:inset 0 1px 0 #fff, 0 6px 14px rgba(0,0,0,.25); color:#0B5D3B; }
  .pad button:active { transform:scale(.97); box-shadow:inset 0 2px 6px rgba(0,0,0,.15); }
  .dots span { border-color:var(--saffron-light); box-shadow:0 0 8px rgba(244,163,0,.4); }
  .dots span.on { background:linear-gradient(180deg,#FFE08A,#F4A300); }
  .choice { background:linear-gradient(180deg,#fff,#EEF7F1); box-shadow:inset 0 1px 0 #fff, 0 4px 10px rgba(0,0,0,.12); }
  .choice.on { background:linear-gradient(180deg,#14884F,#0B5D3B); border-color:var(--saffron-light); box-shadow:0 0 16px rgba(244,163,0,.45), inset 0 1px 0 rgba(255,255,255,.3); }

  /* floating cart and toast */
  .fc-btn { background:linear-gradient(180deg, rgba(255,255,255,.5) 0%, rgba(255,255,255,0) 46%), linear-gradient(145deg,#FFE08A 0%,#F4A300 52%,#D98E00 100%);
    box-shadow:0 0 0 1px rgba(255,255,255,.55) inset, 0 16px 30px rgba(0,0,0,.4), 0 0 36px rgba(244,163,0,.6); }
  .fc-icon { background:linear-gradient(180deg,#14884F,#0B5D3B); border:1px solid rgba(255,201,77,.6); box-shadow:0 4px 10px rgba(0,0,0,.3), 0 0 12px rgba(244,163,0,.35); }
  .fc-count b { color:#0B5D3B; }
  .fc-go { background:linear-gradient(180deg,#14884F,#0B5D3B); border:1px solid rgba(255,201,77,.55); box-shadow:inset 0 1px 0 rgba(255,255,255,.3); }
  #toast { background:linear-gradient(180deg,#D92D20,#B42318); border:1px solid rgba(255,255,255,.35);
    box-shadow:0 14px 30px rgba(0,0,0,.45), 0 0 26px rgba(217,45,32,.4), inset 0 1px 0 rgba(255,255,255,.35); }

  /* option sheet: frosted dark overlay, glossy white panel */
  #sheet { background:rgba(2,18,11,.62); backdrop-filter:blur(8px); -webkit-backdrop-filter:blur(8px); }
  .sheet-box { background:linear-gradient(180deg,#FFFFFF,#F1F9F4); border-top:3px solid var(--saffron-light);
    box-shadow:0 -20px 60px rgba(0,0,0,.45), 0 0 40px rgba(244,163,0,.25); }
  .opt h3 small { color:#B42318; }
  .pay-progress__label { text-shadow:0 0 12px rgba(244,163,0,.35), 0 1px 2px rgba(0,0,0,.35); }
  .pay-progress__track { background:rgba(255,255,255,.22); box-shadow:inset 0 1px 3px rgba(0,0,0,.25); }
</style>
</head>
<body>
<div id="hoursChip" hidden style="position:fixed;top:10px;right:12px;z-index:50;background:linear-gradient(180deg,#1FA055 0%,#0E7A3E 55%,#075429 100%);color:#fff;border-bottom:3px solid #FF9933;border-radius:999px;padding:6px 14px;font-weight:700;font-size:14px;box-shadow:0 4px 12px rgba(0,0,0,.25)"></div>
<div id="closedOverlay" hidden style="position:fixed;inset:0;z-index:100;background:radial-gradient(1100px 650px at 8% -8%,rgba(244,163,0,.34),transparent 60%),radial-gradient(1000px 780px at 108% 108%,rgba(20,136,79,.55),transparent 60%),linear-gradient(160deg,#042A1A 0%,#0B5D3B 55%,#0A4A30 100%);color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;gap:14px;padding:24px">
  <div id="closedTitle" style="font-size:30px;font-weight:800">We are closed right now</div>
  <div id="closedReason" style="font-size:20px;font-weight:700;color:#FFD27A"></div>
  <div id="closedCountdown" style="font-size:56px;font-weight:800;font-variant-numeric:tabular-nums;color:#FFD27A"></div>
  <div id="closedNote" style="font-size:18px;opacity:.95"></div>
</div>
<script>
(function () {
  const hours = @json($hours);
  const overlay = document.getElementById('closedOverlay');
  const chip = document.getElementById('hoursChip');
  const countdown = document.getElementById('closedCountdown');
  const note = document.getElementById('closedNote');
  const title = document.getElementById('closedTitle');
  const reason = document.getElementById('closedReason');
  const clock = (iso) => new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  const fmt = (ms) => {
    const s = Math.max(0, Math.floor(ms / 1000));
    return [Math.floor(s / 3600), Math.floor((s % 3600) / 60), s % 60].map((v) => String(v).padStart(2, '0')).join(':');
  };
  function tick() {
    const now = Date.now();
    if (hours.temp_closed) {
      // Staff switched the kiosk off temporarily. Reload every 30 seconds so it reopens on its own.
      overlay.hidden = false;
      chip.hidden = true;
      title.textContent = 'Kiosk is temporarily closed';
      reason.textContent = hours.reason || '';
      countdown.textContent = '';
      note.textContent = hours.message || '';
      if (!window.__tempCloseReload) window.__tempCloseReload = setTimeout(() => location.reload(), 30000);
      return;
    }
    title.textContent = 'We are closed right now';
    reason.textContent = '';
    if (hours.open) {
      overlay.hidden = true;
      if (hours.closes_at) {
        if (now >= Date.parse(hours.closes_at)) { location.reload(); return; }
        chip.textContent = 'Closes in ' + fmt(Date.parse(hours.closes_at) - now);
        chip.hidden = false;
      } else {
        chip.hidden = true;
      }
    } else {
      overlay.hidden = false;
      chip.hidden = true;
      if (hours.opens_at) {
        if (now >= Date.parse(hours.opens_at)) { location.reload(); return; }
        countdown.textContent = fmt(Date.parse(hours.opens_at) - now);
        note.textContent = 'Opening at ' + clock(hours.opens_at);
      } else {
        countdown.textContent = '';
        note.textContent = 'Please check back later.';
      }
    }
  }
  tick();
  setInterval(tick, 1000);
})();
// Reload this screen when staff switch urgent opening, so the open/closed state updates at once.
(function () {
  var knownRefreshToken = null;
  async function checkRefreshToken() {
    try {
      var res = await fetch('/kiosk/refresh-token', { headers: { Accept: 'application/json' }, cache: 'no-store' });
      if (!res.ok) return;
      var data = await res.json();
      if (knownRefreshToken === null) { knownRefreshToken = data.token; return; }
      if (data.token !== knownRefreshToken) location.reload();
    } catch (e) { /* network blip: try again on the next check */ }
  }
  checkRefreshToken();
  setInterval(checkRefreshToken, 10000);
})();
</script>
<header>
  <h1 class="sr-only">TKRestOS Kiosk</h1>
  <img class="kiosk-logo" src="/images/kiosk/logo.webp" alt="TKRestOS Kiosk">

  <div class="row">
    <span class="clock" id="kioskClock" aria-live="off"></span>
    <span class="step" id="stepLabel"></span>
    <button class="btn ghost small" id="clearCart" hidden>Clear cart</button>
    <button class="btn ghost small" id="lockBtn" hidden>Lock kiosk</button>
  </div>
</header>

<main>
  <!-- 1. Staff unlock -->
  <section id="s1" hidden>
    <h2>Staff: enter kiosk PIN</h2>
    <div class="dots" id="pinDots"></div>
    <div class="pad" id="pad"></div>
    <div class="row"><button class="btn ghost" id="pinClear">Clear</button><button class="btn" id="pinGo">Unlock</button></div>
    <div class="msg err" id="pinMsg"></div>
  </section>

  <!-- 2. Order type -->
  <section id="s2" hidden>
    <h2>How would you like to order?</h2>
    <div class="grid-2">
      <button class="tile tile-img" data-type="dine_in" aria-label="Dine-in"><img src="/images/kiosk/dine-in.webp" alt="Dine-in"></button>
      <button class="tile tile-img" data-type="takeaway" aria-label="Takeaway"><img src="/images/kiosk/takeaway.webp" alt="Takeaway"></button>
    </div>
  </section>

  <!-- 3. Menu -->
  <section id="s3" hidden>
    <h2>Choose your items</h2>
    <div class="tabs" id="menuTabs"></div>
    <div class="menu-body">
      <aside class="cats" id="catTabs"></aside>
      <div class="menu-main"><div class="products" id="products"></div></div>
    </div>
    <div class="between">
      <button class="btn ghost" data-go="2">Back</button>
      <button class="btn" id="toCart">Review cart (<span id="cartCount">0</span>)</button>
    </div>
    <div class="msg err" id="menuMsg"></div>
  </section>

  <!-- 4. Cart -->
  <section id="s4" hidden>
    <h2>Your order</h2>
    <div class="cart" id="cartLines"></div>
    <div class="between">
      <button class="btn ghost" data-go="3">Add more</button>
      <button class="btn" id="toPay">Continue to payment</button>
    </div>
  </section>

  <!-- 5. Payment -->
  <section id="s5" hidden>
    <h2>Pay with UPI</h2>
    @unless($paymentReady)
      <div class="notice">UPI payment is not connected yet. Orders cannot be placed until it is.</div>
    @endunless
    <div class="cart">
      <div class="line"><span>Order type</span><strong id="payType"></strong></div>
      <div class="line"><span>Items</span><strong id="payCount"></strong></div>
      <div class="line"><span>Packing charges (takeaway)</span><strong id="payPacking">—</strong></div>
      <div class="line" id="payDiscountLine" hidden><span id="payDiscountNote">Discount</span><strong id="payDiscount">—</strong></div>
      <div id="payFree"></div>
      <div class="line"><span>Amount to pay (incl. tax)</span><span class="total" id="payTotal">—</span></div>
    </div>
    <div id="couponBox" class="center" style="max-width:460px;margin:12px auto;text-align:left;color:#fff">
      <div style="font-size:18px;font-weight:600;margin-bottom:6px">Have a coupon code? (optional)</div>
      <div style="display:flex;gap:8px">
        <input id="couponCode" maxlength="40" autocomplete="off" placeholder="Enter code" style="flex:1;min-width:0;font-size:18px;padding:10px;color:#111;background:#fff;border:2px solid var(--accent);border-radius:8px">
        <button class="btn small" id="couponApply" type="button">Apply</button>
      </div>
      <div id="couponMsg" style="font-size:14px;margin-top:6px;min-height:20px"></div>
    </div>
    <div id="waBox" class="center" style="max-width:460px;margin:12px auto;text-align:left;color:#fff" hidden>
      <div id="waTitle" style="font-size:18px;font-weight:600;margin-bottom:6px">Send me a WhatsApp message when my takeaway order is ready (optional)</div>
      <div id="waWelcome" style="font-size:16px;font-weight:600;margin:-2px 0 6px;min-height:0;color:#fff" hidden></div>
      <div style="display:flex">
        <span style="background:#fff;color:#111;font-size:18px;font-weight:700;padding:10px 12px;border:2px solid var(--accent);border-right:0;border-radius:8px 0 0 8px">+{{ preg_replace('/\D+/', '', (string) setting('kiosk_whatsapp_country_code', '91')) ?: '91' }}</span>
        <input id="waNumber" inputmode="numeric" maxlength="10" autocomplete="off" placeholder="10-digit mobile number" oninput="this.value=this.value.replace(/\D/g,'')" style="flex:1;min-width:0;font-size:18px;padding:10px;color:#111;background:#fff;border:2px solid var(--accent);border-radius:0 8px 8px 0">
      </div>
      <div style="font-size:14px;margin-top:6px;opacity:.95">Type only your 10 digits. Leave blank for no message.</div>
    </div>
    <div id="spinBox" class="spin-box" hidden>
      <div style="font-size:18px;font-weight:800">🎡 Surprise wheel unlocked!</div>
      <div style="font-size:15px;margin-top:4px">Spin once for a 20% discount or a free beverage, dessert or mini breakfast.</div>
      <button class="btn" id="spinOpen" type="button">Spin the wheel</button>
    </div>
    <div id="qrBox" class="center" hidden>
      <p>Customer scans this QR with any UPI app</p>
      <div id="qrCode" style="background:#fff;display:inline-block;padding:6px;border-radius:8px"></div>
      <p>Paying to <strong id="qrPayee"></strong> <span id="qrId"></span></p>
      <label style="display:block;max-width:420px;margin:12px auto;text-align:left">
        UPI transaction ID (UTR) from the customer's app
        <input id="utr" maxlength="30" autocomplete="off" style="width:100%;font-size:18px;padding:10px;border:2px solid var(--accent);border-radius:8px;margin-top:6px">
      </label>
    </div>
    <div class="between">
      <button class="btn ghost" data-go="4">Back</button>
      <button class="btn" id="payBtn" @unless($paymentReady) disabled @endunless>Pay now</button>
    </div>
    <div class="pay-progress" id="payProgress" hidden role="status" aria-live="polite">
      <div class="pay-progress__label">Placing your order…</div>
      <div class="pay-progress__track"><div class="pay-progress__bar"></div></div>
    </div>
    <div class="msg err" id="payMsg"></div>
  </section>
  <script src="{{ asset('vendor/qrcode-generator/qrcode.js') }}"></script>

  <section id="s6" hidden>
    <div class="center">
      <h2>Thank you!</h2>
      <p>Your order number</p>
      <div class="big-num" id="orderNo"></div>
      <div id="awardBox" class="award-glow" hidden>
        <div class="award-title">🏅 Frequent customer award</div>
        <div id="awardText" class="award-text"></div>
      </div>
      <div id="receipt" class="receipt" hidden></div>
      <button class="btn" id="printReceipt" hidden style="margin-top:12px">Print receipt</button>
      <p>Please wait for your number to be called.</p>
      <button class="btn" id="newOrder" style="margin-top:20px">New order</button>
    </div>
  </section>
</main>

<div id="hintModal" hidden style="position:fixed;inset:0;z-index:60;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;padding:20px">
  <div role="dialog" aria-modal="true" aria-labelledby="hintTitle" style="max-width:520px;width:100%;background:#fff;color:#1B2A20;border-radius:20px;padding:28px 26px;text-align:center;box-shadow:0 20px 50px rgba(0,0,0,.5)">
    <div style="font-size:44px" aria-hidden="true">🎁</div>
    <h2 id="hintTitle" style="margin:6px 0 10px">You're so close to a surprise discount!</h2>
    <p style="font-size:20px;margin:0 0 6px">Add <strong id="hintAmount" style="color:#0E7A3E">₹0.00</strong> more to your order and unlock it.</p>
    <p style="font-size:15px;opacity:.75;margin:0 0 20px">Surprise discount applies to bills of <span id="hintMin">₹0.00</span> and above.</p>
    <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
      <button class="btn" id="hintAdd">Add more items</button>
      <button class="btn" id="hintLater" style="background:#fff;color:#0E7A3E;border:2px solid #0E7A3E">Maybe later</button>
    </div>
  </div>
</div>
<div id="spinModal" class="spin-modal" hidden>
  <div role="dialog" aria-modal="true" aria-labelledby="spinTitle" class="spin-card">
    <button class="spin-close" id="spinLater" type="button" aria-label="Close">×</button>
    <h2 id="spinTitle">Surprise Wheel</h2>
    <p class="spin-sub">One spin for your order. Win 20% off or a free treat.</p>
    <div class="wheel-wrap">
      <div class="wheel-rim"></div>
      <div class="wheel" id="spinWheel"></div>
      <div class="wheel-hub" aria-hidden="true">✦</div>
      <div class="wheel-pointer" aria-hidden="true"></div>
    </div>
    <p id="spinMsg" style="font-size:19px;font-weight:700;min-height:28px;margin:8px 0 14px;color:#6b4a06">Tap Spin to try your luck!</p>
    <div style="display:flex;gap:12px;justify-content:center">
      <button class="btn" id="spinGo" type="button">Spin</button>
      <button class="btn" id="spinDone" type="button" hidden>Continue</button>
    </div>
  </div>
</div>
<div id="toast" role="alert" hidden></div>
<!-- Floating cart: total and count, visible while choosing items. Click opens the cart. -->
<aside id="fcart" class="fcart" hidden>
  <button type="button" id="fcBtn" class="fc-btn" title="View cart">
    <span class="fc-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.4 11.2a1.5 1.5 0 0 0 1.5 1.2h7.9a1.5 1.5 0 0 0 1.5-1.1L20 8H6.2"/><circle cx="10" cy="20" r="1.4"/><circle cx="17" cy="20" r="1.4"/></svg></span>
    <span class="fc-count"><b id="fcCount">0</b>items</span>
    <span class="fc-label">Subtotal</span>
    <span class="fc-total" id="fcTotal">₹0.00</span>
    <span class="fc-go">View cart →</span>
  </button>
</aside>

<!-- Option sheet: shown for products with choices (size, milk, etc.) -->
<div id="sheet" hidden>
  <div class="sheet-box">
    <h2 id="sheetTitle"></h2>
    <div id="sheetOptions"></div>
    <div class="msg err" id="sheetMsg"></div>
    <div class="between">
      <button class="btn ghost" id="sheetCancel">Cancel</button>
      <button class="btn" id="sheetAdd">Add to order</button>
    </div>
  </div>
</div>

<script>
(() => {
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const paymentReady = @json($paymentReady);
  const upiQr = @json($upiQr);
  const upiId = @json($upiId);
  const payeeName = @json($payeeName);
  const state = {
    unlocked: @json($unlocked), step: 1, pin: '', type: null,
    menus: [], categories: [], products: [], menuId: null, catId: null,
    cart: {}, sheetProduct: null, sheetChoice: {}, orderNo: null,
  };
  const STEP_NAMES = ['Unlock', 'Order type', 'Menu', 'Cart', 'Payment', 'Done'];
  const $ = (id) => document.getElementById(id);
  const money = (n) => '₹' + Number(n || 0).toFixed(2);

  async function api(path, body) {
    const res = await fetch(path, {
      method: body === undefined ? 'GET' : 'POST',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    let data = {};
    try { data = await res.json(); } catch (e) {}
    return { ok: res.ok, status: res.status, data };
  }
  function firstError(data) {
    if (data && data.errors) { const k = Object.keys(data.errors)[0]; if (k) return data.errors[k][0]; }
    return data && data.message ? data.message : 'Something went wrong. Please ask staff.';
  }

  function show(step) {
    state.step = step;
    for (let i = 1; i <= 6; i++) $('s' + i).hidden = i !== step;
    $('stepLabel').textContent = 'Step ' + step + ' of 6 · ' + STEP_NAMES[step - 1];
    $('fcart').hidden = step !== 3;
    $('lockBtn').hidden = !state.unlocked;
    $('clearCart').hidden = ![3, 4].includes(step) || !cartItems().length;
    if (step === 3) renderMenu();
    if (step === 4) renderCart();
    if (step === 5) renderPay();
  }

  // Step 1: PIN pad
  function buildPad() {
    const pad = $('pad');
    ['1','2','3','4','5','6','7','8','9','','0','⌫'].forEach((k) => {
      const b = document.createElement('button');
      b.textContent = k;
      if (k === '') { b.disabled = true; b.className = 'blank'; }
      b.onclick = () => {
        if (k === '⌫') state.pin = state.pin.slice(0, -1);
        else if (state.pin.length < 10) state.pin += k;
        drawDots();
      };
      pad.appendChild(b);
    });
  }
  function drawDots() {
    const d = $('pinDots'); d.innerHTML = '';
    for (let i = 0; i < Math.max(4, state.pin.length); i++) {
      const s = document.createElement('span'); if (i < state.pin.length) s.className = 'on'; d.appendChild(s);
    }
  }
  $('pinClear').onclick = () => { state.pin = ''; drawDots(); $('pinMsg').textContent = ''; };
  $('pinGo').onclick = async () => {
    if (!state.pin) return;
    $('pinMsg').textContent = '';
    const r = await api('/kiosk/unlock', { pin: state.pin });
    state.pin = ''; drawDots();
    if (!r.ok) { $('pinMsg').textContent = firstError(r.data); return; }
    state.unlocked = true; await loadMenu(); show(2);
  };
  $('lockBtn').onclick = async () => { await api('/kiosk/lock', {}); state.unlocked = false; state.cart = {}; show(1); };

  // Step 2
  document.querySelectorAll('[data-type]').forEach((b) => b.onclick = () => { state.type = b.dataset.type; state.cart = {}; show(3); });
  document.querySelectorAll('[data-go]').forEach((b) => b.onclick = () => show(Number(b.dataset.go)));

  // Step 3: menu
  // The menu is saved on this device. A saved menu shows at once; the server copy refreshes behind it.
  const MENU_CACHE = 'kiosk_menu_cache_v1';
  function applyMenu(data) {
    state.categories = data.categories; state.products = data.products;
    // Show only menus that have products, so the screen never opens on an empty menu.
    state.menus = data.menus.filter((m) => state.products.some((p) => p.menu_id === m.id));
    if (!state.menuId || !state.menus.find((m) => m.id === state.menuId)) state.menuId = state.menus[0]?.id ?? null;
  }
  async function refreshMenu() {
    const r = await api('/kiosk/menu');
    if (!r.ok) return false;
    try { localStorage.setItem(MENU_CACHE, JSON.stringify(r.data)); } catch (e) {}
    applyMenu(r.data);
    if (state.step === 3) renderMenu();
    return true;
  }
  async function loadMenu() {
    let cached = null;
    try { cached = JSON.parse(localStorage.getItem(MENU_CACHE) || 'null'); } catch (e) {}
    if (cached) { applyMenu(cached); refreshMenu(); return true; }
    return refreshMenu();
  }
  function renderMenu() {
    $('menuMsg').textContent = '';
    const mt = $('menuTabs'); mt.innerHTML = '';
    state.menus.forEach((m) => mt.appendChild(tab(m.name, state.menuId === m.id, () => { state.menuId = m.id; state.catId = null; renderMenu(); })));
    const ct = $('catTabs'); ct.innerHTML = '';
    ct.appendChild(tab('All', state.catId === null, () => { state.catId = null; renderMenu(); }, true));
    state.categories.filter((c) => c.menu_id === state.menuId).forEach((c) =>
      ct.appendChild(tab(c.name, state.catId === c.id, () => { state.catId = c.id; renderMenu(); }, true)));
    const list = state.products.filter((p) => p.menu_id === state.menuId
      && (state.catId === null || p.category_ids.includes(state.catId)));
    const box = $('products'); box.innerHTML = '';
    list.forEach((p) => {
      const card = document.createElement('div'); card.className = 'prod'; card.dataset.pid = p.id;
      if (p.image) { const img = document.createElement('img'); img.src = p.image; img.alt = p.name; card.appendChild(img); }
      const name = document.createElement('div'); name.className = 'name'; name.textContent = p.name;
      const price = document.createElement('div'); price.className = 'price'; price.textContent = money(p.price);
      card.appendChild(name); card.appendChild(price);
      if (p.options.length) {
        const tag = document.createElement('div'); tag.className = 'tag'; tag.textContent = 'Choose options';
        card.appendChild(tag);
      }
      card.appendChild(qtyControl(p)); box.appendChild(card);
    });
    if (!list.length) box.innerHTML = '<div class="msg">No items in this category.</div>';
    updateCount();
  }
  const ICON_PATHS = {
    all: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    idli: '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/>',
    vada: '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="3"/><path d="M12 3.5v2M12 18.5v2M3.5 12h2M18.5 12h2"/>',
    roti: '<ellipse cx="12" cy="12" rx="9" ry="6"/><ellipse cx="12" cy="12" rx="4" ry="2.4"/>',
    dosa: '<path d="M3 19 20 7 18 19z"/><path d="M9 15l5-4"/>',
    rice: '<path d="M3 11h18a9 9 0 0 1-18 0z"/><path d="M8 7c0-2 2-2 2-4M13 7c0-2 2-2 2-4"/>',
    meal: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/>',
    cup: '<path d="M5 8h11v6a4 4 0 0 1-4 4H9a4 4 0 0 1-4-4z"/><path d="M16 10h2a2 2 0 0 1 0 4h-2"/>',
    dessert: '<path d="M6 12h12l-2 8H8z"/><path d="M7 12a5 5 0 0 1 10 0"/>',
    dot: '<circle cx="12" cy="12" r="4"/>',
  };
  function catIconKey(label) {
    const s = label.toLowerCase();
    if (s === 'all') return 'all';
    if (/idl/.test(s)) return 'idli';
    if (/vada/.test(s)) return 'vada';
    if (/poori|pori|roti|chapat|appam/.test(s)) return 'roti';
    if (/dosa|uttapam/.test(s)) return 'dosa';
    if (/rice|biryani|kichadi|pongal|curd|lemon|tomato|tamarind/.test(s)) return 'rice';
    if (/meal|thali/.test(s)) return 'meal';
    if (/bever|drink|coffee|tea|milk/.test(s)) return 'cup';
    if (/dessert|sweet|jamun|rasmalai/.test(s)) return 'dessert';
    return 'dot';
  }
  function tab(label, on, fn, withIcon = false) {
    const b = document.createElement('button');
    b.className = 'tab' + (on ? ' on' : '');
    if (withIcon) {
      b.insertAdjacentHTML('beforeend', '<svg viewBox="0 0 24 24" aria-hidden="true" style="width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;vertical-align:middle;margin-right:8px">' + ICON_PATHS[catIconKey(label)] + '</svg>');
    }
    b.appendChild(document.createTextNode(label));
    b.onclick = fn;
    return b;
  }
  function cartItems() { return Object.values(state.cart).filter((i) => i.qty > 0); }
  function updateCount() {
    const items = cartItems();
    const count = items.reduce((a, i) => a + i.qty, 0);
    const subtotal = items.reduce((a, i) => a + Number(i.price) * i.qty, 0);
    $('cartCount').textContent = count;
    $('fcCount').textContent = count;
    $('fcTotal').textContent = '₹' + subtotal.toFixed(2);
    $('clearCart').hidden = ![3, 4].includes(state.step) || count === 0;
  }
  // Fly a copy of the product image from its card into the floating cart, then bump the cart.
  function flyToCart(pid) {
    const card = document.querySelector('.prod[data-pid="' + pid + '"]');
    const target = $('fcBtn');
    if (!card || $('fcart').hidden) return;
    const from = (card.querySelector('img') || card).getBoundingClientRect();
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
  // Floating error notification. Tap to dismiss; hides itself after 4 seconds.
  let toastTimer = null;
  function flash(text) {
    if (!text) return;
    const t = $('toast');
    t.textContent = text; t.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { t.hidden = true; }, 4000);
  }
  $('toast').onclick = () => { $('toast').hidden = true; };
  $('fcBtn').onclick = () => {
    if (!cartItems().length) return;
    show(4);
  };
  // Empty the cart and go back to the menu.
  $('clearCart').onclick = () => {
    state.cart = {};
    updateCount();
    show(3);
  };


  // Option sheet
  function openSheet(p) {
    state.sheetProduct = p; state.sheetChoice = {}; $('sheetMsg').textContent = '';
    $('sheetTitle').textContent = p.name;
    const box = $('sheetOptions'); box.innerHTML = '';
    p.options.forEach((o) => {
      const wrap = document.createElement('div'); wrap.className = 'opt';
      const h = document.createElement('h3'); h.textContent = o.name;
      if (o.required) { const s = document.createElement('small'); s.textContent = 'Required'; h.appendChild(s); }
      wrap.appendChild(h);
      const row = document.createElement('div'); row.className = 'choices';
      o.values.forEach((v) => {
        const b = document.createElement('button'); b.className = 'choice'; b.type = 'button';
        b.dataset.option = o.id; b.dataset.value = v.id;
        b.textContent = v.label;
        if (v.price) { const s = document.createElement('span'); s.className = 'plus'; s.textContent = '+' + money(v.price); b.appendChild(s); }
        b.onclick = () => toggleChoice(o, v.id, b);
        row.appendChild(b);
      });
      wrap.appendChild(row); box.appendChild(wrap);
    });
    $('sheet').hidden = false;
  }
  function toggleChoice(o, valueId, btn) {
    const row = btn.parentElement;
    if (o.multi) {
      const list = state.sheetChoice[o.id] || [];
      const at = list.indexOf(valueId);
      if (at >= 0) list.splice(at, 1); else list.push(valueId);
      state.sheetChoice[o.id] = list;
      btn.classList.toggle('on', at < 0);
    } else {
      state.sheetChoice[o.id] = valueId;
      row.querySelectorAll('.choice').forEach((b) => b.classList.toggle('on', Number(b.dataset.value) === valueId));
    }
  }
  $('sheetCancel').onclick = () => { $('sheet').hidden = true; };
  $('sheetAdd').onclick = () => {
    const p = state.sheetProduct;
    const chosen = {}; const labels = [];
    for (const o of p.options) {
      const pick = state.sheetChoice[o.id];
      const ids = Array.isArray(pick) ? pick : (pick === undefined ? [] : [pick]);
      if (o.required && ids.length === 0) { $('sheetMsg').textContent = 'Please choose: ' + o.name; return; }
      if (ids.length === 0) continue;
      chosen[o.id] = o.multi ? ids : ids[0];
      ids.forEach((id) => { const v = o.values.find((x) => x.id === id); if (v) labels.push(o.name + ': ' + v.label); });
    }
    $('sheet').hidden = true;
    addLine(p, chosen, labels);
  };

  function addLine(p, options, labels) {
    const key = p.id + '|' + JSON.stringify(Object.keys(options).sort().map((k) => [k, options[k]]));
    const line = state.cart[key] || { key, product_id: p.id, name: p.name, price: p.price, qty: 0, options, labels };
    line.qty += 1;
    state.cart[key] = line;
    updateCount();
    flyToCart(p.id);
    $('menuMsg').textContent = '';
    if (state.step === 3) renderMenu();
  }

  // Quantity shown on a product card: total of all its cart lines (e.g. different option choices).
  function productQty(pid) {
    return cartItems().filter((i) => i.product_id === pid).reduce((a, i) => a + i.qty, 0);
  }
  // Remove one unit of a product, taking from its most recently added line.
  function removeOne(pid) {
    const keys = Object.keys(state.cart).filter((k) => state.cart[k].product_id === pid && state.cart[k].qty > 0);
    if (!keys.length) return;
    const key = keys[keys.length - 1];
    state.cart[key].qty -= 1;
    if (state.cart[key].qty <= 0) delete state.cart[key];
    updateCount();
    renderMenu();
  }
  // Whether a product is sold for the current order type.
  function availableNow(p) {
    return (state.type === 'dine_in' ? p.dine_in : p.takeaway) && p.serving_now;
  }
  // ADD button, which becomes − count + once the product is in the cart.
  function qtyControl(p) {
    if (!availableNow(p)) {
      const off = document.createElement('button'); off.className = 'btn small'; off.disabled = true;
      off.textContent = p.serving_now ? 'Not available' : (p.serving_from ? 'Serves from ' + p.serving_from : 'Not served now');
      if (!p.serving_now && p.serving_text) { off.title = 'Served: ' + p.serving_text; }
      return off;
    }
    const qty = productQty(p.id);
    if (qty === 0) {
      const btn = document.createElement('button'); btn.className = 'btn small';
      btn.textContent = p.options.length ? 'Choose' : 'ADD';
      btn.onclick = () => (p.options.length ? openSheet(p) : addLine(p, {}, []));
      return btn;
    }
    const box = document.createElement('div'); box.className = 'stepper';
    const minus = document.createElement('button'); minus.textContent = '−';
    const count = document.createElement('span'); count.textContent = qty;
    const plus = document.createElement('button'); plus.textContent = '+';
    minus.onclick = () => removeOne(p.id);
    plus.onclick = () => (p.options.length ? openSheet(p) : addLine(p, {}, []));
    box.appendChild(minus); box.appendChild(count); box.appendChild(plus);
    return box;
  }


  $('toCart').onclick = () => {
    if (!cartItems().length) { flash('Add at least one item first.'); return; }
    show(4);
  };

  // Step 4: cart
  function renderCart() {
    const box = $('cartLines'); box.innerHTML = '';
    const items = cartItems();
    if (!items.length) box.innerHTML = '<div class="msg">Your cart is empty.</div>';
    items.forEach((i) => {
      const row = document.createElement('div'); row.className = 'line';
      const info = document.createElement('div');
      const nameEl = document.createElement('div'); nameEl.textContent = i.name;
      info.appendChild(nameEl);
      if (i.labels.length) { const sub = document.createElement('div'); sub.className = 'sub'; sub.textContent = i.labels.join(' · '); info.appendChild(sub); }
      const qty = document.createElement('div'); qty.className = 'qty';
      const minus = document.createElement('button'); minus.textContent = '−';
      const count = document.createElement('span'); count.textContent = i.qty;
      const plus = document.createElement('button'); plus.textContent = '+';
      minus.onclick = () => changeQty(i.key, -1);
      plus.onclick = () => changeQty(i.key, 1);
      qty.appendChild(minus); qty.appendChild(count); qty.appendChild(plus);
      const price = document.createElement('div'); price.style.cssText = 'text-align:center;font-weight:700;font-size:20px;color:var(--accent-deep)';
      price.textContent = money(Number(i.price) * i.qty);
      const unit = document.createElement('div'); unit.style.cssText = 'font-size:14px;color:var(--muted);font-weight:400';
      unit.textContent = money(i.price) + ' each';
      price.appendChild(unit);
      row.style.cssText = 'display:grid;grid-template-columns:1fr 170px auto;align-items:center;gap:16px';
      row.appendChild(info); row.appendChild(price); row.appendChild(qty);
      box.appendChild(row);
    });
    if (items.length) {
      const total = items.reduce((a, i) => a + Number(i.price) * i.qty, 0);
      const tot = document.createElement('div');
      tot.style.cssText = 'display:grid;grid-template-columns:1fr 170px auto;align-items:center;gap:16px;border-top:2px solid var(--accent);margin-top:6px;padding-top:14px';
      const label = document.createElement('div'); label.style.cssText = 'font-weight:800;font-size:20px';
      label.textContent = 'Total (GST included)';
      const amount = document.createElement('div'); amount.style.cssText = 'font-weight:800;font-size:24px;color:var(--accent-deep);text-align:center';
      amount.textContent = money(total);
      tot.appendChild(label); tot.appendChild(amount); tot.appendChild(document.createElement('div'));
      box.appendChild(tot);
    }
    $('toPay').disabled = !items.length;
  }
  function changeQty(key, delta) {
    if (!state.cart[key]) return;
    state.cart[key].qty += delta;
    if (state.cart[key].qty <= 0) delete state.cart[key];
    updateCount(); renderCart();
  }
  $('toPay').onclick = () => show(5);

  // Step 5: payment
  async function renderPay() {
    const items = cartItems();
    const sum = items.reduce((a, i) => a + i.price * i.qty, 0);
    const packing = state.type === 'takeaway' ? items.reduce((a, i) => a + (i.packing || 0) * i.qty, 0) : 0;
    $('payType').textContent = state.type === 'dine_in' ? 'Dine-in' : 'Takeaway';
    $('waBox').hidden = false;
    $('waTitle').textContent = state.type === 'takeaway'
      ? 'Let us notify when the order is ready and get random discount coupon'
      : 'Send me a WhatsApp message when my order is ready (optional)';
    $('payCount').textContent = items.reduce((a, i) => a + i.qty, 0) + ' item(s)';
    $('payTotal').textContent = '…';
    $('payMsg').textContent = '';
    let r = await api('/kiosk/quote', orderBody());
    if (!r.ok && spinCode) {
      // A prize that cannot be applied any more is dropped; the order is priced without it.
      $('couponMsg').textContent = firstError(r.data) || 'Your surprise prize could not be applied.';
      spinCode = '';
      r = await api('/kiosk/quote', orderBody());
    }
    if (!r.ok && couponCode) {
      // A coupon that cannot be applied is dropped, and the order is priced without it.
      $('couponMsg').textContent = firstError(r.data) || 'This coupon code cannot be applied.';
      couponCode = '';
      r = await api('/kiosk/quote', orderBody());
    }
    if (!r.ok) { $('payTotal').textContent = '—'; renderFreeItems([]); flash(firstError(r.data)); return; }
    $('payTotal').textContent = r.data.total != null ? money(r.data.total) : '—';
    // Packing comes from the server quote, which includes the flat per-bill takeaway charge. Local sum is a fallback.
    const pk = r.data.packing != null ? Number(r.data.packing) : packing;
    $('payPacking').textContent = pk > 0 ? money(pk) : '—';
    const d = Number(r.data.discount || 0);
    $('payDiscountLine').hidden = !(d > 0);
    const applied = r.data.applied;
    if (applied && applied.source === 'award') {
      // Eligible for the frequent-customer coupon: fill the coupon box unless the customer typed their own code.
      awardCode = applied.code;
      if (!couponCode) $('couponCode').value = awardCode;
      $('couponMsg').textContent = 'Coupon available: ' + awardCode + ' has been applied to your order.';
    } else if (awardCode && !(applied && applied.code === awardCode)) {
      if ($('couponCode').value.trim() === awardCode) $('couponCode').value = '';
      awardCode = '';
    }
    if (d > 0) {
      const label = applied && applied.source === 'award' ? 'Frequent customer award'
        : (applied && String(applied.source).startsWith('spin') ? 'Surprise prize: ' + applied.name : 'Coupon ' + (applied ? applied.code : ''));
      $('payDiscountNote').textContent = label;
      $('payDiscount').textContent = '− ' + money(d);
      if (couponCode && applied && applied.code === couponCode) $('couponMsg').textContent = 'Coupon applied.';
    }

    showAwardHint(r.data.award_hint);
    showSpinBox(r.data.spin_eligible);
    renderFreeItems(r.data.free_items || []);
    if (applied && applied.source === 'spin_item') {
      $('couponMsg').textContent = 'Free item added to your bill: ' + applied.name + '.';
    } else if (applied && String(applied.source).startsWith('spin')) {
      $('couponMsg').textContent = 'Surprise prize applied: ' + applied.name + '.';
    }
    if (upiQr && r.data.total != null && paymentReady) showQr(Number(r.data.total));
  }

  // Free surprise-wheel items: shown on the bill as their own ₹0 lines, marked as part of the spin wheel.
  function renderFreeItems(items) {
    const box = $('payFree');
    box.innerHTML = '';
    items.forEach((it) => {
      const row = document.createElement('div');
      row.className = 'line';
      const left = document.createElement('span');
      left.textContent = it.name + ' (Part of spin wheel: ' + it.prize + ')';
      const right = document.createElement('strong');
      right.textContent = money(0);
      row.appendChild(left);
      row.appendChild(right);
      box.appendChild(row);
    });
  }

  // Gracious nudge when the bill is below the surprise-discount minimum. The amount follows the live bill.
  // Shown again only when the amount needed changes, so it does not reappear on every re-price.
  let hintKey = '';
  function showAwardHint(h) {
    if (!h) { hintKey = ''; $('hintModal').hidden = true; return; }
    $('hintAmount').textContent = money(h.needed);
    $('hintMin').textContent = money(h.min_bill);
    if (hintKey === String(h.needed)) return;
    hintKey = String(h.needed);
    $('hintModal').hidden = false;
  }
  $('hintLater').onclick = () => { $('hintModal').hidden = true; };
  $('hintAdd').onclick = () => { $('hintModal').hidden = true; show(3); };

  // Surprise wheel: one spin per order. The server decides the prize and issues the voucher or free-item reward;
  // the wheel only animates to the decided segment. Segment order must match KioskSpinWheel::PRIZES.
  const SPIN_SEGMENTS = ['20% OFF', 'FREE Beverage', 'FREE Dessert', 'FREE Mini Breakfast'];
  const SPIN_COLORS = ['#F59E0B', '#10B981', '#3B82F6', '#EC4899'];
  let spinCode = '';
  let spinDone = false;
  const newSpinSession = () => (window.crypto && crypto.randomUUID)
    ? crypto.randomUUID()
    : Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2);
  let spinSession = newSpinSession();
  (function buildWheel() {
    const w = $('spinWheel');
    // Segment colours with a thin ivory divider between slices.
    w.style.background = 'conic-gradient(' + SPIN_COLORS.map((c, i) =>
      c + ' ' + (i * 90) + 'deg ' + (i * 90 + 88) + 'deg, #fff8e7 ' + (i * 90 + 88) + 'deg ' + ((i + 1) * 90) + 'deg').join(',') + ')';
    SPIN_SEGMENTS.forEach((text, i) => {
      const holder = document.createElement('div');
      holder.className = 'wl';
      holder.style.transform = 'rotate(' + (i * 90 + 45) + 'deg)';
      const label = document.createElement('span');
      label.textContent = text;
      holder.appendChild(label);
      w.appendChild(holder);
    });
  })();
  let spinPrompted = false;
  function openSpinModal() {
    $('spinModal').hidden = false;
    $('spinMsg').textContent = 'Tap Spin to try your luck!';
    $('spinGo').hidden = false;
    $('spinGo').disabled = false;
    $('spinDone').hidden = true;
    $('spinLater').hidden = false;
  }
  function showSpinBox(eligible) {
    const open = !!(eligible && !spinDone && !spinCode);
    $('spinBox').hidden = !open;
    // The wheel pops up once per order when the bill qualifies; the inline button reopens it.
    if (open && !spinPrompted && $('spinModal').hidden && $('hintModal').hidden) {
      spinPrompted = true;
      openSpinModal();
    }
  }
  $('spinOpen').onclick = openSpinModal;
  $('spinLater').onclick = () => { $('spinModal').hidden = true; };
  $('spinGo').onclick = async () => {
    $('spinGo').disabled = true;
    $('spinLater').hidden = true;
    $('spinMsg').textContent = 'Spinning…';
    const r = await api('/kiosk/spin', Object.assign(orderBody(), { spin_session: spinSession }));
    if (!r.ok) {
      $('spinMsg').textContent = firstError(r.data) || 'The wheel is not available right now.';
      $('spinGo').hidden = true;
      $('spinDone').hidden = false;
      $('spinDone').textContent = 'Close';
      return;
    }
    spinDone = true;
    const turns = 360 * 6;
    $('spinWheel').style.transform = 'rotate(' + (turns + (360 - (r.data.index * 90 + 45))) + 'deg)';
    setTimeout(() => {
      spinCode = r.data.code;
      $('spinMsg').textContent = 'You won: ' + r.data.label + '!';
      $('spinGo').hidden = true;
      $('spinDone').hidden = false;
      $('spinDone').textContent = 'Continue';
      $('spinBox').hidden = true;
      renderPay();
    }, 4200);
  };
  $('spinDone').onclick = () => { $('spinModal').hidden = true; };

  // Dynamic QR for this order's amount, built from the UPI ID in Settings. Staff confirm with the customer's UTR.
  function showQr(amount) {
    const link = 'upi://pay?pa=' + encodeURIComponent(upiId) + '&pn=' + encodeURIComponent(payeeName)
      + '&am=' + amount.toFixed(2) + '&cu=INR&tn=' + encodeURIComponent('Kiosk order');
    const qr = qrcode(0, 'M');
    qr.addData(link);
    qr.make();
    $('qrCode').innerHTML = qr.createSvgTag({ cellSize: 5, margin: 2 });
    $('qrPayee').textContent = payeeName;
    $('qrId').textContent = '(' + upiId + ')';
    $('utr').value = '';
    $('qrBox').hidden = false;
    $('payBtn').textContent = 'Payment received, place order';
  }
  // Coupon typed by the customer; cleared when it cannot be applied or after an order.
  let couponCode = '';
  // Coupon issued by the kiosk for this customer (frequent-customer award), filled in automatically.
  let awardCode = '';
  $('couponApply').onclick = () => {
    couponCode = $('couponCode').value.trim();
    $('couponMsg').textContent = '';
    renderPay();
  };
  // Re-price when the WhatsApp number is complete, since it can unlock the frequent-customer award.
  $('waNumber').addEventListener('input', () => {
    const n = $('waNumber').value.length;
    if (n === 10 || n === 0) renderPay();
    lookupCustomer();
  });
  // Shows "Welcome back" with a masked name once a full 10-digit number matches an existing customer.
  // The phone number and full name are never returned to the kiosk.
  let lookupSeq = 0;
  async function lookupCustomer() {
    const seq = ++lookupSeq;
    const value = $('waNumber').value;
    const box = $('waWelcome');
    if (value.length !== 10) { box.hidden = true; box.textContent = ''; return; }
    const r = await api('/kiosk/customer-lookup?whatsapp=' + encodeURIComponent(value));
    if (seq !== lookupSeq || $('waNumber').value !== value) return;
    if (r.ok && r.data.found) {
      box.textContent = 'Welcome back, ' + r.data.name + '!';
      box.hidden = false;
    } else {
      box.hidden = true;
      box.textContent = '';
    }
  }
  function orderBody() {
    const body = {
      menu_id: state.menuId,
      type: state.type,
      items: cartItems().map((i) => ({ product_id: i.product_id, qty: i.qty, options: i.options })),
    };
    const wa = $('waNumber').value.trim();
    if (wa) body.whatsapp = wa;
    if (couponCode) body.voucher_code = couponCode;
    if (spinCode) body.spin_code = spinCode;
    return body;
  }
  $('payBtn').onclick = async () => {
    if (!paymentReady) return;
    const body = orderBody();
    if (upiQr) {
      body.utr = $('utr').value.replace(/[^A-Za-z0-9]/g, '');
      if (body.utr.length < 6) { flash("Enter the UPI transaction ID (UTR) from the customer's app."); return; }
    }
    $('payBtn').disabled = true; $('payMsg').textContent = '';
    $('payProgress').hidden = false;
    let r;
    try {
      r = await api('/kiosk/order', body);
    } finally {
      $('payProgress').hidden = true;
      $('payBtn').disabled = false;
    }
    if (!r.ok) { flash(firstError(r.data)); return; }
    state.orderNo = r.data.order_number;
    state.cart = {};
    $('waNumber').value = '';
    $('waWelcome').hidden = true;
    couponCode = '';
    awardCode = '';
    $('couponCode').value = '';
    $('orderNo').textContent = state.orderNo;
    renderAward(r.data.award);
    renderReceipt(r.data.receipt);
    setReceiptPdf(r.data.receipt_pdf);
    show(6);
  };

  // Frequent-customer award on the final screen, with a golden glow. Text only, no markup from the server.
  function renderAward(award) {
    const box = $('awardBox');
    if (!award || !award.code) { box.hidden = true; $('awardText').textContent = ''; return; }
    const saved = Number(award.discount || 0);
    $('awardText').textContent = (saved > 0
      ? 'You saved ₹' + saved.toFixed(2) + ' on this order with your coupon '
      : 'Your coupon ') + award.code + '.';
    box.hidden = false;
  }

  // 80 mm receipt. Built with textContent only, so product names cannot inject markup.
  // Receipt PDF rendered with the template chosen in Kiosk settings. It prints from a hidden frame; the button reprints it.
  let receiptPdf = null;
  function setReceiptPdf(b64) {
    receiptPdf = b64 || null;
    $('printReceipt').hidden = !receiptPdf;
    if (receiptPdf) printReceiptPdf();
  }
  function printReceiptPdf() {
    if (!receiptPdf) return;
    const bytes = Uint8Array.from(atob(receiptPdf), (c) => c.charCodeAt(0));
    const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;width:0;height:0;border:0;visibility:hidden';
    frame.onload = () => {
      try { frame.contentWindow.focus(); frame.contentWindow.print(); } catch (e) { window.open(url, '_blank'); }
    };
    frame.src = url;
    document.body.appendChild(frame);
  }
  $('printReceipt').addEventListener('click', printReceiptPdf);

  function renderReceipt(rc) {
    const box = $('receipt');
    box.replaceChildren();
    if (!rc || !rc.lines) { box.hidden = true; return; }
    const cur = rc.currency === 'INR' ? '₹' : (rc.currency + ' ');
    const money = (v) => cur + Number(v).toFixed(2);
    const el = (cls, text) => { const d = document.createElement('div'); if (cls) d.className = cls; d.textContent = text; return d; };
    const row = (l, r2, cls) => { const d = document.createElement('div'); d.className = 'row ' + (cls || ''); d.append(el('', l), el('', r2)); return d; };
    const hr = () => el('hr', '');
    box.append(el('c b big', rc.branch));
    if (rc.legal_name) box.append(el('c', rc.legal_name));
    if (rc.address) box.append(el('c', rc.address));
    if (rc.phone) box.append(el('c', 'Ph: ' + rc.phone));
    if (rc.vat_tin) box.append(el('c', 'GSTIN/TIN: ' + rc.vat_tin));
    box.append(hr());
    box.append(row('Order #', rc.order_no, 'b'));
    box.append(row('Type', rc.type));
    box.append(row('Date', rc.date));
    box.append(hr());
    box.append(row('Item', 'Qty  Amount', 'b'));
    rc.lines.forEach((l) => {
      box.append(el('', l.name));
      box.append(row('  ' + l.qty + ' x ' + money(l.unit), money(l.amount)));
    });
    box.append(hr());
    box.append(row('Items subtotal', money(rc.items_subtotal)));
    rc.charges.forEach((c) => box.append(row(c.name, money(c.amount))));
    (rc.discounts || []).forEach((d) => box.append(row(d.name, '-' + money(d.amount), 'b')));
    rc.taxes.forEach((t) => box.append(row(t.name, money(t.amount))));
    box.append(hr());
    box.append(row('TOTAL', money(rc.total), 'big'));
    box.append(hr());
    rc.payments.forEach((p) => box.append(row('Paid ' + p.method + (p.reference ? ' ' + p.reference : ''), money(p.amount))));
    box.append(hr());
    box.append(el('c', rc.footer));
    box.hidden = false;
  }

  // Step 6
  $('newOrder').onclick = () => { hintKey = ''; $('hintModal').hidden = true; spinCode = ''; spinDone = false; spinPrompted = false; spinSession = newSpinSession(); $('spinBox').hidden = true; $('spinModal').hidden = true; state.type = null; state.cart = {}; state.menuId = state.menus[0]?.id ?? null; state.catId = null; updateCount(); show(2); };

  // Boot
  buildPad(); drawDots();
  (async () => {
    if (state.unlocked) { await loadMenu(); show(2); } else { show(1); }
  })();
})();
</script>
<script>
(function () {
  var el = document.getElementById('kioskClock');
  if (!el) return;
  function tick() {
    var now = new Date();
    el.textContent = now.toLocaleTimeString('en-IN', { timeZone: 'Asia/Kolkata', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
  }
  tick();
  setInterval(tick, 1000);
})();
</script>
</body>
</html>
