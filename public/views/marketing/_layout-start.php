<?php
/**
 * Marketing Layout Start v2.0 — Light Theme + Gold Accent + Mega Menu
 * Variables expected from parent: $meta = ['title','description','canonical','og_image','active']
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
<meta name="theme-color" content="#ffffff">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%23e8c97a'/%3E%3Ctext x='32' y='44' font-family='system-ui' font-size='34' font-weight='900' fill='%230f0f0f' text-anchor='middle'%3Eg%3C/text%3E%3C/svg%3E">
<script type="application/ld+json">{"@context":"https://schema.org","@type":"SoftwareApplication","name":"Glulando","operatingSystem":"Web","applicationCategory":"BusinessApplication","offers":{"@type":"Offer","price":"69","priceCurrency":"EUR"},"aggregateRating":{"@type":"AggregateRating","ratingValue":"4.9","reviewCount":"127"}}</script>
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{
  --bg:#ffffff;--bg-2:#fafaf7;--surface:#f7f5f0;--surface-2:#fdfcf9;
  --ink:#0f0f0f;--ink-2:#1a1a1a;--mute:#666;--dim:#999;
  --gold:#e8c97a;--gold-2:#d4b766;--gold-bg:#fdf8ec;--gold-bg-strong:#f9eecf;
  --accent:#1a8c63;--warn:#c87a1a;
  --border:#ececea;--border-2:#dad8d2;--border-strong:#bfbcb2;
  --r:14px;--r-sm:8px;--shadow:0 12px 40px -12px rgba(15,15,15,.08);--shadow-strong:0 24px 60px -16px rgba(15,15,15,.18);
}
html{scroll-behavior:smooth;-webkit-text-size-adjust:100%}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--ink);line-height:1.6;overflow-x:hidden;font-feature-settings:"cv02","cv03","cv04","cv11"}
img,svg{max-width:100%;display:block}
a{color:inherit;text-decoration:none}
button{font:inherit;cursor:pointer;border:none;background:none;color:inherit}
.container{max-width:1200px;margin:0 auto;padding:0 24px}
.eyebrow{display:inline-flex;align-items:center;gap:8px;padding:6px 14px;border-radius:999px;background:var(--gold-bg);border:1px solid var(--gold);color:#8a6a1f;font-size:13px;font-weight:600;letter-spacing:.3px;margin-bottom:20px}
.eyebrow .dot{width:6px;height:6px;border-radius:50%;background:var(--gold);box-shadow:0 0 0 4px rgba(232,201,122,.3);animation:pulse 2s infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.5}}
h1,h2,h3{line-height:1.15;letter-spacing:-.02em;font-weight:800;color:var(--ink)}
h1{font-size:clamp(2rem,5.5vw,4rem)}
h2{font-size:clamp(1.65rem,3.8vw,2.6rem);margin-bottom:16px}
h3{font-size:1.25rem;margin-bottom:8px}
.lead{font-size:clamp(1rem,1.6vw,1.2rem);color:var(--mute);max-width:640px}
.gold-text{color:#a48530}
.gold-grad{background:linear-gradient(135deg,#b88a30,#e8c97a);background-clip:text;-webkit-background-clip:text;-webkit-text-fill-color:transparent;color:transparent}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:14px 26px;border-radius:var(--r-sm);font-weight:700;font-size:15px;transition:transform .2s,box-shadow .2s,background .2s,opacity .2s;white-space:nowrap;letter-spacing:.2px}
.btn-primary{background:var(--gold);color:var(--ink);box-shadow:0 8px 24px -8px rgba(232,201,122,.6)}
.btn-primary:hover{transform:translateY(-2px);box-shadow:0 14px 36px -8px rgba(232,201,122,.8);background:var(--gold-2)}
.btn-secondary{background:var(--bg);color:var(--ink);border:1.5px solid var(--ink)}
.btn-secondary:hover{background:var(--ink);color:var(--bg);transform:translateY(-2px)}
.btn-soft{background:var(--gold-bg);color:#8a6a1f;border:1px solid var(--gold)}
.btn-soft:hover{background:var(--gold-bg-strong)}
.btn-ghost{color:var(--mute);padding:14px 18px}
.btn-ghost:hover{color:var(--ink)}
.btn svg{width:16px;height:16px}
section{padding:90px 0;position:relative}
@media(max-width:768px){section{padding:60px 0}}
/* NAV */
.nav{position:sticky;top:0;z-index:50;background:rgba(255,255,255,.85);backdrop-filter:blur(16px) saturate(180%);-webkit-backdrop-filter:blur(16px) saturate(180%);border-bottom:1px solid var(--border);transition:transform .3s ease,box-shadow .2s}
.nav.scrolled{box-shadow:0 4px 20px -8px rgba(15,15,15,.08)}
.nav-inner{display:flex;align-items:center;justify-content:space-between;height:68px;padding:0 24px;max-width:1200px;margin:0 auto}
.logo{display:flex;align-items:center;gap:10px;font-weight:800;font-size:18px;letter-spacing:-.02em;color:var(--ink)}
.logo-mark{width:32px;height:32px;border-radius:9px;background:var(--gold);display:grid;place-items:center;color:var(--ink);font-weight:900;font-size:18px;box-shadow:0 4px 12px -4px rgba(232,201,122,.6)}
.nav-links{display:flex;align-items:center;gap:4px}
.nav-item{position:relative}
.nav-link{display:inline-flex;align-items:center;gap:5px;padding:9px 14px;border-radius:8px;font-size:14.5px;color:var(--ink-2);font-weight:500;transition:color .2s,background .2s;cursor:pointer}
.nav-link:hover,.nav-link.active{background:var(--surface);color:var(--ink)}
.nav-link .caret{width:10px;height:10px;transition:transform .2s}
.nav-item:hover .nav-link .caret{transform:rotate(180deg)}
/* MEGA MENU */
.mega{position:absolute;top:calc(100% + 8px);left:50%;transform:translateX(-50%) translateY(-8px);min-width:760px;background:#fff;border:1px solid var(--border);border-radius:18px;padding:28px;box-shadow:var(--shadow-strong);opacity:0;visibility:hidden;transition:opacity .25s,visibility .25s,transform .25s}
.nav-item:hover .mega{opacity:1;visibility:visible;transform:translateX(-50%) translateY(0)}
.mega::before{content:"";position:absolute;top:-8px;left:0;right:0;height:8px}
.mega-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:24px}
.mega-col h4{font-size:11px;text-transform:uppercase;letter-spacing:1px;color:var(--mute);font-weight:700;margin-bottom:14px}
.mega-link{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:8px;font-size:13.5px;color:var(--ink-2);font-weight:500;margin:0 -10px;transition:background .15s}
.mega-link:hover{background:var(--surface)}
.mega-link svg{width:16px;height:16px;color:var(--gold-2);flex-shrink:0}
.mega-link .stbadge{margin-left:auto;font-size:9.5px;padding:2px 6px;border-radius:4px;font-weight:700;letter-spacing:.3px}
.stbadge.live{background:#e8f5ec;color:#1a8c63}
.stbadge.beta{background:#fef3c7;color:#9a7115}
.stbadge.soon{background:#dceeff;color:#1f6cb0}
.stbadge.plan{background:#f1f0ec;color:#666}
.nav-cta{display:flex;align-items:center;gap:6px}
.nav-toggle{display:none;width:40px;height:40px;border-radius:8px;color:var(--ink)}
.nav-toggle:hover{background:var(--surface)}
@media(max-width:980px){
  .nav-links{display:none;position:absolute;top:68px;left:0;right:0;flex-direction:column;align-items:stretch;gap:0;padding:8px;background:#fff;border-bottom:1px solid var(--border);max-height:calc(100vh - 68px);overflow-y:auto;box-shadow:var(--shadow)}
  .nav-links.open{display:flex}
  .nav-link{padding:14px 18px;border-radius:8px;justify-content:space-between}
  .mega{position:static;transform:none;min-width:0;opacity:1;visibility:visible;padding:8px 18px 18px;box-shadow:none;border:none;border-radius:0;display:none}
  .nav-item.expanded .mega{display:block}
  .mega-grid{grid-template-columns:1fr;gap:14px}
  .mega-col h4{margin-bottom:8px}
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
.spotlight{pointer-events:none;position:fixed;width:600px;height:600px;border-radius:50%;background:radial-gradient(circle,rgba(232,201,122,.18) 0%,transparent 60%);transform:translate(-50%,-50%);transition:opacity .3s;opacity:0;z-index:1;will-change:transform;mix-blend-mode:multiply}
@media(hover:hover){.spotlight{opacity:1}}
/* MESH BG (light variant) */
.mesh{position:absolute;inset:0;overflow:hidden;pointer-events:none;z-index:0}
.mesh::before,.mesh::after{content:"";position:absolute;width:560px;height:560px;border-radius:50%;filter:blur(120px);opacity:.35}
.mesh::before{background:#f9eecf;top:-160px;left:-100px;animation:float 18s ease-in-out infinite}
.mesh::after{background:#fef3c7;bottom:-160px;right:-100px;animation:float 22s ease-in-out infinite reverse}
@keyframes float{0%,100%{transform:translate(0,0)}50%{transform:translate(60px,40px)}}
/* CARDS */
.card{background:#fff;border:1px solid var(--border);border-radius:var(--r);padding:28px;transition:transform .3s,border-color .3s,box-shadow .3s}
.card:hover{transform:translateY(-4px);border-color:var(--border-2);box-shadow:var(--shadow)}
.card-icon{width:44px;height:44px;border-radius:10px;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;margin-bottom:18px;color:#8a6a1f}
.card-icon svg{width:22px;height:22px}
.grid{display:grid;gap:20px}
.grid-3{grid-template-columns:repeat(3,1fr)}
.grid-2{grid-template-columns:repeat(2,1fr)}
.grid-4{grid-template-columns:repeat(4,1fr)}
@media(max-width:880px){.grid-3,.grid-4{grid-template-columns:1fr}.grid-2{grid-template-columns:1fr}}
/* CHIPS */
.chip{display:inline-flex;align-items:center;gap:6px;padding:5px 11px;border-radius:999px;background:var(--surface);border:1px solid var(--border);font-size:12px;color:var(--mute);font-weight:600}
.chip-gold{color:#8a6a1f;background:var(--gold-bg);border-color:var(--gold)}
.chip-accent{color:var(--accent);background:#e8f5ec;border-color:#a8d8be}
.text-center{text-align:center}
.mb-12{margin-bottom:12px}.mb-24{margin-bottom:24px}.mb-40{margin-bottom:40px}.mb-60{margin-bottom:60px}
ul.checks{list-style:none;display:flex;flex-direction:column;gap:10px}
ul.checks li{display:flex;align-items:flex-start;gap:10px;color:var(--mute);font-size:14.5px}
ul.checks li::before{content:"✓";flex-shrink:0;width:18px;height:18px;border-radius:50%;background:var(--gold);color:var(--ink);font-weight:900;font-size:11px;display:grid;place-items:center;margin-top:2px}
.subtle{background:var(--surface)}
.subtler{background:var(--bg-2)}
/* STATUS BADGES (für Features) */
.status{display:inline-flex;align-items:center;gap:5px;font-size:11px;padding:3px 9px;border-radius:5px;font-weight:700;letter-spacing:.3px;text-transform:uppercase}
.status::before{content:"";width:6px;height:6px;border-radius:50%}
.status.live{background:#e8f5ec;color:#1a8c63}.status.live::before{background:#1a8c63;box-shadow:0 0 0 3px rgba(26,140,99,.2)}
.status.beta{background:#fef3c7;color:#9a7115}.status.beta::before{background:#d4ae28}
.status.soon{background:#dceeff;color:#1f6cb0}.status.soon::before{background:#3b82f6}
.status.plan{background:#f1f0ec;color:#666}.status.plan::before{background:#999}
</style>
</head>
<body>
<div class="spotlight" id="spotlight" aria-hidden="true"></div>
<nav class="nav" id="mainNav">
  <div class="nav-inner">
    <a href="/" class="logo"><span class="logo-mark">g</span><span>glulando</span></a>
    <div class="nav-links" id="navLinks">
      <div class="nav-item">
        <a href="/features" class="nav-link <?= $activeNav==='features'?'active':'' ?>" data-mega-toggle>Funktionen<svg class="caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg></a>
        <div class="mega" role="menu">
          <div class="mega-grid">
            <div class="mega-col"><h4>Plattform</h4>
              <a class="mega-link" href="/features#community"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="7" r="4"/><path d="M3 21v-2a4 4 0 014-4h4a4 4 0 014 4v2"/></svg>Community-Feed<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#mitglieder"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 00-3-3.87M4 21v-2a4 4 0 013-3.87"/><circle cx="12" cy="7" r="4"/></svg>Mitgliederbereich<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#branding"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18z"/></svg>Branding & Custom Domain<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#video-hosting"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>Video-Hosting (Bunny)<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#push"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/></svg>Push-Benachrichtigungen<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#dsgvo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>DSGVO & Datenschutz<span class="stbadge live">Live</span></a>
            </div>
            <div class="mega-col"><h4>Engagement</h4>
              <a class="mega-link" href="/features#auto-reply"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.4 8.4 0 11-16 .8L3 21l8.7-2"/></svg>Auto-Reply<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#fake-members"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>Community-Seeding<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#spaces"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>Spaces (Paid/Free)<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#buddy"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M5 21v-2a4 4 0 014-4h6a4 4 0 014 4v2"/></svg>Buddy-System<span class="stbadge soon">Q3 2027</span></a>
              <a class="mega-link" href="/features#gamification"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9H4.5a2.5 2.5 0 010-5H6m12 0h1.5a2.5 2.5 0 010 5H18M4 22h16M10 14.66V17c0 .55.47.98.97 1.21M14 14.66V17c0 .55-.47.98-.97 1.21M18 2H6v7a6 6 0 0012 0V2z"/></svg>Gamification<span class="stbadge plan">Q1 2027</span></a>
              <a class="mega-link" href="/features#leaderboard"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>Leaderboard<span class="stbadge plan">Q1 2027</span></a>
            </div>
            <div class="mega-col"><h4>KI-Tools</h4>
              <a class="mega-link" href="/ki-coach"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M8 12l2 2 5-5"/></svg>KI-Coach (RAG)<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#ki-kurs"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>KI-Kurs-Autopilot<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#ki-funnel"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>KI-Funnel-Wizard<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#voice-clone"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3zM19 10v2a7 7 0 01-14 0v-2M12 19v4M8 23h8"/></svg>Voice-Clone<span class="stbadge beta">Beta</span></a>
              <a class="mega-link" href="/features#ki-tel"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.13.96.36 1.9.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0122 16.92z"/></svg>KI-Telefonie<span class="stbadge soon">Q1 2027</span></a>
              <a class="mega-link" href="/features#ki-webinar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>KI-Webinar-Generator<span class="stbadge soon">Q3 2026</span></a>
            </div>
            <div class="mega-col"><h4>Weitere Tools</h4>
              <a class="mega-link" href="/features#funnel-builder"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18l-7 8v6l-4-2v-4z"/></svg>Funnel-Builder 3.0<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#page-builder"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/></svg>Landing-Page-Builder<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#smartcrm"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>SmartCRM<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#contentflow"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>ContentFlow<span class="stbadge soon">Q1 2027</span></a>
              <a class="mega-link" href="/features#webinar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>Evergreen-Webinare<span class="stbadge live">Live</span></a>
              <a class="mega-link" href="/features#affiliate"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M16 8l-8 8M8 8l8 8"/></svg>Affiliate-Programm<span class="stbadge live">Live</span></a>
            </div>
          </div>
        </div>
      </div>
      <a href="/ki-coach" class="nav-link <?= $activeNav==='ki-coach'?'active':'' ?>">KI-Coach</a>
      <a href="/preise" class="nav-link <?= $activeNav==='pricing'?'active':'' ?>">Preise</a>
      <a href="/demo" class="nav-link <?= $activeNav==='demo'?'active':'' ?>">Demo</a>
      <a href="/partner" class="nav-link">Partner</a>
    </div>
    <div class="nav-cta">
      <a href="https://app.glulando.de/login" class="btn btn-ghost">Login</a>
      <a href="https://app.glulando.de/signup?plan=starter" class="btn btn-primary" style="padding:10px 18px;font-size:14px">Kostenlos testen</a>
      <button class="nav-toggle" id="navToggle" aria-label="Menü"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
    </div>
  </div>
</nav>
