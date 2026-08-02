<?php
/**
 * glulando.de — /setup — Done-For-You Sales Page v1.0
 * Standalone (keine Nav, kein Mega-Menue) — reine Ad-Landingpage.
 * Ziel: Terminbuchung auf community.glulando.de/termin/d4y-gespraech
 * Angebot: 2.500€ Setup (inkl. 1. Jahr Lizenz), danach 99€/Monat Betreuung.
 * Mobile-first. Design-Tokens identisch zum Marketing-Layout (gold/ink/cream).
 */
$BOOK = 'https://community.glulando.de/termin/d4y-gespraech';
$VIDEO = '/uploads/glulando-90s.mp4';
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Deine eigene KI-Community — fertig eingerichtet in 10 Tagen | Glulando</title>
<meta name="description" content="Du schickst Logo, Farben und Inhalte — ich liefere deine fertige KI-Community mit Kursbereich, Webinar-Modul und Page-Builder unter deiner Domain. In 10 Tagen live.">
<meta name="robots" content="index,follow">
<link rel="canonical" href="https://glulando.de/setup">
<meta property="og:type" content="website">
<meta property="og:title" content="Deine eigene KI-Community — fertig eingerichtet in 10 Tagen">
<meta property="og:description" content="Done-For-You Setup direkt vom Entwickler. Du schickst dein Material, ich liefere die fertige Plattform.">
<meta property="og:url" content="https://glulando.de/setup">
<meta property="og:image" content="https://glulando.de/assets/og-image.png">
<meta property="og:locale" content="de_DE">
<meta name="theme-color" content="#ffffff">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%23e8c97a'/%3E%3Ctext x='32' y='44' font-family='system-ui' font-size='34' font-weight='900' fill='%230f0f0f' text-anchor='middle'%3Eg%3C/text%3E%3C/svg%3E">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--ink:#0f0f0f;--mute:#5f5f5f;--dim:#8a8a8a;--gold:#e8c97a;--gold-2:#d4b766;--gold-bg:#fdf8ec;--surface:#f7f5f0;--border:#ececea;--r:14px}
html{scroll-behavior:smooth;-webkit-text-size-adjust:100%}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;color:var(--ink);background:#fff;line-height:1.62;font-size:17px;overflow-x:hidden}
img,video{max-width:100%;display:block}
a{color:inherit;text-decoration:none}
.wrap{max-width:820px;margin:0 auto;padding:0 18px}
section{padding:48px 0}
h1{font-size:clamp(1.75rem,6.2vw,2.9rem);line-height:1.16;letter-spacing:-.025em;font-weight:800}
h2{font-size:clamp(1.3rem,4.4vw,2rem);line-height:1.22;letter-spacing:-.02em;font-weight:800;margin-bottom:14px}
h3{font-size:1.06rem;font-weight:700;margin-bottom:6px}
p{color:var(--mute)}
.eyebrow{display:inline-block;padding:6px 14px;border-radius:999px;background:var(--gold-bg);border:1px solid var(--gold);color:#8a6a1f;font-size:13px;font-weight:700;letter-spacing:.3px;margin-bottom:18px}
.hero{background:linear-gradient(180deg,#fdfcf9,#fff);border-bottom:1px solid var(--border);padding:40px 0 46px;text-align:center}
.hero p.lead{font-size:clamp(1rem,2.6vw,1.16rem);margin:16px auto 0;max-width:620px}
.brandbar{display:flex;align-items:center;justify-content:center;gap:9px;font-weight:800;margin-bottom:22px}
.mark{width:30px;height:30px;border-radius:9px;background:var(--gold);display:grid;place-items:center;font-weight:900;font-size:17px}
.videobox{margin:26px auto 0;border-radius:var(--r);overflow:hidden;border:1px solid var(--border);box-shadow:0 18px 50px -20px rgba(15,15,15,.25);background:#000}
.videobox video{width:100%;height:auto}
.btn{display:block;width:100%;max-width:460px;margin:24px auto 0;padding:17px 22px;border-radius:10px;background:var(--gold);color:var(--ink);font-weight:800;font-size:16px;text-align:center;line-height:1.3;box-shadow:0 10px 26px -10px rgba(232,201,122,.9);transition:transform .18s,background .18s}
.btn:hover{transform:translateY(-2px);background:var(--gold-2)}
.btn-note{font-size:13.5px;color:var(--dim);text-align:center;margin-top:10px}
.pains{background:var(--surface)}
.plist{list-style:none;display:grid;gap:12px;margin-top:20px}
.plist li{background:#fff;border:1px solid var(--border);border-radius:11px;padding:15px 17px;font-size:15.5px;color:var(--mute);display:flex;gap:11px;align-items:flex-start}
.plist li::before{content:"\2715";color:#c2513c;font-weight:800;flex-shrink:0}
.checks{list-style:none;display:grid;gap:13px;margin-top:20px}
.checks li{display:flex;gap:12px;align-items:flex-start;font-size:15.5px;color:var(--mute)}
.checks li::before{content:"\2713";flex-shrink:0;width:21px;height:21px;border-radius:50%;background:var(--gold);color:var(--ink);font-weight:900;font-size:12px;display:grid;place-items:center;margin-top:2px}
.checks li strong{color:var(--ink);font-weight:700}
.card{border:1px solid var(--border);border-radius:var(--r);padding:20px 18px;background:#fff}
.steps{counter-reset:s;list-style:none;display:grid;gap:16px;margin-top:22px}
.steps li{counter-increment:s;position:relative;padding-left:52px;min-height:38px}
.steps li::before{content:counter(s);position:absolute;left:0;top:0;width:36px;height:36px;border-radius:10px;background:var(--ink);color:#fff;font-weight:800;display:grid;place-items:center;font-size:15px}
.steps h3{margin-bottom:2px}
.steps p{font-size:15px}
.price{background:var(--surface)}
.pricebox{background:#fff;border:2px solid var(--gold);border-radius:18px;padding:26px 20px;text-align:center;box-shadow:0 20px 50px -24px rgba(15,15,15,.2)}
.amount{font-size:clamp(2.1rem,9vw,3rem);font-weight:900;letter-spacing:-.03em;line-height:1;margin:6px 0}
.amount span{font-size:.42em;font-weight:700;color:var(--mute);letter-spacing:0}
.after{font-size:15px;color:var(--mute);margin-top:6px}
.pricebox .checks{text-align:left;max-width:480px;margin:22px auto 0}
.faq details{border-bottom:1px solid var(--border);padding:16px 0}
.faq summary{font-weight:700;cursor:pointer;list-style:none;display:flex;justify-content:space-between;gap:14px;font-size:16px}
.faq summary::-webkit-details-marker{display:none}
.faq summary::after{content:"+";color:var(--gold-2);font-weight:900;flex-shrink:0}
.faq details[open] summary::after{content:"\2013"}
.faq p{margin-top:10px;font-size:15.5px}
.final{background:var(--ink);color:#fff;text-align:center}
.final h2{color:#fff}
.final p{color:#b9b9b9;max-width:520px;margin:0 auto}
.foot{padding:26px 0 34px;text-align:center;font-size:13px;color:var(--dim);border-top:1px solid var(--border)}
.foot a{color:var(--mute);margin:0 8px;display:inline-block;padding:6px 0}
.me{display:flex;gap:16px;align-items:flex-start;border:1px solid var(--border);border-radius:var(--r);padding:20px 18px;margin-top:22px;background:#fff}
.me .av{width:46px;height:46px;border-radius:50%;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;font-size:21px;flex-shrink:0}
.me p{font-size:15px}
@media(min-width:720px){
  body{font-size:17.5px}
  section{padding:66px 0}
  .plist{grid-template-columns:1fr 1fr}
  .pricebox{padding:38px 32px}
}
</style>
</head>
<body>

<header class="hero">
  <div class="wrap">
    <div class="brandbar"><span class="mark">g</span><span>glulando</span></div>
    <div class="eyebrow">Done-For-You &middot; direkt vom Entwickler</div>
    <h1>Deine eigene KI-Community &mdash; fertig eingerichtet, in 10 Tagen live.</h1>
    <p class="lead">Du schickst mir Logo, Farben, deine Wunschdomain und deine Inhalte. Ich baue daraus deine komplette Plattform: Community, Kursbereich, Webinare, Terminbuchung. Du musst nichts einrichten und nichts lernen.</p>
    <div class="videobox">
      <video controls preload="metadata" playsinline src="<?= $VIDEO ?>">Dein Browser unterst&uuml;tzt kein Video.</video>
    </div>
    <a href="<?= $BOOK ?>" class="btn">Kostenloses Erstgespr&auml;ch buchen &rarr;</a>
    <div class="btn-note">20 Minuten, unverbindlich &middot; du siehst die Plattform live</div>
  </div>
</header>

<section class="pains">
  <div class="wrap">
    <h2>Warum die meisten nie starten</h2>
    <p>Es liegt fast nie am Angebot. Es liegt daran, dass zwischen Idee und erstem Euro ein Berg Technik steht.</p>
    <ul class="plist">
      <li>Wochen im Tool-Dschungel: Kursplattform, Community, Webinar, Terminbuchung, Mailtool &mdash; f&uuml;nf Abos, nichts spricht miteinander.</li>
      <li>200 &euro; im Monat an Miete, bevor du den ersten Kunden hast.</li>
      <li>Deine Community l&auml;uft auf Skool oder Facebook &mdash; fremde Plattform, fremde Regeln.</li>
      <li>Die Community bleibt leer, weil niemand als Erster postet.</li>
      <li>Das Setup zieht sich, die Motivation geht, das Projekt bleibt liegen.</li>
    </ul>
  </div>
</section>

<section>
  <div class="wrap">
    <h2>Ich baue es f&uuml;r dich. Fertig.</h2>
    <p>Kein Baukasten, kein Videokurs zum Nachbauen. Ich richte deine Plattform ein und &uuml;bergebe sie dir betriebsbereit.</p>
    <ul class="checks">
      <li><strong>Eigene Domain &amp; Branding</strong> &mdash; deine Marke, dein Logo, deine Farben. Kein &bdquo;powered by&ldquo;.</li>
      <li><strong>KI-Community</strong> &mdash; KI-Coach und Experten posten und antworten ab Tag 1, damit der Feed nie leer ist.</li>
      <li><strong>Kurs- &amp; Mitgliederbereich</strong> &mdash; deine Inhalte importiere ich, inklusive Videohosting.</li>
      <li><strong>Webinar-Modul</strong> &mdash; automatisierte Webinare mit Anmeldung und E-Mail-Strecke.</li>
      <li><strong>Terminbuchung</strong> &mdash; eigene Buchungsseite, ersetzt Calendly.</li>
      <li><strong>Page-Builder</strong> &mdash; Landingpages und Funnel per KI, ersetzt ClickFunnels.</li>
      <li><strong>Zahlungsanbindung</strong> &mdash; Digistore24 verkn&uuml;pft, K&auml;ufer landen automatisch im richtigen Bereich.</li>
      <li><strong>Pers&ouml;nliche &Uuml;bergabe</strong> &mdash; zwei Stunden Einweisung, danach kannst du alles selbst.</li>
    </ul>
    <div class="me">
      <div class="av">&#128075;</div>
      <div>
        <h3>Michael Gluska, Entwickler von Glulando</h3>
        <p>Ich habe die Software selbst gebaut und betreibe sie. Du redest nicht mit einer Agentur, die Tickets weiterreicht, sondern direkt mit dem, der den Code kennt.</p>
      </div>
    </div>
  </div>
</section>

<section class="pains">
  <div class="wrap">
    <h2>So l&auml;uft es ab</h2>
    <ol class="steps">
      <li><h3>Erstgespr&auml;ch, 20 Minuten</h3><p>Wir schauen, ob es f&uuml;r dich &uuml;berhaupt passt. Wenn nicht, sage ich dir das.</p></li>
      <li><h3>Du schickst dein Material</h3><p>Logo, Farben, Wunschdomain, deine Kursinhalte. Eine Checkliste bekommst du von mir.</p></li>
      <li><h3>Ich baue, du machst nichts</h3><p>Einrichtung, Branding, Inhalte, KI-Training auf deine Nische, Zahlungsanbindung, kompletter Test.</p></li>
      <li><h3>&Uuml;bergabe nach 7&ndash;10 Tagen</h3><p>Zwei Stunden Einweisung. Danach ist die Plattform live und geh&ouml;rt dir.</p></li>
    </ol>
  </div>
</section>

<section class="price">
  <div class="wrap">
    <div class="pricebox">
      <div class="eyebrow">Komplettpaket</div>
      <div class="amount">2.500 &euro;<span> einmalig</span></div>
      <div class="after">Erstes Jahr Software-Lizenz inklusive.<br>Danach 99 &euro;/Monat f&uuml;r Betrieb, Updates und Support.</div>
      <ul class="checks">
        <li>Komplette Einrichtung durch mich</li>
        <li>Deine Inhalte importiert und getestet</li>
        <li>Zwei Stunden pers&ouml;nliche &Uuml;bergabe</li>
        <li>Erkl&auml;rvideos direkt im Adminbereich</li>
        <li>W&ouml;chentlicher Live-Call f&uuml;r Kunden</li>
        <li>Alle Module inklusive &mdash; keine Zusatzpakete</li>
      </ul>
      <a href="<?= $BOOK ?>" class="btn">Erstgespr&auml;ch buchen &rarr;</a>
      <div class="btn-note">Kostenlos und unverbindlich</div>
    </div>
  </div>
</section>

<section class="faq">
  <div class="wrap">
    <h2>H&auml;ufige Fragen</h2>

    <details open>
      <summary>Auf der Website steht 699 &euro;/Jahr. Warum jetzt 2.500 &euro;?</summary>
      <p>Weil das zwei verschiedene Dinge sind. Die 699 &euro;/Jahr sind die Software-Lizenz, wenn du alles selbst einrichtest. Die 2.500 &euro; sind meine Arbeit, damit du genau das nicht tun musst &mdash; inklusive erstem Jahr Lizenz. Wenn du technisch fit bist und Zeit hast, nimm die Selbstbedienung. Das sage ich dir auch im Gespr&auml;ch.</p>
    </details>

    <details>
      <summary>Brauche ich technische Vorkenntnisse?</summary>
      <p>Nein. Du brauchst dein Material und eine Stunde Zeit f&uuml;r die &Uuml;bergabe. Wenn du eine E-Mail schreiben kannst, kannst du die Plattform bedienen.</p>
    </details>

    <details>
      <summary>Was, wenn ich noch keine Kursinhalte habe?</summary>
      <p>Kein Problem. Die Plattform kann leer starten und mit dir wachsen. Im Gespr&auml;ch kl&auml;ren wir, womit du realistisch anf&auml;ngst.</p>
    </details>

    <details>
      <summary>Was passiert nach dem ersten Jahr?</summary>
      <p>Du zahlst 99 &euro;/Monat f&uuml;r Betrieb, Updates, Support und den Live-Call &mdash; monatlich k&uuml;ndbar. Wenn du nur die Software ohne Betreuung willst, geht auch das zum normalen Lizenzpreis.</p>
    </details>

    <details>
      <summary>Geh&ouml;ren mir meine Daten und Mitglieder?</summary>
      <p>Ja. Deine Inhalte, deine Mitglieder, deine Marke. Du kannst jederzeit einen vollst&auml;ndigen Export anfordern. Gehostet wird in Deutschland, DSGVO-konform.</p>
    </details>

    <details>
      <summary>Wie viele Kunden nimmst du an?</summary>
      <p>Weil ich jedes Setup selbst mache, sind es maximal vier im Monat. Ist der Monat voll, bekommst du einen Termin im n&auml;chsten.</p>
    </details>
  </div>
</section>

<section class="final">
  <div class="wrap">
    <h2>20 Minuten, dann wei&szlig;t du es</h2>
    <p>Im Gespr&auml;ch zeige ich dir die Plattform live und sage dir ehrlich, ob sich das f&uuml;r dich rechnet. Kein Druck, kein Verkaufsskript.</p>
    <a href="<?= $BOOK ?>" class="btn">Jetzt Erstgespr&auml;ch buchen &rarr;</a>
  </div>
</section>

<footer class="foot">
  <div class="wrap">
    <a href="/legal/impressum">Impressum</a>
    <a href="/legal/datenschutz">Datenschutz</a>
    <a href="/legal/agb">AGB</a>
    <a href="/">Zur Hauptseite</a>
    <p style="margin-top:14px;font-size:12.5px;color:#a8a8a8">Alle Preise zzgl. MwSt. &middot; &copy; <?= date('Y') ?> Glulando &middot; Made in Germany</p>
  </div>
</footer>

</body>
</html>
