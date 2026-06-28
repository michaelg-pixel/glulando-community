<?php
/**
 * /webinar — Webinar-Landingpage (Lead-Funnel: Anmeldung -> Webinarraum)
 * Fokus: maximale Optin-Conversion. Nav + Standard-Footer ausgeblendet,
 * nur Logo oben + Mini-Footer (Rechtliches) unten. Mobile-first.
 *
 * OPTIN: Der Anmelde-Slot (#gl-webinar) wird von webinar-embed.js befuellt.
 *        -> data-webinar="SLUG" unten anpassen, sobald Webinar angelegt ist.
 *        -> Script-Tag ist bereits eingebunden (community.glulando.de).
 *
 * v1.2 28.06.2026: Texte an neue Strategie angepasst (Software 699€/Jahr + Coaching 1.999€).
 * v1.1 28.06.2026: + DS24-Promocode-Script (product_id 685858, adjust_domain).
 * v1.0 28.06.2026: Erstausgabe.
 */
$meta = [
  'title'       => 'Kostenloses Webinar &mdash; Deine eigene KI-Community mit fertigen Kursen &amp; Affiliate-Produkten',
  'description' => 'Gratis-Webinar: Wie du in 60 Sekunden eine fertige KI-Community aufbaust, eigene Kurse anbietest und Affiliate-Produkte automatisch monetarisierst. Live-Demo + Q&A. Jetzt Platz sichern.',
  'canonical'   => 'https://glulando.de/webinar',
  'active'      => 'webinar',
];
require __DIR__ . '/_layout-start.php';

// ── Konfiguration ────────────────────────────────────────────────
$webinarSlug = 'ki-community';   // TODO: an echten Webinar-Slug anpassen
$embedApi    = 'community.glulando.de';
?>
<style>
/* Nav + Standard-Footer NUR auf dieser Seite ausblenden (kein Eingriff in shared Layouts) */
.nav{display:none!important}
footer:not(.wb-mini-footer){display:none!important}

/* Schlanker Logo-Header statt Nav (keine Ablenkung) */
.wb-top{position:sticky;top:0;z-index:60;background:rgba(255,255,255,.9);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);border-bottom:1px solid var(--border)}
.wb-top .wt-inner{max-width:1000px;margin:0 auto;padding:14px 22px;display:flex;align-items:center;justify-content:space-between}
.wb-top .logo{font-size:17px}
.wb-top .wt-badge{font-size:12px;font-weight:700;color:var(--accent);display:inline-flex;align-items:center;gap:6px}
.wb-top .wt-badge::before{content:"";width:7px;height:7px;border-radius:50%;background:var(--accent);box-shadow:0 0 0 4px rgba(26,140,99,.18);animation:pulse 2s infinite}
@media(max-width:560px){.wb-top .wt-badge{display:none}}

/* HERO */
.wb-hero{padding:54px 0 40px;position:relative}
.wb-hero .container{position:relative;z-index:2}
.wb-grid{display:grid;grid-template-columns:1.05fr .95fr;gap:48px;align-items:center;max-width:1040px;margin:0 auto}
@media(max-width:920px){.wb-grid{grid-template-columns:1fr;gap:32px;max-width:600px}}
.wb-eyebrow{display:inline-flex;align-items:center;gap:8px;padding:6px 14px;border-radius:999px;background:#e8f5ec;border:1px solid #a8d8be;color:#15803d;font-size:13px;font-weight:700;letter-spacing:.2px;margin-bottom:18px}
.wb-eyebrow .dot{width:7px;height:7px;border-radius:50%;background:#16a34a;animation:pulse 2s infinite}
.wb-hero h1{font-size:clamp(1.85rem,4.6vw,3.05rem);margin-bottom:18px}
.wb-hero .lead{font-size:clamp(1rem,1.5vw,1.18rem);color:var(--mute);margin-bottom:24px}
.wb-hero .wb-mark{background:linear-gradient(135deg,#b88a30,#e8c97a 60%,#f3d98e);background-clip:text;-webkit-background-clip:text;-webkit-text-fill-color:transparent;color:transparent}
.wb-points{list-style:none;display:flex;flex-direction:column;gap:13px;margin:0 0 8px}
.wb-points li{display:flex;align-items:flex-start;gap:11px;font-size:15px;color:var(--ink-2);line-height:1.5}
.wb-points li svg{width:22px;height:22px;flex-shrink:0;color:var(--accent);margin-top:1px}

/* OPTIN-KARTE */
.wb-optin{background:#fff;border:1px solid var(--border-2);border-radius:20px;padding:30px 26px;box-shadow:0 24px 60px -18px rgba(15,15,15,.18)}
.wb-optin .wo-head{text-align:center;margin-bottom:18px}
.wb-optin .wo-head .tag{display:inline-block;background:var(--gold-bg);border:1px solid var(--gold);color:#8a6a1f;font-size:11px;font-weight:800;letter-spacing:1px;padding:5px 13px;border-radius:999px;margin-bottom:12px;text-transform:uppercase}
.wb-optin .wo-head h2{font-size:21px;margin-bottom:6px}
.wb-optin .wo-head p{color:var(--mute);font-size:13.5px;line-height:1.5}
/* Slot fuer webinar-embed.js — Skeleton/Fallback bis JS laedt */
.wb-embed-slot{min-height:220px}
.wb-embed-fallback{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:26px 10px;text-align:center;color:var(--mute);font-size:13.5px}
.wb-embed-fallback .spin{width:30px;height:30px;border:3px solid var(--border-2);border-top-color:var(--gold-2);border-radius:50%;animation:wbspin .8s linear infinite}
@keyframes wbspin{to{transform:rotate(360deg)}}
.wb-optin .wo-trust{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 16px;margin-top:16px;color:var(--dim);font-size:12px}
.wb-optin .wo-trust span{display:inline-flex;align-items:center;gap:5px}
.wb-optin .wo-trust span::before{content:"\2713";color:var(--accent);font-weight:900}

/* SOCIAL PROOF STRIP */
.wb-proof{background:var(--surface);border-top:1px solid var(--border);border-bottom:1px solid var(--border)}
.wb-proof .container{display:flex;flex-wrap:wrap;justify-content:center;gap:14px 40px;padding:26px 22px;text-align:center}
.wb-proof .wp-stat{display:flex;flex-direction:column;gap:2px}
.wb-proof .wp-stat b{font-size:26px;font-weight:900;color:var(--ink);letter-spacing:-1px}
.wb-proof .wp-stat span{font-size:12.5px;color:var(--mute);font-weight:600}

/* AGENDA */
.wb-agenda{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;max-width:980px;margin:0 auto}
@media(max-width:820px){.wb-agenda{grid-template-columns:1fr;max-width:520px}}
.wb-ag-card{background:#fff;border:1px solid var(--border);border-radius:16px;padding:26px 22px;position:relative;transition:transform .25s,box-shadow .25s}
.wb-ag-card:hover{transform:translateY(-3px);box-shadow:var(--shadow)}
.wb-ag-card .num{width:38px;height:38px;border-radius:11px;background:var(--gold-bg);border:1px solid var(--gold);color:#8a6a1f;display:grid;place-items:center;font-weight:900;font-size:16px;margin-bottom:14px}
.wb-ag-card h3{font-size:16.5px;margin-bottom:7px}
.wb-ag-card p{color:var(--mute);font-size:14px;line-height:1.55}

/* HOST */
.wb-host{max-width:760px;margin:0 auto;background:#fff;border:1px solid var(--border);border-radius:18px;padding:30px 28px;display:flex;gap:22px;align-items:center}
@media(max-width:600px){.wb-host{flex-direction:column;text-align:center;gap:16px}}
.wb-host .wh-av{width:84px;height:84px;border-radius:50%;flex-shrink:0;background:linear-gradient(135deg,var(--gold),#f3d98e);display:grid;place-items:center;font-size:34px;font-weight:900;color:var(--ink);box-shadow:0 8px 22px -6px rgba(232,201,122,.7)}
.wb-host h3{font-size:18px;margin-bottom:6px}
.wb-host p{color:var(--mute);font-size:14.5px;line-height:1.6}

/* FAQ */
.wb-faq details{border-bottom:1px solid var(--border);padding:18px 0}
.wb-faq summary{cursor:pointer;font-weight:700;font-size:15.5px;list-style:none;display:flex;justify-content:space-between;align-items:center;gap:14px;color:var(--ink)}
.wb-faq summary::after{content:"+";font-size:23px;color:var(--mute);font-weight:300;flex-shrink:0}
.wb-faq details[open] summary::after{content:"\2212"}
.wb-faq details p{margin-top:11px;color:var(--mute);font-size:14px;line-height:1.6}

/* FINAL CTA */
.wb-final{background:linear-gradient(135deg,var(--gold-bg),#fff);position:relative;overflow:hidden}
.wb-final .container{position:relative;z-index:2}
.wb-scroll-cta{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:16px 34px;border-radius:10px;background:var(--gold);color:var(--ink);font-weight:800;font-size:16px;box-shadow:0 10px 28px -8px rgba(232,201,122,.7);transition:transform .2s,box-shadow .2s,background .2s;cursor:pointer}
.wb-scroll-cta:hover{transform:translateY(-2px);background:var(--gold-2);box-shadow:0 16px 38px -8px rgba(232,201,122,.85)}

/* STICKY MOBILE CTA */
.wb-sticky{position:fixed;bottom:0;left:0;right:0;background:#fff;border-top:1px solid var(--border-2);padding:11px 16px;display:flex;gap:12px;align-items:center;justify-content:space-between;box-shadow:0 -8px 32px rgba(0,0,0,.08);z-index:80}
.wb-sticky .p{font-weight:800;font-size:14px;color:var(--ink);line-height:1.2}
.wb-sticky .p small{display:block;color:var(--mute);font-weight:500;font-size:11px;margin-top:2px}
.wb-sticky .b{padding:11px 18px;border-radius:9px;background:var(--gold);color:var(--ink);font-weight:800;font-size:13.5px;flex-shrink:0;cursor:pointer}
@media(min-width:920px){.wb-sticky{display:none}}

/* MINI FOOTER */
.wb-mini-footer{background:var(--surface);border-top:1px solid var(--border);padding:26px 0;margin-bottom:64px}
@media(min-width:920px){.wb-mini-footer{margin-bottom:0}}
.wb-mini-footer .mf{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;font-size:13px;color:var(--mute)}
.wb-mini-footer .mf a{color:var(--mute);transition:color .15s}
.wb-mini-footer .mf a:hover{color:var(--ink)}
.wb-mini-footer .mf-links{display:flex;gap:20px;flex-wrap:wrap}
@media(max-width:560px){.wb-mini-footer .mf{justify-content:center;text-align:center}}

@media(max-width:560px){.wb-hero{padding:36px 0 28px}.wb-optin{padding:24px 18px}}
</style>

<!-- LOGO-HEADER (statt Nav) -->
<div class="wb-top">
  <div class="wt-inner">
    <a href="/" class="logo"><span class="logo-mark">g</span><span>glulando</span></a>
    <span class="wt-badge">Live-Webinar &middot; kostenlos</span>
  </div>
</div>

<!-- HERO + OPTIN -->
<section class="wb-hero">
  <div class="mesh"></div>
  <div class="container">
    <div class="wb-grid">
      <!-- LINKS: Pitch -->
      <div>
        <span class="wb-eyebrow" data-reveal><span class="dot"></span>Gratis-Webinar &middot; 45 Minuten &middot; inkl. Live-Demo</span>
        <h1 data-reveal data-reveal-delay="1">Deine fertige KI-Community &mdash; <span class="wb-mark">eigene Kurse, Affiliate-Produkte, automatisch.</span></h1>
        <p class="lead" data-reveal data-reveal-delay="2">Ich zeige dir live, wie du in 60&nbsp;Sekunden eine fertige Community aufbaust, deine eigenen Kurse und Produkte einbindest &mdash; und die KI den Rest &uuml;bernimmt. F&uuml;r 699&nbsp;&euro;/Jahr. Ohne Agentur, ohne T&auml;gliches Posten.</p>
        <ul class="wb-points" data-reveal data-reveal-delay="3">
          <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20 6L9 17l-5-5"/></svg><span>Wie du <strong>eigene Videokurse</strong> direkt in deiner Community verkaufst</span></li>
          <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20 6L9 17l-5-5"/></svg><span>Das <strong>60-Sekunden-Setup</strong> live mitverfolgen &mdash; fertige Community in Echtzeit</span></li>
          <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20 6L9 17l-5-5"/></svg><span>Wie du <strong>100+ Affiliate-Produkte</strong> automatisch monetarisierst</span></li>
          <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20 6L9 17l-5-5"/></svg><span>Live <strong>Q&amp;A</strong>: stell deine Fragen direkt im Chat</span></li>
        </ul>
      </div>

      <!-- RECHTS: Optin-Karte -->
      <div data-reveal data-reveal-delay="2">
        <div class="wb-optin" id="anmeldung">
          <div class="wo-head">
            <span class="tag">Platz sichern</span>
            <h2>Jetzt kostenlos anmelden</h2>
            <p>W&auml;hle deinen Termin &mdash; Zugang kommt sofort.</p>
          </div>

          <!-- OPTIN-SLOT: wird von webinar-embed.js befuellt -->
          <div class="wb-embed-slot">
            <div id="gl-webinar"
                 data-webinar="<?= htmlspecialchars($webinarSlug) ?>"
                 data-variant="A"
                 data-mode="both"
                 data-api="<?= htmlspecialchars($embedApi) ?>">
              <div class="wb-embed-fallback">
                <div class="spin" aria-hidden="true"></div>
                <span>Anmeldeformular wird geladen&hellip;</span>
              </div>
            </div>
          </div>

          <div class="wo-trust">
            <span>100% kostenlos</span><span>Kein Risiko</span><span>DSGVO-konform</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- SOCIAL PROOF STRIP -->
<div class="wb-proof">
  <div class="container">
    <div class="wp-stat"><b>45&nbsp;Min</b><span>kompakt &amp; auf den Punkt</span></div>
    <div class="wp-stat"><b>60&nbsp;Sek</b><span>Live-Setup einer Community</span></div>
    <div class="wp-stat"><b>699&nbsp;&euro;</b><span>pro Jahr &mdash; alles inklusive</span></div>
    <div class="wp-stat"><b>0&euro;</b><span>Teilnahme komplett gratis</span></div>
  </div>
</div>

<!-- AGENDA -->
<section>
  <div class="container">
    <div class="text-center" style="max-width:680px;margin:0 auto 48px">
      <span class="chip chip-gold mb-12" data-reveal>Das erwartet dich</span>
      <h2 data-reveal data-reveal-delay="1">Drei Dinge, die du danach <span class="gold-grad">sofort umsetzen kannst.</span></h2>
    </div>
    <div class="wb-agenda">
      <div class="wb-ag-card" data-reveal><div class="num">1</div><h3>Deine Community in 60 Sekunden</h3><p>Ich baue live eine fertige KI-Community auf &mdash; mit Branding, KI-Experten und Autoposter. Du siehst jeden Klick in Echtzeit.</p></div>
      <div class="wb-ag-card" data-reveal data-reveal-delay="1"><div class="num">2</div><h3>Kurse &amp; Produkte einbinden</h3><p>Wie du deine eigenen Videokurse und 100+ Affiliate-Produkte direkt in der Community platzierst und automatisch monetarisierst.</p></div>
      <div class="wb-ag-card" data-reveal data-reveal-delay="2"><div class="num">3</div><h3>Dein Fahrplan &amp; Coaching-Option</h3><p>Konkreter Plan f&uuml;r dein Online-Business ab Tag&nbsp;1. Plus: wie das optionale Gruppen-Coaching (1.999&nbsp;&euro;) dich beim Skalieren begleitet.</p></div>
    </div>
  </div>
</section>

<!-- HOST -->
<section class="subtle">
  <div class="container">
    <div class="wb-host" data-reveal>
      <div class="wh-av">M</div>
      <div>
        <h3>Dein Host &mdash; 14 Jahre Online-Marketing</h3>
        <p>Gr&uuml;nder von Glulando. Seit 14 Jahren selbstst&auml;ndig in der Online-Marketing-Nische. Ich habe Videokurse, WordPress-Plugins und Software-Produkte verkauft &mdash; und wei&szlig; was wirklich funktioniert. Im Webinar zeige ich dir kein Theorie-Gerede, sondern das System das ich selbst nutze &mdash; live und zum Mitmachen.</p>
      </div>
    </div>
  </div>
</section>

<!-- FAQ -->
<section>
  <div class="container">
    <div class="text-center" style="max-width:680px;margin:0 auto 32px">
      <span class="chip chip-gold mb-12" data-reveal>H&auml;ufige Fragen</span>
      <h2 data-reveal data-reveal-delay="1">Kurz beantwortet.</h2>
    </div>
    <div class="wb-faq" style="max-width:720px;margin:0 auto" data-reveal>
      <details><summary>Kostet das Webinar etwas?</summary><p>Nein. Die Teilnahme ist komplett kostenlos. Du brauchst nur eine E-Mail-Adresse, um deinen Zugangslink zu erhalten.</p></details>
      <details><summary>Wie lange dauert es?</summary><p>Rund 45&nbsp;Minuten plus eine offene Q&amp;A-Runde am Ende, in der du deine Fragen direkt im Chat stellen kannst.</p></details>
      <details><summary>Was kostet die Software nach dem Webinar?</summary><p>Glulando kostet 699&nbsp;&euro; pro Jahr. Darin enthalten sind die Community-Software, das Videokurs-Modul, KI-Experten und der Autoposter. Keine versteckten Kosten.</p></details>
      <details><summary>Gibt es auch Coaching?</summary><p>Ja. Wer beim Aufbau begleitet werden m&ouml;chte, kann das optionale Gruppen-Coaching f&uuml;r 1.999&nbsp;&euro; dazubuchen. Kein Pflicht &mdash; der Mehrwert des Webinars steht im Vordergrund.</p></details>
      <details><summary>Brauche ich Vorkenntnisse?</summary><p>Nein. Das Webinar ist f&uuml;r Einsteiger gemacht. Du musst weder programmieren k&ouml;nnen noch vorher etwas einrichten.</p></details>
      <details><summary>Muss ich live dabei sein?</summary><p>Empfohlen ja &mdash; besonders f&uuml;r die Live-Demo und die Q&amp;A. Nach der Anmeldung w&auml;hlst du den Termin, der dir am besten passt.</p></details>
      <details><summary>Ist meine Anmeldung DSGVO-konform?</summary><p>Ja. Deine Daten werden ausschlie&szlig;lich f&uuml;r den Webinar-Zugang verwendet. Newsletter erh&auml;ltst du nur, wenn du das beim Anmelden ausdr&uuml;cklich best&auml;tigst.</p></details>
    </div>
  </div>
</section>

<!-- FINAL CTA -->
<section class="wb-final">
  <div class="mesh"></div>
  <div class="container">
    <div style="max-width:640px;margin:0 auto;text-align:center">
      <h2 data-reveal>Bereit, dein eigenes <span class="gold-grad">Online-Business aufzubauen?</span></h2>
      <p class="lead" data-reveal data-reveal-delay="1" style="margin:16px auto 26px">Sichere dir jetzt deinen kostenlosen Platz im Live-Webinar &mdash; und sieh live wie Glulando (699&nbsp;&euro;/Jahr) deine fertige Community in 60&nbsp;Sekunden aufbaut.</p>
      <button class="wb-scroll-cta" data-reveal data-reveal-delay="2" onclick="document.getElementById('anmeldung').scrollIntoView({behavior:'smooth',block:'center'})">Jetzt Platz sichern &rarr;</button>
    </div>
  </div>
</section>

<!-- STICKY MOBILE CTA -->
<div class="wb-sticky">
  <div class="p">Kostenloses Webinar <small>45 Min &middot; Live-Demo &middot; 0&euro;</small></div>
  <button class="b" onclick="document.getElementById('anmeldung').scrollIntoView({behavior:'smooth',block:'center'})">Anmelden &rarr;</button>
</div>

<!-- MINI-FOOTER (nur Rechtliches) -->
<footer class="wb-mini-footer">
  <div class="container">
    <div class="mf">
      <div>&copy; <?= date('Y') ?> Glulando</div>
      <div class="mf-links">
        <a href="/legal/impressum">Impressum</a>
        <a href="/legal/datenschutz">Datenschutz</a>
        <a href="/legal/agb">AGB</a>
        <a href="/legal/widerrufsbelehrung">Widerruf</a>
      </div>
    </div>
  </div>
</footer>

<!-- Webinar-Embed: befuellt #gl-webinar mit Termin-Auswahl + Anmeldeformular -->
<script src="https://<?= htmlspecialchars($embedApi) ?>/assets/js/webinar-embed.js" defer></script>

<!-- Digistore24 Promocode-Tracking (Affiliate-Provision via Domain) -->
<script src="https://www.digistore24-scripts.com/service/digistore.js"></script>
<script type="text/javascript">
digistorePromocode( { "product_id": 685858, "adjust_domain": true } );
</script>

<!-- Anonymer Pageview-Tracker (aggregiert, kein Cookie) -->
<script>
(function(){try{
  var ref='';try{ref=document.referrer?new URL(document.referrer).hostname:''}catch(e){}
  fetch('/api/v1/track/pageview',{method:'POST',headers:{'Content-Type':'application/json'},keepalive:true,body:JSON.stringify({page:'webinar',ref:ref})}).catch(function(){});
}catch(e){}})();
</script>

<?php require __DIR__ . '/_layout-end.php'; ?>
