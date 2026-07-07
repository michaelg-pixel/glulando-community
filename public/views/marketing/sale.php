<?php
/**
 * /sale — Sales-Page (Post-Launch, KI-Verkaufsmaschine Positionierung)
 * Fokus: Affiliates + Vendoren, NICHT Community.
 * v2.0: Preis 699 EUR / Jahr zzgl. MwSt. (Jahreslizenz, KEIN Lifetime mehr).
 *       DS24-Produkt 685858. + Funnel/Page-Builder + RAG-Wissensdatenbank.
 * v1.9: Countdown-Ende -> alle CTA-Buttons (.sale-cta) deaktiviert.
 * v1.8: Hero-Video als Teaser (stummes Autoplay -> Pause -> Play-Overlay).
 * v1.3: Nav+Footer ausgeblendet, Mini-Footer, Pageview-Beacon.
 */
$meta=[
  'title'=>'Glulando &mdash; Die KI-Verkaufsmaschine. Verkauft digitale Produkte 24/7.',
  'description'=>'Deine KI verkauft Affiliate- und eigene digitale Produkte rund um die Uhr - automatisch, ohne dass du online sein musst. 699 EUR/Jahr zzgl. MwSt.',
  'canonical'=>'https://glulando.de/sale',
  'active'=>'sale'
];
require __DIR__.'/_layout-start.php';
$ds24Url = 'https://www.digistore24.com/product/685858';
?>
<style>
/* Nav + Standard-Footer NUR auf dieser Seite ausblenden (kein Eingriff in shared Layouts) */
.nav{display:none!important}
footer:not(.sale-mini-footer){display:none!important}
.sale-mini-footer{background:var(--surface);border-top:1px solid var(--border);padding:28px 0}
.sale-mini-footer .mf{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;font-size:13px;color:var(--mute)}
.sale-mini-footer .mf a{color:var(--mute);transition:color .15s}
.sale-mini-footer .mf a:hover{color:var(--ink)}
.sale-mini-footer .mf-links{display:flex;gap:20px;flex-wrap:wrap}
@media(max-width:560px){.sale-mini-footer .mf{justify-content:center;text-align:center}}
.sale-cd{position:sticky;top:0;z-index:100;background:linear-gradient(135deg,#dc2626,#b91c1c);color:#fff;text-align:center;padding:11px 16px;font-size:14px;font-weight:600;display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center;justify-content:center;line-height:1.3;box-shadow:0 4px 14px rgba(185,28,28,.28)}
.sale-cd b{font-weight:800}
.sale-cd .cd-timer{display:inline-flex;gap:6px;font-variant-numeric:tabular-nums}
.sale-cd .cd-timer span{background:rgba(255,255,255,.18);border-radius:6px;padding:3px 8px;font-weight:800;font-size:14px;min-width:44px;display:inline-block;text-align:center}
.sale-cd .cd-timer span small{display:block;font-size:9px;font-weight:600;opacity:.85;letter-spacing:.5px}
@media(max-width:560px){.sale-cd{font-size:12.5px;padding:9px 12px;gap:5px 8px}.sale-cd .cd-timer span{min-width:38px;padding:2px 6px;font-size:12.5px}}
/* Hero-Video (Vimeo, responsive 16:9) */
.sale-video{max-width:680px;margin:32px auto 0}
.sale-video .sv-frame{position:relative;width:100%;padding-top:56.25%;border-radius:16px;overflow:hidden;background:#000;box-shadow:0 20px 50px -16px rgba(0,0,0,.45);border:1px solid var(--border-2)}
.sale-video .sv-frame iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
/* Klick-Fanger + Play-Overlay */
.sale-video .sv-cover{position:absolute;inset:0;z-index:3;cursor:pointer;background:transparent;border:0;padding:0;display:grid;place-items:center;transition:background .3s}
.sale-video .sv-cover.gone{opacity:0;pointer-events:none}
.sale-video .sv-cover::before{content:"";position:absolute;inset:0;background:radial-gradient(circle at center,rgba(0,0,0,.15),rgba(0,0,0,.42));opacity:0;transition:opacity .3s}
.sale-video .sv-cover.armed::before{opacity:1}
.sale-video .sv-play{position:relative;width:84px;height:84px;border-radius:50%;background:linear-gradient(135deg,#dc2626,#b91c1c);display:grid;place-items:center;box-shadow:0 8px 30px rgba(185,28,28,.5);opacity:0;transform:scale(.7);transition:opacity .35s,transform .35s cubic-bezier(.16,1,.3,1)}
.sale-video .sv-cover.armed .sv-play{opacity:1;transform:scale(1);animation:svPulse 1.8s ease-in-out infinite}
.sale-video .sv-play svg{width:34px;height:34px;margin-left:5px;fill:#fff}
@keyframes svPulse{0%,100%{box-shadow:0 0 0 0 rgba(220,38,38,.6),0 8px 30px rgba(185,28,28,.5)}50%{box-shadow:0 0 0 18px rgba(220,38,38,0),0 8px 30px rgba(185,28,28,.5)}}
.sale-video .sv-hint{position:absolute;bottom:16px;left:50%;transform:translateX(-50%);color:#fff;font-size:13px;font-weight:700;letter-spacing:.3px;text-shadow:0 2px 8px rgba(0,0,0,.6);opacity:0;transition:opacity .35s;white-space:nowrap}
.sale-video .sv-cover.armed .sv-hint{opacity:.95}
@media(max-width:560px){.sale-video{margin-top:24px}.sale-video .sv-frame{border-radius:12px}.sale-video .sv-play{width:68px;height:68px}.sale-video .sv-play svg{width:28px;height:28px}}
@media(prefers-reduced-motion:reduce){.sale-video .sv-cover.armed .sv-play{animation:none}}
/* CTA: rot mit weisser Schrift (wie Banner) + pulsierender roter Glow */
.sale-glow{position:relative;background:linear-gradient(135deg,#dc2626,#b91c1c)!important;color:#fff!important;border:0!important;animation:saleGlow 2.2s ease-in-out infinite}
.sale-glow:hover{background:linear-gradient(135deg,#ef4444,#dc2626)!important;color:#fff!important}
@keyframes saleGlow{
  0%,100%{box-shadow:0 0 0 0 rgba(220,38,38,.55),0 6px 18px rgba(185,28,28,.4);transform:translateZ(0) scale(1)}
  50%{box-shadow:0 0 22px 6px rgba(220,38,38,.7),0 8px 26px rgba(185,28,28,.55);transform:translateZ(0) scale(1.025)}
}
.sale-sticky .sale-glow{animation-duration:1.8s}
@media(prefers-reduced-motion:reduce){.sale-glow{animation:none}}
/* Abgelaufen: CTA-Buttons deaktiviert (Glow aus, grau, kein Klick) */
.sale-expired.sale-glow,.sale-expired.sale-glow:hover{background:linear-gradient(135deg,#9ca3af,#6b7280)!important;color:#fff!important;animation:none!important;cursor:not-allowed;pointer-events:none;box-shadow:none!important;transform:none!important;opacity:.9}
/* Social-Proof-Badge unten links (simuliert) */
.sale-proof{position:fixed;left:18px;bottom:20px;z-index:85;max-width:300px;background:#fff;border:1px solid var(--border-2);border-radius:14px;box-shadow:0 12px 32px rgba(0,0,0,.16);padding:12px 30px 12px 12px;display:flex;gap:11px;align-items:center;opacity:0;pointer-events:none;transition:opacity .45s}
.sale-proof.show{opacity:1;pointer-events:auto}
.sale-proof .ic{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;display:grid;place-items:center;flex-shrink:0;font-size:18px;font-weight:900}
.sale-proof .tx{font-size:12.5px;line-height:1.35;color:var(--ink)}
.sale-proof .tx b{font-weight:800}
.sale-proof .tx .meta{display:block;color:var(--mute);font-size:11px;margin-top:2px}
.sale-proof .close{position:absolute;top:5px;right:9px;color:var(--dim);font-size:16px;line-height:1;cursor:pointer}
.sale-proof.warm{animation:spPulse 2.2s ease-in-out infinite}
.sale-proof.hot{border-color:#f0b429;box-shadow:0 12px 32px rgba(220,38,38,.22);animation:spPulse 1.5s ease-in-out infinite}
.sale-proof.hot .ic,.sale-proof.fire .ic{background:linear-gradient(135deg,#dc2626,#b91c1c)}
.sale-proof.fire{border-color:#dc2626;box-shadow:0 0 0 3px rgba(220,38,38,.18),0 14px 36px rgba(220,38,38,.4);animation:spShake .55s ease-in-out infinite}
@keyframes spPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.045)}}
@keyframes spShake{0%,100%{transform:rotate(0)}25%{transform:rotate(-1.4deg)}75%{transform:rotate(1.4deg)}}
@media(max-width:880px){.sale-proof{bottom:84px;left:10px;right:10px;max-width:none}}
@media(prefers-reduced-motion:reduce){.sale-proof.warm,.sale-proof.hot,.sale-proof.fire{animation:none}}
.sale-mark{background:linear-gradient(135deg,#b88a30,#e8c97a 60%,#f3d98e);background-clip:text;-webkit-background-clip:text;-webkit-text-fill-color:transparent;color:transparent}
.sale-hero{padding:80px 0 50px;position:relative}
.sale-trust{display:flex;flex-wrap:wrap;justify-content:center;gap:18px;margin-top:24px;color:var(--mute);font-size:13.5px;font-weight:500}
.sale-trust span{display:inline-flex;align-items:center;gap:6px}
.sale-trust span::before{content:"\2713";color:var(--accent);font-weight:900}
.sale-step{background:#fff;border:1px solid var(--border);border-radius:14px;padding:28px 22px;position:relative;transition:transform .25s,box-shadow .25s}
.sale-step:hover{transform:translateY(-3px);box-shadow:var(--shadow)}
.sale-step .num{position:absolute;top:-16px;left:22px;background:var(--ink);color:var(--gold);width:36px;height:36px;border-radius:50%;display:grid;place-items:center;font-weight:900;font-size:16px;box-shadow:0 4px 12px rgba(15,15,15,.2)}
.sale-step h3{margin-top:10px;margin-bottom:8px}
.sale-step p{color:var(--mute);font-size:14.5px;line-height:1.6}
.sale-target{border:2px solid var(--ink);border-radius:16px;padding:28px;background:#fff;transition:transform .25s,box-shadow .25s}
.sale-target:hover{transform:translateY(-3px);box-shadow:var(--shadow-strong)}
.sale-target .tag{display:inline-block;background:var(--ink);color:var(--gold);padding:5px 14px;border-radius:999px;font-size:11px;letter-spacing:1.5px;font-weight:800;margin-bottom:14px}
.sale-target h3{font-size:20px;margin-bottom:14px}
.sale-target ul{list-style:none;display:flex;flex-direction:column;gap:10px}
.sale-target ul li{display:flex;align-items:flex-start;gap:10px;color:var(--mute);font-size:14.5px;line-height:1.5}
.sale-target ul li::before{content:"\2192";color:var(--accent);font-weight:900;flex-shrink:0}
.sale-pain{display:grid;grid-template-columns:repeat(2,1fr);gap:16px;max-width:880px;margin:0 auto}
@media(max-width:680px){.sale-pain{grid-template-columns:1fr}}
.sale-pain-card{background:#fff;border:1px solid var(--border);border-radius:14px;padding:22px 20px;position:relative}
.sale-pain-card .x{position:absolute;top:-10px;left:20px;background:#fee2e2;color:#dc2626;width:28px;height:28px;border-radius:50%;display:grid;place-items:center;font-size:14px;font-weight:800;border:2px solid #fff;box-shadow:0 2px 8px rgba(220,38,38,.25)}
.sale-pain-card h3{font-size:15.5px;margin:6px 0 6px}
.sale-pain-card p{color:var(--mute);font-size:13.5px;line-height:1.55}
.sale-compare{width:100%;border-collapse:collapse;margin-top:24px;font-size:14.5px;background:#fff;border:1px solid var(--border);border-radius:14px;overflow:hidden}
.sale-compare th,.sale-compare td{padding:16px 14px;border-bottom:1px solid var(--border);text-align:left}
.sale-compare tr:last-child td,.sale-compare tr:last-child th{border-bottom:0;background:var(--gold-bg);font-weight:800}
.sale-compare thead th{background:var(--surface);font-weight:700;font-size:12px;text-transform:uppercase;letter-spacing:.8px;color:var(--mute)}
.sale-compare td.yes{color:var(--accent);font-weight:700}
.sale-bonus{background:#fffbea;border:2px dashed var(--gold);border-radius:16px;padding:24px;margin-bottom:14px;position:relative}
.sale-bonus .tag{display:inline-block;background:var(--ink);color:var(--gold);font-size:10.5px;padding:5px 12px;border-radius:999px;letter-spacing:1.2px;font-weight:800;margin-bottom:10px}
.sale-bonus .val{float:right;text-decoration:line-through;color:var(--mute);font-weight:700;font-size:14px}
.sale-bonus h3{margin:6px 0 8px;font-size:18px}
.sale-bonus p{color:var(--ink-2);font-size:14.5px;line-height:1.55}
.sale-pricebox{background:linear-gradient(180deg,#111,#0a0a0a);color:#fff;border-radius:20px;padding:44px 32px;text-align:center;box-shadow:0 24px 60px -16px rgba(0,0,0,.4);max-width:580px;margin:0 auto}
.sale-pricebox .label{font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:#888;font-weight:700;margin-bottom:14px}
.sale-pricebox .price{font-size:72px;font-weight:900;letter-spacing:-3px;line-height:1;color:var(--gold)}
.sale-pricebox .price sup{font-size:26px;font-weight:800;vertical-align:super;letter-spacing:0}
.sale-pricebox .price small{font-size:15px;font-weight:600;color:#aaa;display:block;margin-top:10px;letter-spacing:.5px}
.sale-pricebox ul{list-style:none;text-align:left;max-width:420px;margin:28px auto;display:flex;flex-direction:column;gap:8px}
.sale-pricebox ul li{padding-left:30px;position:relative;color:#ddd;font-size:14.5px;line-height:1.5}
.sale-pricebox ul li::before{content:"\2713";position:absolute;left:0;top:0;color:var(--gold);font-weight:900;font-size:16px}
.sale-pricebox ul li b{color:var(--gold)}
.sale-pricebox .btn{margin-top:14px;width:100%;max-width:420px;padding:18px 32px;font-size:17px}
.sale-pricebox .pay-meta{color:#777;font-size:12.5px;margin-top:12px}
.sale-faq details{border-bottom:1px solid var(--border);padding:20px 0}
.sale-faq summary{cursor:pointer;font-weight:700;font-size:16px;list-style:none;display:flex;justify-content:space-between;align-items:center;color:var(--ink)}
.sale-faq summary::after{content:"+";font-size:24px;color:var(--mute);font-weight:300;transition:transform .2s}
.sale-faq details[open] summary::after{content:"\2212"}
.sale-faq details p{margin-top:12px;color:var(--mute);font-size:14.5px;line-height:1.6}
.sale-sticky{position:fixed;bottom:0;left:0;right:0;background:#fff;border-top:1px solid var(--border-2);padding:12px 16px;display:flex;gap:12px;align-items:center;justify-content:space-between;box-shadow:0 -8px 32px rgba(0,0,0,.08);z-index:90}
.sale-sticky .p{font-weight:800;font-size:15px;color:var(--ink);line-height:1.2}
.sale-sticky .p small{display:block;color:var(--mute);font-weight:500;font-size:11px;margin-top:2px}
.sale-sticky .btn{padding:12px 18px;font-size:13.5px;width:auto;flex-shrink:0}
@media(min-width:880px){.sale-sticky{display:none}}
@media(max-width:560px){.sale-hero{padding:48px 0 30px}.sale-pricebox{padding:32px 22px}.sale-pricebox .price{font-size:56px}}
</style>

<!-- LAUNCH-COUNTDOWN (sticky top) -->
<div class="sale-cd" id="saleCd">
  <span>&#128293; <b>Launch-Angebot</b> endet am <b>21.06.2026, 23:59 Uhr</b> &mdash; danach 997&euro; j&auml;hrlich</span>
  <span class="cd-timer" id="cdTimer"></span>
</div>
<script>
(function(){
  var end=new Date('2026-06-21T23:59:59+02:00').getTime();
  var t=document.getElementById('cdTimer'),b=document.getElementById('saleCd');
  var expired=false;
  function pad(n){return n<10?'0'+n:n;}
  function expireCtas(){
    if(expired) return; expired=true;
    var ctas=document.querySelectorAll('.sale-cta');
    for(var i=0;i<ctas.length;i++){
      var a=ctas[i];
      a.classList.add('sale-expired');
      a.removeAttribute('href');
      a.setAttribute('aria-disabled','true');
      a.setAttribute('tabindex','-1');
      a.innerHTML=a.getAttribute('data-off')||'Angebot beendet';
    }
  }
  function tick(){
    var d=end-Date.now();
    if(d<=0){
      b.innerHTML='<span>&#128293; <b>Launch-Angebot beendet</b> &mdash; jetzt 997&euro; j\u00e4hrlich</span>';
      expireCtas();
      return;
    }
    var dd=Math.floor(d/864e5),hh=Math.floor(d%864e5/36e5),mm=Math.floor(d%36e5/6e4),ss=Math.floor(d%6e4/1e3);
    t.innerHTML='<span>'+dd+'<small>TAGE</small></span><span>'+pad(hh)+'<small>STD</small></span><span>'+pad(mm)+'<small>MIN</small></span><span>'+pad(ss)+'<small>SEK</small></span>';
    setTimeout(tick,1000);
  }
  tick();
})();
</script>

<!-- HERO -->
<section class="sale-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:880px;margin:0 auto;text-align:center">
      <span class="eyebrow" data-reveal><span class="dot"></span>KI-Verkaufsmaschine &middot; Jahreslizenz &middot; 699&euro; zzgl. MwSt.</span>
      <h1 data-reveal data-reveal-delay="1">Deine KI verkauft digitale Produkte. <span class="sale-mark">24/7. Auch wenn du schl&auml;fst.</span></h1>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Glulando ist die KI-Plattform f&uuml;r <strong>Affiliates und Vendoren</strong>, die digitale Produkte automatisch verkaufen wollen &mdash; ohne Funnel-Tools, ohne t&auml;gliches Posten, ohne 30 Abos. Die KI macht den Verkauf. Du kassierst.</p>
      <div class="sale-video" data-reveal data-reveal-delay="3">
        <div class="sv-frame">
          <iframe id="saleVid" src="https://player.vimeo.com/video/1200776038?title=0&amp;byline=0&amp;portrait=0&amp;controls=0&amp;muted=1&amp;autoplay=1&amp;playsinline=1&amp;dnt=1" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen title="Glulando Video"></iframe>
          <button type="button" class="sv-cover" id="svCover" aria-label="Video mit Ton abspielen">
            <span class="sv-play"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></span>
            <span class="sv-hint">&#128266; Tippen f&uuml;r Ton &amp; Start</span>
          </button>
        </div>
      </div>
      <div data-reveal data-reveal-delay="4" style="margin-top:34px">
        <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary sale-glow sale-cta" data-off="Angebot beendet" style="padding:18px 36px;font-size:16px">Jetzt f&uuml;r 699&euro;/Jahr sichern &rarr;</a>
        <div style="font-size:12.5px;color:var(--mute);margin-top:10px">Einmalzahlung oder Ratenzahlung m&ouml;glich &uuml;ber Digistore24 &middot; Sofort-Zugang</div>
      </div>
      <div data-reveal data-reveal-delay="5" class="sale-trust">
        <span>Jahreslizenz</span><span>Jederzeit k&uuml;ndbar</span><span>DSGVO-konform</span><span>Server in DE</span>
      </div>
    </div>
  </div>
</section>

<!-- Vimeo Player-API: Teaser-Autoplay (stumm, ~6s) -> Pause + Play-Overlay; Klick -> Start mit Ton von vorn -->
<script src="https://player.vimeo.com/api/player.js"></script>
<script>
(function(){
  var iframe=document.getElementById('saleVid'), cover=document.getElementById('svCover');
  if(!iframe || !cover || typeof Vimeo==='undefined'){ if(cover){cover.classList.add('armed');} return; }
  var player=new Vimeo.Player(iframe), started=false, teaserDone=false;

  function armOverlay(){ cover.classList.add('armed'); teaserDone=true; }

  // Teaser: stumm anspielen, nach ~6s pausieren und Overlay zeigen
  player.ready().then(function(){
    player.setVolume(0).catch(function(){});
    player.play().catch(function(){ armOverlay(); }); // falls Autoplay blockiert -> direkt Overlay
    setTimeout(function(){
      if(started) return;
      player.pause().catch(function(){});
      armOverlay();
    }, 6000);
  }).catch(function(){ armOverlay(); });

  // Klick aufs Video: mit Ton von vorn starten
  cover.addEventListener('click', function(){
    started=true;
    cover.classList.add('gone');
    player.setCurrentTime(0).catch(function(){});
    player.setVolume(1).catch(function(){});
    player.play().catch(function(){});
    try{
      window.dataLayer=window.dataLayer||[];
      window.dataLayer.push({event:'sale_video_play'});
      if(typeof window.plausible==='function') window.plausible('sale_video_play');
    }catch(e){}
  });
})();
</script>

<!-- 3 SCHRITTE -->
<section class="subtle">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 56px">
      <span class="chip chip-gold mb-12" data-reveal>So funktioniert es</span>
      <h2 data-reveal data-reveal-delay="1">3 Schritte. 60 Sekunden. <span class="gold-grad">Dann verkauft die KI.</span></h2>
    </div>
    <div class="grid grid-3">
      <div class="sale-step" data-reveal><span class="num">1</span><h3>Setup in 60 Sek</h3><p>Nische w&auml;hlen, DS24-ID eintragen, eigene Subdomain ist live. AI-Branding, 10 KI-Verk&auml;ufer und 30 Tage Verkaufs-Posts werden automatisch generiert.</p></div>
      <div class="sale-step" data-reveal data-reveal-delay="1"><span class="num">2</span><h3>KI verkauft autonom</h3><p>KI-Verk&auml;ufer posten t&auml;glich Empfehlungen, beantworten Fragen und triggern K&auml;ufe per Push. Jeder Affiliate-Link mit deiner DS24-ID &mdash; du musst nichts tun.</p></div>
      <div class="sale-step" data-reveal data-reveal-delay="2"><span class="num">3</span><h3>Du kassierst</h3><p>Digistore24 zahlt die Provisionen aus. Eigene Produkte werden direkt &uuml;ber deine Subdomain verkauft. Dashboard zeigt: wer kauft, wann, wieviel.</p></div>
    </div>
  </div>
</section>

<!-- ZWEI ZIELGRUPPEN -->
<section>
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 48px">
      <span class="chip chip-gold mb-12" data-reveal>F&uuml;r wen</span>
      <h2 data-reveal data-reveal-delay="1">Zwei Wege, mit Glulando zu verdienen.</h2>
    </div>
    <div class="grid grid-2" style="max-width:980px;margin:0 auto">
      <div class="sale-target" data-reveal>
        <span class="tag">F&Uuml;R AFFILIATES</span>
        <h3>Du verkaufst Produkte anderer Anbieter</h3>
        <ul>
          <li>KI verlinkt Digistore24-Produkte automatisch</li>
          <li>Jede Empfehlung mit deiner DS24-ID getrackt</li>
          <li>30 Tage Verkaufs-Posts ab Tag 1 vorbef&uuml;llt</li>
          <li>Nischenpassender Produkt-Pool automatisch geladen</li>
          <li>Push-Notifications triggern K&auml;ufe direkt aufs Handy</li>
        </ul>
      </div>
      <div class="sale-target" data-reveal data-reveal-delay="1">
        <span class="tag">F&Uuml;R VENDOREN</span>
        <h3>Du verkaufst eigene digitale Produkte</h3>
        <ul>
          <li>Eigene Kurse, Ebooks, Tools direkt einbinden</li>
          <li>KI-Verk&auml;ufer pitchen deine Produkte organisch</li>
          <li>Eigene Subdomain als Verkaufsb&uuml;hne</li>
          <li>Affiliates k&ouml;nnen dein Produkt mitverkaufen</li>
          <li>Stripe / DS24 Anbindung &mdash; Auszahlung direkt an dich</li>
        </ul>
      </div>
    </div>
  </div>
</section>

<!-- PROBLEM -->
<section style="padding:70px 0;background:linear-gradient(180deg,#fff,var(--surface))">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 44px">
      <span class="chip" data-reveal style="background:#fee2e2;color:#dc2626;border:1px solid #fecaca">Das Problem</span>
      <h2 data-reveal data-reveal-delay="1" style="margin-top:14px">Du verkaufst nicht genug. <span style="color:#dc2626">Weil du nicht skalieren kannst.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:14px auto 0">Du kennst es: Links posten, Funnel basteln, Mails schreiben &mdash; und du verkaufst nur, wenn du arbeitest. Sobald du offline bist, steht der Umsatz still.</p>
    </div>
    <div class="sale-pain">
      <div class="sale-pain-card" data-reveal><div class="x">&#10005;</div><h3>Du verkaufst nur, wenn du online bist</h3><p>Posts, DMs, Stories &mdash; alles manuell. Urlaub, krank, Kinder? Umsatz = 0.</p></div>
      <div class="sale-pain-card" data-reveal data-reveal-delay="1"><div class="x">&#10005;</div><h3>Funnel-Tools fressen 300&euro;/Monat</h3><p>ClickFunnels, ActiveCampaign, ChatGPT Plus &mdash; schnell 4.000&euro;/Jahr Fixkosten, bevor du den ersten Euro verdienst.</p></div>
      <div class="sale-pain-card" data-reveal><div class="x">&#10005;</div><h3>Skalierung scheitert an dir</h3><p>Mehr Produkte verkaufen hei&szlig;t mehr Content. Du bist der Flaschenhals.</p></div>
      <div class="sale-pain-card" data-reveal data-reveal-delay="1"><div class="x">&#10005;</div><h3>Affiliate-Sales sind unzuverl&auml;ssig</h3><p>Heute 200&euro;, morgen 0&euro;. Kein System, nur Gl&uuml;ck und Reichweite.</p></div>
    </div>
  </div>
</section>

<!-- LOESUNG -->
<section>
  <div class="container">
    <div class="text-center mb-60" style="max-width:720px;margin:0 auto 56px">
      <span class="chip chip-gold mb-12" data-reveal>Die L&ouml;sung</span>
      <h2 data-reveal data-reveal-delay="1">Eine KI, die nie schl&auml;ft. <span class="gold-grad">Verkauft, w&auml;hrend du lebst.</span></h2>
    </div>
    <div class="grid grid-3">
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="7" r="4"/><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><path d="M22 11h-6M19 8v6"/></svg></div><h3>10 KI-Verk&auml;ufer</h3><p style="color:var(--mute);font-size:14.5px">Nischenpassend generiert. Posten t&auml;glich Empfehlungen mit deinem Affiliate-Link. 24/7 aktiv.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></div><h3>30 Tage Verkaufs-Posts</h3><p style="color:var(--mute);font-size:14.5px">Ab Tag 1 vorbef&uuml;llt. Mix aus Mehrwert und Verkaufs-Triggern &mdash; automatisch geplant.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M16 8l-8 8M8 8l8 8"/></svg></div><h3>Affiliate-Autopilot</h3><p style="color:var(--mute);font-size:14.5px">DS24-Produkte werden automatisch in Posts verlinkt &mdash; mit deiner ID. Sales laufen ohne dein Zutun.</p></div>
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg></div><h3>Push als Verkaufskanal</h3><p style="color:var(--mute);font-size:14.5px">Posts gehen direkt aufs Handy deiner K&auml;ufer. H&ouml;here Open-Rates als E-Mail.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg></div><h3>Funnel- &amp; Page-Builder</h3><p style="color:var(--mute);font-size:14.5px">Landingpages und komplette Verkaufs-Funnel per KI erstellen &mdash; VSL, Split-Bl&ouml;cke, KI-Bilder. Kein externes Tool n&ouml;tig.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg></div><h3>RAG-Wissensdatenbank</h3><p style="color:var(--mute);font-size:14.5px">F&uuml;ttere deine KI mit eigenem Wissen &mdash; PDFs, YouTube, Texte. Die KI-Verk&auml;ufer antworten pr&auml;zise aus deinen Inhalten statt zu halluzinieren.</p></div>
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="13.5" cy="6.5" r="1.5" fill="currentColor"/><circle cx="17.5" cy="10.5" r="1.5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c1.1 0 2-.9 2-2v-.09c0-.9.7-1.6 1.5-1.6.4 0 .8.2 1.1.5A2 2 0 0020 20.5 10 10 0 0012 2z"/></svg></div><h3>Eigene Subdomain</h3><p style="color:var(--mute);font-size:14.5px">White-Label. Deine Marke, deine URL &mdash; keine Plattform-Abh&auml;ngigkeit.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg></div><h3>Vendor-Modul</h3><p style="color:var(--mute);font-size:14.5px">Eigene digitale Produkte direkt einbinden. Stripe/DS24-Anbindung. Sofort verkaufsbereit.</p></div>
    </div>
  </div>
</section>

<!-- VERGLEICHSTABELLE -->
<section class="subtle">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 32px">
      <span class="chip chip-gold mb-12" data-reveal>Was du sparst</span>
      <h2 data-reveal data-reveal-delay="1">Glulando ersetzt 5 Tools.</h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:14px auto 0">Statt f&uuml;nf Abos parallel &mdash; eine Jahreslizenz f&uuml;r alles.</p>
    </div>
    <div style="max-width:780px;margin:0 auto" data-reveal data-reveal-delay="3">
      <table class="sale-compare">
        <thead><tr><th>Tool</th><th>Kosten/Jahr</th><th>Glulando</th></tr></thead>
        <tbody>
          <tr><td>Funnel-Builder (ClickFunnels)</td><td>1.188&euro;</td><td class="yes">&check; inklusive</td></tr>
          <tr><td>E-Mail-Tool (ActiveCampaign)</td><td>588&euro;</td><td class="yes">&check; Push statt Mail</td></tr>
          <tr><td>Content-Scheduler (Buffer)</td><td>180&euro;</td><td class="yes">&check; inklusive</td></tr>
          <tr><td>KI-Abo (ChatGPT Plus)</td><td>240&euro;</td><td class="yes">&check; dein Key</td></tr>
          <tr><td>Branding-Setup (Designer)</td><td>500&euro;</td><td class="yes">&check; AI-generiert</td></tr>
          <tr><th>Summe/Jahr</th><th>~2.696&euro;</th><th class="yes">699&euro; zzgl. MwSt.</th></tr>
        </tbody>
      </table>
    </div>
  </div>
</section>

<!-- BONUS -->
<section>
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 36px">
      <span class="chip chip-gold mb-12" data-reveal>Mit dabei</span>
      <h2 data-reveal data-reveal-delay="1">2 Videokurse direkt in deine Plattform.</h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:14px auto 0">Beide Kurse erscheinen automatisch in deinem Account. Voller Zugang, kein Extra-Login.</p>
    </div>
    <div style="max-width:720px;margin:0 auto">
      <div class="sale-bonus" data-reveal>
        <span class="tag">KURS 1</span><span class="val">Wert 497&euro;</span>
        <h3>KI-Verkaufsmaschine Business System</h3>
        <p>6 Module &middot; ~4 Stunden. Von Nischenwahl bis zum ersten 5-stelligen Affiliate-Monat. Inkl. Landingpage-Templates f&uuml;r 10 Nischen.</p>
      </div>
      <div class="sale-bonus" data-reveal data-reveal-delay="1">
        <span class="tag">KURS 2</span><span class="val">Wert 297&euro;</span>
        <h3>Traffic-Blueprint 2026</h3>
        <p>Organic + Meta Ads Schritt f&uuml;r Schritt. Instagram Reels, TikTok, YouTube Shorts. Content einmal erstellen, drei Kan&auml;le bef&uuml;llen.</p>
      </div>
    </div>
  </div>
</section>

<!-- PREIS -->
<section id="preis" style="background:linear-gradient(135deg,var(--gold-bg),#fff);padding:80px 0">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 36px">
      <span class="chip chip-gold mb-12" data-reveal>Jahreslizenz</span>
      <h2 data-reveal data-reveal-delay="1">Ein Preis. <span class="gold-grad">Alles inklusive.</span></h2>
    </div>
    <div data-reveal data-reveal-delay="2">
      <div class="sale-pricebox">
        <div class="label">Vollzugang</div>
        <div class="price">699&euro;<small>zzgl. MwSt. &middot; pro Jahr &middot; jederzeit k&uuml;ndbar</small></div>
        <ul>
          <li>Glulando-Plattform &middot; volle Jahreslizenz</li>
          <li>10 KI-Verk&auml;ufer + KI-Coach</li>
          <li>30 Tage Verkaufs-Post-Kalender</li>
          <li>Affiliate-Autopilot (Digistore24)</li>
          <li><b>Funnel- &amp; Page-Builder (KI-gest&uuml;tzt)</b></li>
          <li><b>RAG-Wissensdatenbank (PDF, YouTube, Text)</b></li>
          <li>Vendor-Modul (eigene Produkte verkaufen)</li>
          <li>AI-Branding + eigene Subdomain</li>
          <li>Push-Notifications + Mobile-App</li>
          <li><b>+ KI-Verkaufsmaschine Business System</b></li>
          <li><b>+ Traffic-Blueprint 2026</b></li>
        </ul>
        <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary sale-glow sale-cta" data-off="Angebot beendet">Jetzt f&uuml;r 699&euro;/Jahr sichern &rarr;</a>
        <div class="pay-meta">&Uuml;ber Digistore24 &middot; Einmalzahlung oder Ratenzahlung &middot; SEPA, Kreditkarte, PayPal</div>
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
    <div class="sale-faq" style="max-width:780px;margin:0 auto" data-reveal>
      <details><summary>Muss ich technisch begabt sein?</summary><p>Nein. Du registrierst dich, gibst deine Nische und DS24-ID ein, deine Subdomain ist 60 Sekunden sp&auml;ter live. Kein Code, kein Hosting, nichts zu installieren.</p></details>
      <details><summary>Brauche ich eigene Produkte?</summary><p>Nein. Als Affiliate verkaufst du Digistore24-Produkte mit deiner ID &mdash; die KI sucht passende Produkte automatisch aus. Wenn du eigene Produkte hast, kannst du sie zus&auml;tzlich einbinden.</p></details>
      <details><summary>Was ist im Funnel- &amp; Page-Builder enthalten?</summary><p>Du erstellst Landingpages und komplette Verkaufs-Funnel per KI &mdash; inkl. VSL-Preview, Split- und Design-Bl&ouml;cken und KI-generierten Bildern. Damit sparst du dir ClickFunnels &amp; Co. komplett.</p></details>
      <details><summary>Wof&uuml;r ist die RAG-Wissensdatenbank?</summary><p>Du l&auml;dst dein eigenes Wissen hoch &mdash; PDFs, YouTube-Videos oder Texte. Deine KI-Verk&auml;ufer und der KI-Coach antworten dann pr&auml;zise aus deinen Inhalten, statt allgemein oder falsch zu antworten.</p></details>
      <details><summary>Kann ich auch in Raten zahlen?</summary><p>Ja. &Uuml;ber Digistore24 kannst du beim Checkout zwischen Einmalzahlung und Ratenzahlung w&auml;hlen &mdash; den Zugang erh&auml;ltst du in beiden F&auml;llen sofort.</p></details>
      <details><summary>Was kostet die KI nach dem Kauf?</summary><p>Du hinterlegst deinen eigenen API-Key (Claude, OpenAI oder Gemini). Echte AI-Kosten zahlst du direkt beim Anbieter &mdash; meist 5&ndash;20&euro;/Monat. An Glulando zahlst du nur die Jahreslizenz.</p></details>
      <details><summary>Wie schnell kommen die ersten Sales?</summary><p>Das h&auml;ngt vom Traffic ab. Glulando ist die Verkaufsmaschine &mdash; du brauchst Besucher (organic &uuml;ber TikTok/Instagram oder Ads). Der mitgelieferte Traffic-Blueprint zeigt beides.</p></details>
      <details><summary>Was unterscheidet Glulando von Skool oder Circle?</summary><p>Skool und Circle sind Community-Tools &mdash; du musst posten und moderieren. Glulando ist eine Verkaufsmaschine &mdash; die KI postet und verkauft autonom. Plus Funnel-Builder und Wissensdatenbank inklusive.</p></details>
      <details><summary>Ist das DSGVO-konform?</summary><p>Ja. KI-Posts sind als &bdquo;&#129302; KI&ldquo; gekennzeichnet (EU KI-VO Art. 50), Affiliate-Links als &bdquo;&#128226; Anzeige&ldquo; (UWG &sect; 5a). Server in Deutschland.</p></details>
      <details><summary>Kann ich Glulando weiterverkaufen?</summary><p>Ja, &uuml;ber das Partner-Programm. 30% Provision auf jeden Verkauf, den du vermittelst.</p></details>
    </div>
  </div>
</section>

<!-- FINAL CTA -->
<section style="background:linear-gradient(135deg,var(--gold-bg),#fff);position:relative;overflow:hidden">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:680px;margin:0 auto;text-align:center">
      <h2 data-reveal>Bereit, die KI f&uuml;r dich <span class="gold-grad">verkaufen zu lassen?</span></h2>
      <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 28px">699&euro; zzgl. MwSt. pro Jahr &middot; Einmalzahlung oder Ratenzahlung &middot; Sofort-Zugang</p>
      <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary sale-glow sale-cta" data-off="Angebot beendet" data-reveal data-reveal-delay="2" style="padding:18px 36px;font-size:16px">Jetzt sichern &rarr;</a>
    </div>
  </div>
</section>

<!-- STICKY MOBILE CTA -->
<div class="sale-sticky">
  <div class="p">699&euro; <small>zzgl. MwSt. &middot; pro Jahr</small></div>
  <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary sale-glow sale-cta" data-off="Vorbei">Sichern &rarr;</a>
</div>

<!-- SOCIAL-PROOF-BADGE (simuliert, Launchphase) -->
<div class="sale-proof" id="saleProof" aria-hidden="true"></div>
<script>
(function(){
  var end=new Date('2026-06-21T23:59:59+02:00').getTime();
  var box=document.getElementById('saleProof'); if(!box) return;
  var names=['Lukas M.','Anna K.','Tobias R.','Sandra W.','Michael B.','Julia S.','Daniel F.','Nina H.','Markus L.','Laura P.','Stefan G.','Lena T.','Kevin Z.','Sarah D.','Andreas N.','Melanie V.','Patrick O.','Vanessa E.','Christian J.','Jana U.'];
  var cities=['Berlin','Hamburg','M\u00fcnchen','K\u00f6ln','Wien','Z\u00fcrich','Frankfurt','Stuttgart','Leipzig','Dresden','Graz','Basel','Bremen','Hannover','N\u00fcrnberg','Linz','Salzburg','Bern','Essen','Dortmund'];
  var prods=['Glulando Jahreslizenz','das 699&euro;-Angebot','den Jahres-Zugang','die KI-Verkaufsmaschine'];
  var hideT=null;
  function rnd(a){return a[Math.floor(Math.random()*a.length)];}
  function level(){
    var days=(end-Date.now())/864e5;
    if(days<=0) return null;
    if(days<1)  return {cls:'fire',min:3500,max:6000};
    if(days<3)  return {cls:'fire',min:6500,max:11000};
    if(days<7)  return {cls:'hot', min:10000,max:17000};
    if(days<14) return {cls:'warm',min:16000,max:26000};
    return {cls:'',min:24000,max:42000};
  }
  function pop(){
    var u=level(); if(!u) return; /* nach Ende: stoppen */
    box.className='sale-proof '+u.cls;
    var mins=Math.floor(Math.random()*14)+1;
    box.innerHTML='<div class="ic">&#10003;</div><div class="tx"><b>'+rnd(names)+'</b> aus '+rnd(cities)+'<br>hat gerade <b>'+rnd(prods)+'</b> gesichert<span class="meta">vor '+mins+' Min</span></div><span class="close" onclick="document.getElementById(\'saleProof\').classList.remove(\'show\')">&times;</span>';
    requestAnimationFrame(function(){box.classList.add('show');});
    clearTimeout(hideT);
    hideT=setTimeout(function(){box.classList.remove('show');},5500);
    setTimeout(pop, Math.random()*(u.max-u.min)+u.min);
  }
  setTimeout(pop,6000);
})();
</script>

<!-- MINI-FOOTER (nur Rechtliches) -->
<footer class="sale-mini-footer">
  <div class="container">
    <div class="mf">
      <div>&copy; <?= date('Y') ?> Glulando</div>
      <div class="mf-links">
        <a href="/legal/impressum">Impressum</a>
        <a href="/legal/datenschutz">Datenschutz</a>
        <a href="/legal/agb">AGB</a>
      </div>
    </div>
  </div>
</footer>

<!-- Anonymer Pageview-Tracker (aggregiert, kein Cookie) -->
<script>
(function(){try{
  var ref='';try{ref=document.referrer?new URL(document.referrer).hostname:''}catch(e){}
  fetch('/api/v1/track/pageview',{method:'POST',headers:{'Content-Type':'application/json'},keepalive:true,body:JSON.stringify({page:'sale',ref:ref})}).catch(function(){});
}catch(e){}})();
</script>

<?php require __DIR__.'/_exit-popup.php'; ?>
<?php require __DIR__.'/_layout-end.php'; ?>
