<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($page_title) ?></title>
  <style>
    :root{--bg:#0b0d12;--surface:rgba(22,26,36,.78);--surface-hover:rgba(30,36,50,.92);--border:rgba(224,179,84,.22);--gold:#e0b354;--gold-glow:rgba(224,179,84,.45);--cyan:#5ce1e6;--text:#eef1f6;--muted:#98a2b3;--danger:#f06a6a;--ok:#4ade80;}
    *{box-sizing:border-box;} body{margin:0;font-family:'Inter',system-ui,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;overflow-x:hidden;}
    .aura-bg{position:fixed;inset:0;z-index:-1;background:radial-gradient(600px circle at 15% 10%,rgba(224,179,84,.14),transparent 55%),radial-gradient(500px circle at 85% 20%,rgba(92,225,230,.08),transparent 55%),radial-gradient(700px circle at 50% 95%,rgba(224,179,84,.09),transparent 60%);animation:auraDrift 16s ease-in-out infinite alternate;}
    @keyframes auraDrift{0%{transform:scale(1) translateY(0);opacity:.9}100%{transform:scale(1.06) translateY(-12px);opacity:1}}
    .topbar{position:sticky;top:0;z-index:30;display:flex;justify-content:space-between;align-items:center;padding:.85rem 1.5rem;background:rgba(11,13,18,.82);backdrop-filter:blur(14px);border-bottom:1px solid var(--border);}
    .brand{display:flex;align-items:center;gap:.65rem;font-weight:700;color:var(--gold);}
    .live-dot{width:9px;height:9px;border-radius:50%;background:var(--ok);box-shadow:0 0 10px var(--ok);animation:pulseDot 2s ease-in-out infinite;}
    @keyframes pulseDot{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.45;transform:scale(.8)}}
    .topbar-right{display:flex;align-items:center;gap:.85rem;}
    .karma-pill{display:inline-flex;align-items:center;gap:.45rem;padding:.38rem .85rem;border-radius:999px;background:rgba(224,179,84,.14);border:1px solid var(--border);color:var(--gold);font-weight:600;font-size:.9rem;}
    .nav-link{color:var(--muted);text-decoration:none;font-size:.86rem;padding:.35rem .7rem;border-radius:8px;border:1px solid transparent;}
    .nav-link:hover{color:var(--text);border-color:var(--border);}
    .container{max-width:1180px;margin:0 auto;padding:1.5rem 1.25rem 3rem;}
    .hero{position:relative;border-radius:18px;overflow:hidden;border:1px solid var(--border);min-height:290px;display:flex;align-items:flex-end;background:#141821;box-shadow:0 20px 50px rgba(0,0,0,.45);}
    .hero img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;filter:brightness(.68) saturate(1.1);transition:transform .8s ease;}
    .hero:hover img{transform:scale(1.03);}
    .hero-overlay{position:relative;z-index:2;width:100%;padding:2rem;background:linear-gradient(to top,rgba(11,13,18,.95) 10%,rgba(11,13,18,.45) 65%,transparent 100%);}
    .hero h1{margin:0 0 .4rem;font-size:clamp(1.7rem,3.5vw,2.6rem);color:#fff;}
    .hero p{margin:0;max-width:760px;color:#d0d5dd;line-height:1.55;font-size:.96rem;}
    .hero-badges{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1rem;}
    .badge{font-size:.78rem;padding:.25rem .65rem;border-radius:999px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14);color:var(--text);text-decoration:none;}
    .grid-main{display:grid;grid-template-columns:2.2fr 1fr;gap:1.25rem;margin-top:1.5rem;}
    .tiles-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:1rem;}
    .tile{position:relative;background:var(--surface);backdrop-filter:blur(12px);border:1px solid var(--border);border-radius:16px;padding:1.15rem;display:flex;flex-direction:column;justify-content:space-between;gap:.9rem;transition:.22s ease;overflow:hidden;}
    .tile:hover{transform:translateY(-3px);background:var(--surface-hover);border-color:rgba(224,179,84,.55);}
    .tile.active{border-color:var(--gold);box-shadow:0 0 24px var(--gold-glow),inset 0 0 18px rgba(224,179,84,.12);}
    .tile-head{display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;}
    .tile-icon{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;font-size:1.35rem;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);}
    .tile.active .tile-icon{background:rgba(224,179,84,.22);border-color:var(--gold);animation:iconGlow 2.2s ease-in-out infinite;}
    @keyframes iconGlow{0%,100%{box-shadow:0 0 0 0 rgba(224,179,84,.45)}50%{box-shadow:0 0 14px 4px rgba(224,179,84,.25)}}
    .cost-chip{font-size:.78rem;font-weight:700;color:var(--gold);background:rgba(224,179,84,.14);padding:.2rem .55rem;border-radius:999px;}
    .tile h3{margin:0;font-size:1.02rem;} .tile-meta{font-size:.78rem;color:var(--muted);}
    .tile-timer{font-family:ui-monospace,monospace;font-size:.85rem;color:var(--ok);min-height:1.1em;}
    .eq-bars{display:inline-flex;align-items:flex-end;gap:2px;height:14px;}
    .eq-bars span{width:3px;background:var(--cyan);border-radius:2px;animation:eq .9s ease-in-out infinite;}
    .eq-bars span:nth-child(2){animation-delay:.2s;} .eq-bars span:nth-child(3){animation-delay:.4s;}
    @keyframes eq{0%,100%{height:4px}50%{height:14px}}
    .btn-invoke{width:100%;padding:.58rem .85rem;border:0;border-radius:10px;background:linear-gradient(135deg,#e0b354,#c9942f);color:#0b0d12;font-weight:700;font-size:.88rem;cursor:pointer;}
    .mantra-input{width:100%;padding:.45rem .65rem;border-radius:8px;border:1px solid var(--border);background:rgba(0,0,0,.35);color:var(--text);font-size:.84rem;}
    .panel{background:var(--surface);backdrop-filter:blur(12px);border:1px solid var(--border);border-radius:16px;padding:1.15rem;height:fit-content;}
    .panel h2{margin:0 0 .85rem;font-size:1rem;color:var(--gold);}
    .feed-item{display:flex;justify-content:space-between;gap:.5rem;padding:.6rem 0;border-top:1px solid rgba(255,255,255,.07);font-size:.84rem;}
    .feed-item:first-of-type{border-top:none;} .delta-pos{color:var(--ok);font-weight:700;} .delta-neg{color:var(--gold);font-weight:700;}
    #toast{position:fixed;bottom:1.5rem;right:1.5rem;z-index:50;padding:.75rem 1.15rem;border-radius:12px;background:rgba(22,26,36,.96);border:1px solid var(--gold);color:var(--text);opacity:0;transform:translateY(16px);pointer-events:none;transition:.25s ease;}
    #toast.show{opacity:1;transform:translateY(0);}
    @media (max-width:860px){.grid-main{grid-template-columns:1fr;}}
  </style>
</head>
<body>
  <div class="aura-bg"></div>
  <header class="topbar">
    <div class="brand"><span class="live-dot"></span><span><?= htmlspecialchars($temple['god_name']) ?></span></div>
    <div class="topbar-right">
      <span class="karma-pill">✦ <span id="karmaBalance"><?= (int)$user_karma ?></span> Karma</span>
      <a class="nav-link" href="../temple_admin.php?god=<?= urlencode($temple['god_slug']) ?>">Temple Admin</a>
    </div>
  </header>
  <main class="container"><?= $content_html ?></main>
  <div id="toast"></div>
</body>
</html>
