<?php
// v3.13: Vimeo-Video im Hero auf 1192964568 aktualisiert.
// v3.12: Badge auf "ACHTUNG: Großer Software Launch 31.05.-21.06.2026" geändert + FAQ "Was kostet mich die Partnerschaft?" entfernt.
// v3.11: Neuer DS24-Content-Link (Produkt 693089, Content-ID 27046). Launch-Story + Zeitplan-Sections eingefügt (Henry+Michael Intro, Webinar-Termine).
// v3.10: Headline-Hook ergänzt - "Die erste KI-Software, die 24/7 für dich verkauft" macht Affiliates selbst neugierig auf das Produkt.
// v3.9: H1 entscharft - "Lifetime First-ID" raus (DS24-Setting nicht im IPN sichtbar, rechtlich angreifbar). Jetzt "30% auf den kompletten Funnel" - stimmt immer.
// v3.8: Repositionierung "KI-Community" → "KI-Verkaufsmaschine" (Webinar-Titel, Hero-Sub, alle 6 Mails, Quick-Share).
// v3.7: Direkten DS24-Checkout-Promolink aus UI entfernt. Mails 5 + 6 nutzen ebenfalls Webinar-Link statt {PROMO}. Partner teilt durchgehend nur den getrackten Webinar-Link.
// v3.6: Vimeo-Video (1191083759) unter Countdown im Hero eingefügt.
// v3.5: Launch-Datum auf 11.06.2026 20:00 Uhr aktualisiert.
// v3.4: DS24 Content-Link 55172 aktiv. URL-Format: digistore24.com/content/685858/{ID}/{AFF}/{CAMP}.
// v3.3: Webinar statt 5er-Videoserie. DS24 Content-Link-Support.
//        Quick-Share: Set-and-forget, kein Gesicht, jede Branche, besser als E-Mail-Liste.
$magnodesignMode        = $magnodesignMode        ?? false;
$magnodesignDs24Link    = $magnodesignDs24Link    ?? '#';
$magnodesignPartnerName = $magnodesignPartnerName ?? 'Dein Partner';

// WEBINAR-KONFIGURATION
$webinarTitel   = 'Wie du mit einer KI-Verkaufsmaschine online Geld verdienst - ohne eigenes Produkt';
$webinarDatum   = 'Donnerstag, 11. Juni 2026';
$webinarUhrzeit = '20:00 Uhr';
$webinarUrl     = ''; // Webinar-Anmeldeseite
$ds24ProductId  = '693089'; // DS24 Produkt-ID (neu, Launch 06/2026)
$ds24ContentId  = '27046';  // DS24 Content-Link-ID (Affiliate -> Content-Links)
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= $magnodesignMode ? 'Eingeladen von ' . htmlspecialchars($magnodesignPartnerName) . ' &mdash; Glulando' : 'Partner werden &mdash; Glulando' ?></title>
<link rel="icon" href="/favicon.ico">
<style>
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent;margin:0;padding:0}
body{background:#0f0f0f;color:#f0ede8;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;min-height:100vh;-webkit-font-smoothing:antialiased;line-height:1.5}
a{color:#e8c97a;text-underline-offset:3px}
.hdr{padding:22px 20px 0;max-width:640px;margin:0 auto;display:flex;align-items:center;gap:10px}
.logo-mark{width:36px;height:36px;background:#e8c97a;border-radius:6px;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:18px;color:#0f0f0f;flex-shrink:0}
.logo-txt{font-weight:700;font-size:15px;color:#b4b4b4;letter-spacing:1px;text-transform:uppercase}
.wrap{max-width:640px;margin:0 auto;padding:0 20px}
.hero{padding:36px 0 0;text-align:center}
.hero .badge,.hero .sub{margin-left:auto;margin-right:auto}
.badge{display:inline-flex;align-items:center;gap:6px;background:#1a1a1a;border:1px solid #2e2e2e;border-radius:20px;padding:5px 12px 5px 8px;font-size:12px;color:#e8c97a;font-weight:600;letter-spacing:.3px;margin-bottom:22px;max-width:100%;text-align:center;line-height:1.3}
.badge .dot{width:7px;height:7px;background:#e8c97a;border-radius:50%;animation:pulse 1.8s ease infinite;flex-shrink:0}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
h1{font-size:clamp(28px,6vw,44px);font-weight:900;line-height:1.1;letter-spacing:-.5px;color:#f0ede8;margin-bottom:14px}
h1 span{color:#e8c97a}
h1 .h1-lead{display:block;font-size:clamp(14px,3.4vw,18px);color:#e8c97a;font-weight:700;letter-spacing:.3px;line-height:1.4;margin-bottom:12px;text-transform:uppercase}
.sub{font-size:16px;color:#c0c0c0;line-height:1.6;max-width:520px;margin-bottom:24px}
.cd{background:linear-gradient(135deg,#e8c97a28,#e8c97a0a);border:1px solid #e8c97a80;border-radius:14px;padding:18px 16px;margin:0 0 22px;text-align:center;animation:cdGlow 3s ease-in-out infinite}
@keyframes cdGlow{0%,100%{box-shadow:0 0 0 1px #e8c97a25,0 8px 32px -8px #e8c97a50}50%{box-shadow:0 0 0 1px #e8c97a60,0 8px 44px -4px #e8c97a90}}
.cd-lbl{font-size:10.5px;font-weight:800;color:#e8c97a;letter-spacing:1.3px;text-transform:uppercase;margin-bottom:10px}
.cd-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-bottom:10px}
.cd-c{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;padding:10px 4px}
.cd-c strong{display:block;font-size:22px;font-weight:900;color:#e8c97a;letter-spacing:-.5px;font-variant-numeric:tabular-nums;text-shadow:0 0 12px #e8c97a70}
.cd-c span{font-size:10px;color:#a0a0a0;text-transform:uppercase;letter-spacing:.5px;margin-top:2px;display:block;font-weight:600}
.cd-next{font-size:12.5px;color:#d0d0d0;font-weight:600;margin-top:2px}
.cd-next b{color:#e8c97a;font-weight:800}
.hero-video{position:relative;width:100%;aspect-ratio:16/9;border-radius:14px;overflow:hidden;background:#000;border:1px solid #2e2e2e;margin:0 0 22px;box-shadow:0 8px 32px rgba(0,0,0,.4)}
.hero-video iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:1px;background:#2e2e2e;border:1px solid #2e2e2e;border-radius:14px;overflow:hidden;margin-bottom:16px}
.stat{background:#161616;padding:18px 10px;text-align:center}
.stat strong{display:block;font-size:22px;font-weight:900;color:#e8c97a;letter-spacing:-.5px}
.stat span{font-size:11px;color:#b4b4b4;margin-top:3px;display:block;line-height:1.35;font-weight:500}
.sec{padding:40px 0 0}
.sec-lbl{display:inline-block;font-size:11px;font-weight:800;color:#e8c97a;letter-spacing:1.2px;text-transform:uppercase;margin-bottom:10px}
.sec h2{font-size:clamp(22px,4.8vw,28px);font-weight:900;color:#f0ede8;margin-bottom:8px;letter-spacing:-.3px;line-height:1.2}
.sec .lead{font-size:14px;color:#b4b4b4;margin-bottom:22px;line-height:1.6}
.story p{font-size:14.5px;color:#c8c8c8;line-height:1.75;margin-bottom:14px}
.story p b{color:#f0ede8}
.story p .gold{color:#e8c97a}
.story .sig{font-style:italic;color:#a8a8a8;margin-top:18px;border-top:1px solid #2e2e2e;padding-top:14px}
.upsells{display:flex;flex-direction:column;gap:8px;margin-bottom:14px}
.upsell{background:#161616;border:1px solid #2e2e2e;border-radius:12px;padding:14px 16px;display:flex;justify-content:space-between;align-items:center;gap:12px}
.upsell.main{background:linear-gradient(135deg,#e8c97a18,#e8c97a05);border-color:#e8c97a60}
.upsell-l{flex:1;min-width:0}
.upsell-l b{display:block;font-size:14px;font-weight:700;color:#f0ede8;margin-bottom:2px;line-height:1.35}
.upsell.main .upsell-l b{color:#e8c97a}
.upsell-l span{font-size:12px;color:#a0a0a0;line-height:1.4}
.upsell-r{text-align:right;flex-shrink:0;min-width:88px}
.upsell-r strong{display:block;color:#e8c97a;font-size:17px;font-weight:900;letter-spacing:-.3px}
.upsell-r em{font-size:10.5px;color:#888;font-style:normal;text-transform:uppercase;letter-spacing:.4px;display:block;margin-top:1px}
.upsell-r .vk{display:block;color:#666;font-size:11px;font-weight:500;margin-bottom:2px}
.upsell-sum{background:#e8c97a12;border:1px solid #e8c97a40;border-radius:12px;padding:16px 18px;text-align:center;font-size:13.5px;color:#f0ede8;font-weight:600}
.upsell-sum b{color:#e8c97a;font-size:22px;display:block;margin-top:4px;letter-spacing:-.5px}
.upsell-sum small{display:block;color:#888;font-size:11px;font-weight:500;margin-top:4px;text-transform:uppercase;letter-spacing:.5px}
.gen{background:#161616;border:1px solid #2e2e2e;border-radius:18px;padding:24px 22px;margin-bottom:24px;scroll-margin-top:20px}
.gen h2{font-size:22px;font-weight:900;margin-bottom:4px}
.gen .hint{font-size:13px;color:#b4b4b4;margin-bottom:18px}
.fld{margin-bottom:11px}
.fld label{display:block;font-size:12px;font-weight:600;color:#b4b4b4;margin-bottom:5px;letter-spacing:.3px;text-transform:uppercase}
.fld label small{color:#666;font-weight:500;text-transform:none;letter-spacing:0;margin-left:6px}
.fld input{width:100%;padding:12px 14px;background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;color:#f0ede8;font-size:15px;outline:none;transition:border-color .15s}
.fld input:focus{border-color:#e8c97a}
.fld input::placeholder{color:#555}
.btn-main{width:100%;padding:15px;background:#e8c97a;color:#0f0f0f;font-size:16px;font-weight:800;border:none;border-radius:12px;cursor:pointer;transition:opacity .15s,transform .1s;letter-spacing:.2px;margin-top:6px}
.btn-main:hover{opacity:.9}
.btn-main:active{transform:scale(.99)}
.cta-inline{display:block;width:100%;padding:14px;background:#e8c97a;color:#0f0f0f;font-size:15px;font-weight:800;border:none;border-radius:12px;cursor:pointer;text-align:center;text-decoration:none;margin-top:8px}
.err{background:#2a1212;border:1px solid #5a1a1a;color:#f8a8a8;border-radius:10px;padding:11px 14px;font-size:13px;margin-bottom:12px;display:none}
.err.show{display:block}
.assets{display:none}
.assets.show{display:block}
.link-box{background:#0f0f0f;border:1px solid #e8c97a40;border-radius:10px;padding:12px 14px;display:flex;gap:10px;align-items:center;margin-bottom:8px}
.link-box span{font-size:12.5px;color:#e8c97a;word-break:break-all;flex:1;font-family:monospace;line-height:1.5}
.link-note{font-size:11.5px;color:#888;line-height:1.55;margin-bottom:14px}
.link-note b{color:#e8c97a;font-weight:700}
.copy-btn{background:#2e2e2e;color:#f0ede8;border:none;border-radius:7px;padding:8px 12px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap;transition:background .15s;flex-shrink:0}
.copy-btn:hover{background:#3e3e3e}
.copy-btn.gold{background:#e8c97a;color:#0f0f0f}
.copy-btn.ok{background:#1f5e3a;color:#fff}
.webinar-box{background:linear-gradient(135deg,#e8c97a18,#e8c97a05);border:1px solid #e8c97a40;border-radius:14px;padding:20px 18px;margin-bottom:14px}
.webinar-box .wb-label{font-size:10.5px;font-weight:800;color:#e8c97a;letter-spacing:1.2px;text-transform:uppercase;margin-bottom:8px}
.webinar-box .wb-title{font-size:15px;font-weight:700;color:#f0ede8;margin-bottom:6px;line-height:1.4}
.webinar-box .wb-meta{font-size:13px;color:#c0c0c0;margin-bottom:12px}
.faqs{display:flex;flex-direction:column;gap:8px;margin-bottom:14px}
.faq{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:12px;overflow:hidden;transition:border-color .15s}
.faq[open]{border-color:#e8c97a40}
.faq summary{padding:14px 44px 14px 16px;font-size:13.5px;font-weight:700;color:#f0ede8;cursor:pointer;list-style:none;position:relative;line-height:1.4}
.faq summary::-webkit-details-marker{display:none}
.faq summary::after{content:"+";position:absolute;right:14px;top:50%;transform:translateY(-50%);font-size:22px;color:#e8c97a;font-weight:400;transition:transform .2s;line-height:1}
.faq[open] summary::after{transform:translateY(-50%) rotate(45deg)}
.faq summary small{display:block;font-size:11px;color:#888;font-weight:500;margin-top:2px}
.faq-body{padding:0 16px 14px}
.faq-body .mail-meta{font-size:11.5px;color:#888;margin-bottom:8px;line-height:1.5}
.faq-body .mail-meta b{color:#e8c97a}
.mail-text{background:#161616;border:1px solid #2e2e2e;border-radius:8px;padding:12px 14px;font-size:12.5px;color:#c8c8c8;line-height:1.65;white-space:pre-wrap;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;max-height:280px;overflow-y:auto;margin-bottom:8px}
.tmpl{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;padding:14px;margin-bottom:10px}
.tmpl-hdr{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
.tmpl-label{font-size:11px;font-weight:700;color:#e8c97a;letter-spacing:.5px;text-transform:uppercase}
.tmpl-text{font-size:13px;color:#c8c8c8;line-height:1.6;white-space:pre-wrap}
footer{text-align:center;padding:30px 20px 50px;font-size:12.5px;color:#888;line-height:2}
footer a{margin:0 5px;color:#888}
footer a:hover{color:#e8c97a}
.cookie{position:fixed;bottom:0;left:0;right:0;background:#161616;border-top:1px solid #2e2e2e;padding:18px 20px;z-index:1100;box-shadow:0 -8px 32px rgba(0,0,0,.5);display:none}
.cookie.show{display:block}
.cookie-inner{max-width:640px;margin:0 auto}
.cookie-txt{font-size:13px;color:#c0c0c0;line-height:1.55;margin-bottom:14px}
.cookie-txt a{color:#e8c97a}
.cookie-btns{display:flex;gap:8px;flex-wrap:wrap}
.cookie-btns button{padding:10px 16px;font-size:13px;font-weight:700;border:none;border-radius:8px;cursor:pointer;flex:1;min-width:80px}
.c-acc{background:#e8c97a;color:#0f0f0f}
.c-rej{background:#2e2e2e;color:#f0ede8}
@media(min-width:600px){.cookie-btns button{flex:initial}}
@media(max-width:400px){.stats{grid-template-columns:1fr 1fr}.stats .stat:last-child{grid-column:span 2}h1{font-size:26px}.upsell-r strong{font-size:15px}.upsell-r{min-width:78px}.cd-c strong{font-size:19px}.badge{font-size:11px;padding:5px 10px 5px 8px}}
body.gate-on{overflow:hidden;height:100vh}
body.gate-on .hdr,body.gate-on .wrap,body.gate-on footer{filter:blur(8px);pointer-events:none;opacity:.35;user-select:none}
.gate{position:fixed;inset:0;background:rgba(15,15,15,.92);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);z-index:1000;display:flex;align-items:center;justify-content:center;padding:20px;overflow-y:auto}
.gate-card{max-width:460px;width:100%;background:#161616;border:1px solid #2e2e2e;border-radius:18px;padding:26px 22px;text-align:center;margin:auto}
.g-logo{width:54px;height:54px;background:#e8c97a;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;font-weight:900;font-size:26px;color:#0f0f0f;margin-bottom:14px}
.gate-card h2{font-size:24px;font-weight:900;line-height:1.2;margin-bottom:10px;color:#f0ede8}
.gate-card h2 span{color:#e8c97a}
.g-sub{font-size:13.5px;color:#c0c0c0;line-height:1.55;margin-bottom:16px}
.gate-btn{display:block;width:100%;padding:15px;background:#e8c97a;color:#0f0f0f;font-size:15px;font-weight:800;border:none;border-radius:12px;cursor:pointer;text-decoration:none;text-align:center;letter-spacing:.2px}
</style>
</head>
<body<?= $magnodesignMode ? ' class="gate-prep"' : '' ?>>

<?php if ($magnodesignMode): ?>
<div class="gate" id="gate" style="display:none">
  <div class="gate-card">
    <div class="g-logo">G</div>
    <h2>Werde Affiliate-Partner.<br><span>Bis zu 477&euro; Provision pro K&auml;ufer.</span></h2>
    <p class="g-sub">Verkn&uuml;pfe dich in 30&nbsp;Sekunden mit Digistore24 &mdash; dann schalten wir dir die komplette Partnerseite frei.</p>
    <a href="<?= htmlspecialchars($magnodesignDs24Link) ?>" target="_blank" rel="noopener" class="gate-btn" onclick="unlockGate()">Jetzt bei Digistore24 verkn&uuml;pfen &rarr;</a>
  </div>
</div>
<script>
(function(){try{if(localStorage.getItem('magnodesign_unlocked')==='1')return;document.body.classList.add('gate-on');var g=document.getElementById('gate');if(g)g.style.display='flex';}catch(e){}})();
function unlockGate(){try{localStorage.setItem('magnodesign_unlocked','1');}catch(e){}var g=document.getElementById('gate');if(g){g.style.opacity='0';setTimeout(function(){g.style.display='none';document.body.classList.remove('gate-on');},320);}}
</script>
<?php endif; ?>

<div class="hdr">
  <div class="logo-mark">G</div>
  <span class="logo-txt">Glulando &mdash; Partner</span>
</div>

<div class="wrap">

<div class="hero">
  <div class="badge"><span class="dot"></span> ACHTUNG: Gro&szlig;er Software Launch vom 31.05.2026 &mdash; 21.06.2026</div>
  <h1><span class="h1-lead">Die erste KI-Software, die 24/7 f&uuml;r dich verkauft</span>Verdiene bis zu <span>477&euro;</span> pro K&auml;ufer &mdash; 30% auf den kompletten Funnel.</h1>
  <p class="sub">30% Provision auf Hauptprodukt + 3 Upsells. Trag deine Digistore24-ID ein und du bekommst sofort deinen pers&ouml;nlichen Webinar-Link plus eine fertige 6-teilige Mail-Sequenz f&uuml;r die <b style="color:#e8c97a">KI-Verkaufsmaschine</b>, die rund um die Uhr f&uuml;r deine Empf&auml;nger arbeitet.</p>

  <div class="cd" id="cd">
    <div class="cd-lbl">Launch-Start in</div>
    <div class="cd-grid">
      <div class="cd-c"><strong id="cdD">00</strong><span>Tage</span></div>
      <div class="cd-c"><strong id="cdH">00</strong><span>Std</span></div>
      <div class="cd-c"><strong id="cdM">00</strong><span>Min</span></div>
      <div class="cd-c"><strong id="cdS">00</strong><span>Sek</span></div>
    </div>
    <div class="cd-next" id="cdNext">&nbsp;</div>
  </div>

  <div class="hero-video">
    <iframe src="https://player.vimeo.com/video/1192964568?title=0&amp;byline=0&amp;portrait=0&amp;dnt=1" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy" title="Glulando Partner Video"></iframe>
  </div>

  <div class="stats">
    <div class="stat"><strong>30%</strong><span>auf Hauptprodukt<br>+ alle Upsells</span></div>
    <div class="stat"><strong>477&euro;</strong><span>Maximum pro<br>K&auml;ufer m&ouml;glich</span></div>
    <div class="stat"><strong>Webinar</strong><span>Live-Event<br>+ Mail-Sequenz</span></div>
  </div>

  <a href="#gen" class="cta-inline">Webinar-Link + Mail-Vorlagen holen &rarr;</a>
</div>

<div class="sec">
  <span class="sec-lbl">Deine Provisionen</span>
  <h2>Hauptprodukt + 3 Upsells.</h2>
  <p class="lead"><strong style="color:#e8c97a">30% auf alles</strong> &mdash; Hauptprodukt und alle 3 Upsells direkt im DS24-Checkout-Flow:</p>
  <div class="upsells">
    <div class="upsell main"><div class="upsell-l"><b>Hauptprodukt &mdash; Glulando Lite Lifetime</b><span>Setup + Lifetime-Plattform-Zugang</span></div><div class="upsell-r"><span class="vk">599&euro;</span><strong>179,70&euro;</strong><em>einmalig</em></div></div>
    <div class="upsell"><div class="upsell-l"><b>Upsell 1 &mdash; Dauerhafte Neuerungen</b><span>Lifetime auf alle k&uuml;nftigen Features</span></div><div class="upsell-r"><span class="vk">197&euro;</span><strong>59,10&euro;</strong><em>einmalig</em></div></div>
    <div class="upsell"><div class="upsell-l"><b>Upsell 2 &mdash; 5 zus&auml;tzliche Verkaufsmaschinen</b><span>Mehr Subdomains, mehr Nischen</span></div><div class="upsell-r"><span class="vk">497&euro;</span><strong>149,10&euro;</strong><em>einmalig</em></div></div>
    <div class="upsell"><div class="upsell-l"><b>Upsell 3 &mdash; Unlimited Push-Nachrichten</b><span>Kein Tageslimit f&uuml;r KI-Pushes</span></div><div class="upsell-r"><span class="vk">297&euro;</span><strong>89,10&euro;</strong><em>einmalig</em></div></div>
  </div>
  <div class="upsell-sum">Maximum pro K&auml;ufer (alle Upsells)<b>477,00&euro;</b><small>1.590&euro; VK &middot; 30% Provision</small></div>
</div>

<div class="sec story">
  <span class="sec-lbl">Von Henry &amp; Michael</span>
  <h2>Hallo Ihr Lieben &mdash; es ist wieder soweit.</h2>
  <p>Wir launchen unsere neue KI-Software <b class="gold">Glulando</b>. Und eins kann ich euch versprechen: das ist ein absolut krasses Ding, das wir da gebaut haben.</p>
  <p><b>Glulando ist die erste KI-Software im DACH-Raum, die 24/7 vollautomatisch verkauft &mdash; in jeder Nische.</b></p>
  <p>Glulando vereint drei Dinge in einem System &mdash; ohne dass du online sein musst:</p>
  <div class="upsells" style="margin-top:14px;margin-bottom:18px">
    <div class="upsell"><div class="upsell-l"><b>&#10003; T&auml;gliche Content-Produktion</b><span>KI-Experten posten automatisch im Feed</span></div></div>
    <div class="upsell"><div class="upsell-l"><b>&#10003; Kunden- &amp; Interessentenbetreuung rund um die Uhr</b><span>KI beantwortet 24/7 ohne dein Zutun</span></div></div>
    <div class="upsell"><div class="upsell-l"><b>&#10003; Kaufsignale werden automatisch erkannt</b><span>Produkte werden im richtigen Moment empfohlen</span></div></div>
  </div>
  <p>Du kannst Affiliate-Produkte oder eigene Produkte in der Software hinterlegen &mdash; die KI &uuml;bernimmt den Verkauf.</p>
  <p><b class="gold">Deine Konditionen:</b> 30% Provision auf das Hauptprodukt und alle Upsells. Je nach K&auml;ufer sind dadurch bis zu <b class="gold">477&euro;</b> Provision m&ouml;glich.</p>
  <p>Glulando trifft den Schmerz, den jeder Online-Marketer kennt: tote Listen, kein Engagement, ausbleibende Verk&auml;ufe. Hei&szlig;t: <b>deine Einladung schreibt sich fast von selbst.</b></p>
  <p>Den Zeitplan, deinen Promolink sowie alle Vorlagen findest du hier auf dieser Seite. Verkauft wird &uuml;ber ein Webinar &mdash; schnapp dir deinen Webinar-Link und bereite alles vor. Wir sind uns sicher, dass unsere Software extrem begehrt sein wird.</p>
  <p class="sig">Vielen Dank schon jetzt f&uuml;r deine Unterst&uuml;tzung beim Launch.<br><b style="color:#f0ede8;font-style:normal">&mdash; Henry &amp; Michael</b></p>
</div>

<div class="sec">
  <span class="sec-lbl">Launch-Zeitplan</span>
  <h2>Einmaliger Lifetime Webinar-Sonderdeal.</h2>
  <p class="lead">Es wird ein Sonderdeal f&uuml;r den Launchzeitraum als reduzierte Einmalzahlung geben. Danach wird die Software nur noch als deutlich teureres Abo angeboten.</p>
  <div class="upsells">
    <div class="upsell"><div class="upsell-l"><b>Einladephase startet</b><span>Sonntag, 31.05.2026 &middot; 10:00 Uhr</span></div></div>
    <div class="upsell main"><div class="upsell-l"><b>&#127897; Webinar-Haupttermin &mdash; Verkaufsstart</b><span>Donnerstag, 11.06.2026 &middot; 20:00 Uhr</span></div></div>
    <div class="upsell"><div class="upsell-l"><b>&#127897; Webinar-Wiederholung</b><span>Sonntag, 14.06.2026 &middot; 19:00 Uhr</span></div></div>
    <div class="upsell"><div class="upsell-l"><b>Salespage + Replay</b><span>ab Montag, 15.06.2026</span></div></div>
    <div class="upsell"><div class="upsell-l"><b>Launch-Ende</b><span>Sonntag, 21.06.2026 &middot; 23:59 Uhr</span></div></div>
  </div>
</div>

<div class="gen" id="gen">
  <h2>Webinar-Link + Mail-Sequenz holen</h2>
  <p class="hint">Trag deine Digistore24-ID ein &mdash; Webinar-Link und 6 fertige Mails werden sofort generiert.</p>
  <div class="err" id="errBox"></div>
  <div class="fld"><label>Deine Digistore24-ID <small>(Pflicht)</small></label><input type="text" id="fdsid" placeholder="z.B. maxmuster123" autocomplete="off" spellcheck="false" autocapitalize="none"></div>
  <div class="fld"><label>Kampagnen-Key <small>(optional &mdash; eigenes Tracking)</small></label><input type="text" id="fcamp" placeholder="z.B. instagram, mail, newsletter" autocomplete="off" spellcheck="false"></div>
  <button class="btn-main" onclick="doGen()">Jetzt generieren &rarr;</button>
</div>

<div class="assets" id="assets">

  <div class="sec" style="padding-top:0">
    <span class="sec-lbl">1. Dein Webinar-Link</span>
    <h2>Diesen Link teilst du &mdash; &uuml;berall.</h2>
    <div class="webinar-box">
      <div class="wb-label">&#127897; Webinar</div>
      <div class="wb-title"><?= htmlspecialchars($webinarTitel) ?></div>
      <?php if ($webinarDatum): ?><div class="wb-meta"><?= htmlspecialchars($webinarDatum) ?> &middot; <?= htmlspecialchars($webinarUhrzeit) ?></div><?php endif; ?>
    </div>
    <div class="link-box"><span id="webinarLink"></span><button class="copy-btn gold" onclick="copy('webinarLink',event)">Kopieren</button></div>
    <p class="link-note"><b>Dein pers&ouml;nlicher Webinar-Link mit Affiliate-Tracking.</b> DS24 trackt automatisch &mdash; wenn jemand &uuml;ber diesen Link ins Webinar kommt und sp&auml;ter kauft, bekommst du die Provision auf Hauptprodukt + alle Upsells.</p>
  </div>

  <div class="sec">
    <span class="sec-lbl">2. Mail-Sequenz (HAPS &middot; Webinar)</span>
    <h2>6 Mails &mdash; copy &amp; paste.</h2>
    <p class="lead">F&uuml;r Empf&auml;nger die online Geld verdienen wollen &mdash; kein Vorwissen, kein Produkt. <b style="color:#c0c0c0">Anrede und Absender passt du in deinem Mail-Tool an.</b></p>
    <div class="faqs" id="mails"></div>
  </div>

  <div class="sec">
    <span class="sec-lbl">3. Quick-Share</span>
    <h2>WhatsApp, Story, Kurz-Mail.</h2>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#128241; WhatsApp</span><button class="copy-btn" onclick="copy('t0',event)">Kopieren</button></div><div class="tmpl-text" id="t0"></div></div>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#128247; Story / Post</span><button class="copy-btn" onclick="copy('t1',event)">Kopieren</button></div><div class="tmpl-text" id="t1"></div></div>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#9993; E-Mail kurz</span><button class="copy-btn" onclick="copy('t2',event)">Kopieren</button></div><div class="tmpl-text" id="t2"></div></div>
  </div>

</div>

<div class="sec">
  <span class="sec-lbl">FAQs</span>
  <h2>H&auml;ufige Fragen.</h2>
  <div class="faqs">
    <details class="faq"><summary>Wie funktioniert das DS24 Content-Link-Tracking?</summary><div class="faq-body" style="font-size:13px;color:#b4b4b4;line-height:1.6">Du erstellst in DS24 unter <b style="color:#e8c97a">Affiliate &rarr; Content-Links</b> einen Link f&uuml;r die Webinar-URL. DS24 generiert eine Content-Link-ID. Damit wird deine Affiliate-ID automatisch mitgef&uuml;hrt.</div></details>
    <details class="faq"><summary>Wieso nur den Webinar-Link &mdash; nicht direkt zum Checkout?</summary><div class="faq-body" style="font-size:13px;color:#b4b4b4;line-height:1.6">Direkter Checkout-Link konvertiert deutlich schlechter. Das Webinar &uuml;bernimmt den Pre-Sell und f&uuml;hrt die Interessenten zum richtigen Zeitpunkt zum Kauf. Deine Affiliate-ID bleibt durch DS24-Tracking erhalten &mdash; auch beim sp&auml;teren Kauf der Upsells.</div></details>
    <details class="faq"><summary>Wann werde ich ausgezahlt?</summary><div class="faq-body" style="font-size:13px;color:#b4b4b4;line-height:1.6">Direkt &uuml;ber <b style="color:#e8c97a">Digistore24</b> &mdash; automatisch nach Auszahlungsplan.</div></details>
  </div>
</div>

</div>

<footer>
  &copy; <?= date('Y') ?> glulando.de &mdash;
  <a href="/legal/impressum">Impressum</a> &middot;
  <a href="/legal/datenschutz">Datenschutz</a> &middot;
  <a href="/legal/agb">AGB</a> &middot;
  <a href="#" onclick="showCookie();return false">Cookies</a>
</footer>

<div class="cookie" id="cookieBar">
  <div class="cookie-inner">
    <p class="cookie-txt">Wir nutzen technisch notwendige Cookies. <a href="/legal/datenschutz" target="_blank">Mehr erfahren</a></p>
    <div class="cookie-btns">
      <button class="c-acc" onclick="cookieChoice('all')">Alle akzeptieren</button>
      <button class="c-rej" onclick="cookieChoice('essential')">Nur notwendige</button>
    </div>
  </div>
</div>

<script>
var LAUNCH_DATE='2026-06-11T20:00:00+02:00';
function pad(x){return x<10?'0'+x:''+x;}
function tick(){
  var now=new Date(),end=new Date(LAUNCH_DATE);
  if(end<=now){var cd=document.getElementById('cd');if(cd)cd.style.display='none';return;}
  var diff=end-now,d=Math.floor(diff/86400000),h=Math.floor((diff%86400000)/3600000),m=Math.floor((diff%3600000)/60000),s=Math.floor((diff%60000)/1000);
  var el;
  if(el=document.getElementById('cdD'))el.textContent=pad(d);
  if(el=document.getElementById('cdH'))el.textContent=pad(h);
  if(el=document.getElementById('cdM'))el.textContent=pad(m);
  if(el=document.getElementById('cdS'))el.textContent=pad(s);
  if(el=document.getElementById('cdNext'))el.innerHTML='Glulando Lite &middot; <b>11.06.2026 &middot; 20:00 Uhr</b>';
}
tick();setInterval(tick,1000);

function showCookie(){document.getElementById('cookieBar').className='cookie show';}
function hideCookie(){document.getElementById('cookieBar').className='cookie';}
function cookieChoice(v){try{localStorage.setItem('gl_cookie',v);}catch(e){}hideCookie();}
(function(){try{if(!localStorage.getItem('gl_cookie'))setTimeout(showCookie,800);}catch(e){}})();

function copyText(t,btn){
  function ok(){if(btn){var o=btn.textContent;btn.textContent='\u2713';btn.classList.add('ok');setTimeout(function(){btn.textContent=o;btn.classList.remove('ok');},1400);}}
  if(navigator.clipboard)navigator.clipboard.writeText(t).then(ok);
  else{var ta=document.createElement('textarea');ta.value=t;document.body.appendChild(ta);ta.select();document.execCommand('copy');document.body.removeChild(ta);ok();}
}
function copy(id,evt){var el=document.getElementById(id);copyText(el.innerText||el.textContent,(evt&&evt.target)||null);}

var DS24_PRODUCT_ID=<?= json_encode($ds24ProductId) ?>;
var DS24_CONTENT_ID=<?= json_encode($ds24ContentId) ?>;
var WEBINAR_URL=<?= json_encode($webinarUrl) ?>;

var MAILS=[
{n:1,subj:"Ich habe einen kostenlosen Webinar-Platz f\u00fcr dich reserviert",meta:"Einladung \u2013 Hook + Neugier",
body:"Hi,\n\nkurze Frage: hast du dich auch schon gefragt, wie diese Leute auf Instagram angeblich \u201ein 2 Stunden am Tag\u201c online Geld verdienen?\n\nIch habe eine Antwort darauf gefunden. Keine hei\u00dfe Luft, sondern eine Plattform aus Deutschland, die ich mir letzte Woche genau angeschaut habe.\n\nDas Konzept: Eine KI-Verkaufsmaschine arbeitet 24/7 f\u00fcr dich \u2013 sie postet, beantwortet Fragen und empfiehlt automatisch passende Produkte, an denen du verdienst. Du brauchst:\n\u2022 Kein eigenes Produkt\n\u2022 Kein Fachwissen in irgendeiner Nische\n\u2022 Keine technischen Kenntnisse\n\u2022 Keine gro\u00dfe Reichweite\n\nKlingt nach zu viel versprochen? Dachte ich auch. Deshalb gibt es ein kostenloses Webinar, wo das Ganze live gezeigt wird.\n\nIch habe dir einen Platz reserviert:\n\u2192 {WLINK}\n\nDas Webinar ist kostenlos. Komm rein, schau es dir an und entscheide selbst.\n\nBis dann,\n[Dein Name]\n\nPS: Falls du gerade frustriert bist, weil du schon einiges ausprobiert hast und nichts wirklich funktioniert hat \u2013 genau darum geht es im Webinar."},

{n:2,subj:"Was dich im Webinar erwartet (und warum du dabei sein solltest)",meta:"Reminder \u2013 Teaser + Neugier halten",
body:"Hi,\n\nkurze Erinnerung an das Webinar, zu dem ich dir gestern einen Platz reserviert habe.\n\nWas dich erwartet:\n\n\u2022 Warum du f\u00fcr dieses Modell kein Experte sein musst \u2013 die KI ist der Verk\u00e4ufer\n\u2022 Live-Demonstration: eine komplette KI-Verkaufsmaschine wird vor deinen Augen in 60 Sekunden aufgesetzt\n\u2022 Wie das Geld wirklich reinkommt \u2013 ohne dass du selbst verkaufst\n\u2022 Welche Nischen 2026 am besten funktionieren\n\nDas ist kein Pitch-Webinar, das 90 Minuten l\u00e4uft und am Ende nur ein Angebot kommt. Das Modell wird transparent erkl\u00e4rt \u2013 mit allem was dazugeh\u00f6rt.\n\n\u2192 Hier anmelden (kostenlos): {WLINK}\n\nBis dann,\n[Dein Name]"},

{n:3,subj:"Heute Abend ist es soweit \u2013 der Link zum Webinar",meta:"Webinar-Tag \u2013 direkter Zugangslink",
body:"Hi,\n\nheute Abend geht es los.\n\nHier der direkte Zugang zum Webinar:\n\u2192 {WLINK}\n\nWas ich dir noch kurz mitgeben m\u00f6chte: nimm dir heute Abend wirklich eine Stunde Zeit daf\u00fcr. Nicht nebenbei. Ich habe mir das Konzept genau angeschaut und es ist eines der wenigen Modelle, die ich in den letzten Jahren gesehen habe, die tats\u00e4chlich Sinn ergeben \u2013 auch f\u00fcr Einsteiger ohne eigenes Produkt oder Reichweite. Eine KI-Verkaufsmaschine, die rund um die Uhr f\u00fcr dich arbeitet.\n\nViel Spa\u00df heute Abend,\n[Dein Name]\n\nPS: Falls du es nicht live schaffst \u2013 es wird einen Replay geben. Den schicke ich dir morgen."},

{n:4,subj:"Replay verf\u00fcgbar \u2013 falls du nicht dabei warst",meta:"Replay + Pitch-Vorbereitung",
body:"Hi,\n\nfalls du gestern nicht beim Webinar dabei sein konntest \u2013 hier ist der Replay-Link:\n\u2192 {WLINK}\n\nDer Replay l\u00e4uft noch f\u00fcr begrenzte Zeit. Wenn du dir das Modell ansehen willst, tu es jetzt.\n\nZur Zusammenfassung f\u00fcr die, die dabei waren:\n\u2022 Die Plattform hei\u00dft Glulando \u2013 KI-Verkaufsmaschinen, einsatzbereit in 60 Sekunden\n\u2022 10 KI-Verkaufsagenten und ein KI-Coach posten, beraten und empfehlen autonom\n\u2022 Geld kommt \u00fcber Affiliate-Provisionen \u2013 die KI verkauft die passenden Produkte f\u00fcr dich\n\u2022 Setup in unter einer Minute \u2013 live gezeigt im Webinar\n\nMorgen schicke ich dir die Details zum Angebot, das im Webinar vorgestellt wurde.\n\nBis morgen,\n[Dein Name]"},

{n:5,subj:"Das Angebot aus dem Webinar \u2013 l\u00e4uft bald ab",meta:"Sales Conversion \u2013 Pitch + Stack + Verknappung",
body:"Hi,\n\nhier noch mal das Angebot, das im Webinar vorgestellt wurde.\n\nGlulando Lite ist jetzt verf\u00fcgbar \u2013 zum Lifetime-Preis, der nur w\u00e4hrend dieser Woche gilt.\n\nWas du bekommst (einmalig zahlen, lebenslanger Zugang):\n\n\u2022 Deine eigene KI-Verkaufsmaschine mit eigener Subdomain\n\u2022 10 KI-Verkaufsagenten + 1 KI-Coach \u2013 posten und empfehlen autonom\n\u2022 KI-Support \u2013 beantwortet 95% der Anfragen ohne dich\n\u2022 KI-Verkaufslogik \u2013 empfiehlt automatisch Digistore24-Produkte oder deine eigenen\n\u2022 Launch-System mit Counter, Countdown und Verknappung\n\u2022 AI-Branding \u2013 Logo, Farben, Slogan automatisch generiert\n\u2022 Mobile-First Feed mit Push-Nachrichten als Verkaufskanal\n\nZus\u00e4tzlich gibt es im Checkout 3 optionale Upsells (Dauerhafte Updates, 5 weitere Verkaufsmaschinen, Unlimited Push).\n\nDie Details und das gesamte Angebot siehst du noch einmal im Webinar-Replay:\n\u2192 {WLINK}\n\nBei Fragen einfach kurz antworten.\n\n[Dein Name]\n\nPS: Der Lifetime-Preis gilt nur diese Woche. Danach geht es in den monatlichen Tarif \u00fcber."},

{n:6,subj:"Letzte Chance \u2013 Lifetime-Deal l\u00e4uft heute ab",meta:"Last-Chance-Reminder",
body:"Hi,\n\nkurze letzte Erinnerung \u2013 heute l\u00e4uft der Lifetime-Deal f\u00fcr Glulando Lite ab.\n\nNach heute:\n\u2022 Kein Lifetime mehr in dieser Form\n\u2022 Plattform wechselt in den monatlichen Tarif\n\nWas das Modell nochmal kurz zusammengefasst:\nDu baust eine KI-Verkaufsmaschine in einer Nische deiner Wahl. Die KI postet, empfiehlt Produkte und verkauft 24/7 f\u00fcr dich. Du verdienst \u00fcber Affiliate-Provisionen. Kein eigenes Produkt, kein Fachwissen, Setup in 60 Sekunden.\n\nAlle Details im Webinar-Replay (letzter Tag):\n\u2192 {WLINK}\n\nFalls du dich dagegen entscheidest \u2013 alles gut.\n\n[Dein Name]"}
];

function showErr(m){var e=document.getElementById('errBox');e.textContent=m;e.className='err show';}
function escHtml(s){return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}

function doGen(){
  var dsid=(document.getElementById('fdsid').value||'').trim().toLowerCase().replace(/\s+/g,'');
  var camp=(document.getElementById('fcamp').value||'').trim().toLowerCase().replace(/[^a-z0-9_-]/g,'');
  document.getElementById('errBox').className='err';
  if(!dsid||dsid.length<3)return showErr('Bitte g\u00fcltige Digistore24-ID eingeben (mind. 3 Zeichen).');

  var wLink;
  if(DS24_CONTENT_ID&&DS24_PRODUCT_ID){
    // DS24 Content-Link Format: digistore24.com/content/{PRODUCT_ID}/{CONTENT_ID}/{AFFILIATE}/{CAMPAIGN}
    wLink='https://www.digistore24.com/content/'+DS24_PRODUCT_ID+'/'+DS24_CONTENT_ID+'/'+dsid+(camp?'/'+camp:'');
  } else if(WEBINAR_URL){
    wLink=WEBINAR_URL+(WEBINAR_URL.indexOf('?')>=0?'&':'?')+'aff='+encodeURIComponent(dsid)+(camp?'&c='+encodeURIComponent(camp):'');
  } else {
    wLink='[Webinar-URL noch nicht konfiguriert \u2013 bitte $webinarUrl oder $ds24ContentId setzen]';
  }

  document.getElementById('webinarLink').textContent=wLink;

  var mh='';
  MAILS.forEach(function(m){
    var body=m.body.replace(/\{WLINK\}/g,wLink);
    mh+='<details class="faq"><summary>Mail '+m.n+': '+escHtml(m.subj)+'<small>'+escHtml(m.meta)+'</small></summary><div class="faq-body">'+
      '<div class="mail-meta"><b>Betreff:</b> '+escHtml(m.subj)+'</div>'+
      '<div class="mail-text" id="mail'+m.n+'">'+escHtml(body)+'</div>'+
      '<button class="copy-btn gold" onclick="copy(\'mail'+m.n+'\',event)">Mail kopieren</button>'+
      '</div></details>';
  });
  document.getElementById('mails').innerHTML=mh;

  var t0='Ich habe gerade was gefunden, das mich wirklich \u00fcberzeugt hat \u2013 eine KI-Verkaufsmaschine, die 24/7 f\u00fcr dich postet, ber\u00e4t und Affiliate-Produkte verkauft. Kein eigenes Produkt, kein Gesicht zeigen, funktioniert in jeder Branche. Kostenlos im Webinar erkl\u00e4rt:\n'+wLink;
  var t1='\uD83D\uDC49 Kein Produkt. Kein Gesicht zeigen. Trotzdem Affiliate-Provisionen \u2013 weil die KI-Verkaufsmaschine rund um die Uhr f\u00fcr dich verkauft. Wie das geht, erkl\u00e4re ich hier gratis:\n'+wLink;
  var t2='Betreff: Deine eigene KI-Verkaufsmaschine \u2013 24/7 Affiliate auf Autopilot\n\nHallo,\n\nkurze Empfehlung: Ich habe ein kostenloses Webinar gefunden, das zeigt, wie man mit einer KI-Verkaufsmaschine Affiliate-Eink\u00fcnfte generiert \u2013 ohne eigenes Produkt, ohne Gesicht zeigen, ohne technisches Wissen. Funktioniert in jeder Branche, komplett auf Autopilot.\n\nAls Einsteiger in Affiliate-Marketing ist das eines der ehrlichsten Konzepte, das ich bisher gesehen habe \u2013 weil die Software den Verkauf erledigt.\n\nKostenlos ansehen:\n'+wLink+'\n\nViele Gr\u00fc\u00dfe,\n[Dein Name]';
  document.getElementById('t0').textContent=t0;
  document.getElementById('t1').textContent=t1;
  document.getElementById('t2').textContent=t2;

  document.getElementById('assets').className='assets show';
  setTimeout(function(){document.getElementById('assets').scrollIntoView({behavior:'smooth'});},80);
}
</script>
</body>
</html>