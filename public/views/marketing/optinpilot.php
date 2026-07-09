<?php
/**
 * /optinpilot — Sales-Page fuer Optin Pilot (Leadgen + Empfehlungsmarketing)
 * Design 1:1 uebernommen von sale.php (rot/gold CTA-System, Hero-Video,
 * Sticky-Mobile-CTA, FAQ, Social-Proof, Mini-Footer).
 * v1.0: 14-Tage-Test (DS24), danach 299 EUR/Jahr zzgl. MwSt. + Community-Zugang.
 */
$meta=[
  'title'=>'Optin Pilot &mdash; Mehr Leads durch automatisiertes Empfehlungsmarketing.',
  'description'=>'Freebie erstellen, Leads einsammeln, Empfehlungen automatisieren, Kunden gewinnen. DSGVO-konform. 14 Tage kostenlos testen, danach 299 EUR/Jahr zzgl. MwSt.',
  'canonical'=>'https://glulando.de/optinpilot',
  'active'=>'optinpilot'
];
require __DIR__.'/_layout-start.php';
$ds24Url = 'https://www.digistore24.com/product/685858';
?>
<style>
/* Nav + Standard-Footer NUR auf dieser Seite ausblenden */
.nav{display:none!important}
footer:not(.op-mini-footer){display:none!important}
.op-mini-footer{background:var(--surface);border-top:1px solid var(--border);padding:28px 0}
.op-mini-footer .mf{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;font-size:13px;color:var(--mute)}
.op-mini-footer .mf a{color:var(--mute);transition:color .15s}
.op-mini-footer .mf a:hover{color:var(--ink)}
.op-mini-footer .mf-links{display:flex;gap:20px;flex-wrap:wrap}
@media(max-width:560px){.op-mini-footer .mf{justify-content:center;text-align:center}}
/* Hero-Video (Vimeo, responsive 16:9) */
.op-video{max-width:680px;margin:32px auto 0}
.op-video .sv-frame{position:relative;width:100%;padding-top:56.25%;border-radius:16px;overflow:hidden;background:#000;box-shadow:0 20px 50px -16px rgba(0,0,0,.45);border:1px solid var(--border-2)}
.op-video .sv-frame iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
.op-video .sv-cover{position:absolute;inset:0;z-index:3;cursor:pointer;background:transparent;border:0;padding:0;display:grid;place-items:center;transition:background .3s}
.op-video .sv-cover.gone{opacity:0;pointer-events:none}
.op-video .sv-cover::before{content:"";position:absolute;inset:0;background:radial-gradient(circle at center,rgba(0,0,0,.15),rgba(0,0,0,.42));opacity:0;transition:opacity .3s}
.op-video .sv-cover.armed::before{opacity:1}
.op-video .sv-play{position:relative;width:84px;height:84px;border-radius:50%;background:linear-gradient(135deg,#dc2626,#b91c1c);display:grid;place-items:center;box-shadow:0 8px 30px rgba(185,28,28,.5);opacity:0;transform:scale(.7);transition:opacity .35s,transform .35s cubic-bezier(.16,1,.3,1)}
.op-video .sv-cover.armed .sv-play{opacity:1;transform:scale(1);animation:opPulse 1.8s ease-in-out infinite}
.op-video .sv-play svg{width:34px;height:34px;margin-left:5px;fill:#fff}
@keyframes opPulse{0%,100%{box-shadow:0 0 0 0 rgba(220,38,38,.6),0 8px 30px rgba(185,28,28,.5)}50%{box-shadow:0 0 0 18px rgba(220,38,38,0),0 8px 30px rgba(185,28,28,.5)}}
.op-video .sv-hint{position:absolute;bottom:16px;left:50%;transform:translateX(-50%);color:#fff;font-size:13px;font-weight:700;letter-spacing:.3px;text-shadow:0 2px 8px rgba(0,0,0,.6);opacity:0;transition:opacity .35s;white-space:nowrap}
.op-video .sv-cover.armed .sv-hint{opacity:.95}
@media(max-width:560px){.op-video{margin-top:24px}.op-video .sv-frame{border-radius:12px}.op-video .sv-play{width:68px;height:68px}.op-video .sv-play svg{width:28px;height:28px}}
@media(prefers-reduced-motion:reduce){.op-video .sv-cover.armed .sv-play{animation:none}}
/* CTA: rot mit weisser Schrift + pulsierender roter Glow */
.op-glow{position:relative;background:linear-gradient(135deg,#dc2626,#b91c1c)!important;color:#fff!important;border:0!important;animation:opGlow 2.2s ease-in-out infinite}
.op-glow:hover{background:linear-gradient(135deg,#ef4444,#dc2626)!important;color:#fff!important}
@keyframes opGlow{0%,100%{box-shadow:0 0 0 0 rgba(220,38,38,.55),0 6px 18px rgba(185,28,28,.4);transform:translateZ(0) scale(1)}50%{box-shadow:0 0 22px 6px rgba(220,38,38,.7),0 8px 26px rgba(185,28,28,.55);transform:translateZ(0) scale(1.025)}}
.op-sticky .op-glow{animation-duration:1.8s}
@media(prefers-reduced-motion:reduce){.op-glow{animation:none}}
/* Social-Proof-Badge */
.op-proof{position:fixed;left:18px;bottom:20px;z-index:85;max-width:300px;background:#fff;border:1px solid var(--border-2);border-radius:14px;box-shadow:0 12px 32px rgba(0,0,0,.16);padding:12px 30px 12px 12px;display:flex;gap:11px;align-items:center;opacity:0;pointer-events:none;transition:opacity .45s}
.op-proof.show{opacity:1;pointer-events:auto}
.op-proof .ic{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;display:grid;place-items:center;flex-shrink:0;font-size:18px;font-weight:900}
.op-proof .tx{font-size:12.5px;line-height:1.35;color:var(--ink)}
.op-proof .tx b{font-weight:800}
.op-proof .tx .meta{display:block;color:var(--mute);font-size:11px;margin-top:2px}
.op-proof .close{position:absolute;top:5px;right:9px;color:var(--dim);font-size:16px;line-height:1;cursor:pointer}
.op-proof.warm{animation:opSpPulse 2.2s ease-in-out infinite}
@keyframes opSpPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.045)}}
@media(max-width:880px){.op-proof{bottom:84px;left:10px;right:10px;max-width:none}}
@media(prefers-reduced-motion:reduce){.op-proof.warm{animation:none}}
.op-mark{background:linear-gradient(135deg,#b88a30,#e8c97a 60%,#f3d98e);background-clip:text;-webkit-background-clip:text;-webkit-text-fill-color:transparent;color:transparent}
.op-hero{padding:80px 0 50px;position:relative}
.op-trust{display:flex;flex-wrap:wrap;justify-content:center;gap:18px;margin-top:24px;color:var(--mute);font-size:13.5px;font-weight:500}
.op-trust span{display:inline-flex;align-items:center;gap:6px}
.op-trust span::before{content:"\2713";color:var(--accent);font-weight:900}
.op-step{background:#fff;border:1px solid var(--border);border-radius:14px;padding:28px 22px;position:relative;transition:transform .25s,box-shadow .25s}
.op-step:hover{transform:translateY(-3px);box-shadow:var(--shadow)}
.op-step .num{position:absolute;top:-16px;left:22px;background:var(--ink);color:var(--gold);width:36px;height:36px;border-radius:50%;display:grid;place-items:center;font-weight:900;font-size:16px;box-shadow:0 4px 12px rgba(15,15,15,.2)}
.op-step h3{margin-top:10px;margin-bottom:8px}
.op-step p{color:var(--mute);font-size:14.5px;line-height:1.6}
.op-pain{display:grid;grid-template-columns:repeat(2,1fr);gap:16px;max-width:880px;margin:0 auto}
@media(max-width:680px){.op-pain{grid-template-columns:1fr}}
.op-pain-card{background:#fff;border:1px solid var(--border);border-radius:14px;padding:22px 20px;position:relative}
.op-pain-card .x{position:absolute;top:-10px;left:20px;background:#fee2e2;color:#dc2626;width:28px;height:28px;border-radius:50%;display:grid;place-items:center;font-size:14px;font-weight:800;border:2px solid #fff;box-shadow:0 2px 8px rgba(220,38,38,.25)}
.op-pain-card h3{font-size:15.5px;margin:6px 0 6px}
.op-pain-card p{color:var(--mute);font-size:13.5px;line-height:1.55}
.op-bonus{background:#fffbea;border:2px dashed var(--gold);border-radius:16px;padding:24px;margin-bottom:14px;position:relative}
.op-bonus .tag{display:inline-block;background:var(--ink);color:var(--gold);font-size:10.5px;padding:5px 12px;border-radius:999px;letter-spacing:1.2px;font-weight:800;margin-bottom:10px}
.op-bonus h3{margin:6px 0 8px;font-size:18px}
.op-bonus p{color:var(--ink-2);font-size:14.5px;line-height:1.55}
.op-pricebox{background:linear-gradient(180deg,#111,#0a0a0a);color:#fff;border-radius:20px;padding:44px 32px;text-align:center;box-shadow:0 24px 60px -16px rgba(0,0,0,.4);max-width:580px;margin:0 auto}
.op-pricebox .label{font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:#888;font-weight:700;margin-bottom:14px}
.op-pricebox .trybadge{display:inline-block;background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;font-size:12px;font-weight:800;letter-spacing:.5px;padding:6px 16px;border-radius:999px;margin-bottom:16px}
.op-pricebox .price{font-size:72px;font-weight:900;letter-spacing:-3px;line-height:1;color:var(--gold)}
.op-pricebox .price small{font-size:15px;font-weight:600;color:#aaa;display:block;margin-top:10px;letter-spacing:.5px}
.op-pricebox ul{list-style:none;text-align:left;max-width:420px;margin:28px auto;display:flex;flex-direction:column;gap:8px}
.op-pricebox ul li{padding-left:30px;position:relative;color:#ddd;font-size:14.5px;line-height:1.5}
.op-pricebox ul li::before{content:"\2713";position:absolute;left:0;top:0;color:var(--gold);font-weight:900;font-size:16px}
.op-pricebox ul li b{color:var(--gold)}
.op-pricebox .btn{margin-top:14px;width:100%;max-width:420px;padding:18px 32px;font-size:17px}
.op-pricebox .pay-meta{color:#777;font-size:12.5px;margin-top:12px}
.op-faq details{border-bottom:1px solid var(--border);padding:20px 0}
.op-faq summary{cursor:pointer;font-weight:700;font-size:16px;list-style:none;display:flex;justify-content:space-between;align-items:center;color:var(--ink)}
.op-faq summary::after{content:"+";font-size:24px;color:var(--mute);font-weight:300;transition:transform .2s}
.op-faq details[open] summary::after{content:"\2212"}
.op-faq details p{margin-top:12px;color:var(--mute);font-size:14.5px;line-height:1.6}
.op-sticky{position:fixed;bottom:0;left:0;right:0;background:#fff;border-top:1px solid var(--border-2);padding:12px 16px;display:flex;gap:12px;align-items:center;justify-content:space-between;box-shadow:0 -8px 32px rgba(0,0,0,.08);z-index:90}
.op-sticky .p{font-weight:800;font-size:15px;color:var(--ink);line-height:1.2}
.op-sticky .p small{display:block;color:var(--mute);font-weight:500;font-size:11px;margin-top:2px}
.op-sticky .btn{padding:12px 18px;font-size:13.5px;width:auto;flex-shrink:0}
@media(min-width:880px){.op-sticky{display:none}}
@media(max-width:560px){.op-hero{padding:48px 0 30px}.op-pricebox{padding:32px 22px}.op-pricebox .price{font-size:56px}}
</style>

<!-- HERO -->
<section class="op-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:880px;margin:0 auto;text-align:center">
      <span class="eyebrow" data-reveal><span class="dot"></span>Optin Pilot &middot; 14 Tage kostenlos testen</span>
      <h1 data-reveal data-reveal-delay="1">Aus Besuchern werden Leads. <span class="op-mark">Aus Leads werden Kunden &mdash; automatisch.</span></h1>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Optin Pilot ist die All-in-One-Plattform f&uuml;r <strong>Leadgenerierung und Empfehlungsmarketing</strong> &mdash; speziell f&uuml;r den deutschsprachigen Markt. Freebie erstellen, Leads einsammeln, Empfehlungen automatisieren. DSGVO-konform von Anfang an.</p>
      <div class="op-video" data-reveal data-reveal-delay="3">
        <div class="sv-frame">
          <iframe id="opVid" src="https://player.vimeo.com/video/1200776038?title=0&amp;byline=0&amp;portrait=0&amp;controls=0&amp;muted=1&amp;autoplay=1&amp;playsinline=1&amp;dnt=1" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen title="Optin Pilot Video"></iframe>
          <button type="button" class="sv-cover" id="opCover" aria-label="Video mit Ton abspielen">
            <span class="sv-play"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></span>
            <span class="sv-hint">&#128266; Tippen f&uuml;r Ton &amp; Start</span>
          </button>
        </div>
      </div>
      <div data-reveal data-reveal-delay="4" style="margin-top:34px">
        <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary op-glow op-cta" style="padding:18px 36px;font-size:16px">14 Tage kostenlos testen &rarr;</a>
        <div style="font-size:12.5px;color:var(--mute);margin-top:10px">Danach 299&euro;/Jahr zzgl. MwSt. &middot; jederzeit k&uuml;ndbar &middot; &uuml;ber Digistore24</div>
      </div>
      <div data-reveal data-reveal-delay="5" class="op-trust">
        <span>14 Tage gratis</span><span>Community-Zugang inklusive</span><span>DSGVO-konform</span><span>EU-Server</span>
      </div>
    </div>
  </div>
</section>

<!-- Vimeo Player-API: Teaser-Autoplay (stumm) -> Pause + Play-Overlay -->
<script src="https://player.vimeo.com/api/player.js"></script>
<script>
(function(){
  var iframe=document.getElementById('opVid'), cover=document.getElementById('opCover');
  if(!iframe || !cover || typeof Vimeo==='undefined'){ if(cover){cover.classList.add('armed');} return; }
  var player=new Vimeo.Player(iframe), started=false;
  function armOverlay(){ cover.classList.add('armed'); }
  player.ready().then(function(){
    player.setVolume(0).catch(function(){});
    player.play().catch(function(){ armOverlay(); });
    setTimeout(function(){
      if(started) return;
      player.pause().catch(function(){});
      armOverlay();
    }, 6000);
  }).catch(function(){ armOverlay(); });
  cover.addEventListener('click', function(){
    started=true;
    cover.classList.add('gone');
    player.setCurrentTime(0).catch(function(){});
    player.setVolume(1).catch(function(){});
    player.play().catch(function(){});
    try{
      window.dataLayer=window.dataLayer||[];
      window.dataLayer.push({event:'optinpilot_video_play'});
      if(typeof window.plausible==='function') window.plausible('optinpilot_video_play');
    }catch(e){}
  });
})();
</script>

<!-- 4 SCHRITTE -->
<section class="subtle">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 56px">
      <span class="chip chip-gold mb-12" data-reveal>So funktioniert es</span>
      <h2 data-reveal data-reveal-delay="1">4 Schritte. <span class="gold-grad">Dann wachsen deine Leads von allein.</span></h2>
    </div>
    <div class="grid grid-4">
      <div class="op-step" data-reveal><span class="num">1</span><h3>Freebie erstellen</h3><p>Checklisten, E-Books und Arbeitsbl&auml;tter im Baukasten &mdash; unbegrenzte Vorlagen in allen Tarifen. Deine Besucher tragen sich ein.</p></div>
      <div class="op-step" data-reveal data-reveal-delay="1"><span class="num">2</span><h3>Leads einsammeln</h3><p>Jeder Eintrag wird sauber und DSGVO-konform erfasst &mdash; mit expliziter Einwilligung und AV-Vertrag inklusive.</p></div>
      <div class="op-step" data-reveal data-reveal-delay="2"><span class="num">3</span><h3>Empfehlungen automatisieren</h3><p>Leads empfehlen deine Angebote weiter und erhalten Belohnungen. Das System trackt alles &uuml;ber mehrere Freebies hinweg.</p></div>
      <div class="op-step" data-reveal data-reveal-delay="3"><span class="num">4</span><h3>Kunden gewinnen</h3><p>Belohnungen werden sofort ausgeliefert &mdash; das h&auml;lt Nutzer motiviert und macht aus Leads neue Kunden.</p></div>
    </div>
  </div>
</section>

<!-- PROBLEM -->
<section style="padding:70px 0;background:linear-gradient(180deg,#fff,var(--surface))">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 44px">
      <span class="chip" data-reveal style="background:#fee2e2;color:#dc2626;border:1px solid #fecaca">Das Problem</span>
      <h2 data-reveal data-reveal-delay="1" style="margin-top:14px">Leads sammeln kostet Geld. <span style="color:#dc2626">Und trotzdem wachsen sie nicht.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:14px auto 0">Du zahlst f&uuml;r jeden Klick, bastelst an f&uuml;nf Tools gleichzeitig &mdash; und deine Leads bringen dir keine neuen Leads. Das Wachstum h&auml;ngt komplett an deinem Werbebudget.</p>
    </div>
    <div class="op-pain">
      <div class="op-pain-card" data-reveal><div class="x">&#10005;</div><h3>Teure Ads f&uuml;r jeden Lead</h3><p>Ohne Empfehlungen zahlst du f&uuml;r jeden einzelnen Kontakt &mdash; wieder und wieder.</p></div>
      <div class="op-pain-card" data-reveal data-reveal-delay="1"><div class="x">&#10005;</div><h3>F&uuml;nf Tools, kein System</h3><p>Freebie-Tool, E-Mail-Software, Zahlungsanbieter, Empfehlungssystem &mdash; alles getrennt, nichts spielt zusammen.</p></div>
      <div class="op-pain-card" data-reveal><div class="x">&#10005;</div><h3>DSGVO als Dauerrisiko</h3><p>Unsaubere Einwilligungen, fehlende AV-Vertr&auml;ge &mdash; ein Abmahnrisiko bei jedem Opt-in.</p></div>
      <div class="op-pain-card" data-reveal data-reveal-delay="1"><div class="x">&#10005;</div><h3>Leads bleiben passiv</h3><p>Ohne sofortige Belohnung empfiehlt niemand weiter. Dein gr&ouml;&szlig;ter Wachstumshebel liegt brach.</p></div>
    </div>
  </div>
</section>

<!-- LOESUNG / KERNFUNKTIONEN -->
<section>
  <div class="container">
    <div class="text-center mb-60" style="max-width:720px;margin:0 auto 56px">
      <span class="chip chip-gold mb-12" data-reveal>Die L&ouml;sung</span>
      <h2 data-reveal data-reveal-delay="1">Alles unter einem Dach. <span class="gold-grad">Von der Idee bis zum Kunden.</span></h2>
    </div>
    <div class="grid grid-3">
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></div><h3>Freebie-Baukasten</h3><p style="color:var(--mute);font-size:14.5px">Personalisierte Checklisten, E-Books und Arbeitsbl&auml;tter als Lead-Magnete. Unbegrenzte Vorlagen in allen Tarifen.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/></svg></div><h3>Automatisiertes Empfehlungssystem</h3><p style="color:var(--mute);font-size:14.5px">Das Herzst&uuml;ck: Leads empfehlen weiter, erhalten Belohnungen. Tracking &uuml;ber mehrere Freebies mit korrekter Zuordnung.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg></div><h3>Sofortige Belohnungen</h3><p style="color:var(--mute);font-size:14.5px">Ein Cronjob pr&uuml;ft alle 5 Minuten erreichte Meilensteine und versendet Belohnungs-Mails vollautomatisch &uuml;ber Mailgun (EU-Server).</p></div>
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg></div><h3>Integrierter Marktplatz</h3><p style="color:var(--mute);font-size:14.5px">Kunden kaufen und verkaufen digitale Vorlagen. Gekaufte Inhalte inkl. Videokurse landen automatisch im Dashboard. Zahlung &uuml;ber Digistore24.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></div><h3>Anti-Spam-Schutz</h3><p style="color:var(--mute);font-size:14.5px">Wegwerf-Mail-Blockierung, IP-Rate-Limits, Honeypot-Felder. Gestuftes Modell: Basis-Belohnungen bleiben sofort zug&auml;nglich.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4z"/><polyline points="22 6 12 13 2 6"/></svg></div><h3>E-Mail-Integrationen</h3><p style="color:var(--mute);font-size:14.5px">Nahtlose Anbindung an Quentn, ActiveCampaign, Klick-Tipp, Brevo und GetResponse. Provider-&uuml;bergreifend, einfach wechselbar.</p></div>
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg></div><h3>Verschiedene Dashboards</h3><p style="color:var(--mute);font-size:14.5px">Kunden-Dashboard, Lead-Dashboard und Admin-Interface &mdash; jeder sieht genau das, was er braucht.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12" y2="18"/></svg></div><h3>Mobil optimiert</h3><p style="color:var(--mute);font-size:14.5px">Vom Kursplayer bis zum Dashboard &mdash; alle Oberfl&auml;chen sind f&uuml;r Smartphones optimiert (Touch-Targets, responsive Layouts).</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg></div><h3>Community-Zugang</h3><p style="color:var(--mute);font-size:14.5px">Mit deinem Zugang bist du Teil der Optin-Pilot-Community &mdash; Austausch, Strategien und Support unter Gleichgesinnten.</p></div>
    </div>
  </div>
</section>

<!-- COMMUNITY BONUS -->
<section class="subtle">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 36px">
      <span class="chip chip-gold mb-12" data-reveal>Inklusive</span>
      <h2 data-reveal data-reveal-delay="1">Du bekommst nicht nur Software. <span class="gold-grad">Du bekommst eine Community.</span></h2>
    </div>
    <div style="max-width:720px;margin:0 auto">
      <div class="op-bonus" data-reveal>
        <span class="tag">COMMUNITY</span>
        <h3>Exklusiver Zugang zur Optin-Pilot-Community</h3>
        <p>Tausche dich mit anderen Unternehmern, Coaches und Online-Marketern aus. Erprobte Freebie- und Empfehlungs-Strategien, direkter Support und regelm&auml;&szlig;ige Updates &mdash; alles an einem Ort.</p>
      </div>
    </div>
  </div>
</section>

<!-- PREIS -->
<section id="preis" style="background:linear-gradient(135deg,var(--gold-bg),#fff);padding:80px 0">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 36px">
      <span class="chip chip-gold mb-12" data-reveal>14 Tage kostenlos testen</span>
      <h2 data-reveal data-reveal-delay="1">Erst testen. <span class="gold-grad">Dann entscheiden.</span></h2>
    </div>
    <div data-reveal data-reveal-delay="2">
      <div class="op-pricebox">
        <div class="trybadge">&#127381; 14 Tage gratis</div>
        <div class="label">Vollzugang</div>
        <div class="price">299&euro;<small>zzgl. MwSt. &middot; pro Jahr &middot; nach der Testphase &middot; jederzeit k&uuml;ndbar</small></div>
        <ul>
          <li>Freebie-Baukasten &middot; <b>unbegrenzte Vorlagen</b></li>
          <li>Automatisiertes Empfehlungssystem</li>
          <li>Sofortige Belohnungsauslieferung</li>
          <li>Integrierter Marktplatz (Digistore24)</li>
          <li>Anti-Spam-Schutz</li>
          <li>E-Mail-Integrationen (Quentn, AC, Klick-Tipp, Brevo, GetResponse)</li>
          <li>Kunden-, Lead- &amp; Admin-Dashboards</li>
          <li>Mobil optimiert</li>
          <li><b>+ Zugang zur Optin-Pilot-Community</b></li>
          <li>DSGVO-konform &middot; AV-Vertrag inklusive</li>
        </ul>
        <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary op-glow op-cta">14 Tage kostenlos testen &rarr;</a>
        <div class="pay-meta">&Uuml;ber Digistore24 &middot; SEPA, Kreditkarte, PayPal &middot; jederzeit k&uuml;ndbar</div>
      </div>
    </div>
  </div>
</section>

<!-- FAQ -->
<section>
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 36px">
      <span class="chip chip-gold mb-12" data-reveal>FAQ</span>
      <h2 data-reveal data-reveal-delay="1">H&auml;ufige Fragen.</h2>
    </div>
    <div class="op-faq" style="max-width:780px;margin:0 auto" data-reveal>
      <details><summary>Wie funktioniert die 14-Tage-Testphase?</summary><p>Du startest &uuml;ber Digistore24 mit vollem Zugang zu allen Features. Innerhalb der ersten 14 Tage kannst du jederzeit kostenlos k&uuml;ndigen &mdash; erst danach wird die Jahreslizenz (299&euro; zzgl. MwSt.) berechnet.</p></details>
      <details><summary>Was genau ist Optin Pilot?</summary><p>Eine All-in-One-Plattform f&uuml;r Leadgenerierung und Empfehlungsmarketing: Freebie erstellen, Leads einsammeln, Empfehlungen automatisieren, Kunden gewinnen &mdash; alles in einem Tool statt f&uuml;nf getrennter Dienste.</p></details>
      <details><summary>Wie funktioniert das Empfehlungssystem?</summary><p>Leads k&ouml;nnen deine Angebote weiterempfehlen und erhalten daf&uuml;r Belohnungen. Das System trackt alle Empfehlungen &uuml;ber mehrere Freebies hinweg, ordnet sie korrekt zu und berechnet die Belohnung automatisch.</p></details>
      <details><summary>Wie schnell werden Belohnungen ausgeliefert?</summary><p>Sofort. Ein Cronjob pr&uuml;ft alle 5 Minuten die erreichten Empfehlungs-Meilensteine und versendet Belohnungs-Mails vollautomatisch &uuml;ber ein zuverl&auml;ssiges E-Mail-System (Mailgun, EU-Server).</p></details>
      <details><summary>Ist das DSGVO-konform?</summary><p>Ja. Alle Prozesse sind auf den deutschen und europ&auml;ischen Markt zugeschnitten: explizite Einwilligungen, saubere Datenverarbeitung und AV-Vertr&auml;ge inklusive.</p></details>
      <details><summary>Welche E-Mail-Tools kann ich anbinden?</summary><p>Quentn, ActiveCampaign, Klick-Tipp, Brevo und GetResponse. Das Provider-&uuml;bergreifende System erlaubt einfaches Wechseln bei einheitlicher Bedienung.</p></details>
      <details><summary>Sch&uuml;tzt mich das System vor Missbrauch?</summary><p>Ja. Wegwerf-E-Mail-Adressen werden blockiert, h&ouml;herwertige Belohnungen sind IP-Rate-limitiert, Honeypot-Felder erkennen Bots. Basis-Belohnungen bleiben f&uuml;r echte Nutzer sofort zug&auml;nglich.</p></details>
      <details><summary>Was ist im Community-Zugang enthalten?</summary><p>Mit deinem Zugang wirst du Teil der Optin-Pilot-Community &mdash; Austausch mit anderen Nutzern, erprobte Strategien, direkter Support und regelm&auml;&szlig;ige Updates.</p></details>
      <details><summary>Ist Optin Pilot auch mobil nutzbar?</summary><p>Ja. Alle wichtigen Oberfl&auml;chen &mdash; vom Kursplayer bis zum Dashboard &mdash; sind f&uuml;r Smartphones optimiert (Touch-Targets, responsive Layouts).</p></details>
    </div>
  </div>
</section>

<!-- FINAL CTA -->
<section style="background:linear-gradient(135deg,var(--gold-bg),#fff);position:relative;overflow:hidden">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:680px;margin:0 auto;text-align:center">
      <h2 data-reveal>Bereit, deine Leads <span class="gold-grad">sich selbst vermehren zu lassen?</span></h2>
      <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 28px">14 Tage kostenlos testen &middot; danach 299&euro;/Jahr zzgl. MwSt. &middot; jederzeit k&uuml;ndbar</p>
      <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary op-glow op-cta" data-reveal data-reveal-delay="2" style="padding:18px 36px;font-size:16px">14 Tage kostenlos testen &rarr;</a>
    </div>
  </div>
</section>

<!-- STICKY MOBILE CTA -->
<div class="op-sticky">
  <div class="p">14 Tage gratis <small>danach 299&euro;/Jahr zzgl. MwSt.</small></div>
  <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary op-glow op-cta">Testen &rarr;</a>
</div>

<!-- SOCIAL-PROOF-BADGE (simuliert) -->
<div class="op-proof" id="opProof" aria-hidden="true"></div>
<script>
(function(){
  var box=document.getElementById('opProof'); if(!box) return;
  var names=['Lukas M.','Anna K.','Tobias R.','Sandra W.','Michael B.','Julia S.','Daniel F.','Nina H.','Markus L.','Laura P.','Stefan G.','Lena T.','Kevin Z.','Sarah D.','Andreas N.','Melanie V.','Patrick O.','Vanessa E.','Christian J.','Jana U.'];
  var cities=['Berlin','Hamburg','M\u00fcnchen','K\u00f6ln','Wien','Z\u00fcrich','Frankfurt','Stuttgart','Leipzig','Dresden','Graz','Basel','Bremen','Hannover','N\u00fcrnberg','Linz','Salzburg','Bern','Essen','Dortmund'];
  var prods=['die 14-Tage-Testphase','den Gratis-Test','Optin Pilot','den Jahres-Zugang'];
  var hideT=null;
  function rnd(a){return a[Math.floor(Math.random()*a.length)];}
  function pop(){
    box.className='op-proof warm';
    var mins=Math.floor(Math.random()*14)+1;
    box.innerHTML='<div class="ic">&#10003;</div><div class="tx"><b>'+rnd(names)+'</b> aus '+rnd(cities)+'<br>hat gerade <b>'+rnd(prods)+'</b> gestartet<span class="meta">vor '+mins+' Min</span></div><span class="close" onclick="document.getElementById(\'opProof\').classList.remove(\'show\')">&times;</span>';
    requestAnimationFrame(function(){box.classList.add('show');});
    clearTimeout(hideT);
    hideT=setTimeout(function(){box.classList.remove('show');},5500);
    setTimeout(pop, Math.random()*20000+16000);
  }
  setTimeout(pop,6000);
})();
</script>

<!-- MINI-FOOTER -->
<footer class="op-mini-footer">
  <div class="container">
    <div class="mf">
      <div>&copy; <?= date('Y') ?> Optin Pilot</div>
      <div class="mf-links">
        <a href="/legal/impressum">Impressum</a>
        <a href="/legal/datenschutz">Datenschutz</a>
        <a href="/legal/agb">AGB</a>
      </div>
    </div>
  </div>
</footer>

<!-- Anonymer Pageview-Tracker -->
<script>
(function(){try{
  var ref='';try{ref=document.referrer?new URL(document.referrer).hostname:''}catch(e){}
  fetch('/api/v1/track/pageview',{method:'POST',headers:{'Content-Type':'application/json'},keepalive:true,body:JSON.stringify({page:'optinpilot',ref:ref})}).catch(function(){});
}catch(e){}})();
</script>

<?php require __DIR__.'/_exit-popup.php'; ?>
<?php require __DIR__.'/_layout-end.php'; ?>
