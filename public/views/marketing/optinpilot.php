<?php
/**
 * /optinpilot — Sales-Page Optin Pilot (Software, DACH-Einsteiger)
 * Design 1:1 aus sale.php. Aufbau nach HAAPS (Hook-Attention-Authority-
 * Proof-Solution). Klar als SOFTWARE positioniert, Zielgruppe sichtbar.
 * v3.2: Videokurse in den 16 Freebies (Nischen Abnehmen + Online Geld
 *       verdienen) an Highlight-Box, Feature-Card, Preisbox und FAQ.
 *       HAAPS-Struktur, Software-Badge, Zielgruppen-Zeile, 4 Feature-Videos,
 *       Community prominent. 14-Tage-Test -> 299 EUR/Jahr zzgl. MwSt.
 */
$meta=[
  'title'=>'Optin Pilot &mdash; Die Software f&uuml;r deinen E-Mail-Listen-Aufbau (DACH).',
  'description'=>'Die All-in-One-Software f&uuml;r Coaches, Einsteiger und Produkt-Verk&auml;ufer: 16 fertige Freebies inkl. Videokurse, Empfehlungssystem, Marktplatz und Gamification. DSGVO-konform. 14 Tage gratis testen, danach 299 EUR/Jahr zzgl. MwSt.',
  'canonical'=>'https://glulando.de/optinpilot',
  'active'=>'optinpilot'
];
require __DIR__.'/_layout-start.php';
$ds24Url = 'https://www.digistore24.com/product/685858';
// Feature-Video-IDs (Platzhalter — spaeter je Gimmick eigene Vimeo-ID)
$vidHero    = '1200776038';
$vidFreebie = '1200776038';
$vidReferral= '1200776038';
$vidMarket  = '1200776038';
$vidGamify  = '1200776038';
?>
<style>
.nav{display:none!important}
footer:not(.op-mini-footer){display:none!important}
.op-mini-footer{background:var(--surface);border-top:1px solid var(--border);padding:28px 0}
.op-mini-footer .mf{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;font-size:13px;color:var(--mute)}
.op-mini-footer .mf a{color:var(--mute);transition:color .15s}
.op-mini-footer .mf a:hover{color:var(--ink)}
.op-mini-footer .mf-links{display:flex;gap:20px;flex-wrap:wrap}
@media(max-width:560px){.op-mini-footer .mf{justify-content:center;text-align:center}}
/* Software-Badge oben */
.op-swbadge{display:inline-flex;align-items:center;gap:7px;background:var(--ink);color:#fff;font-size:12px;font-weight:800;letter-spacing:.5px;padding:6px 14px;border-radius:999px;margin-bottom:18px}
.op-swbadge .d{width:7px;height:7px;border-radius:50%;background:var(--gold);box-shadow:0 0 0 4px rgba(232,201,122,.3)}
/* Zielgruppen-Pills */
.op-audience{display:flex;flex-wrap:wrap;justify-content:center;gap:10px;margin:22px auto 0;max-width:640px}
.op-audience span{display:inline-flex;align-items:center;gap:7px;background:#fff;border:1px solid var(--border-2);border-radius:999px;padding:8px 15px;font-size:13.5px;font-weight:600;color:var(--ink-2)}
.op-audience span svg{width:15px;height:15px;color:var(--gold-2)}
/* Hero-Video */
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
/* CTA rot glow */
.op-glow{position:relative;background:linear-gradient(135deg,#dc2626,#b91c1c)!important;color:#fff!important;border:0!important;animation:opGlow 2.2s ease-in-out infinite}
.op-glow:hover{background:linear-gradient(135deg,#ef4444,#dc2626)!important;color:#fff!important}
@keyframes opGlow{0%,100%{box-shadow:0 0 0 0 rgba(220,38,38,.55),0 6px 18px rgba(185,28,28,.4);transform:translateZ(0) scale(1)}50%{box-shadow:0 0 22px 6px rgba(220,38,38,.7),0 8px 26px rgba(185,28,28,.55);transform:translateZ(0) scale(1.025)}}
.op-sticky .op-glow{animation-duration:1.8s}
@media(prefers-reduced-motion:reduce){.op-glow{animation:none}}
/* Social proof */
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
.op-hero{padding:72px 0 50px;position:relative}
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
/* 16-Highlight */
.op-hl{background:linear-gradient(135deg,#111,#1c1c1c);color:#fff;border-radius:20px;padding:44px 36px;max-width:900px;margin:0 auto;text-align:center;box-shadow:0 24px 60px -16px rgba(0,0,0,.4);position:relative;overflow:hidden}
.op-hl .big{font-size:clamp(3rem,9vw,5.5rem);font-weight:900;line-height:1;color:var(--gold);letter-spacing:-2px}
.op-hl .big small{display:block;font-size:15px;font-weight:600;color:#bbb;letter-spacing:1px;text-transform:uppercase;margin-top:10px}
.op-hl p{color:#ddd;font-size:15.5px;line-height:1.6;max-width:560px;margin:18px auto 0}
.op-hl .tags{display:flex;flex-wrap:wrap;justify-content:center;gap:8px;margin-top:22px}
.op-hl .tags span{background:rgba(255,255,255,.08);border:1px solid rgba(232,201,122,.3);color:#eee;font-size:12.5px;font-weight:600;padding:6px 13px;border-radius:999px}
/* Feature-Video-Cards (Proof) */
.op-fvgrid{display:grid;grid-template-columns:repeat(2,1fr);gap:22px;max-width:940px;margin:0 auto}
@media(max-width:760px){.op-fvgrid{grid-template-columns:1fr}}
.op-fv{background:#fff;border:1px solid var(--border);border-radius:16px;overflow:hidden;transition:transform .25s,box-shadow .25s}
.op-fv:hover{transform:translateY(-4px);box-shadow:var(--shadow)}
.op-fv .thumb{position:relative;width:100%;padding-top:56.25%;background:linear-gradient(135deg,#1a1a1a,#0d0d0d);cursor:pointer;display:block}
.op-fv .thumb .ply{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:60px;height:60px;border-radius:50%;background:linear-gradient(135deg,#dc2626,#b91c1c);display:grid;place-items:center;box-shadow:0 8px 24px rgba(185,28,28,.5);transition:transform .2s}
.op-fv .thumb:hover .ply{transform:translate(-50%,-50%) scale(1.08)}
.op-fv .thumb .ply svg{width:24px;height:24px;fill:#fff;margin-left:3px}
.op-fv .thumb .badge{position:absolute;top:12px;left:12px;background:rgba(0,0,0,.55);color:#fff;font-size:11px;font-weight:700;letter-spacing:.5px;padding:4px 10px;border-radius:999px;backdrop-filter:blur(4px)}
.op-fv .thumb .ico{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);color:rgba(232,201,122,.14);width:96px;height:96px}
.op-fv .meta{padding:18px 20px}
.op-fv .meta h3{font-size:16.5px;margin-bottom:6px}
.op-fv .meta p{color:var(--mute);font-size:13.5px;line-height:1.55}
/* Lightbox */
.op-lb{position:fixed;inset:0;z-index:120;background:rgba(0,0,0,.85);display:none;align-items:center;justify-content:center;padding:20px}
.op-lb.open{display:flex}
.op-lb .box{position:relative;width:100%;max-width:900px}
.op-lb .frame{position:relative;width:100%;padding-top:56.25%;border-radius:14px;overflow:hidden;background:#000;box-shadow:0 30px 80px rgba(0,0,0,.6)}
.op-lb .frame iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
.op-lb .x{position:absolute;top:-44px;right:0;color:#fff;font-size:30px;line-height:1;cursor:pointer;background:none;border:0;padding:6px}
@media(max-width:560px){.op-lb .x{top:-40px}}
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
.op-pricebox ul li.hl{background:rgba(232,201,122,.1);border:1px solid rgba(232,201,122,.35);border-radius:10px;padding:11px 12px 11px 34px;margin-top:4px}
.op-pricebox ul li.hl::before{left:11px;top:11px}
.op-pricebox ul li.hl b{color:var(--gold)}
.op-pricebox ul li.hl small{display:block;color:#aaa;font-size:12.5px;font-weight:500;margin-top:2px}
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
@media(max-width:560px){.op-hero{padding:44px 0 30px}.op-pricebox{padding:32px 22px}.op-pricebox .price{font-size:56px}.op-hl{padding:32px 22px}}
</style>

<!-- ============ HOOK ============ -->
<section class="op-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:880px;margin:0 auto;text-align:center">
      <span class="op-swbadge" data-reveal><span class="d"></span>SOFTWARE &middot; f&uuml;r den DACH-Markt</span>
      <h1 data-reveal data-reveal-delay="1">Die Software, die dir <span class="op-mark">deine E-Mail-Liste aufbaut</span> &mdash; mit 16 fertigen Freebies.</h1>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:22px auto 0">Optin Pilot ist die All-in-One-Software f&uuml;r deinen Listen-Aufbau: fertige Lead-Magnete, ein Empfehlungssystem, ein eigener Marktplatz und ein Belohnungssystem mit Gamification &mdash; DSGVO-konform, alles in einem Tool. Plus Zugang zur Optin-Pilot-Community. Du startest sofort, ohne selbst etwas erstellen zu m&uuml;ssen.</p>
      <div class="op-audience" data-reveal data-reveal-delay="3">
        <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0112 0v1"/></svg>Coaches &amp; Online-Marketer</span>
        <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2L3 14h7l-1 8 10-12h-7l1-8z"/></svg>Einsteiger im Online-Business</span>
        <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><path d="M16 10a4 4 0 01-8 0"/></svg>Digitale Produkt-Verk&auml;ufer</span>
      </div>
      <div class="op-video" data-reveal data-reveal-delay="4">
        <div class="sv-frame">
          <iframe id="opVid" src="https://player.vimeo.com/video/<?= $vidHero ?>?title=0&amp;byline=0&amp;portrait=0&amp;controls=0&amp;muted=1&amp;autoplay=1&amp;playsinline=1&amp;dnt=1" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen title="Optin Pilot Software Video"></iframe>
          <button type="button" class="sv-cover" id="opCover" aria-label="Video mit Ton abspielen">
            <span class="sv-play"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></span>
            <span class="sv-hint">&#128266; Tippen f&uuml;r Ton &amp; Start</span>
          </button>
        </div>
      </div>
      <div data-reveal data-reveal-delay="5" style="margin-top:32px">
        <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary op-glow op-cta" style="padding:18px 36px;font-size:16px">14 Tage kostenlos testen &rarr;</a>
        <div style="font-size:12.5px;color:var(--mute);margin-top:10px">Danach 299&euro;/Jahr zzgl. MwSt. &middot; jederzeit k&uuml;ndbar &middot; &uuml;ber Digistore24</div>
      </div>
      <div data-reveal data-reveal-delay="5" class="op-trust">
        <span>16 fertige Freebies</span><span>Community inklusive</span><span>DSGVO-konform</span><span>EU-Server</span>
      </div>
    </div>
  </div>
</section>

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
    setTimeout(function(){ if(started) return; player.pause().catch(function(){}); armOverlay(); }, 6000);
  }).catch(function(){ armOverlay(); });
  cover.addEventListener('click', function(){
    started=true; cover.classList.add('gone');
    player.setCurrentTime(0).catch(function(){});
    player.setVolume(1).catch(function(){});
    player.play().catch(function(){});
    try{ window.dataLayer=window.dataLayer||[]; window.dataLayer.push({event:'optinpilot_video_play'}); if(typeof window.plausible==='function') window.plausible('optinpilot_video_play'); }catch(e){}
  });
})();
</script>

<!-- ============ ATTENTION / AGITATE ============ -->
<section style="padding:70px 0;background:linear-gradient(180deg,#fff,var(--surface))">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 44px">
      <span class="chip" data-reveal style="background:#fee2e2;color:#dc2626;border:1px solid #fecaca">Kennst du das?</span>
      <h2 data-reveal data-reveal-delay="1" style="margin-top:14px">Jeder sagt: &bdquo;Bau dir eine Liste auf." <span style="color:#dc2626">Aber keiner sagt, womit.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:14px auto 0">Egal ob Coach, Einsteiger oder Produkt-Verk&auml;ufer &mdash; schon der erste Schritt bremst dich aus: kein fertiges Freebie, f&uuml;nf Tools, die nicht zusammenspielen, und st&auml;ndig die DSGVO-Frage im Nacken.</p>
    </div>
    <div class="op-pain">
      <div class="op-pain-card" data-reveal><div class="x">&#10005;</div><h3>Kein fertiges Freebie</h3><p>Du m&uuml;sstest erst ein Lead-Magnet-Produkt erstellen &mdash; Idee, Text, Design. Das kostet Wochen, die meisten starten nie.</p></div>
      <div class="op-pain-card" data-reveal data-reveal-delay="1"><div class="x">&#10005;</div><h3>F&uuml;nf Tools, kein System</h3><p>Freebie-Tool, E-Mail-Software, Zahlung, Empfehlungen &mdash; alles getrennt, teuer, nichts spielt zusammen.</p></div>
      <div class="op-pain-card" data-reveal><div class="x">&#10005;</div><h3>DSGVO als Dauerrisiko</h3><p>Unsaubere Einwilligungen, fehlende AV-Vertr&auml;ge &mdash; ein Abmahnrisiko bei jedem Opt-in.</p></div>
      <div class="op-pain-card" data-reveal data-reveal-delay="1"><div class="x">&#10005;</div><h3>Liste w&auml;chst zu langsam</h3><p>Jeder Abonnent kostet Werbebudget. Ohne Empfehlungen bleibt Wachstum teuer und z&auml;h.</p></div>
    </div>
  </div>
</section>

<!-- ============ AUTHORITY: 16 Produkte + So funktioniert es ============ -->
<section class="subtle">
  <div class="container">
    <div class="op-hl" data-reveal>
      <div class="big">16<small>fertige Freebie-Produkte in der Software</small></div>
      <p>Du bekommst 16 sofort einsatzbereite Lead-Magnete &mdash; Checklisten, E-Books, Arbeitsbl&auml;tter und sogar <b style="color:var(--gold)">komplette Videokurse</b> in gefragten Nischen wie Abnehmen und Online Geld verdienen. Verschenke sie an deine Besucher und bau vom ersten Tag an deine E-Mail-Liste auf. Kein Erstellen, kein Design, kein Warten.</p>
      <div class="tags"><span>Checklisten</span><span>E-Books</span><span>Arbeitsbl&auml;tter</span><span>&#127909; Komplette Videokurse</span><span>Nische Abnehmen</span><span>Nische Online Geld verdienen</span></div>
    </div>
    <div class="text-center" style="max-width:720px;margin:60px auto 40px">
      <span class="chip chip-gold mb-12" data-reveal>So funktioniert die Software</span>
      <h2 data-reveal data-reveal-delay="1">In 4 Schritten <span class="gold-grad">zur wachsenden Liste.</span></h2>
    </div>
    <div class="grid grid-4">
      <div class="op-step" data-reveal><span class="num">1</span><h3>Freebie ausw&auml;hlen</h3><p>W&auml;hle aus 16 fertigen Produkten &mdash; oder passe sie an. In Minuten startklar.</p></div>
      <div class="op-step" data-reveal data-reveal-delay="1"><span class="num">2</span><h3>Liste aufbauen</h3><p>Besucher tragen sich ein &mdash; sauber und DSGVO-konform. Jeder Eintrag landet in deiner Liste.</p></div>
      <div class="op-step" data-reveal data-reveal-delay="2"><span class="num">3</span><h3>Empfehlungen aktivieren</h3><p>Abonnenten empfehlen weiter und werden belohnt. Deine Liste w&auml;chst von allein.</p></div>
      <div class="op-step" data-reveal data-reveal-delay="3"><span class="num">4</span><h3>Verkaufen &amp; belohnen</h3><p>Eigene Produkte im Marktplatz anbieten, Nutzer mit Gamification aktiv halten.</p></div>
    </div>
  </div>
</section>

<!-- ============ PROOF: Feature-Videos ============ -->
<section>
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 48px">
      <span class="chip chip-gold mb-12" data-reveal>Sieh die Software in Aktion</span>
      <h2 data-reveal data-reveal-delay="1">Kurze Clips. <span class="gold-grad">Jede Funktion in unter 60 Sekunden.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:14px auto 0">Tippe auf ein Video und sieh, wie einfach die Software wirklich ist.</p>
    </div>
    <div class="op-fvgrid">
      <div class="op-fv" data-reveal>
        <div class="thumb op-play" data-vid="<?= $vidFreebie ?>" role="button" tabindex="0" aria-label="Video Freebie-Baukasten abspielen">
          <span class="badge">&#9654; 0:45</span>
          <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
          <span class="ply"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></span>
        </div>
        <div class="meta"><h3>Freebie-Baukasten</h3><p>W&auml;hle ein fertiges Freebie, passe es an und stell es online &mdash; in wenigen Minuten.</p></div>
      </div>
      <div class="op-fv" data-reveal data-reveal-delay="1">
        <div class="thumb op-play" data-vid="<?= $vidReferral ?>" role="button" tabindex="0" aria-label="Video Empfehlungssystem abspielen">
          <span class="badge">&#9654; 0:50</span>
          <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/></svg>
          <span class="ply"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></span>
        </div>
        <div class="meta"><h3>Empfehlungssystem</h3><p>Wie Abonnenten dein Freebie weiterempfehlen und deine Liste automatisch w&auml;chst.</p></div>
      </div>
      <div class="op-fv" data-reveal>
        <div class="thumb op-play" data-vid="<?= $vidMarket ?>" role="button" tabindex="0" aria-label="Video Marktplatz abspielen">
          <span class="badge">&#9654; 0:55</span>
          <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
          <span class="ply"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></span>
        </div>
        <div class="meta"><h3>Eigener Marktplatz</h3><p>Verkaufe eigene digitale Produkte oder kaufe fertige Vorlagen &mdash; direkt im Dashboard.</p></div>
      </div>
      <div class="op-fv" data-reveal data-reveal-delay="1">
        <div class="thumb op-play" data-vid="<?= $vidGamify ?>" role="button" tabindex="0" aria-label="Video Belohnung und Gamification abspielen">
          <span class="badge">&#9654; 0:40</span>
          <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 15a3 3 0 100-6 3 3 0 000 6z"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3"/></svg>
          <span class="ply"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></span>
        </div>
        <div class="meta"><h3>Belohnung &amp; Gamification</h3><p>Punkte, Meilensteine und automatische Belohnungen halten deine Nutzer aktiv.</p></div>
      </div>
    </div>
  </div>
</section>

<!-- Lightbox -->
<div class="op-lb" id="opLb" aria-hidden="true">
  <div class="box">
    <button type="button" class="x" id="opLbX" aria-label="Video schliessen">&times;</button>
    <div class="frame"><div id="opLbMount"></div></div>
  </div>
</div>
<script>
(function(){
  var lb=document.getElementById('opLb'), mount=document.getElementById('opLbMount'), x=document.getElementById('opLbX');
  if(!lb||!mount||!x) return;
  function open(id){
    mount.innerHTML='<iframe src="https://player.vimeo.com/video/'+id+'?title=0&byline=0&portrait=0&autoplay=1&dnt=1" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen style="position:absolute;inset:0;width:100%;height:100%;border:0"></iframe>';
    lb.classList.add('open'); lb.setAttribute('aria-hidden','false');
  }
  function close(){ lb.classList.remove('open'); lb.setAttribute('aria-hidden','true'); mount.innerHTML=''; }
  document.querySelectorAll('.op-play').forEach(function(el){
    el.addEventListener('click', function(){ open(el.getAttribute('data-vid')); });
    el.addEventListener('keydown', function(e){ if(e.key==='Enter'||e.key===' '){ e.preventDefault(); open(el.getAttribute('data-vid')); } });
  });
  x.addEventListener('click', close);
  lb.addEventListener('click', function(e){ if(e.target===lb) close(); });
  document.addEventListener('keydown', function(e){ if(e.key==='Escape') close(); });
})();
</script>

<!-- ============ AUTHORITY: Vollausstattung ============ -->
<section class="subtle">
  <div class="container">
    <div class="text-center mb-60" style="max-width:720px;margin:0 auto 56px">
      <span class="chip chip-gold mb-12" data-reveal>Was alles drin ist</span>
      <h2 data-reveal data-reveal-delay="1">Eine Software statt <span class="gold-grad">f&uuml;nf Tools.</span></h2>
    </div>
    <div class="grid grid-3">
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-14L4 7m8 4v10M4 7v10l8 4"/></svg></div><h3>16 fertige Freebie-Produkte</h3><p style="color:var(--mute);font-size:14.5px">Sofort einsatzbereite Lead-Magnete &mdash; inkl. kompletter Videokurse (z.B. Abnehmen, Online Geld verdienen). Verschenken, Abonnenten gewinnen, ohne selbst etwas zu erstellen.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4z"/><polyline points="22 6 12 13 2 6"/></svg></div><h3>E-Mail-Listen-Aufbau</h3><p style="color:var(--mute);font-size:14.5px">Opt-in-Seiten und Anbindung an Quentn, ActiveCampaign, Klick-Tipp, Brevo und GetResponse.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/></svg></div><h3>Empfehlungssystem</h3><p style="color:var(--mute);font-size:14.5px">Abonnenten empfehlen weiter, werden belohnt &mdash; korrekt getrackt &uuml;ber mehrere Freebies.</p></div>
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg></div><h3>Eigener Marktplatz</h3><p style="color:var(--mute);font-size:14.5px">Digitale Produkte kaufen und verkaufen. Inhalte inkl. Videokurse landen automatisch im Dashboard.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 15a3 3 0 100-6 3 3 0 000 6z"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3"/></svg></div><h3>Belohnung &amp; Gamification</h3><p style="color:var(--mute);font-size:14.5px">Punkte, Meilensteine und automatische Belohnungen halten deine Abonnenten aktiv &mdash; ohne dein Zutun.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></div><h3>Anti-Spam-Schutz</h3><p style="color:var(--mute);font-size:14.5px">Wegwerf-Mail-Blockierung, IP-Rate-Limits, Honeypot-Felder &mdash; echte Nutzer werden nicht ausgebremst.</p></div>
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg></div><h3>3 Dashboards</h3><p style="color:var(--mute);font-size:14.5px">Kunden-, Lead- und Admin-Ansicht &mdash; jeder sieht genau das, was er braucht.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg></div><h3>DSGVO-konform</h3><p style="color:var(--mute);font-size:14.5px">Explizite Einwilligungen, saubere Datenverarbeitung, AV-Vertrag &mdash; auf DACH zugeschnitten.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12" y2="18"/></svg></div><h3>Mobil optimiert</h3><p style="color:var(--mute);font-size:14.5px">Alle Oberfl&auml;chen f&uuml;r Smartphones optimiert &mdash; Touch-Targets, responsive Layouts.</p></div>
    </div>
  </div>
</section>

<!-- ============ PROOF: Community ============ -->
<section>
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 36px">
      <span class="chip chip-gold mb-12" data-reveal>Inklusive</span>
      <h2 data-reveal data-reveal-delay="1">Du bekommst nicht nur Software. <span class="gold-grad">Du bekommst eine Community.</span></h2>
    </div>
    <div style="max-width:720px;margin:0 auto">
      <div class="op-bonus" data-reveal>
        <span class="tag">COMMUNITY</span>
        <h3>Exklusiver Zugang zur Optin-Pilot-Community</h3>
        <p>Tausche dich mit anderen Coaches, Einsteigern und Marketern aus. Erprobte Freebie- und Listen-Aufbau-Strategien, direkter Support und regelm&auml;&szlig;ige Updates &mdash; alles an einem Ort.</p>
      </div>
    </div>
  </div>
</section>

<!-- ============ SALE: Preis ============ -->
<section id="preis" style="background:linear-gradient(135deg,var(--gold-bg),#fff);padding:80px 0">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 36px">
      <span class="chip chip-gold mb-12" data-reveal>14 Tage kostenlos testen</span>
      <h2 data-reveal data-reveal-delay="1">Erst testen. <span class="gold-grad">Dann entscheiden.</span></h2>
    </div>
    <div data-reveal data-reveal-delay="2">
      <div class="op-pricebox">
        <div class="trybadge">&#127381; 14 Tage gratis</div>
        <div class="label">Optin Pilot &middot; Vollzugang</div>
        <div class="price">299&euro;<small>zzgl. MwSt. &middot; pro Jahr &middot; nach der Testphase &middot; jederzeit k&uuml;ndbar</small></div>
        <ul>
          <li><b>16 fertige Freebie-Produkte</b> &middot; inkl. Videokursen</li>
          <li>E-Mail-Listen-Aufbau &amp; Opt-in-Seiten</li>
          <li>Empfehlungssystem</li>
          <li>Eigener Marktplatz (Digistore24)</li>
          <li>Belohnungssystem &amp; Gamification</li>
          <li>E-Mail-Integrationen (Quentn, AC, Klick-Tipp, Brevo, GetResponse)</li>
          <li>Anti-Spam-Schutz</li>
          <li>Kunden-, Lead- &amp; Admin-Dashboards</li>
          <li>Mobil optimiert &middot; DSGVO-konform &middot; AV-Vertrag</li>
          <li class="hl"><b>&#127881; Exklusiver Community-Zugang inklusive</b><small>Austausch, erprobte Strategien &amp; direkter Support</small></li>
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
      <details><summary>Was genau ist Optin Pilot?</summary><p>Eine All-in-One-Software f&uuml;r deinen E-Mail-Listen-Aufbau: 16 fertige Freebies, ein Empfehlungssystem, ein eigener Marktplatz und ein Belohnungssystem mit Gamification &mdash; alles in einem Tool statt f&uuml;nf getrennter Dienste.</p></details>
      <details><summary>F&uuml;r wen ist die Software gedacht?</summary><p>F&uuml;r Coaches und Online-Marketer, f&uuml;r Einsteiger im Online-Business und f&uuml;r alle, die digitale Produkte verkaufen. Du brauchst keine Technik-Kenntnisse und kein fertiges Freebie &mdash; du startest sofort.</p></details>
      <details><summary>Wie funktioniert die 14-Tage-Testphase?</summary><p>Du startest &uuml;ber Digistore24 mit vollem Zugang zu allen Features. Innerhalb der ersten 14 Tage kannst du jederzeit kostenlos k&uuml;ndigen &mdash; erst danach wird die Jahreslizenz (299&euro; zzgl. MwSt.) berechnet.</p></details>
      <details><summary>Was sind die 16 fertigen Produkte?</summary><p>16 sofort einsatzbereite Freebies &mdash; Checklisten, E-Books, Arbeitsbl&auml;tter und darunter auch komplette Videokurse in gefragten Nischen wie Abnehmen und Online Geld verdienen. Du verschenkst sie an deine Besucher, um deine Liste aufzubauen, und kannst sie bei Bedarf anpassen.</p></details>
      <details><summary>Wie hilft mir das Empfehlungssystem?</summary><p>Deine Abonnenten empfehlen dein Freebie weiter und erhalten daf&uuml;r Belohnungen. Das System trackt alles korrekt und l&auml;sst deine Liste wachsen, ohne dass du mehr Werbebudget einsetzen musst.</p></details>
      <details><summary>Was kann ich im Marktplatz machen?</summary><p>Du verkaufst eigene digitale Produkte oder kaufst fertige Vorlagen. Gekaufte Inhalte inkl. Videokurse landen automatisch in deinem Dashboard. Die Zahlung l&auml;uft &uuml;ber Digistore24.</p></details>
      <details><summary>Was bringt die Gamification?</summary><p>Punkte, Meilensteine und automatische Belohnungen halten deine Abonnenten aktiv und motiviert. Erreichte Ziele l&ouml;sen sofort eine Belohnung aus &mdash; vollautomatisch.</p></details>
      <details><summary>Ist das DSGVO-konform?</summary><p>Ja. Alle Prozesse sind auf den DACH-Markt zugeschnitten: explizite Einwilligungen, saubere Datenverarbeitung und AV-Vertr&auml;ge inklusive.</p></details>
    </div>
  </div>
</section>

<!-- FINAL CTA -->
<section style="background:linear-gradient(135deg,var(--gold-bg),#fff);position:relative;overflow:hidden">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:680px;margin:0 auto;text-align:center">
      <h2 data-reveal>Die Software, die deine Liste <span class="gold-grad">endlich zum Wachsen bringt.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 28px">16 fertige Freebies &middot; 14 Tage kostenlos testen &middot; danach 299&euro;/Jahr zzgl. MwSt. &middot; jederzeit k&uuml;ndbar</p>
      <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary op-glow op-cta" data-reveal data-reveal-delay="2" style="padding:18px 36px;font-size:16px">14 Tage kostenlos testen &rarr;</a>
    </div>
  </div>
</section>

<!-- STICKY MOBILE CTA -->
<div class="op-sticky">
  <div class="p">14 Tage gratis <small>danach 299&euro;/Jahr zzgl. MwSt.</small></div>
  <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary op-glow op-cta">Testen &rarr;</a>
</div>

<!-- SOCIAL-PROOF-BADGE -->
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

<!-- Pageview-Tracker -->
<script>
(function(){try{
  var ref='';try{ref=document.referrer?new URL(document.referrer).hostname:''}catch(e){}
  fetch('/api/v1/track/pageview',{method:'POST',headers:{'Content-Type':'application/json'},keepalive:true,body:JSON.stringify({page:'optinpilot',ref:ref})}).catch(function(){});
}catch(e){}})();
</script>

<?php require __DIR__.'/_exit-popup.php'; ?>
<?php require __DIR__.'/_layout-end.php'; ?>
