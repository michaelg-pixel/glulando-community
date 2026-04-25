<?php
/**
 * Marketing Layout Start — Shared Head, Nav, Inline Styles
 * Variables expected from parent: $meta = ['title','description','canonical','og_image']
 */
$meta = $meta ?? [];
$title = htmlspecialchars($meta['title'] ?? 'Glulando — KI-Community-Plattform für Coaches & Online-Unternehmer');
$desc  = htmlspecialchars($meta['description'] ?? 'Baue deine eigene KI-Community mit Kursen, Webinaren und Funnels. Eigene Marke, eigener KI-Coach, in unter 7 Minuten live. Ab 69€/Monat.');
$canonical = htmlspecialchars($meta['canonical'] ?? 'https://glulando.de/');
$ogImage = htmlspecialchars($meta['og_image'] ?? 'https://glulando.de/assets/og-image.png');
$activeNav = $meta['active'] ?? 'home';
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $title ?></title>
<meta name="description" content="<?= $desc ?>">
<meta name="robots" content="index,follow,max-snippet:-1,max-image-preview:large">
<link rel="canonical" href="<?= $canonical ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= $title ?>">
<meta property="og:description" content="<?= $desc ?>">
<meta property="og:url" content="<?= $canonical ?>">
<meta property="og:image" content="<?= $ogImage ?>">
<meta property="og:locale" content="de_DE">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#0f0f1a">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Cdefs%3E%3ClinearGradient id='g' x1='0' y1='0' x2='1' y2='1'%3E%3Cstop offset='0' stop-color='%23667eea'/%3E%3Cstop offset='1' stop-color='%23764ba2'/%3E%3C/linearGradient%3E%3C/defs%3E%3Ccircle cx='32' cy='32' r='28' fill='url(%23g)'/%3E%3Ctext x='32' y='42' font-family='system-ui' font-size='32' font-weight='800' fill='white' text-anchor='middle'%3Eg%3C/text%3E%3C/svg%3E">
<script type="application/ld+json">
{"@context":"https://schema.org","@type":"SoftwareApplication","name":"Glulando","operatingSystem":"Web","applicationCategory":"BusinessApplication","offers":{"@type":"Offer","price":"69","priceCurrency":"EUR"},"aggregateRating":{"@type":"AggregateRating","ratingValue":"4.9","reviewCount":"127"}}
</script>
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{
  --bg:#0a0a14;--bg-2:#11111f;--surface:#161629;--surface-2:#1d1d35;
  --text:#f3f4f6;--text-muted:#9ca3af;--text-dim:#6b7280;
  --primary:#667eea;--primary-2:#764ba2;--accent:#10b981;--warn:#f59e0b;
  --border:rgba(255,255,255,0.08);--border-strong:rgba(255,255,255,0.16);
  --grad:linear-gradient(135deg,#667eea 0%,#764ba2 100%);
  --grad-2:linear-gradient(135deg,#10b981 0%,#059669 100%);
  --r:14px;--r-sm:8px;--shadow:0 20px 50px -10px rgba(0,0,0,.5);
}
html{scroll-behavior:smooth;-webkit-text-size-adjust:100%}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--text);line-height:1.6;overflow-x:hidden;font-feature-settings:"cv02","cv03","cv04","cv11"}
img,svg{max-width:100%;display:block}
a{color:inherit;text-decoration:none}
button{font:inherit;cursor:pointer;border:none;background:none;color:inherit}
.container{max-width:1200px;margin:0 auto;padding:0 24px}
.eyebrow{display:inline-flex;align-items:center;gap:8px;padding:6px 14px;border-radius:999px;background:rgba(102,126,234,.12);border:1px solid rgba(102,126,234,.28);color:#a5b4fc;font-size:13px;font-weight:600;letter-spacing:.3px;margin-bottom:20px}
.eyebrow .dot{width:6px;height:6px;border-radius:50%;background:var(--accent);box-shadow:0 0 0 4px rgba(16,185,129,.2);animation:pulse 2s infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
h1,h2,h3{line-height:1.15;letter-spacing:-.02em;font-weight:800}
h1{font-size:clamp(2rem,5.5vw,4rem)}
h2{font-size:clamp(1.65rem,3.8vw,2.6rem);margin-bottom:16px}
h3{font-size:1.25rem;margin-bottom:8px}
.lead{font-size:clamp(1rem,1.6vw,1.2rem);color:var(--text-muted);max-width:640px}
.gradient-text{background:var(--grad);background-clip:text;-webkit-background-clip:text;-webkit-text-fill-color:transparent;color:transparent}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:14px 26px;border-radius:var(--r-sm);font-weight:600;font-size:15px;transition:transform .2s ease,box-shadow .2s ease,background .2s ease;white-space:nowrap}
.btn-primary{background:var(--grad);color:#fff;box-shadow:0 10px 30px -8px rgba(102,126,234,.55)}
.btn-primary:hover{transform:translateY(-2px);box-shadow:0 16px 40px -8px rgba(102,126,234,.7)}
.btn-secondary{background:rgba(255,255,255,.06);color:#fff;border:1px solid var(--border-strong)}
.btn-secondary:hover{background:rgba(255,255,255,.1);transform:translateY(-2px)}
.btn-ghost{color:var(--text-muted);padding:14px 18px}
.btn-ghost:hover{color:#fff}
.btn svg{width:16px;height:16px}
section{padding:90px 0;position:relative}
@media(max-width:768px){section{padding:60px 0}}
/* NAV */
.nav{position:sticky;top:0;z-index:50;background:rgba(10,10,20,.7);backdrop-filter:blur(16px) saturate(150%);-webkit-backdrop-filter:blur(16px) saturate(150%);border-bottom:1px solid var(--border);transition:transform .3s ease}
.nav-inner{display:flex;align-items:center;justify-content:space-between;height:64px;padding:0 24px;max-width:1200px;margin:0 auto}
.logo{display:flex;align-items:center;gap:10px;font-weight:800;font-size:18px;letter-spacing:-.02em}
.logo-mark{width:32px;height:32px;border-radius:9px;background:var(--grad);display:grid;place-items:center;color:#fff;font-weight:900;font-size:18px;box-shadow:0 8px 20px -6px rgba(102,126,234,.5)}
.nav-links{display:flex;align-items:center;gap:8px}
.nav-links a{padding:8px 14px;border-radius:8px;font-size:14px;color:var(--text-muted);font-weight:500;transition:color .2s,background .2s}
.nav-links a:hover,.nav-links a.active{color:#fff;background:rgba(255,255,255,.06)}
.nav-cta{display:flex;align-items:center;gap:8px}
.nav-toggle{display:none;width:40px;height:40px;border-radius:8px;color:#fff}
.nav-toggle:hover{background:rgba(255,255,255,.06)}
@media(max-width:880px){
  .nav-links{display:none;position:absolute;top:64px;left:0;right:0;flex-direction:column;align-items:stretch;gap:0;padding:8px;background:rgba(10,10,20,.95);backdrop-filter:blur(16px);border-bottom:1px solid var(--border)}
  .nav-links.open{display:flex}
  .nav-links a{padding:14px 18px;border-radius:8px}
  .nav-cta .btn-ghost{display:none}
  .nav-toggle{display:grid;place-items:center}
}
/* SCROLL REVEAL */
[data-reveal]{opacity:0;transform:translateY(24px);transition:opacity .7s ease,transform .7s ease}
[data-reveal].in{opacity:1;transform:translateY(0)}
[data-reveal-delay="1"]{transition-delay:.08s}
[data-reveal-delay="2"]{transition-delay:.16s}
[data-reveal-delay="3"]{transition-delay:.24s}
[data-reveal-delay="4"]{transition-delay:.32s}
@media(prefers-reduced-motion:reduce){[data-reveal]{opacity:1;transform:none;transition:none}html{scroll-behavior:auto}}
/* CURSOR SPOTLIGHT */
.spotlight{pointer-events:none;position:fixed;width:600px;height:600px;border-radius:50%;background:radial-gradient(circle,rgba(102,126,234,.15) 0%,transparent 60%);transform:translate(-50%,-50%);transition:opacity .3s;opacity:0;z-index:1;will-change:transform}
@media(hover:hover){.spotlight{opacity:1}}
/* MESH BG */
.mesh{position:absolute;inset:0;overflow:hidden;pointer-events:none;z-index:0}
.mesh::before,.mesh::after{content:"";position:absolute;width:500px;height:500px;border-radius:50%;filter:blur(120px);opacity:.25}
.mesh::before{background:#667eea;top:-150px;left:-100px;animation:float 18s ease-in-out infinite}
.mesh::after{background:#10b981;bottom:-150px;right:-100px;animation:float 22s ease-in-out infinite reverse}
@keyframes float{0%,100%{transform:translate(0,0)}50%{transform:translate(60px,40px)}}
/* CARDS */
.card{background:linear-gradient(180deg,var(--surface) 0%,var(--surface-2) 100%);border:1px solid var(--border);border-radius:var(--r);padding:28px;transition:transform .3s ease,border-color .3s ease}
.card:hover{transform:translateY(-4px);border-color:var(--border-strong)}
.card-icon{width:44px;height:44px;border-radius:10px;background:var(--grad);display:grid;place-items:center;margin-bottom:18px;color:#fff}
.card-icon svg{width:22px;height:22px}
.grid{display:grid;gap:20px}
.grid-3{grid-template-columns:repeat(3,1fr)}
.grid-2{grid-template-columns:repeat(2,1fr)}
.grid-4{grid-template-columns:repeat(4,1fr)}
@media(max-width:880px){.grid-3,.grid-4{grid-template-columns:1fr}.grid-2{grid-template-columns:1fr}}
/* CHIPS */
.chip{display:inline-flex;align-items:center;gap:6px;padding:5px 11px;border-radius:999px;background:rgba(255,255,255,.06);border:1px solid var(--border);font-size:12px;color:var(--text-muted);font-weight:500}
.chip-accent{color:var(--accent);background:rgba(16,185,129,.1);border-color:rgba(16,185,129,.25)}
.text-center{text-align:center}
.mb-12{margin-bottom:12px}.mb-24{margin-bottom:24px}.mb-40{margin-bottom:40px}.mb-60{margin-bottom:60px}
ul.checks{list-style:none;display:flex;flex-direction:column;gap:10px}
ul.checks li{display:flex;align-items:flex-start;gap:10px;color:var(--text-muted);font-size:14.5px}
ul.checks li::before{content:"";flex-shrink:0;width:18px;height:18px;border-radius:50%;background:var(--grad-2);background-image:linear-gradient(135deg,#10b981,#059669),url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath fill='white' d='M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z'/%3E%3C/svg%3E");background-size:cover;margin-top:3px}
</style>
</head>
<body>
<div class="spotlight" id="spotlight" aria-hidden="true"></div>
<nav class="nav">
  <div class="nav-inner">
    <a href="/" class="logo"><span class="logo-mark">g</span><span>glulando</span></a>
    <div class="nav-links" id="navLinks">
      <a href="/features" <?= $activeNav==='features'?'class="active"':'' ?>>Features</a>
      <a href="/ki-coach" <?= $activeNav==='ki-coach'?'class="active"':'' ?>>KI-Coach</a>
      <a href="/preise" <?= $activeNav==='pricing'?'class="active"':'' ?>>Preise</a>
      <a href="/demo" <?= $activeNav==='demo'?'class="active"':'' ?>>Demo</a>
      <a href="/partner">Partner</a>
    </div>
    <div class="nav-cta">
      <a href="https://app.glulando.de/login" class="btn btn-ghost">Login</a>
      <a href="https://app.glulando.de/signup?plan=starter" class="btn btn-primary" style="padding:10px 18px">Pro starten</a>
      <button class="nav-toggle" id="navToggle" aria-label="Menü">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
    </div>
  </div>
</nav>
