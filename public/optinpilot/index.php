<?php
// /optinpilot – Workshop-Anmeldeseite (statisch, kein Framework)
// Texte Meta-Ads-konform: keine Ergebnis-/Einkommensversprechen, keine
// unterstellten persoenlichen Merkmale, keine falsche Verknappung.
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Kostenloser Online-Workshop: E-Mail-Liste aufbauen mit Leadmagneten | OptinPilot</title>
<meta name="description" content="Kostenloser Online-Workshop zum Ansehen: Wie eine E-Mail-Liste aufgebaut wird – mit fertigen Videokursen und PDFs als Leadmagnet und einem internen Empfehlungsprogramm. Ohne Verkaufsangebot.">
<meta name="theme-color" content="#070b12">
<meta property="og:title" content="Kostenloser Online-Workshop: E-Mail-Liste aufbauen">
<meta property="og:description" content="Leadmagnet, Optin-Strecke, Empfehlungsprogramm – Schritt für Schritt gezeigt. Kostenlos, ohne Verkaufsangebot.">
<meta property="og:type" content="website">
<link rel="canonical" href="https://glulando.de/optinpilot/">
<style>
*,*::before,*::after{box-sizing:border-box}
:root{
  --bg:#070b12;--bg2:#0d1320;--card:#121a2b;--line:#1e2a40;
  --tx:#eaf0fa;--mut:#9aa8c0;--acc:#22c55e;--acc2:#38bdf8;
  --r:16px;--max:1080px;
}
html,body{margin:0;padding:0}
body{background:var(--bg);color:var(--tx);font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;line-height:1.6;-webkit-font-smoothing:antialiased;overflow-x:hidden}
img{max-width:100%;display:block}
a{color:var(--acc2)}
.wrap{width:100%;max-width:var(--max);margin:0 auto;padding:0 20px}
section{padding:56px 0}
h1,h2,h3{line-height:1.2;margin:0 0 14px;letter-spacing:-.02em}
h1{font-size:clamp(26px,6vw,44px);font-weight:800}
h2{font-size:clamp(23px,5vw,36px);font-weight:800}
h3{font-size:18px;font-weight:700}
p{margin:0 0 14px;color:var(--mut)}
.lead{font-size:clamp(16px,4vw,19px);color:#c3cede}
.hl{color:var(--acc)}
/* Header */
.top{position:sticky;top:0;z-index:40;background:rgba(7,11,18,.85);backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
.top .wrap{display:flex;align-items:center;justify-content:space-between;height:60px}
.brand{font-weight:800;letter-spacing:-.02em;font-size:17px}
.brand span{color:var(--acc)}
.tag{font-size:12px;color:var(--mut);display:none}
@media(min-width:640px){.tag{display:block}}
/* Hero */
.hero{position:relative;padding:40px 0 8px}
.hero::after{content:"";position:absolute;inset:-120px 0 auto;height:420px;background:radial-gradient(60% 60% at 50% 0,rgba(34,197,94,.18),transparent 70%);pointer-events:none;z-index:-1}
.badge{display:inline-flex;align-items:center;gap:8px;background:rgba(34,197,94,.12);border:1px solid rgba(34,197,94,.35);color:#7ff0a8;font-size:13px;font-weight:600;padding:7px 14px;border-radius:999px;margin-bottom:18px}
.dot{width:8px;height:8px;border-radius:50%;background:var(--acc);box-shadow:0 0 0 0 rgba(34,197,94,.6);animation:p 2s infinite}
@keyframes p{70%{box-shadow:0 0 0 9px rgba(34,197,94,0)}100%{box-shadow:0 0 0 0 rgba(34,197,94,0)}}
.ticks{list-style:none;margin:18px 0 0;padding:0;display:grid;gap:10px}
.ticks li{position:relative;padding-left:30px;color:#c3cede;font-size:15px}
.ticks li::before{content:"✓";position:absolute;left:0;top:-1px;width:20px;height:20px;border-radius:50%;background:rgba(34,197,94,.15);color:var(--acc);font-size:12px;display:grid;place-items:center;font-weight:700}
/* Grid Hero */
.hgrid{display:grid;gap:28px;align-items:start}
@media(min-width:900px){
  .hgrid{grid-template-columns:1fr 1fr;gap:40px}
  .hcol{position:sticky;top:76px}
}
/* Video */
.video{position:relative;aspect-ratio:16/9;border-radius:var(--r);border:1px solid var(--line);background:linear-gradient(160deg,#141d31,#0b1120);overflow:hidden;margin-bottom:22px}
.video iframe{position:absolute;top:0;left:0;width:100%;height:100%;border:0;display:block}
/* Formkarte */
.formcard{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:20px;box-shadow:0 24px 60px -30px rgba(0,0,0,.9)}
.formcard h3{margin-bottom:4px}
.formcard .sub{font-size:14px;margin-bottom:16px}
#gl-webinar{min-height:180px}
.mini{font-size:12px;color:#7d8aa1;text-align:center;margin:14px 0 0}
/* Karten */
.cards{display:grid;gap:16px}
@media(min-width:700px){.cards{grid-template-columns:repeat(2,1fr)}}
@media(min-width:1000px){.cards.four{grid-template-columns:repeat(4,1fr)}}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:22px}
.card .n{font-size:12px;font-weight:700;color:var(--acc);letter-spacing:.08em;margin-bottom:8px}
.card p{margin:0;font-size:15px}
.ico{font-size:24px;margin-bottom:10px}
/* Trust-Block */
.trust{background:var(--bg2);border-top:1px solid var(--line);border-bottom:1px solid var(--line)}
.note{border-left:3px solid var(--acc);padding:4px 0 4px 16px;color:#c3cede}
/* Host */
.host{display:flex;gap:18px;align-items:flex-start;flex-wrap:wrap}
.ava{width:64px;height:64px;border-radius:50%;background:linear-gradient(140deg,var(--acc),var(--acc2));display:grid;place-items:center;font-weight:800;color:#06210f;font-size:22px;flex:0 0 auto}
/* FAQ */
details{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px 18px;margin-bottom:10px}
summary{cursor:pointer;font-weight:600;list-style:none;font-size:15px}
summary::-webkit-details-marker{display:none}
summary::after{content:"+";float:right;color:var(--acc);font-weight:700}
details[open] summary::after{content:"–"}
details p{margin:12px 0 0;font-size:15px}
/* CTA Button */
.btn{display:block;width:100%;text-align:center;background:var(--acc);color:#06210f;font-weight:800;font-size:16px;padding:16px 22px;border-radius:12px;text-decoration:none;border:0}
.btn:hover{filter:brightness(1.08)}
/* Sticky Mobile Bar */
.bar{position:fixed;left:0;right:0;bottom:0;z-index:50;padding:10px 16px calc(10px + env(safe-area-inset-bottom));background:rgba(7,11,18,.94);backdrop-filter:blur(10px);border-top:1px solid var(--line);transform:translateY(120%);transition:transform .25s}
.bar.on{transform:none}
@media(min-width:900px){.bar{display:none}}
footer{border-top:1px solid var(--line);padding:26px 0 96px;text-align:center;font-size:13px;color:#7d8aa1}
.flinks{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 18px}
.flinks a{color:#9aa8c0;text-decoration:none}
.flinks a:hover{color:var(--acc)}
.disc{max-width:720px;margin:0 auto;font-size:12px;line-height:1.6;color:#6f7c93}
</style>
</head>
<body>

<header class="top">
  <div class="wrap">
    <div class="brand">Optin<span>Pilot</span></div>
    <div class="tag">Kostenloser Online-Workshop</div>
  </div>
</header>

<section class="hero">
  <div class="wrap hgrid">
    <div>
      <div class="badge"><span class="dot"></span> Kostenlos &middot; Online &middot; Ohne Verkaufsangebot</div>
      <h1>E-Mail-Liste aufbauen – mit <span class="hl">fertigen Leadmagneten</span> und einem internen Empfehlungsprogramm</h1>
      <p class="lead">Ein kostenloser Online-Workshop zum Ansehen. Gezeigt wird, wie eine Software für den Aufbau einer E-Mail-Liste eingesetzt wird – von der Auswahl des Leadmagneten bis zum eingetragenen Kontakt.</p>
      <ul class="ticks">
        <li>Videokurse und PDFs sind bereits als Leadmagnet enthalten</li>
        <li>Ein internes Empfehlungsprogramm lädt Kontakte zum Weitergeben ein</li>
        <li>Für den Einstieg geeignet und für alle, die schon länger online arbeiten</li>
        <li>Kein Verkaufsangebot und kein Verkaufsgespräch am Ende</li>
        <li>Jeder Schritt wird am Bildschirm gezeigt &middot; Dauer: rund 60 Minuten</li>
      </ul>
    </div>

    <div class="hcol">
      <div class="video">
        <iframe
          src="https://iframe.mediadelivery.net/embed/646432/a87372f1-9d59-4aa8-b1a3-11fc951f7184?autoplay=false&amp;preload=true&amp;responsive=true"
          title="Kurzes Video zum Workshop"
          loading="lazy"
          allow="accelerometer;gyroscope;autoplay;encrypted-media;picture-in-picture;"
          allowfullscreen></iframe>
      </div>

      <div class="formcard" id="anmeldung">
        <h3>Kostenlos anmelden</h3>
        <p class="sub">Startzeit auswählen, Name und E-Mail eintragen. Der Zugangslink kommt per E-Mail.</p>
        <div id="gl-webinar" data-webinar="optin-pilot" data-variant="A" data-api="community.glulando.de"></div>
        <p class="mini">Kostenlos &middot; Kein Abo &middot; Abmeldung jederzeit möglich</p>
      </div>
    </div>
  </div>
</section>

<section>
  <div class="wrap">
    <h2>Inhalte des Workshops</h2>
    <p class="lead" style="max-width:660px">Vier Bausteine, die im Workshop von Anfang bis Ende durchgegangen werden.</p>
    <div class="cards four" style="margin-top:28px">
      <div class="card">
        <div class="n">BAUSTEIN 01</div>
        <h3>Der Leadmagnet</h3>
        <p>Videokurse und PDFs sind in der Software bereits enthalten. Gezeigt wird, wie daraus ein passender Leadmagnet ausgewählt und eingebunden wird.</p>
      </div>
      <div class="card">
        <div class="n">BAUSTEIN 02</div>
        <h3>Die Optin-Strecke</h3>
        <p>Seite, Formular, Bestätigungsmail und Auslieferung: der komplette Weg vom Klick bis zum eingetragenen Kontakt – mobil optimiert.</p>
      </div>
      <div class="card">
        <div class="n">BAUSTEIN 03</div>
        <h3>Das Empfehlungsprogramm</h3>
        <p>Die Software bringt ein internes Empfehlungsprogramm mit: Eingetragene Kontakte erhalten einen persönlichen Link und können den Leadmagnet weitergeben. Empfehlungen werden automatisch zugeordnet.</p>
      </div>
      <div class="card">
        <div class="n">BAUSTEIN 04</div>
        <h3>Die Liste</h3>
        <p>Was nach dem Eintrag passiert: Kontakte verwalten, nach Interesse sortieren und erneut anschreiben – ohne zusätzliche Tools.</p>
      </div>
    </div>
  </div>
</section>

<section class="trust">
  <div class="wrap">
    <div class="cards">
      <div>
        <h2>Ein Workshop, kein Verkaufstermin</h2>
        <p class="note">Am Ende folgt kein Angebot, kein Countdown und kein Verkaufsgespräch. Der Workshop zeigt die Funktionen und den Ablauf – mehr ist nicht geplant.</p>
        <p style="margin-top:18px">Gezeigt wird die Software so, wie sie im Alltag eingesetzt wird. Ergebnisse hängen von Umsetzung, Angebot und Zielgruppe ab und lassen sich nicht vorhersagen.</p>
      </div>
      <div class="cards" style="grid-template-columns:1fr">
        <div class="card">
          <div class="ico">🌱</div>
          <h3>Für den Einstieg</h3>
          <p>Ein eigenes Produkt ist nicht nötig, die Leadmagnete sind enthalten. Technische Vorkenntnisse werden nicht vorausgesetzt – jeder Schritt wird gezeigt.</p>
        </div>
        <div class="card">
          <div class="ico">🚀</div>
          <h3>Für Fortgeschrittene</h3>
          <p>Mehrere Leadmagnete parallel betreiben, Listen sauber trennen, Abläufe automatisieren und das Empfehlungsprogramm gezielt einsetzen.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<section>
  <div class="wrap">
    <div class="host">
      <div class="ava">MG</div>
      <div style="flex:1;min-width:260px">
        <h3 style="margin-bottom:6px">Michael Gluska</h3>
        <p>Seit über 10 Jahren im Online-Marketing tätig und Entwickler der Software. Im Workshop wird gezeigt, wie die Funktionen aufgebaut sind und wie sie eingesetzt werden – ohne Erfolgsgeschichten und ohne Zahlen-Screenshots.</p>
      </div>
    </div>
  </div>
</section>

<section style="padding-top:0">
  <div class="wrap" style="max-width:760px">
    <h2>Häufige Fragen</h2>
    <details><summary>Ist der Workshop kostenlos?</summary><p>Ja. Es entstehen keine Kosten, es wird keine Zahlungsmethode abgefragt und es besteht kein Abo.</p></details>
    <details><summary>Findet der Workshop live statt?</summary><p>Nein. Der Workshop ist aufgezeichnet und startet zur gewählten Startzeit. Dadurch lässt sich ein Zeitpunkt wählen, der in den eigenen Tag passt.</p></details>
    <details><summary>Sind Vorkenntnisse oder eine eigene Website nötig?</summary><p>Nein. Es werden keine technischen Vorkenntnisse vorausgesetzt. Wer bereits online arbeitet, kann bei den Abschnitten zur Automatisierung einsteigen.</p></details>
    <details><summary>Wie funktioniert das Empfehlungsprogramm?</summary><p>Wer sich für einen Leadmagnet einträgt, erhält einen persönlichen Empfehlungslink und kann ihn weitergeben. Neue Eintragungen über diesen Link werden automatisch zugeordnet.</p></details>
    <details><summary>Wird am Ende etwas verkauft?</summary><p>Nein. Es gibt kein Angebot und keine Verkaufspräsentation.</p></details>
    <details><summary>Was passiert mit den angegebenen Daten?</summary><p>Name und E-Mail-Adresse werden für den Zugang zum Workshop verwendet. Weitere E-Mails nur bei ausdrücklicher Zustimmung; eine Abmeldung ist jederzeit über den Link in jeder E-Mail möglich. Details in der Datenschutzerklärung.</p></details>
    <div style="margin-top:26px">
      <a class="btn" href="#anmeldung">Zur kostenlosen Anmeldung</a>
      <p class="mini">Kostenlos &middot; Keine Zahlungsdaten erforderlich</p>
    </div>
  </div>
</section>

<footer>
  <div class="wrap">
    <div class="flinks">
      <a href="/legal/impressum">Impressum</a>
      <a href="/legal/datenschutz">Datenschutz</a>
      <a href="/legal/agb">AGB</a>
      <a href="/legal/widerrufsbelehrung">Widerrufsbelehrung</a>
      <a href="#" data-gl-cookie-settings>Cookie-Einstellungen</a>
    </div>
    <p class="disc" style="margin-top:16px">Hinweis: Dieser Workshop stellt Funktionen einer Software vor. Es werden keine Einkommen, Ergebnisse oder Erfolge zugesichert. Ergebnisse hängen von individuellen Faktoren ab und können nicht vorhergesagt werden.</p>
    <p style="margin-top:12px">&copy; <?= date('Y') ?> Glulando &middot; Diese Seite steht in keiner Verbindung zu Meta Platforms, Facebook oder Instagram.</p>
  </div>
</footer>

<div class="bar" id="glBar"><a class="btn" href="#anmeldung">Kostenlos anmelden</a></div>

<script src="https://community.glulando.de/assets/js/webinar-embed.js" defer></script>
<script src="/optinpilot/cookie-consent.js" defer></script>
<script>
(function(){
  var bar = document.getElementById('glBar');
  var form = document.getElementById('anmeldung');
  if(!bar || !form || !('IntersectionObserver' in window)) return;
  new IntersectionObserver(function(e){
    bar.classList.toggle('on', !e[0].isIntersecting && window.scrollY > 320);
  }, {threshold:0}).observe(form);
})();
</script>
</body>
</html>
