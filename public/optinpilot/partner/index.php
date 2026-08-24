<?php
// /optinpilot/partner – Landingpage fuer eigene E-Mail-Liste (NICHT fuer Meta-Ads!)
// Zielgruppe: EINSTEIGER im Affiliate-Marketing. Sprache bewusst ohne Fachjargon
// (kein "Freebie", "Optin-Strecke", "DOI", "Lead") – stattdessen Alltagssprache.
// Verdienst-ZIEL darf benannt werden, aber: keine Betraege, keine Zeitraeume,
// keine Stueckzahlen, keine Garantien, keine Screenshots (UWG 5 / 5a Abs. 4).
// "Kein Verkaufswebinar" gilt fuer den Workshop SELBST – der Community-Hinweis
// im Footer (dort werden auch kostenpflichtige Produkte vorgestellt) bleibt
// zwingend stehen, sonst waere die Aussage irrefuehrend (UWG 5a Abs. 4).
// TODO: og-image.jpg (1200x630) unter /public/optinpilot/ ablegen.
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Kostenloser Workshop: Die Abkürzung zur eigenen E-Mail-Liste | OptinPilot</title>
<meta name="description" content="Kostenloser Workshop, 60 Minuten: Wie du eine E-Mail-Liste aufbaust, ohne Technik, ohne eigenes Gratis-Geschenk und ohne Website. Kein Verkaufswebinar – der Start für alle, die Affiliate-Produkte bewerben wollen.">
<meta name="robots" content="noindex,follow">
<meta name="theme-color" content="#070b12">
<meta property="og:title" content="Die Abkürzung zur eigenen E-Mail-Liste – kostenloser Workshop">
<meta property="og:description" content="60 Minuten am offenen Bildschirm: E-Mail-Liste aufbauen ohne Technik, ohne eigenes Gratis-Geschenk, ohne Website. Kein Verkaufswebinar. Danach Austausch in der Community.">
<meta property="og:type" content="website">
<meta property="og:url" content="https://glulando.de/optinpilot/partner">
<meta property="og:image" content="https://glulando.de/optinpilot/og-image.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="OptinPilot – kostenloser Online-Workshop">
<meta name="twitter:card" content="summary_large_image">
<link rel="canonical" href="https://glulando.de/optinpilot/partner">
<style>
*,*::before,*::after{box-sizing:border-box}
:root{--bg:#070b12;--bg2:#0d1320;--card:#121a2b;--line:#1e2a40;--tx:#eaf0fa;--mut:#9aa8c0;--acc:#22c55e;--acc2:#38bdf8;--warn:#f59e0b;--r:16px;--max:1080px}
html,body{margin:0;padding:0}
body{background:var(--bg);color:var(--tx);font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;line-height:1.6;-webkit-font-smoothing:antialiased;overflow-x:hidden}
img{max-width:100%;display:block}
a{color:var(--acc2)}
.wrap{width:100%;max-width:var(--max);margin:0 auto;padding:0 20px}
section{padding:52px 0}
h1,h2,h3{line-height:1.2;margin:0 0 14px;letter-spacing:-.02em}
h1{font-size:clamp(26px,6vw,44px);font-weight:800}
h2{font-size:clamp(23px,5vw,34px);font-weight:800}
h3{font-size:18px;font-weight:700}
p{margin:0 0 14px;color:var(--mut)}
.lead{font-size:clamp(16px,4vw,19px);color:#c3cede}
.hl{color:var(--acc)}
.hlw{color:var(--warn)}
.top{position:sticky;top:0;z-index:40;background:rgba(7,11,18,.85);backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
.top .wrap{display:flex;align-items:center;justify-content:space-between;height:60px}
.brand{font-weight:800;letter-spacing:-.02em;font-size:17px}
.brand span{color:var(--acc)}
.tag{font-size:12px;color:var(--mut);display:none}
@media(min-width:640px){.tag{display:block}}
.hero{position:relative;padding:36px 0 8px}
.hero::after{content:"";position:absolute;inset:-120px 0 auto;height:420px;background:radial-gradient(60% 60% at 50% 0,rgba(34,197,94,.2),transparent 70%);pointer-events:none;z-index:-1}
.badge{display:inline-flex;align-items:center;gap:8px;background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.35);color:#fbd38d;font-size:13px;font-weight:600;padding:7px 14px;border-radius:999px;margin-bottom:18px}
.dot{width:8px;height:8px;border-radius:50%;background:var(--warn);box-shadow:0 0 0 0 rgba(245,158,11,.6);animation:p 2s infinite}
@keyframes p{70%{box-shadow:0 0 0 9px rgba(245,158,11,0)}100%{box-shadow:0 0 0 0 rgba(245,158,11,0)}}
.ticks{list-style:none;margin:18px 0 0;padding:0;display:grid;gap:10px}
.ticks li{position:relative;padding-left:30px;color:#c3cede;font-size:15px}
.ticks li::before{content:"✓";position:absolute;left:0;top:-1px;width:20px;height:20px;border-radius:50%;background:rgba(34,197,94,.15);color:var(--acc);font-size:12px;display:grid;place-items:center;font-weight:700}
.nosell{margin-top:18px;padding:14px 16px;border:1px solid rgba(56,189,248,.3);background:rgba(56,189,248,.07);border-radius:12px;display:flex;gap:12px;align-items:flex-start}
.nosell .ni{font-size:20px;line-height:1.2;flex:0 0 auto}
.nosell p{margin:0;font-size:14px;color:#c3cede}
.nosell strong{color:#7dd3fc}
.hgrid{display:grid;gap:28px;align-items:start}
@media(min-width:900px){
  .hgrid{grid-template-columns:1fr 1fr;gap:40px}
  .hcol{position:sticky;top:76px}
}
.video{position:relative;aspect-ratio:16/9;border-radius:var(--r);border:1px solid var(--line);background:linear-gradient(160deg,#141d31,#0b1120);overflow:hidden;margin-bottom:22px}
.video iframe{position:absolute;top:0;left:0;width:100%;height:100%;border:0;display:block}
.formcard{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:20px;box-shadow:0 24px 60px -30px rgba(0,0,0,.9)}
.formcard h3{margin-bottom:4px}
.formcard .sub{font-size:14px;margin-bottom:16px}
#gl-webinar{min-height:180px}
.mini{font-size:12px;color:#7d8aa1;text-align:center;margin:14px 0 0}
.gift{margin-top:16px;padding:14px 16px;border:1px solid rgba(245,158,11,.3);background:rgba(245,158,11,.07);border-radius:12px;display:flex;gap:12px;align-items:flex-start}
.gift .gi{font-size:20px;line-height:1.2;flex:0 0 auto}
.gift p{margin:0;font-size:13px;color:#c3cede}
.gift strong{color:#fbd38d}
.cards{display:grid;gap:16px}
@media(min-width:700px){.cards{grid-template-columns:repeat(2,1fr)}}
@media(min-width:1000px){.cards.four{grid-template-columns:repeat(4,1fr)}}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:22px}
.card .n{font-size:12px;font-weight:700;color:var(--acc);letter-spacing:.08em;margin-bottom:8px}
.card p{margin:0;font-size:15px}
.ico{font-size:24px;margin-bottom:10px}
.trust{background:var(--bg2);border-top:1px solid var(--line);border-bottom:1px solid var(--line)}
.note{border-left:3px solid var(--warn);padding:4px 0 4px 16px;color:#c3cede}
.pain{list-style:none;margin:0;padding:0;display:grid;gap:12px}
.pain li{position:relative;padding-left:30px;color:#c3cede;font-size:15px}
.pain li::before{content:"✕";position:absolute;left:0;top:-1px;width:20px;height:20px;border-radius:50%;background:rgba(239,68,68,.15);color:#f87171;font-size:12px;display:grid;place-items:center;font-weight:700}
.cmp{width:100%;border-collapse:collapse;font-size:15px;margin-top:20px}
.cmp th,.cmp td{padding:12px 10px;border-bottom:1px solid var(--line);text-align:left;vertical-align:top}
.cmp th{font-size:13px;color:var(--mut);letter-spacing:.04em;text-transform:uppercase;font-weight:700}
.cmp td:first-child{color:#8b98ae}
.cmp td:last-child{color:#eaf0fa;font-weight:600}
.host{display:flex;gap:18px;align-items:flex-start;flex-wrap:wrap}
.ava{width:64px;height:64px;border-radius:50%;background:linear-gradient(140deg,var(--acc),var(--acc2));display:grid;place-items:center;font-weight:800;color:#06210f;font-size:22px;flex:0 0 auto}
details{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px 18px;margin-bottom:10px}
summary{cursor:pointer;font-weight:600;list-style:none;font-size:15px}
summary::-webkit-details-marker{display:none}
summary::after{content:"+";float:right;color:var(--acc);font-weight:700}
details[open] summary::after{content:"–"}
details p{margin:12px 0 0;font-size:15px}
.btn{display:block;width:100%;text-align:center;background:var(--acc);color:#06210f;font-weight:800;font-size:16px;padding:16px 22px;border-radius:12px;text-decoration:none;border:0;min-height:56px}
.btn:hover{filter:brightness(1.08)}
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
    <div class="tag">Workshop für Leser meines Newsletters</div>
  </div>
</header>

<section class="hero">
  <div class="wrap hgrid">
    <div>
      <div class="badge"><span class="dot"></span> Kostenlos &middot; 60 Minuten &middot; Kein Verkaufswebinar</div>
      <h1>Die <span class="hl">Abkürzung</span> zur eigenen E-Mail-Liste – ohne Technik, ohne eigenes Gratis-Geschenk, ohne <span class="hlw">wochenlange Vorarbeit</span></h1>
      <p class="lead">Wer Affiliate-Produkte bewerben will, braucht zuerst Menschen, die er erreichen kann. Genau das baue ich im kostenlosen Workshop vor deinen Augen auf: ein fertiges Geschenk zum Verschenken, eine Anmeldeseite und die automatische Auslieferung – alles an einem Nachmittag statt in Wochen.</p>
      <ul class="ticks">
        <li>Woher du fertige Geschenke und Videokurse bekommst, die du verschenken darfst – ohne selbst etwas zu schreiben</li>
        <li>Wie deine Anmeldeseite entsteht, ohne dass du eine Website, eine Domain oder WordPress brauchst</li>
        <li>Wie die E-Mails danach von allein rausgehen, ohne dass du dich um Technik kümmerst</li>
        <li>Wie Leute, die sich eintragen, dir weitere Anmeldungen bringen können</li>
        <li>Warum die Liste vor dem ersten Affiliate-Produkt kommt – und nicht danach</li>
        <li>Jeder Schritt wird am Bildschirm gezeigt. Kein Vortrag, kein Theorieteil</li>
        <li>Danach Austausch in der Community – inklusive Insider-Handbuch für deine E-Mails</li>
      </ul>
      <div class="nosell">
        <span class="ni">🙅</span>
        <p><strong>Kein Verkaufswebinar.</strong> Am Ende kommt keine Preisfolie, kein Countdown und kein „nur heute“. Die 60 Minuten bestehen aus dem Aufbau am Bildschirm – nicht aus einem Vortrag, der auf ein Angebot zuläuft.</p>
      </div>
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
        <h3>Platz sichern – kostenlos</h3>
        <p class="sub">Startzeit wählen, Name und E-Mail eintragen. Der Zugangslink kommt sofort per E-Mail.</p>
        <div id="gl-webinar" data-webinar="optin-pilot" data-variant="A" data-api="community.glulando.de"></div>
        <div class="gift">
          <span class="gi">🎁</span>
          <p><strong>Für alle Teilnehmer:</strong> mein Insider-Handbuch für E-Mails – warum manche Betreffzeilen geöffnet werden und andere nicht. Liegt im Anschluss in der Community für dich bereit.</p>
        </div>
        <p class="mini">Kostenlos &middot; Keine Zahlungsdaten &middot; Kein Verkaufsgespräch &middot; Abmeldung jederzeit</p>
      </div>
    </div>
  </div>
</section>

<section>
  <div class="wrap" style="max-width:760px">
    <h2>Warum die meisten Einsteiger nie eine Liste bekommen</h2>
    <p class="lead">Nicht am Willen liegt es. Es sind fast immer die gleichen drei Bremsen:</p>
    <ul class="pain">
      <li><strong>Es fehlt das Geschenk.</strong> Niemand trägt seine E-Mail-Adresse ein, ohne etwas dafür zu bekommen. Also müsste erst ein PDF oder ein Kurs entstehen – und genau daran scheitert es seit Wochen.</li>
      <li><strong>Die Technik schreckt ab.</strong> Website, Anmeldeformular, automatische E-Mails: drei, vier Werkzeuge, die irgendwie zusammenpassen sollen. Ein Nachmittag geht drauf, danach läuft es trotzdem nicht.</li>
      <li><strong>Jeder Kontakt kostet Geld.</strong> Wer nur über Werbeanzeigen wächst, bezahlt für jede einzelne Anmeldung – dauerhaft und aus eigener Tasche.</li>
    </ul>
    <p style="margin-top:22px">Genau an diesen drei Punkten setzt der Workshop an. Ich erkläre nicht, wie es theoretisch ginge – ich baue es am offenen Bildschirm auf, Schritt für Schritt.</p>
  </div>
</section>

<section class="trust">
  <div class="wrap">
    <h2>Der lange Weg – und die Abkürzung</h2>
    <table class="cmp">
      <thead><tr><th>So machen es die meisten</th><th>Der Weg aus dem Workshop</th></tr></thead>
      <tbody>
        <tr><td>Wochenlang ein eigenes PDF schreiben und gestalten</td><td>Ein fertiges Geschenk aussuchen und freischalten</td></tr>
        <tr><td>Domain kaufen, WordPress einrichten, Design suchen</td><td>Weder Website noch Domain nötig</td></tr>
        <tr><td>Formular, Versandtool und Auslieferung verbinden</td><td>Ist schon miteinander verbunden – rechtssichere Anmeldung inklusive</td></tr>
        <tr><td>Jede Anmeldung muss über Werbung eingekauft werden</td><td>Wer sich einträgt, kann weitere Anmeldungen mitbringen</td></tr>
        <tr><td>Bei Problemen: allein weiterprobieren</td><td>Austausch in der Community, wenn du hängst</td></tr>
      </tbody>
    </table>
  </div>
</section>

<section>
  <div class="wrap">
    <h2>Das siehst du im Workshop</h2>
    <div class="cards four" style="margin-top:24px">
      <div class="card">
        <div class="n">SCHRITT 01</div>
        <h3>Geschenk aussuchen</h3>
        <p>Woher fertige E-Books, Checklisten und Videokurse kommen, die du verschenken darfst – oder wie du eigenes Material einbindest, falls du schon etwas hast.</p>
      </div>
      <div class="card">
        <div class="n">SCHRITT 02</div>
        <h3>Anmeldeseite bauen</h3>
        <p>Die Seite, auf der sich Leute eintragen. Ohne Website, ohne Domain, ohne WordPress – und auf dem Handy genauso gut lesbar wie am Rechner.</p>
      </div>
      <div class="card">
        <div class="n">SCHRITT 03</div>
        <h3>Weiterempfehlung einschalten</h3>
        <p>Wer sich eingetragen hat, bekommt einen eigenen Link. Empfiehlt er weiter, schaltet sich für ihn etwas Zusätzliches frei. Ich zeige, was als Belohnung wirklich zieht.</p>
      </div>
      <div class="card">
        <div class="n">SCHRITT 04</div>
        <h3>Liste nutzen</h3>
        <p>Wie du deine Kontakte anschreibst und Affiliate-Angebote sinnvoll platzierst – oder alles an dein E-Mail-Programm übergibst, falls du schon eines nutzt.</p>
      </div>
    </div>
  </div>
</section>

<section style="padding-top:0">
  <div class="wrap" style="max-width:760px">
    <h2>Wie aus einer Anmeldung weitere werden</h2>
    <p>Trägt sich jemand für dein Geschenk ein, bekommt er sofort einen persönlichen Link. Schickt er den an Freunde und Bekannte weiter und trägt sich darüber jemand ein, wird das automatisch ihm zugerechnet – und schaltet für ihn eine zusätzliche Belohnung frei.</p>
    <p>Der Unterschied zum üblichen Vorgehen: Ein Teil der neuen Kontakte entsteht dann nicht über Werbebudget, sondern über Leute, die schon auf deiner Liste stehen. Im Workshop richte ich das live ein.</p>
    <p class="note" style="margin-top:18px">Wie viele weiterempfehlen, hängt vom Thema, vom Geschenk und von deinen Besuchern ab. Eine bestimmte Quote lässt sich nicht zusichern – bei manchen läuft es gut, bei anderen passiert wenig.</p>
  </div>
</section>

<section class="trust">
  <div class="wrap">
    <div class="cards">
      <div>
        <h2>Nach dem Workshop geht es weiter</h2>
        <p class="note">Mit deiner Anmeldung bekommst du Zugang zur Community. Dort liegt das Handbuch für dich bereit, dort kannst du Fragen stellen und siehst, wie andere gerade ihre erste Liste aufbauen. Kein Countdown, kein Druck, kein Verkaufsgespräch, kein Anruf.</p>
        <p style="margin-top:18px">Der Workshop endet also nicht mit dem Abspann. Wer nach 60 Minuten an einer Stelle hängt, fragt einfach – statt allein weiterzuprobieren.</p>
        <p style="margin-top:18px">Was ich nicht mache: Einkommensversprechen, Kontostand-Screenshots oder „passives Einkommen über Nacht“. Ich zeige dir den Aufbau und die Weiterempfehlung. Ob und was du damit verdienst, hängt von dir, deinem Thema und deinen Besuchern ab.</p>
      </div>
      <div class="cards" style="grid-template-columns:1fr">
        <div class="card">
          <div class="ico">✅</div>
          <h3>Passt zu dir, wenn …</h3>
          <p>… du mit Affiliate-Marketing anfangen willst oder es schon versucht hast, ohne dass etwas passiert ist – und keine Lust hast, erst wochenlang eigenen Content zu produzieren.</p>
        </div>
        <div class="card">
          <div class="ico">🚫</div>
          <h3>Passt nicht, wenn …</h3>
          <p>… du eine Umsatzgarantie erwartest, eine Anzeigen-Betreuung suchst oder gar niemanden auf deine Seite bringen kannst. Ohne Besucher bringt das beste Geschenk nichts.</p>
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
        <p>Seit über 10 Jahren im Online-Marketing und Entwickler von OptinPilot und Glulando. Ich zeige dir das Vorgehen so, wie ich es selbst einsetze – inklusive der Stellen, an denen die meisten hängen bleiben. In der Community bin ich selbst unterwegs und antworte dort.</p>
      </div>
    </div>
  </div>
</section>

<section style="padding-top:0">
  <div class="wrap" style="max-width:760px">
    <h2>Häufige Fragen</h2>
    <details><summary>Wird im Workshop etwas verkauft?</summary><p>Nein. Es ist kein Verkaufswebinar: keine Preisfolie am Ende, kein Countdown, kein Verkaufsgespräch und kein Anruf. Die 60 Minuten bestehen aus dem Aufbau am Bildschirm. Danach kommst du in die kostenlose Community – dort werden auch kostenpflichtige Produkte vorgestellt, ansehen musst du dir davon nichts.</p></details>
    <details><summary>Ich bin blutiger Anfänger. Ist das trotzdem etwas für mich?</summary><p>Ja, der Workshop ist genau dafür gemacht. Es wird nichts vorausgesetzt außer einem Rechner oder Handy und einer E-Mail-Adresse. Alles wird von Anfang an gezeigt.</p></details>
    <details><summary>Warum brauche ich überhaupt eine E-Mail-Liste?</summary><p>Weil du sonst niemanden hast, dem du ein Angebot zeigen kannst. Ein Affiliate-Link nützt nichts, wenn ihn keiner sieht. Die Liste ist die Grundlage – erst danach lohnt sich alles Weitere.</p></details>
    <details><summary>Kostet der Workshop etwas?</summary><p>Nein. Keine Kosten, keine Zahlungsdaten, kein Abo.</p></details>
    <details><summary>Live oder aufgezeichnet?</summary><p>Aufgezeichnet, aber mit festen Startzeiten. Du wählst den Zeitpunkt, der in deinen Tag passt.</p></details>
    <details><summary>Brauche ich eine eigene Website, eine Domain oder WordPress?</summary><p>Nein. Deine Anmeldeseite bekommt automatisch eine eigene Internetadresse, die du überall weitergeben kannst. Ein Hosting-Paket oder eine WordPress-Installation sind nicht nötig.</p></details>
    <details><summary>Muss ich das Geschenk selbst schreiben?</summary><p>Nein. Im Workshop zeige ich, woher fertige E-Books, Checklisten und Videokurse kommen, die du verschenken darfst. Wer schon eigenes Material hat, bindet stattdessen das ein.</p></details>
    <details><summary>Was passiert nach dem Workshop?</summary><p>Du bist in der Community und kannst dich dort austauschen: Fragen stellen, mitlesen, sehen wie andere vorgehen. Das Insider-Handbuch liegt dort für dich bereit.</p></details>
    <details><summary>Kann ich mein bestehendes E-Mail-Programm weiter nutzen?</summary><p>Ja. Die Kontakte lassen sich zusätzlich an Mailjet, Brevo, Quentn oder GetResponse übergeben.</p></details>
    <details><summary>Ist das rechtlich sauber?</summary><p>Die doppelte Anmeldebestätigung, die Protokollierung der Einwilligung und der nötige Vertrag zur Datenverarbeitung sind eingebaut. Für Impressum, Datenschutzerklärung und deine eigenen E-Mails bleibst du verantwortlich – das ist keine Rechtsberatung.</p></details>
    <div style="margin-top:26px">
      <a class="btn" href="#anmeldung">Jetzt kostenlos Platz sichern</a>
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
      <a href="#" data-gl-cookie-settings>Cookie-Einstellungen</a>
    </div>
    <p class="disc" style="margin-top:16px">Hinweis: Der Workshop hat informativen Charakter. Mit der Anmeldung erhältst du Zugang zu einer kostenlosen Community, in der auch kostenpflichtige Produkte vorgestellt werden. Es werden keine Einkommen oder Ergebnisse zugesichert; Ergebnisse hängen von individuellen Faktoren ab.</p>
    <p style="margin-top:12px">&copy; <?= date('Y') ?> Glulando</p>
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
