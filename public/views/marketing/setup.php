<?php
/**
 * glulando.de — /setup — Done-For-You Sales Page v1.5
 * v1.5 02.08.2026: Zahlung auf 100 % Vorkasse umgestellt (Individualsoftware,
 *      B2B) + 14-Tage-Liefergarantie als Gegengewicht. Frist laeuft ab
 *      vollstaendigem Eingang der Kundenangaben (schuetzt vor Kunden, die
 *      Material nicht liefern). Terms, Ablauf und FAQ angepasst.
 * v1.4: Onboarding-Formular, Uebergabe-Video, Betreuung beim Monatspreis.
 * v1.3: FIX Leistungsliste (Grid statt Flex).
 * v1.2: Preismodell getrennt (2.500 EUR Setup + 99 EUR/Monat).
 * v1.1: B2B-Klarstellung (Paragraf 14 BGB), Preise zzgl. USt.
 * v1.0: Erstfassung.
 * Standalone (keine Nav) — reine Ad-Landingpage.
 * Ziel: Terminbuchung auf community.glulando.de/termin/d4y-gespraech
 */
$BOOK = 'https://community.glulando.de/termin/d4y-gespraech';
$VIDEO = '/uploads/glulando-90s.mp4';
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Deine eigene KI-Community — fertig eingerichtet in 10 Tagen | Glulando</title>
<meta name="description" content="Done-For-You Setup fuer Coaches, Berater und Dienstleister: Ein Formular ausfuellen, den Rest mache ich. Deine KI-Community mit Kursbereich, Webinar-Modul und Page-Builder in 10 Tagen live. Angebot fuer Gewerbetreibende.">
<meta name="robots" content="index,follow">
<link rel="canonical" href="https://glulando.de/setup">
<meta property="og:type" content="website">
<meta property="og:title" content="Deine eigene KI-Community — fertig eingerichtet in 10 Tagen">
<meta property="og:description" content="Done-For-You Setup direkt vom Entwickler. Ein Formular ausfuellen, den Rest mache ich.">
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
.b2b{display:inline-block;padding:5px 12px;border-radius:6px;background:#eef2f7;border:1px solid #d5dee8;color:#3d566e;font-size:12.5px;font-weight:700;margin-bottom:16px}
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
.plist li{background:#fff;border:1px solid var(--border);border-radius:11px;padding:15px 17px;font-size:15.5px;color:var(--mute);display:grid;grid-template-columns:16px 1fr;gap:11px;align-items:start}
.plist li::before{content:"\2715";color:#c2513c;font-weight:800;line-height:1.6}
.feat{list-style:none;display:grid;gap:18px;margin-top:24px}
.feat li{display:grid;grid-template-columns:22px 1fr;gap:13px;align-items:start}
.feat li::before{content:"\2713";width:22px;height:22px;border-radius:50%;background:var(--gold);color:var(--ink);font-weight:900;font-size:12px;display:grid;place-items:center;margin-top:3px}
.feat .t{display:block;color:var(--ink);font-weight:700;font-size:16.5px;line-height:1.35;margin-bottom:3px}
.feat .d{display:block;color:var(--mute);font-size:15.5px;line-height:1.55}
.steps{counter-reset:s;list-style:none;display:grid;gap:16px;margin-top:22px}
.steps li{counter-increment:s;position:relative;padding-left:52px;min-height:38px}
.steps li::before{content:counter(s);position:absolute;left:0;top:0;width:36px;height:36px;border-radius:10px;background:var(--ink);color:#fff;font-weight:800;display:grid;place-items:center;font-size:15px}
.steps h3{margin-bottom:2px}
.steps p{font-size:15px}
.cmp{width:100%;border-collapse:collapse;margin-top:22px;font-size:15px;background:#fff;border:1px solid var(--border);border-radius:var(--r);overflow:hidden}
.cmp td{padding:13px 14px;border-bottom:1px solid var(--border);color:var(--mute);vertical-align:top}
.cmp td:last-child{text-align:right;white-space:nowrap;font-weight:600;color:var(--ink)}
.cmp tr:last-child td{border-bottom:none;font-weight:800;background:var(--gold-bg);color:var(--ink)}
.cmp-note{margin-top:14px;font-size:14px;color:var(--dim)}
.cmp-win{margin-top:18px;padding:16px 18px;border-radius:12px;background:#e8f5ec;border:1px solid #a8d8be;color:#14684a;font-weight:700;font-size:16px;text-align:center}
.price{background:var(--surface)}
.pricebox{background:#fff;border:2px solid var(--gold);border-radius:18px;padding:26px 20px;text-align:center;box-shadow:0 20px 50px -24px rgba(15,15,15,.2)}
.plabel{font-size:13px;font-weight:700;color:var(--dim);text-transform:uppercase;letter-spacing:.8px}
.amount{font-size:clamp(1.9rem,8vw,2.7rem);font-weight:900;letter-spacing:-.03em;line-height:1.05;margin:4px 0}
.amount span{font-size:.42em;font-weight:700;color:var(--mute);letter-spacing:0}
.vat{font-size:13.5px;color:var(--dim);margin-top:2px}
.plus{margin:22px auto;max-width:420px;height:1px;background:var(--border);position:relative}
.plus::after{content:"+";position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);background:#fff;padding:0 12px;color:var(--dim);font-weight:800;font-size:18px}
.pricebox .feat{text-align:left;max-width:480px;margin:26px auto 0}
.support{margin:22px auto 0;max-width:480px;padding:18px;border-radius:12px;background:var(--gold-bg);border:1px solid var(--gold);text-align:left}
.support .st{font-weight:800;color:#8a6a1f;font-size:15.5px;margin-bottom:8px}
.support ul{list-style:none;display:grid;gap:7px}
.support li{font-size:14.5px;color:#7a5f1c;display:grid;grid-template-columns:16px 1fr;gap:9px;align-items:start}
.support li::before{content:"\2022";font-weight:900;line-height:1.5}
.guarantee{margin:26px auto 0;max-width:480px;padding:20px 18px;border-radius:12px;background:#e8f5ec;border:1px solid #a8d8be;text-align:left}
.guarantee .gt{font-weight:800;color:#14684a;font-size:16px;margin-bottom:7px;display:grid;grid-template-columns:22px 1fr;gap:9px;align-items:center}
.guarantee .gt::before{content:"\2713";width:22px;height:22px;border-radius:50%;background:#14684a;color:#fff;font-size:12px;font-weight:900;display:grid;place-items:center}
.guarantee p{color:#1c6b50;font-size:14.5px;line-height:1.55}
.terms{margin-top:24px;padding-top:18px;border-top:1px solid var(--border);font-size:13.5px;color:var(--dim);text-align:left;max-width:480px;margin-left:auto;margin-right:auto}
.terms strong{color:var(--mute)}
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
.foot .legalnote{margin-top:16px;font-size:12.5px;color:#9a9a9a;line-height:1.6;text-align:left;max-width:640px;margin-left:auto;margin-right:auto}
.me{display:grid;grid-template-columns:46px 1fr;gap:16px;align-items:start;border:1px solid var(--border);border-radius:var(--r);padding:20px 18px;margin-top:26px;background:#fff}
.me .av{width:46px;height:46px;border-radius:50%;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;font-size:21px}
.me p{font-size:15px}
@media(max-width:520px){
  .cmp{font-size:14px}
  .cmp td{padding:11px 12px}
  .feat .t{font-size:16px}
  .feat .d{font-size:15px}
}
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
    <p class="lead">Du f&uuml;llst einmal ein Formular aus: Nische, Logo, Farben, Wunschdomain, deine Kursvideos. Den Rest mache ich. Community, Kursbereich, Webinare, Terminbuchung &mdash; fertig eingerichtet unter deiner Marke.</p>
    <div class="videobox">
      <video controls preload="metadata" playsinline src="<?= $VIDEO ?>">Dein Browser unterst&uuml;tzt kein Video.</video>
    </div>
    <a href="<?= $BOOK ?>" class="btn">Kostenloses Erstgespr&auml;ch buchen &rarr;</a>
    <div class="btn-note">20 Minuten, unverbindlich &middot; du siehst die Plattform live</div>
    <div style="margin-top:20px"><span class="b2b">Angebot ausschlie&szlig;lich f&uuml;r Gewerbetreibende &middot; Preise zzgl. USt.</span></div>
  </div>
</header>

<section class="pains">
  <div class="wrap">
    <h2>Warum die meisten nie starten</h2>
    <p>Es liegt fast nie am Angebot. Es liegt daran, dass zwischen Idee und erstem Euro ein Berg Technik steht.</p>
    <ul class="plist">
      <li><span>Wochen im Tool-Dschungel: Kursplattform, Community, Webinar, Terminbuchung, Funnel-Builder &mdash; f&uuml;nf Abos, nichts spricht miteinander.</span></li>
      <li><span>Mehrere hundert Euro Fixkosten im Monat, bevor der erste Kunde da ist.</span></li>
      <li><span>Deine Community l&auml;uft auf Skool oder Facebook &mdash; fremde Plattform, fremde Regeln.</span></li>
      <li><span>Die Community bleibt leer, weil niemand als Erster postet.</span></li>
      <li><span>Das Setup zieht sich, die Motivation geht, das Projekt bleibt liegen.</span></li>
    </ul>
  </div>
</section>

<section>
  <div class="wrap">
    <h2>Ich baue es f&uuml;r dich. Fertig.</h2>
    <p>Kein Baukasten, kein Videokurs zum Nachbauen. Ich richte deine Plattform ein und &uuml;bergebe sie dir betriebsbereit.</p>
    <ul class="feat">
      <li><div>
        <span class="t">Eigene Domain &amp; Branding</span>
        <span class="d">Deine Marke, dein Logo, deine Farben. Kein &bdquo;powered by&ldquo;.</span>
      </div></li>
      <li><div>
        <span class="t">KI-Community</span>
        <span class="d">KI-Coach und Experten posten und antworten ab Tag 1, damit der Feed nie leer ist. Alle KI-Inhalte sind gem&auml;&szlig; EU-KI-Verordnung sichtbar gekennzeichnet.</span>
      </div></li>
      <li><div>
        <span class="t">Kurs- &amp; Mitgliederbereich</span>
        <span class="d">Deine Videos werden eingespielt, Module angelegt, K&auml;ufer nach Kauf automatisch freigeschaltet.</span>
      </div></li>
      <li><div>
        <span class="t">Webinar-Modul</span>
        <span class="d">Automatisierte Webinare mit Anmeldeseite, Erinnerungen und E-Mail-Strecke. Ersetzt WebinarJam.</span>
      </div></li>
      <li><div>
        <span class="t">Terminbuchung</span>
        <span class="d">Eigene Buchungsseite unter deiner Domain. Ersetzt Calendly.</span>
      </div></li>
      <li><div>
        <span class="t">Page- &amp; Funnel-Builder</span>
        <span class="d">Landingpages und komplette Funnel per KI erstellen. Ersetzt ClickFunnels.</span>
      </div></li>
      <li><div>
        <span class="t">Zahlungs- &amp; E-Mail-Anbindung</span>
        <span class="d">Digistore24 und dein Autoresponder verkn&uuml;pft &mdash; K&auml;ufer landen automatisch im richtigen Bereich.</span>
      </div></li>
      <li><div>
        <span class="t">DSGVO-Basis</span>
        <span class="d">Hosting in Deutschland, Cookie-Banner, Rechtstexte-Generator und Auftragsverarbeitungsvertrag.</span>
      </div></li>
      <li><div>
        <span class="t">Pers&ouml;nliches &Uuml;bergabe-Video</span>
        <span class="d">Ich f&uuml;hre dich in einem Video durch deine fertige Plattform und zeige dir deine ersten drei Schritte. Jederzeit abrufbar, nicht nur einmal geh&ouml;rt.</span>
      </div></li>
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
    <h2>F&uuml;nf Abos &mdash; oder eins</h2>
    <p>Das ist der Stack, den die meisten heute bezahlen, um dasselbe zu k&ouml;nnen:</p>
    <table class="cmp">
      <tr><td>Community-Plattform (Skool, Circle)</td><td>ab 90 &euro;</td></tr>
      <tr><td>Kurs- &amp; Mitgliederbereich (Elopage, Coachy)</td><td>ab 50 &euro;</td></tr>
      <tr><td>Webinar-Tool (WebinarJam, Demio)</td><td>ab 40 &euro;</td></tr>
      <tr><td>Funnel- &amp; Page-Builder (ClickFunnels)</td><td>ab 90 &euro;</td></tr>
      <tr><td>Terminbuchung (Calendly Pro)</td><td>ab 15 &euro;</td></tr>
      <tr><td>Zusammen, jeden Monat</td><td>285&ndash;570 &euro;</td></tr>
    </table>
    <p class="cmp-note">Listenpreise der Anbieter, Stand 2026, je nach Tarif und Nutzerzahl. Ohne die KI-Funktionen, die dort gar nicht enthalten sind.</p>
    <div class="cmp-win">Bei Glulando ist all das in 99 &euro;/Monat enthalten.</div>
  </div>
</section>

<section>
  <div class="wrap">
    <h2>So l&auml;uft es ab</h2>
    <ol class="steps">
      <li><h3>Erstgespr&auml;ch, 20 Minuten</h3><p>Wir schauen, ob es f&uuml;r dich &uuml;berhaupt passt. Wenn nicht, sage ich dir das.</p></li>
      <li><h3>Angebot &amp; Rechnung</h3><p>Du bekommst ein schriftliches Angebot und die Rechnung. Nach Zahlungseingang startet die Produktion &mdash; abgesichert durch meine Liefergarantie.</p></li>
      <li><h3>Ein Formular, 20 Minuten deiner Zeit</h3><p>Nische, Logo, Farben, Wunschdomain, Autoresponder-Zugang und die Links zu deinen Kursvideos. Jedes Feld mit Erkl&auml;rung &mdash; du musst nichts wissen, nur eintragen. Mehr brauche ich nicht von dir.</p></li>
      <li><h3>Ich baue, du machst nichts</h3><p>Einrichtung, Branding, Kursimport, KI-Training auf deine Nische, Zahlungs- und E-Mail-Anbindung, kompletter Test.</p></li>
      <li><h3>Fertig nach 7&ndash;10 Tagen</h3><p>Du bekommst Zugangsdaten und dein pers&ouml;nliches &Uuml;bergabe-Video. Ab hier l&auml;uft die Plattform &mdash; und erst ab hier die monatliche Geb&uuml;hr.</p></li>
    </ol>
  </div>
</section>

<section class="price">
  <div class="wrap">
    <div class="pricebox">
      <div class="eyebrow">Komplettpaket</div>

      <div class="plabel">Einrichtung</div>
      <div class="amount">2.500 &euro;<span> einmalig</span></div>
      <div class="vat">zzgl. USt. &middot; 2.975 &euro; brutto</div>

      <div class="plus"></div>

      <div class="plabel">Betrieb &amp; Betreuung</div>
      <div class="amount">99 &euro;<span>/Monat</span></div>
      <div class="vat">zzgl. USt. &middot; ab &Uuml;bergabe &middot; monatlich k&uuml;ndbar</div>

      <div class="support">
        <div class="st">Du bleibst nicht allein damit</div>
        <ul>
          <li>W&ouml;chentlicher Live-Call mit mir &mdash; 60 Minuten Q&amp;A, du kannst jede Woche dabei sein</li>
          <li>Monatliches Onboarding-Webinar f&uuml;r alle neuen Kunden</li>
          <li>Videokurs und Erkl&auml;rvideos direkt im Adminbereich, auf jeder Seite</li>
          <li>Direkter Support &mdash; keine Ticket-Warteschleife</li>
        </ul>
      </div>

      <div class="guarantee">
        <div class="gt">14-Tage-Liefergarantie</div>
        <p>Steht deine Plattform nicht innerhalb von 14 Tagen nach Eingang deiner Angaben so, wie wir es besprochen haben, bekommst du den vollen Setup-Betrag zur&uuml;ck. Ohne Diskussion.</p>
      </div>

      <ul class="feat">
        <li><div>
          <span class="t">Einmalig enthalten</span>
          <span class="d">Komplette Einrichtung, Kursimport, Branding, Zahlungs- und E-Mail-Anbindung, dein pers&ouml;nliches &Uuml;bergabe-Video.</span>
        </div></li>
        <li><div>
          <span class="t">Monatlich enthalten</span>
          <span class="d">Hosting in Deutschland, alle Module, Updates, Support, Live-Call und Onboarding-Webinar.</span>
        </div></li>
        <li><div>
          <span class="t">Keine versteckten Kosten</span>
          <span class="d">Keine Zusatzpakete, keine Nutzergrenze, keine Provision auf deine Ums&auml;tze.</span>
        </div></li>
        <li><div>
          <span class="t">Bauzeit ist frei</span>
          <span class="d">W&auml;hrend ich einrichte, zahlst du keine Monatsgeb&uuml;hr. Die l&auml;uft erst ab &Uuml;bergabe.</span>
        </div></li>
      </ul>

      <div class="terms">
        <p><strong>Abwicklung:</strong> Zahlung per Rechnung vor Produktionsbeginn, Zahlungsziel 7 Tage. Da deine Plattform individuell f&uuml;r dich aufgesetzt wird, starte ich nach Zahlungseingang &mdash; abgesichert durch die 14-Tage-Liefergarantie. Die Monatsgeb&uuml;hr wird ab &Uuml;bergabe abgerechnet.</p>
        <p style="margin-top:8px"><strong>Zielgruppe:</strong> Das Angebot richtet sich ausschlie&szlig;lich an Unternehmer im Sinne des &sect; 14 BGB. Es besteht kein Verbraucherwiderrufsrecht.</p>
      </div>
      <a href="<?= $BOOK ?>" class="btn">Erstgespr&auml;ch buchen &rarr;</a>
      <div class="btn-note">Kostenlos und unverbindlich</div>
    </div>
  </div>
</section>

<section class="faq">
  <div class="wrap">
    <h2>H&auml;ufige Fragen</h2>

    <details open>
      <summary>Auf der Website steht 699 &euro;/Jahr. Warum jetzt 2.500 &euro; plus 99 &euro;?</summary>
      <p>Weil das zwei verschiedene Dinge sind. Die 699 &euro;/Jahr sind die reine Software-Lizenz, wenn du alles selbst einrichtest, selbst betreibst und Support &uuml;ber das Hilfecenter l&auml;uft. Die 2.500 &euro; sind meine Arbeit, damit du nichts davon tun musst. Die 99 &euro;/Monat enthalten die Lizenz plus laufende Betreuung: direkter Support, w&ouml;chentlicher Live-Call, Updates und Betrieb. Wenn du technisch fit bist und Zeit hast, nimm die Selbstbedienung &mdash; das sage ich dir auch im Gespr&auml;ch.</p>
    </details>

    <details>
      <summary>Warum Vorkasse?</summary>
      <p>Weil deine Plattform individuell f&uuml;r dich aufgesetzt wird &mdash; deine Domain, deine Marke, deine Inhalte, deine Nische. Das ist f&uuml;r niemanden sonst verwendbar. Bei Individualsoftware ist Zahlung vor Produktionsbeginn im B2B &uuml;blich. Damit du kein Risiko tr&auml;gst, gebe ich dir die 14-Tage-Liefergarantie: Steht deine Plattform nicht wie besprochen, bekommst du den vollen Betrag zur&uuml;ck.</p>
    </details>

    <details>
      <summary>Wie viel Zeit kostet mich das?</summary>
      <p>Rund 20 Minuten f&uuml;r das Formular, dazu die Zeit, dein Logo und deine Videolinks zusammenzusuchen. Danach nichts mehr, bis deine Plattform fertig ist. Kein Onboarding-Termin, keine R&uuml;ckfrageschleifen &mdash; das Formular fragt alles ab, was ich brauche, und erkl&auml;rt jedes Feld.</p>
    </details>

    <details>
      <summary>Warum monatlich und nicht einmalig?</summary>
      <p>Weil Betrieb laufend Geld kostet: Server, Videohosting, KI-Modelle, Updates, Support. Ein Einmalpreis, der das dauerhaft abdeckt, m&uuml;sste ein Vielfaches betragen &mdash; oder der Anbieter geht irgendwann vom Netz. Die 99 &euro; sind kalkuliert, nicht optimistisch. Daf&uuml;r ist die Plattform in f&uuml;nf Jahren noch da.</p>
    </details>

    <details>
      <summary>Kann ich das auch als Privatperson buchen?</summary>
      <p>Nein. Das Angebot richtet sich ausschlie&szlig;lich an Gewerbetreibende, Freiberufler und Unternehmen. Beim Erstgespr&auml;ch brauche ich deine Firmierung und Rechnungsanschrift, bei EU-Kunden au&szlig;erhalb Deutschlands zus&auml;tzlich die USt-IdNr.</p>
    </details>

    <details>
      <summary>Brauche ich technische Vorkenntnisse?</summary>
      <p>Nein. Wenn du eine E-Mail schreiben kannst, kannst du das Formular ausf&uuml;llen und sp&auml;ter die Plattform bedienen. Alles andere zeige ich dir im &Uuml;bergabe-Video und im Live-Call.</p>
    </details>

    <details>
      <summary>Was, wenn ich noch keine Kursinhalte habe?</summary>
      <p>Kein Problem. Die Plattform kann ohne Kurse starten &mdash; Community und KI laufen trotzdem. Kurse legst du sp&auml;ter selbst an, das zeige ich dir im Videokurs. Im Erstgespr&auml;ch kl&auml;ren wir, womit du realistisch anf&auml;ngst.</p>
    </details>

    <details>
      <summary>Was ist mit DSGVO?</summary>
      <p>Gehostet wird in Deutschland. Du bekommst einen Auftragsverarbeitungsvertrag, ein konfigurierbares Cookie-Banner und einen Generator f&uuml;r Impressum, Datenschutzerkl&auml;rung, AGB und Widerrufsbelehrung deiner Community. KI-generierte Inhalte werden gem&auml;&szlig; EU-KI-Verordnung sichtbar gekennzeichnet, Affiliate-Empfehlungen gem&auml;&szlig; UWG als Werbung.</p>
    </details>

    <details>
      <summary>Geh&ouml;ren mir meine Daten und Mitglieder?</summary>
      <p>Ja. Deine Inhalte, deine Mitglieder, deine Marke. Du kannst jederzeit einen vollst&auml;ndigen Export anfordern &mdash; auch wenn du k&uuml;ndigst.</p>
    </details>

    <details>
      <summary>Wie viele Kunden nimmst du an?</summary>
      <p>Begrenzt, weil ich jedes Setup selbst pr&uuml;fe und &uuml;bergebe. Ist der Monat voll, bekommst du einen Platz im n&auml;chsten.</p>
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
    <div class="legalnote">
      <p>Alle Preise verstehen sich zzgl. der gesetzlichen Umsatzsteuer. Das Angebot richtet sich ausschlie&szlig;lich an Unternehmer im Sinne des &sect; 14 BGB (Gewerbetreibende, Freiberufler, juristische Personen) &mdash; nicht an Verbraucher. Ein Verbraucherwiderrufsrecht besteht daher nicht. Die Abrechnung erfolgt per Rechnung mit ausgewiesener Umsatzsteuer. Die 14-Tage-Liefergarantie beginnt mit dem vollst&auml;ndigen Eingang der f&uuml;r die Einrichtung erforderlichen Angaben und Materialien; Verz&ouml;gerungen aus der Sph&auml;re des Auftraggebers verl&auml;ngern die Frist entsprechend. Genannte Fremdanbieter-Preise sind &ouml;ffentliche Listenpreise Dritter und dienen nur der Einordnung; ma&szlig;geblich sind die Angaben der jeweiligen Anbieter.</p>
      <p style="margin-top:10px">Diese Seite bindet keine externen Skripte ein, setzt keine Cookies und &uuml;bertr&auml;gt keine Daten an Dritte. Das Video wird von unserem eigenen Server in Deutschland ausgeliefert. Erst wenn du auf &bdquo;Erstgespr&auml;ch buchen&ldquo; klickst, wechselst du auf unsere Buchungsseite, auf der du selbst entscheidest, welche Daten du angibst. Details in der <a href="/legal/datenschutz" style="text-decoration:underline">Datenschutzerkl&auml;rung</a>.</p>
      <p style="margin-top:10px">&copy; <?= date('Y') ?> Glulando &middot; Michael Gluska, Berlin &middot; Made in Germany</p>
    </div>
  </div>
</footer>

</body>
</html>
