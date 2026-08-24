<?php
// /optinpilot – Workshop-Anmeldeseite fuer META-ADS (statisch, kein Framework)
// Texte Meta-Ads-konform: keine Ergebnis-/Einkommensversprechen, keine
// unterstellten persoenlichen Merkmale ("du hast keine Liste", "dir fehlt..."),
// keine falsche Verknappung, kein Vorher/Nachher.
// Ansprache bewusst UNPERSOENLICH (Passiv / "wird gezeigt") – Meta wertet
// direkte Zuschreibungen von Situation, Finanzlage oder Misserfolg als
// "Personal Attributes"-Verstoss.
//
// 24.08.2026: scroll-fx.js eingebunden (Reveal-Effekte beim Scrollen,
// Lesefortschritt, Card-Hover). Rein additiv, fail-silent, respektiert
// prefers-reduced-motion. Hero und Sticky-Bar bleiben unberuehrt.
//
// 13.08.2026 (2): Footer-Link "Partnerprogramm" -> /partnerprogramm/
// ergaenzt. Bewusst NUR im Footer (nicht im Hero/CTA), damit die Seite fuer
// Meta-Ads eine reine Workshop-Anmeldeseite bleibt: ein prominenter
// Verdienst-/Provisions-Hinweis im Sichtbereich waere ein Ergebnisversprechen
// im Sinne der Meta-Richtlinien. rel="nofollow", damit die Anmeldeseite kein
// Linkjuice an die Provisionsseite abgibt.
//
// 13.08.2026: gl-ds24-aff.js eingebunden. Sichert den Affiliate aus dem
// DS24-Promolink (?aff=) in einem Cookie auf .glulando.de (180 Tage) und
// haengt ihn spaeter automatisch an jeden Digistore24-Link – auch in der
// Community. Ohne das geht die Provision verloren, weil der Kauf-Link erst
// Tage nach dem Klick gezeigt wird.
//
// 12.08.2026 (2): data-variant="A" aus dem Embed entfernt. Der feste Wert hat
// jede Anmeldung auf Variante A gezwungen — ein Splittest ueber ?v=A / ?v=B
// war damit unmoeglich, und auch das automatische Quellen-Tracking
// (webinar-embed.js v1.5) kam nie zum Zug. Ohne data-variant gilt:
// ?v= in der URL gewinnt, sonst wird der Kanal aus utm_source / fbclid /
// Referrer abgeleitet (META, NEWS, ORGANIC, DIRECT ...).
//
// 12.08.2026: Hook konkretisiert – die Seite benennt jetzt, WAS gezeigt wird
// (fertige Inhalte, Anmeldeseite ohne Domain, automatische Auslieferung,
// Weiterempfehlung) statt nur das Problem zu umkreisen. Das ist zulaessig,
// solange keine Ergebnisse zugesichert werden. Zusaetzlich orangefarbene
// Akzente (--warn) als zweite Signalfarbe neben Gruen.
// "Kein Verkaufswebinar" an 6 Stellen: Badge, Hero-Kasten, Formularkarte,
// Trust-Sektion, FAQ, CTA-Zeile.
//
// 11.08.2026: Abgrenzung "Arbeits-Workshop statt Verkaufswebinar" in den
// Hero geholt (Kasten .nosale). Zugleich die absoluten Aussagen entschaerft:
// "kein Angebot, kein Countdown" war nicht haltbar, weil der Workshop-Funnel
// im Anschluss ein befristetes Angebot in die Community stellt. Formuliert
// wird jetzt, was der Workshop SELBST ist (kein Verkaufsvortrag), nicht was
// danach nie passiert — sonst UWG §5.
// Ebenso raus: "kann direkt mitgebaut werden". Die Teilnehmer haben die
// gezeigte Software waehrend des Workshops nicht — Mitmachen ist also nicht
// moeglich. Die Seite verspricht daher Zusehen am offenen Bildschirm, nicht
// Mitarbeiten.
// TODO: og-image.jpg (1200x630) unter /public/optinpilot/ ablegen.
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Kostenloser Online-Workshop: E-Mail-Liste aufbauen ohne eigenes Freebie | OptinPilot</title>
<meta name="description" content="Kostenloser Online-Workshop, 60 Minuten zum Ansehen: Wie ein Listenaufbau ohne eigenes Freebie, ohne Website und ohne Technik-Bastelei abläuft – Schritt für Schritt am offenen Bildschirm. Kein Verkaufswebinar.">
<meta name="theme-color" content="#070b12">
<meta property="og:title" content="E-Mail-Liste aufbauen – ohne eigenes Freebie, ohne Website">
<meta property="og:description" content="60 Minuten am offenen Bildschirm: woher fertige Inhalte kommen, wie die Anmeldeseite entsteht, wie die Auslieferung automatisch läuft. Kostenlos. Kein Verkaufswebinar.">
<meta property="og:type" content="website">
<meta property="og:url" content="https://glulando.de/optinpilot/">
<meta property="og:image" content="https://glulando.de/optinpilot/og-image.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="OptinPilot – kostenloser Online-Workshop">
<meta name="twitter:card" content="summary_large_image">
<link rel="canonical" href="https://glulando.de/optinpilot/">
<!-- Affiliate-Zuordnung sichern, bevor der Besucher weiterklickt -->
<script src="https://community.glulando.de/assets/js/gl-ds24-aff.js"></script>
<style>
*,*::before,*::after{box-sizing:border-box}
:root{
  --bg:#070b12;--bg2:#0d1320;--card:#121a2b;--line:#1e2a40;
  --tx:#eaf0fa;--mut:#9aa8c0;--acc:#22c55e;--acc2:#38bdf8;--warn:#f59e0b;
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
.hlw{color:var(--warn)}
/* Header */
.top{position:sticky;top:0;z-index:40;background:rgba(7,11,18,.85);backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
.top .wrap{display:flex;align-items:center;justify-content:space-between;height:60px}
.brand{font-weight:800;letter-spacing:-.02em;font-size:17px}
.brand span{color:var(--acc)}
.tag{font-size:12px;color:var(--mut);display:none}
@media(min-width:640px){.tag{display:block}}
/* Hero */
.hero{position:relative;padding:40px 0 8px}
.hero::after{content:"";position:absolute;inset:-120px 0 auto;height:460px;background:radial-gradient(55% 55% at 30% 0,rgba(34,197,94,.16),transparent 70%),radial-gradient(45% 50% at 78% 6%,rgba(245,158,11,.13),transparent 72%);pointer-events:none;z-index:-1}
.badge{display:inline-flex;align-items:center;gap:8px;background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.35);color:#fbd38d;font-size:13px;font-weight:600;padding:7px 14px;border-radius:999px;margin-bottom:18px}
.dot{width:8px;height:8px;border-radius:50%;background:var(--warn);box-shadow:0 0 0 0 rgba(245,158,11,.6);animation:p 2s infinite}
@keyframes p{70%{box-shadow:0 0 0 9px rgba(245,158,11,0)}100%{box-shadow:0 0 0 0 rgba(245,158,11,0)}}
.ticks{list-style:none;margin:18px 0 0;padding:0;display:grid;gap:10px}
.ticks li{position:relative;padding-left:30px;color:#c3cede;font-size:15px}
.ticks li::before{content:"✓";position:absolute;left:0;top:-1px;width:20px;height:20px;border-radius:50%;background:rgba(245,158,11,.15);color:var(--warn);font-size:12px;display:grid;place-items:center;font-weight:700}
/* Abgrenzung Workshop vs. Verkaufswebinar (Hero) */
.nosale{margin:22px 0 0;background:rgba(34,197,94,.07);border:1px solid rgba(34,197,94,.28);border-radius:var(--r);padding:16px 18px}
.nosale .t{display:block;font-weight:700;color:#7ff0a8;font-size:15px;margin-bottom:10px;line-height:1.35}
.nosale ul{list-style:none;margin:0;padding:0;display:grid;gap:9px}
.nosale li{position:relative;padding-left:22px;font-size:14px;color:#c3cede;line-height:1.55}
.nosale li::before{content:"–";position:absolute;left:2px;top:-1px;color:var(--acc);font-weight:800}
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
.card .n{font-size:12px;font-weight:700;color:var(--warn);letter-spacing:.08em;margin-bottom:8px}
.card p{margin:0;font-size:15px}
.ico{font-size:24px;margin-bottom:10px}
/* Trust-Block */
.trust{background:var(--bg2);border-top:1px solid var(--line);border-bottom:1px solid var(--line)}
.note{border-left:3px solid var(--warn);padding:4px 0 4px 16px;color:#c3cede}
/* Host */
.host{display:flex;gap:18px;align-items:flex-start;flex-wrap:wrap}
.ava{width:64px;height:64px;border-radius:50%;background:linear-gradient(140deg,var(--acc),var(--warn));display:grid;place-items:center;font-weight:800;color:#06210f;font-size:22px;flex:0 0 auto}
/* FAQ */
details{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px 18px;margin-bottom:10px}
summary{cursor:pointer;font-weight:600;list-style:none;font-size:15px}
summary::-webkit-details-marker{display:none}
summary::after{content:"+";float:right;color:var(--warn);font-weight:700}
details[open] summary::after{content:"–"}
details p{margin:12px 0 0;font-size:15px}
/* CTA Button */
.btn{display:block;width:100%;text-align:center;background:var(--acc);color:#06210f;font-weight:800;font-size:16px;padding:16px 22px;border-radius:12px;text-decoration:none;border:0;min-height:56px}
.btn:hover{filter:brightness(1.08)}
/* Sticky Mobile Bar */
.bar{position:fixed;left:0;right:0;bottom:0;z-index:50;padding:10px 16px calc(10px + env(safe-area-inset-bottom));background:rgba(7,11,18,.94);backdrop-filter:blur(10px);border-top:1px solid var(--line);transform:translateY(120%);transition:transform .25s}
.bar.on{transform:none}
@media(min-width:900px){.bar{display:none}}
footer{border-top:1px solid var(--line);padding:26px 0 96px;text-align:center;font-size:13px;color:#7d8aa1}
.flinks{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 18px}
.flinks a{color:#9aa8c0;text-decoration:none;padding:6px 0;display:inline-block;min-height:32px}
.flinks a:hover{color:var(--warn)}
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
      <div class="badge"><span class="dot"></span> Kostenlos &middot; 60 Minuten &middot; Kein Verkaufswebinar</div>
      <h1>E-Mail-Liste aufbauen – <span class="hlw">ohne eigenes Freebie</span>, ohne Website, ohne <span class="hl">Technik-Bastelei</span></h1>
      <p class="lead">Der übliche Weg dauert Wochen: Inhalt schreiben, gestalten, Website aufsetzen, vier Werkzeuge verbinden. Im kostenlosen Online-Workshop läuft ein anderer Weg am offenen Bildschirm ab – von der Auswahl eines fertigen Inhalts bis zur automatischen Auslieferung an neue Kontakte.</p>

      <div class="nosale">
        <span class="t">Ein echter Workshop – kein Verkaufswebinar</span>
        <ul>
          <li>60 Minuten wird gearbeitet, nicht präsentiert: der komplette Ablauf läuft am offenen Bildschirm ab, statt in Folien beschrieben zu werden.</li>
          <li>Kein Vortrag, der die ganze Zeit auf eine Verkaufspräsentation hinarbeitet.</li>
          <li>Kein Verkaufsgespräch, kein Rückruf, keine Zahlungsdaten – weder vorher noch danach.</li>
          <li>Keine Erfolgsgeschichten, keine Zahlen-Screenshots, keine Versprechen. Nur der Ablauf.</li>
        </ul>
      </div>

      <ul class="ticks">
        <li>Woher fertige Inhalte zum Verschenken kommen – ohne selbst etwas zu schreiben oder zu gestalten</li>
        <li>Wie die Anmeldeseite entsteht, ohne eigene Domain und ohne WordPress</li>
        <li>Wie Bestätigungsmail und Auslieferung danach automatisch ablaufen</li>
        <li>Wie ein Empfehlungslink funktioniert, über den eingetragene Kontakte weiterempfehlen können</li>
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
        <!-- Kein data-variant: ?v=A / ?v=B steuert den Splittest,
             sonst greift die automatische Kanal-Erkennung. -->
        <div id="gl-webinar" data-webinar="optin-pilot" data-api="community.glulando.de"></div>
        <p class="mini">Kostenlos &middot; Kein Abo &middot; Kein Verkaufswebinar &middot; Abmeldung jederzeit möglich</p>
      </div>
    </div>
  </div>
</section>

<section>
  <div class="wrap">
    <h2>Das wird im Workshop gezeigt</h2>
    <p class="lead" style="max-width:660px">Vier Schritte, von Anfang bis Ende am offenen Bildschirm – nicht in der Theorie.</p>
    <div class="cards four" style="margin-top:28px">
      <div class="card">
        <div class="n">SCHRITT 01</div>
        <h3>Fertigen Inhalt auswählen</h3>
        <p>Woher E-Books, Checklisten und Videokurse kommen, die weitergegeben werden dürfen – und wie stattdessen eigenes Material eingebunden wird.</p>
      </div>
      <div class="card">
        <div class="n">SCHRITT 02</div>
        <h3>Anmeldeseite aufsetzen</h3>
        <p>Wie die Seite entsteht, auf der sich Interessenten eintragen: ohne eigene Domain, ohne Hosting-Paket, ohne WordPress – auf dem Handy wie am Rechner lesbar.</p>
      </div>
      <div class="card">
        <div class="n">SCHRITT 03</div>
        <h3>Auslieferung automatisieren</h3>
        <p>Bestätigungsmail, Zustellung des Inhalts und Ablage des Kontakts: wie diese Kette einmal eingerichtet wird und danach ohne Zutun läuft.</p>
      </div>
      <div class="card">
        <div class="n">SCHRITT 04</div>
        <h3>Empfehlungslink einschalten</h3>
        <p>Wie jeder eingetragene Kontakt einen eigenen Link bekommt, über den weiterempfohlen werden kann – und welche Belohnung dabei hinterlegt wird.</p>
      </div>
    </div>
  </div>
</section>

<section class="trust">
  <div class="wrap">
    <div class="cards">
      <div>
        <h2>Gearbeitet wird, nicht verkauft</h2>
        <p class="note">Die 60 Minuten gehören dem Inhalt. Es gibt keine Verkaufspräsentation im Workshop, kein Verkaufsgespräch und keinen Rückruf. Im Anschluss wird die im Workshop eingesetzte Software vorgestellt – ansehen genügt, kaufen muss niemand.</p>
        <p style="margin-top:18px">Gezeigt wird, wie in der Praxis vorgegangen wird. Ergebnisse hängen von Umsetzung, Angebot und Zielgruppe ab und lassen sich nicht vorhersagen. Wie viele Kontakte über Empfehlungen dazukommen, ist ebenfalls offen und wird nicht zugesichert.</p>
      </div>
      <div class="cards" style="grid-template-columns:1fr">
        <div class="card">
          <div class="ico">🌱</div>
          <h3>Für den Einstieg</h3>
          <p>Technische Vorkenntnisse werden nicht vorausgesetzt. Jeder Schritt wird am Bildschirm gezeigt und erklärt.</p>
        </div>
        <div class="card">
          <div class="ico">🚀</div>
          <h3>Für Fortgeschrittene</h3>
          <p>Mehrere Inhalte parallel betreiben, Listen sauber trennen, Kontakte an ein vorhandenes E-Mail-Programm übergeben.</p>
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
        <p>Seit über 10 Jahren im Online-Marketing tätig. Im Workshop wird gezeigt, wie in der Praxis vorgegangen wird – ohne Erfolgsgeschichten und ohne Zahlen-Screenshots.</p>
      </div>
    </div>
  </div>
</section>

<section style="padding-top:0">
  <div class="wrap" style="max-width:760px">
    <h2>Häufige Fragen</h2>
    <details><summary>Ist das ein verkapptes Verkaufswebinar?</summary><p>Nein. Die 60 Minuten bestehen aus gezeigten Arbeitsschritten, nicht aus einer Präsentation, die auf ein Angebot hinführt. Nach dem Workshop wird die eingesetzte Software vorgestellt – ohne Verkaufsgespräch und ohne Rückruf. Wer nur den Inhalt mitnehmen möchte, kann genau das tun.</p></details>
    <details><summary>Ist der Workshop kostenlos?</summary><p>Ja. Es entstehen keine Kosten, es wird keine Zahlungsmethode abgefragt und es besteht kein Abo.</p></details>
    <details><summary>Was genau wird gezeigt?</summary><p>Der komplette Ablauf in vier Schritten: einen fertigen Inhalt zum Verschenken auswählen, die Anmeldeseite aufsetzen, Bestätigungsmail und Auslieferung automatisieren, den Empfehlungslink für eingetragene Kontakte einschalten.</p></details>
    <details><summary>Muss vorher ein eigenes Freebie erstellt werden?</summary><p>Nein. Im Workshop wird gezeigt, woher fertige E-Books, Checklisten und Videokurse kommen, die weitergegeben werden dürfen. Wer bereits eigenes Material hat, bindet stattdessen dieses ein.</p></details>
    <details><summary>Muss ich während des Workshops mitarbeiten?</summary><p>Nein. Der Workshop ist zum Zusehen gedacht: Alles läuft am geteilten Bildschirm ab. Es wird keine Software vorausgesetzt, nichts installiert und nichts eingerichtet. Ein Notizblock reicht.</p></details>
    <details><summary>Findet der Workshop live statt?</summary><p>Nein. Der Workshop ist aufgezeichnet und startet zur gewählten Startzeit. Dadurch lässt sich ein Zeitpunkt wählen, der in den eigenen Tag passt.</p></details>
    <details><summary>Brauche ich eine eigene Domain oder WordPress?</summary><p>Nein. Der im Workshop gezeigte Weg kommt ohne eigene Domain, ohne Hosting-Paket und ohne WordPress-Installation aus.</p></details>
    <details><summary>Sind Vorkenntnisse nötig?</summary><p>Nein. Es werden keine technischen Vorkenntnisse vorausgesetzt. Wer bereits online arbeitet, kann bei den Abschnitten zur Automatisierung einsteigen.</p></details>
    <details><summary>Was passiert mit den angegebenen Daten?</summary><p>Name und E-Mail-Adresse werden für den Zugang zum Workshop verwendet. Weitere E-Mails nur bei ausdrücklicher Zustimmung; eine Abmeldung ist jederzeit über den Link in jeder E-Mail möglich. Details in der Datenschutzerklärung.</p></details>
    <div style="margin-top:26px">
      <a class="btn" href="#anmeldung">Zur kostenlosen Anmeldung</a>
      <p class="mini">Kostenlos &middot; Keine Zahlungsdaten &middot; Kein Verkaufswebinar</p>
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
      <a href="/partnerprogramm/" rel="nofollow">Partnerprogramm</a>
      <a href="#" data-gl-cookie-settings>Cookie-Einstellungen</a>
    </div>
    <p class="disc" style="margin-top:16px">Hinweis: Dieser Workshop hat informativen Charakter. Es werden keine Einkommen, Ergebnisse oder Erfolge zugesichert. Ergebnisse hängen von individuellen Faktoren ab und können nicht vorhergesagt werden.</p>
    <p style="margin-top:12px">&copy; <?= date('Y') ?> Glulando &middot; Diese Seite steht in keiner Verbindung zu Meta Platforms, Facebook oder Instagram.</p>
  </div>
</footer>

<div class="bar" id="glBar"><a class="btn" href="#anmeldung">Kostenlos anmelden</a></div>

<script src="https://community.glulando.de/assets/js/webinar-embed.js" defer></script>
<script src="/optinpilot/cookie-consent.js" defer></script>
<script src="/optinpilot/scroll-fx.js?v=1" defer></script>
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
