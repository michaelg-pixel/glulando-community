<?php
/**
 * /memberpilot — Sales-Page fuer das WordPress-Plugin "MemberPilot".
 * Ziel: 5€-Einstiegsprodukt ueber DS24 (Produkt 700807) als Lead-Magnet in die Glulando-Community.
 * Aufbau analog /sale: Standard-Nav per CSS ausgeblendet, eigener Logo-Header,
 * Mini-Footer mit Rechtslinks. Goldstil ueber shared CSS-Variablen aus _layout-start.
 * v1.1 12.06.2026: Video-Platzhalter ersetzt durch natives <video> /uploads/memberpilot.mp4.
 * v1.2 12.06.2026: Digistore24 Promocode-Script (Produkt 700807) eingebunden.
 * v1.3 15.06.2026: DS24-Compliance — "keine Folgekosten" -> "kein Abo".
 * v1.4 15.06.2026: CTA-URL um Voucher-Parameter ?voucher=memberpilotraba erweitert.
 * v1.5 15.06.2026: Exit-Intent-Popup (_exit-popup-mp.php) eingebunden.
 * v1.6 16.06.2026: DS24-Compliance — Community-Zugang im Final-CTA auf "fuer die Dauer der Aktion" begrenzt.
 * v2.0 30.06.2026: Preis von 0€ auf 5€ zzgl. MwSt. umgestellt. Voucher entfernt.
 *      Alle "geschenkt/gratis/kostenlos"-Aussagen auf "nur 5€" angepasst.
 * v2.1 30.06.2026: CTA-URL wieder mit Voucher-Parameter ?voucher=memberpilotraba (auf Wunsch).
 */
$meta = [
  'title'       => 'MemberPilot &mdash; Kompletter Kursbereich f&uuml;r WordPress &middot; nur 5&euro; statt 199&euro;/Jahr',
  'description' => 'MemberPilot: SaaS-Mitgliederbereich f&uuml;r WordPress mit Videokursen, KI-Kursgenerator, Quizzes, Zertifikaten &amp; Digistore24. Sonst 199&euro;/Jahr &mdash; jetzt einmalig nur 5&euro; &uuml;ber Glulando.',
  'canonical'   => 'https://glulando.de/memberpilot',
  'active'      => 'memberpilot',
];
require __DIR__.'/_layout-start.php';
$ds24Url = 'https://www.digistore24.com/product/700807?voucher=memberpilotraba';
?>
<style>
/* Standard-Nav + Standard-Footer NUR auf dieser Seite ausblenden */
.nav{display:none!important}
footer:not(.mp-mini-footer){display:none!important}
/* Eigener schlanker Logo-Header */
.mp-head{border-bottom:1px solid var(--border);padding:18px 0}
.mp-head .in{display:flex;align-items:center;justify-content:space-between}
.mp-head .logo{display:flex;align-items:center;gap:10px;font-weight:800;font-size:18px;color:var(--ink)}
.mp-head .logo-mark{width:32px;height:32px;border-radius:9px;background:var(--gold);display:grid;place-items:center;color:var(--ink);font-weight:900;font-size:18px;box-shadow:0 4px 12px -4px rgba(232,201,122,.6)}
.mp-head .hcta{font-size:14px;font-weight:700;color:#8a6a1f}
/* Hero */
.mp-hero{padding:70px 0 46px;text-align:center;position:relative}
.mp-price{display:inline-flex;align-items:baseline;gap:16px;margin:8px 0 26px}
.mp-price .old{font-size:22px;color:var(--mute);text-decoration:line-through}
.mp-price .new{font-size:clamp(44px,9vw,68px);font-weight:900;letter-spacing:-2px;line-height:1}
.mp-price .new small{display:block;font-size:13px;font-weight:600;color:var(--mute);letter-spacing:.3px;margin-top:6px}
/* Video */
.mp-video{max-width:760px;margin:34px auto 0}
.mp-videobox{position:relative;aspect-ratio:16/9;border-radius:var(--r);overflow:hidden;background:var(--ink);box-shadow:var(--shadow-strong);border:1px solid var(--border)}
.mp-videobox video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block}
.mp-vcover{position:absolute;inset:0;cursor:pointer;z-index:2;transition:opacity .25s}
.mp-vcover::before{content:"";position:absolute;inset:0;background:radial-gradient(120% 120% at 50% 40%,rgba(232,201,122,.32),transparent 62%)}
.mp-vcover.hide{opacity:0;pointer-events:none}
.mp-play{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:74px;height:74px;border-radius:50%;background:#fff;display:flex;align-items:center;justify-content:center;box-shadow:0 10px 30px rgba(0,0,0,.3);transition:transform .15s}
.mp-vcover:hover .mp-play{transform:translate(-50%,-50%) scale(1.08)}
.mp-play::after{content:"";margin-left:5px;border-style:solid;border-width:13px 0 13px 22px;border-color:transparent transparent transparent var(--gold-2)}
.mp-vlabel{position:absolute;left:50%;bottom:20px;transform:translateX(-50%);color:#fff;font-size:14px;font-weight:600;text-align:center;width:90%;text-shadow:0 1px 8px rgba(0,0,0,.5)}
.mp-vcap{text-align:center;font-size:13px;color:var(--mute);margin-top:12px}
/* Why-free */
.mp-why{background:var(--gold-bg);border:1px solid var(--gold);border-radius:var(--r);padding:34px 28px;max-width:760px;margin:0 auto;text-align:center}
.mp-why p{color:var(--ink-2);font-size:16px;margin-bottom:12px;line-height:1.65}
.mp-why p:last-child{margin-bottom:0}
/* Community-Block */
.mp-comm{background:var(--ink);color:#fff;border-radius:var(--r);padding:46px 30px;text-align:center}
.mp-comm h2{color:#fff}
.mp-comm .lead{color:#b9c0d6;margin:0 auto 28px}
.mp-commgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}
.mp-commitem{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:12px;padding:22px 18px}
.mp-commitem .ic{font-size:26px;margin-bottom:10px}
.mp-commitem h3{color:#fff;font-size:16px;margin-bottom:6px}
.mp-commitem p{font-size:14px;color:#b9c0d6;line-height:1.5}
/* Spar-Tabelle */
.mp-save{max-width:680px;margin:0 auto;background:#fff;border:1px solid var(--border);border-radius:var(--r);box-shadow:var(--shadow);overflow:hidden}
.mp-saverow{display:flex;justify-content:space-between;align-items:center;padding:15px 24px;border-bottom:1px solid var(--border);font-size:15px;gap:12px}
.mp-saverow span:first-child{color:var(--mute)}
.mp-saverow span:last-child{font-weight:700;white-space:nowrap}
.mp-saverow.sum{background:var(--surface)}
.mp-saverow.sum span:first-child{color:var(--ink);font-weight:700}
.mp-saverow.sum span:last-child{text-decoration:line-through;color:var(--mute)}
.mp-saverow.you{border-bottom:0;background:var(--gold-bg-strong)}
.mp-saverow.you span{color:var(--ink);font-weight:900;font-size:18px}
.mp-savenote{text-align:center;font-size:13.5px;color:var(--mute);margin:18px auto 0;max-width:560px;line-height:1.55}
/* Mini-Footer */
.mp-mini-footer{background:var(--surface);border-top:1px solid var(--border);padding:28px 0}
.mp-mini-footer .mf{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;font-size:13px;color:var(--mute)}
.mp-mini-footer .mf a{color:var(--mute);transition:color .15s}
.mp-mini-footer .mf a:hover{color:var(--ink)}
.mp-mini-footer .mf-links{display:flex;gap:20px;flex-wrap:wrap}
@media(max-width:680px){.mp-commgrid{grid-template-columns:1fr}}
@media(max-width:560px){.mp-hero{padding:44px 0 30px}.mp-price{flex-direction:column;align-items:center;gap:4px}.mp-mini-footer .mf{justify-content:center;text-align:center}}
</style>

<!-- LOGO-HEADER (ohne Menue) -->
<header class="mp-head">
  <div class="container in">
    <a href="/" class="logo"><span class="logo-mark">g</span><span>glulando</span></a>
    <a href="#holen" class="hcta">Jetzt sichern &rarr;</a>
  </div>
</header>

<!-- HERO -->
<section class="mp-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;max-width:880px">
    <span class="eyebrow" data-reveal><span class="dot"></span>&#127873; Einf&uuml;hrungspreis &middot; MemberPilot f&uuml;r WordPress</span>
    <h1 data-reveal data-reveal-delay="1">Dein kompletter Kursbereich f&uuml;r WordPress &mdash; <span class="gold-grad">f&uuml;r nur 5&nbsp;&euro;.</span></h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:22px auto 0">MemberPilot verwandelt WordPress in eine moderne Kursplattform: Videokurse, KI-Kursgenerator, Quizzes, Zertifikate und Digistore24-Anbindung. Sonst 199&nbsp;&euro;/Jahr.</p>
    <div class="mp-price" data-reveal data-reveal-delay="3">
      <span class="old">199&nbsp;&euro;/Jahr</span>
      <span class="new">5&nbsp;&euro;<small>zzgl. MwSt. &middot; einmalig &middot; kein Abo</small></span>
    </div>
    <div id="holen" data-reveal data-reveal-delay="3">
      <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary" style="padding:18px 38px;font-size:16px">Jetzt f&uuml;r 5&nbsp;&euro; sichern &rarr;</a>
      <div style="font-size:12.5px;color:var(--mute);margin-top:12px">&Uuml;ber Digistore24 &middot; Sofort-Download &middot; DSGVO-konform</div>
    </div>

    <!-- VIDEO: natives <video>, Klick-to-Play ueber Overlay. MP4-Passthrough via index.php -->
    <div class="mp-video" data-reveal data-reveal-delay="4">
      <div class="mp-videobox">
        <video id="mpVideo" preload="metadata" playsinline controls
               src="/uploads/memberpilot.mp4#t=0.1">
          Dein Browser unterst&uuml;tzt kein Video. <a href="/uploads/memberpilot.mp4">Video herunterladen</a>.
        </video>
        <div class="mp-vcover" id="mpVcover">
          <div class="mp-play"></div>
          <div class="mp-vlabel">MemberPilot in Aktion &middot; Kurse &middot; KI-Generator &middot; Design-Studio</div>
        </div>
      </div>
      <p class="mp-vcap">Sieh den Mitgliederbereich live in Aktion</p>
    </div>
  </div>
</section>

<!-- WARUM SO GUENSTIG -->
<section class="subtle">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 36px">
      <span class="chip chip-gold mb-12" data-reveal>Ehrlich gesagt</span>
      <h2 data-reveal data-reveal-delay="1">Warum nur 5&nbsp;&euro;?</h2>
    </div>
    <div class="mp-why" data-reveal data-reveal-delay="2">
      <p>Ganz ehrlich: Ich m&ouml;chte dich in die <strong>Glulando-Community</strong> holen. Du bekommst MemberPilot f&uuml;r einen symbolischen Preis &mdash; und daf&uuml;r die Chance, dir zu zeigen, was Glulando f&uuml;r dein Online-Business leisten kann.</p>
      <p>In der Community bekommst du <strong>echten Support</strong> &mdash; f&uuml;r dein Plugin <strong>und</strong> f&uuml;r dein Business. Kein versteckter Haken, keine Abofalle.</p>
    </div>
  </div>
</section>

<!-- FEATURES -->
<section>
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 48px">
      <span class="chip chip-gold mb-12" data-reveal>Funktionen</span>
      <h2 data-reveal data-reveal-delay="1">Was MemberPilot alles kann</h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:14px auto 0">Ein vollwertiger Mitgliederbereich im SaaS-Stil &mdash; direkt in deinem WordPress.</p>
    </div>
    <div class="grid grid-3">
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg></div><h3>Kurse, Module &amp; Lektionen</h3><p style="color:var(--mute);font-size:14.5px">Moderner Videoplayer f&uuml;r YouTube, Vimeo, bunny.net, Wistia oder eigene Videos &mdash; mit Fortschrittsanzeige.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 9h6v6H9z"/><path d="M9 1v4M15 1v4M9 19v4M15 19v4M1 9h4M1 15h4M19 9h4M19 15h4"/></svg></div><h3>KI-Kursgenerator</h3><p style="color:var(--mute);font-size:14.5px">Komplette Kursstruktur inklusive Lektionstexten per Knopfdruck &mdash; OpenAI, Gemini, DeepSeek u.&nbsp;a.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="13.5" cy="6.5" r="2.5"/><circle cx="6.5" cy="11.5" r="2.5"/><circle cx="17" cy="15" r="2.5"/><path d="M2 22c1.5-3 4-4.5 7-4.5"/></svg></div><h3>KI-Design-Studio</h3><p style="color:var(--mute);font-size:14.5px">Den Look deines Mitgliederbereichs per Texteingabe gestalten &mdash; inkl. 3D-Karten-Effekt.</p></div>
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div><h3>Quizzes &amp; Zertifikate</h3><p style="color:var(--mute);font-size:14.5px">Quizzes mit Bestehensgrenze als Pflicht-Bedingung. Automatische, druckbare Zertifikate.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div><h3>Drip-Content</h3><p style="color:var(--mute);font-size:14.5px">Inhalte zeitversetzt freischalten und sequenzielle Freischaltung pro Lektion steuern.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22 6 12 13 2 6"/></svg></div><h3>E-Mail-Sequenzen</h3><p style="color:var(--mute);font-size:14.5px">Onboarding-Mails pro Kurs (manuell oder per KI) + Anbindung an Brevo, KlickTipp, MailerLite u.&nbsp;v.&nbsp;m.</p></div>
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg></div><h3>Kommentare &amp; Fragen</h3><p style="color:var(--mute);font-size:14.5px">Diskussion und Fragen je Lektion &mdash; mit Moderation f&uuml;r saubere Inhalte.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="6"/><path d="M15.5 13.5L17 22l-5-3-5 3 1.5-8.5"/></svg></div><h3>Gamification</h3><p style="color:var(--mute);font-size:14.5px">Punkte und Badges f&uuml;r deine Mitglieder &mdash; f&uuml;r mehr Engagement und Abschlussquote.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg></div><h3>Digistore24-Anbindung</h3><p style="color:var(--mute);font-size:14.5px">Automatische Freischaltung per signierter IPN. Danke-Seiten werden auf Klick erstellt.</p></div>
    </div>
  </div>
</section>

<!-- COMMUNITY-WERT -->
<section>
  <div class="container">
    <div class="mp-comm" data-reveal>
      <h2>Der eigentliche Mehrwert: die Community</h2>
      <p class="lead">Du bekommst nicht nur ein Plugin &mdash; du bekommst Unterst&uuml;tzung. Direkt von mir und der Glulando-Community.</p>
      <div class="mp-commgrid">
        <div class="mp-commitem"><div class="ic">&#128736;&#65039;</div><h3>Plugin-Support</h3><p>Fragen zu Einrichtung, Kursen oder KI-Features? Hier bekommst du Antworten.</p></div>
        <div class="mp-commitem"><div class="ic">&#128200;</div><h3>Business-Support</h3><p>Austausch zu Verkauf, Funnels und Online-Business mit Gleichgesinnten.</p></div>
        <div class="mp-commitem"><div class="ic">&#129309;</div><h3>Echter Austausch</h3><p>Eine aktive Community, die online Geld verdienen will &mdash; und sich gegenseitig hilft.</p></div>
      </div>
    </div>
  </div>
</section>

<!-- SPAREN -->
<section class="subtle">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 36px">
      <span class="chip chip-gold mb-12" data-reveal>Was du sparst</span>
      <h2 data-reveal data-reveal-delay="1">Was dich das normalerweise kostet</h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:14px auto 0">F&uuml;r vergleichbare Funktionen zahlst du bei typischen WordPress-Plugins schnell hunderte Euro im Jahr &mdash; KI-Features sind meist nicht einmal dabei.</p>
    </div>
    <div class="mp-save" data-reveal data-reveal-delay="3">
      <div class="mp-saverow"><span>Kurs- &amp; Mitglieder-Plugin (typisch)</span><span>ab 150&nbsp;&euro;/Jahr</span></div>
      <div class="mp-saverow"><span>KI-Tools f&uuml;r Texte &amp; Bilder separat</span><span>ab 120&nbsp;&euro;/Jahr</span></div>
      <div class="mp-saverow"><span>Quiz- &amp; Zertifikat-Erweiterung</span><span>ab 60&nbsp;&euro;/Jahr</span></div>
      <div class="mp-saverow sum"><span>Zusammen</span><span>&uuml;ber 330&nbsp;&euro;/Jahr</span></div>
      <div class="mp-saverow you"><span>Dein Preis mit MemberPilot</span><span>5&nbsp;&euro;</span></div>
    </div>
    <p class="mp-savenote">Richtwerte vergleichbarer L&ouml;sungen am Markt. MemberPilot b&uuml;ndelt all das in einem Plugin &mdash; KI-Kursgenerator und Design-Studio inklusive. Preis zzgl. MwSt.</p>
  </div>
</section>

<!-- FINAL CTA -->
<section id="preis" style="background:linear-gradient(135deg,var(--gold-bg),#fff)">
  <div class="container">
    <div style="max-width:640px;margin:0 auto;text-align:center">
      <h2 data-reveal>Hol dir MemberPilot &mdash; <span class="gold-grad">f&uuml;r nur 5&nbsp;&euro;.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 28px">Vollst&auml;ndiges Plugin, sofort einsatzbereit, inklusive Zugang zur Glulando-Community f&uuml;r die Dauer der Aktion. Kein Abo. Einmalig nur 5&nbsp;&euro; zzgl. MwSt. &mdash; und du sparst dir hunderte Euro pro Jahr.</p>
      <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary" data-reveal data-reveal-delay="2" style="padding:18px 38px;font-size:16px">Jetzt f&uuml;r 5&nbsp;&euro; sichern &rarr;</a>
      <div data-reveal data-reveal-delay="2" style="font-size:12.5px;color:var(--mute);margin-top:12px">&Uuml;ber Digistore24 &middot; Sofort-Download &middot; DSGVO-konform</div>
    </div>
  </div>
</section>

<!-- MINI-FOOTER (nur Rechtliches) -->
<footer class="mp-mini-footer">
  <div class="container">
    <div class="mf">
      <div>&copy; <?= date('Y') ?> Glulando &middot; Michael Gluska</div>
      <div class="mf-links">
        <a href="/legal/impressum">Impressum</a>
        <a href="/legal/datenschutz">Datenschutz</a>
        <a href="/legal/agb">AGB</a>
        <a href="/legal/widerrufsbelehrung">Widerruf</a>
      </div>
    </div>
  </div>
</footer>

<!-- Video Klick-to-Play + anonymer Pageview-Tracker -->
<script>
(function(){
  var v=document.getElementById('mpVideo'),c=document.getElementById('mpVcover');
  if(v&&c){
    c.addEventListener('click',function(){c.classList.add('hide');v.play();});
    v.addEventListener('play',function(){c.classList.add('hide');});
  }
  try{
    var ref='';try{ref=document.referrer?new URL(document.referrer).hostname:''}catch(e){}
    fetch('/api/v1/track/pageview',{method:'POST',headers:{'Content-Type':'application/json'},keepalive:true,body:JSON.stringify({page:'memberpilot',ref:ref})}).catch(function(){});
  }catch(e){}
})();
</script>

<!-- Digistore24 Promocode (Produkt 700807) -->
<script src="https://www.digistore24-scripts.com/service/digistore.js"></script>
<script type="text/javascript">
digistorePromocode( { "product_id": 700807, "adjust_domain": true } );
</script>

<?php require __DIR__.'/_exit-popup-mp.php'; ?>
<?php require __DIR__.'/_layout-end.php'; ?>
