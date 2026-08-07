<?php
// /optinpilot – Workshop-Anmeldeseite (statisch, kein Framework)
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Kostenloser Workshop: Leads einsammeln &amp; E-Mail-Liste aufbauen | OptinPilot</title>
<meta name="description" content="Kostenloser Online-Workshop: Wie du mit fertigen Leadmagneten (Videokurse &amp; PDFs) automatisch Leads einsammelst und dir eine eigene Liste aufbaust. Kein Pitch, kein Angebot.">
<meta name="theme-color" content="#070b12">
<meta property="og:title" content="Kostenloser Workshop: Deine E-Mail-Liste auf Autopilot">
<meta property="og:description" content="Leadmagnet, Optin-Seite, Liste – live gezeigt. 100 % kostenlos, kein Verkauf.">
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
h1{font-size:clamp(28px,7vw,52px);font-weight:800}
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
@media(min-width:900px){.hgrid{grid-template-columns:1.05fr .95fr;gap:44px}}
/* Video */
.video{position:relative;aspect-ratio:16/9;border-radius:var(--r);border:1px solid var(--line);background:linear-gradient(160deg,#141d31,#0b1120);display:grid;place-items:center;text-align:center;padding:20px;overflow:hidden;margin-bottom:22px}
.play{width:58px;height:58px;border-radius:50%;background:rgba(34,197,94,.15);border:1px solid rgba(34,197,94,.4);display:grid;place-items:center;margin:0 auto 10px}
.play::after{content:"";border-left:15px solid var(--acc);border-top:9px solid transparent;border-bottom:9px solid transparent;margin-left:4px}
.video small{color:var(--mut);font-size:13px}
/* Formkarte */
.formcard{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:20px;box-shadow:0 24px 60px -30px rgba(0,0,0,.9)}
.formcard h3{margin-bottom:4px}
.formcard .sub{font-size:14px;margin-bottom:16px}
#gl-webinar{min-height:180px}
.mini{font-size:12px;color:#7d8aa1;text-align:center;margin:14px 0 0}
/* Karten */
.cards{display:grid;gap:16px}
@media(min-width:700px){.cards{grid-template-columns:repeat(3,1fr)}.cards.two{grid-template-columns:repeat(2,1fr)}}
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
      <div class="badge"><span class="dot"></span> Kostenlos &middot; Live &amp; online &middot; Kein Verkauf</div>
      <h1>Wie du <span class="hl">täglich Leads einsammelst</span> – mit Leadmagneten, die du gar nicht selbst erstellen musst</h1>
      <p class="lead">Im kostenlosen Workshop zeige ich dir Schritt für Schritt, wie du eine E-Mail-Liste aufbaust: fertige Videokurse und PDFs als Leadmagnet, eine Optin-Seite in Minuten – und ein System, das im Hintergrund weiterläuft.</p>
      <ul class="ticks">
        <li>Für Einsteiger <strong>und</strong> Fortgeschrittene im Online-Business</li>
        <li>Kein Pitch, kein Angebot, kein Verkaufsgespräch am Ende</li>
        <li>Alles live am Bildschirm gezeigt – zum Mitmachen</li>
        <li>Dauer: ca. 60 Minuten inkl. Fragen</li>
      </ul>
    </div>

    <div>
      <!-- Video-Slot: hier später das Trust-Video einsetzen -->
      <div class="video">
        <div>
          <div class="play"></div>
          <small>Kurzes Video zum Workshop folgt in Kürze</small>
        </div>
      </div>

      <div class="formcard" id="anmeldung">
        <h3>Platz sichern</h3>
        <p class="sub">Termin wählen, eintragen, fertig. Du bekommst den Zugangslink sofort per E-Mail.</p>
        <div id="gl-webinar" data-webinar="test" data-variant="A"></div>
        <p class="mini">100 % kostenlos &middot; Kein Abo &middot; Jederzeit abmeldbar</p>
      </div>
    </div>
  </div>
</section>

<section>
  <div class="wrap">
    <h2>Das nimmst du mit</h2>
    <p class="lead" style="max-width:640px">Drei Bausteine – am Ende weißt du genau, wie dein eigener Lead-Flow aussieht.</p>
    <div class="cards" style="margin-top:28px">
      <div class="card">
        <div class="n">BAUSTEIN 01</div>
        <h3>Der Leadmagnet</h3>
        <p>Warum dich „noch ein PDF schreiben" ausbremst – und wie du stattdessen mit fertigen Videokursen und PDFs startest, die sofort einsatzbereit sind.</p>
      </div>
      <div class="card">
        <div class="n">BAUSTEIN 02</div>
        <h3>Die Optin-Strecke</h3>
        <p>Seite, Formular, Bestätigungsmail, Auslieferung: der komplette Weg vom Klick zum eingetragenen Kontakt – live aufgebaut, mobil optimiert.</p>
      </div>
      <div class="card">
        <div class="n">BAUSTEIN 03</div>
        <h3>Die Liste</h3>
        <p>Was nach dem Eintrag passiert: Kontakte sammeln, sortieren, wieder ansprechen. So wird aus einzelnen Leads eine Liste, die dir gehört.</p>
      </div>
    </div>
  </div>
</section>

<section class="trust">
  <div class="wrap">
    <div class="cards two">
      <div>
        <h2>Kein Pitch. Wirklich nicht.</h2>
        <p class="note">Am Ende kommt kein Angebot, kein „nur heute"-Timer und kein Verkaufsgespräch. Der Workshop ist ein Workshop. Du gehst mit einem funktionierenden Plan raus – oder mit gar nichts. Beides ist okay.</p>
        <p style="margin-top:18px">Ich zeige das System, weil ich es selbst täglich nutze. Wer danach mehr will, findet den Weg von allein.</p>
      </div>
      <div class="cards" style="grid-template-columns:1fr">
        <div class="card">
          <div class="ico">🌱</div>
          <h3>Du bist Einsteiger?</h3>
          <p>Du brauchst kein eigenes Produkt, keine Technik-Kenntnisse und keine Reichweite. Wir starten bei null – jeder Schritt wird gezeigt, nicht nur erklärt.</p>
        </div>
        <div class="card">
          <div class="ico">🚀</div>
          <h3>Du bist schon dabei?</h3>
          <p>Dann geht es um Tempo: mehrere Leadmagnete parallel, saubere Trennung der Listen, Automatisierung – und weniger Tools, die du bezahlst.</p>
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
        <p>Seit über 10 Jahren im Online-Marketing. Ich baue Software für Coaches und Online-Unternehmer im deutschsprachigen Raum – und zeige im Workshop genau das, was bei mir selbst läuft. Ohne Bühnen-Show, ohne Zahlen-Screenshots.</p>
      </div>
    </div>
  </div>
</section>

<section style="padding-top:0">
  <div class="wrap" style="max-width:760px">
    <h2>Häufige Fragen</h2>
    <details><summary>Ist der Workshop wirklich kostenlos?</summary><p>Ja. Keine Kosten, keine Kreditkarte, kein Abo. Du trägst dich mit Name und E-Mail ein und bekommst den Zugangslink.</p></details>
    <details><summary>Brauche ich Vorkenntnisse oder eine eigene Website?</summary><p>Nein. Wenn du einen Browser bedienen kannst, reicht das. Fortgeschrittene können direkt bei den Automatisierungs-Teilen einsteigen.</p></details>
    <details><summary>Wird am Ende etwas verkauft?</summary><p>Nein. Es gibt kein Angebot und keine Verkaufspräsentation.</p></details>
    <details><summary>Was ist, wenn ich den Termin verpasse?</summary><p>Such dir bei der Anmeldung den Termin aus, der dir am besten passt. Es stehen mehrere zur Auswahl.</p></details>
    <details><summary>Was passiert mit meinen Daten?</summary><p>Deine Daten werden ausschließlich für den Workshop-Zugang genutzt. Newsletter nur, wenn du das aktiv anhakst – abmelden geht jederzeit mit einem Klick.</p></details>
    <div style="margin-top:26px">
      <a class="btn" href="#anmeldung">Kostenlosen Platz sichern</a>
      <p class="mini">Die Plätze pro Termin sind begrenzt.</p>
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
    </div>
    <p style="margin-top:12px">&copy; <?= date('Y') ?> Glulando &middot; Diese Seite ist nicht Teil von Facebook, Instagram oder Meta.</p>
  </div>
</footer>

<div class="bar" id="glBar"><a class="btn" href="#anmeldung">Jetzt kostenlos anmelden</a></div>

<script src="https://community.glulando.de/assets/js/webinar-embed.js" defer></script>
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
