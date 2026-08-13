<?php
// /partnerprogramm – öffentliche Affiliate-Seite für alle Software-Produkte.
// Statisch, kein Framework (gleiches Muster wie /optinpilot).
//
// 13.08.2026 (5): + Promolink-Generator (Sektion #promolink). Der Partner
//   traegt seine Digistore24-ID (+ optionalen Kampagnen-Schluessel) ein und
//   bekommt die fertigen Promolinks pro Produkt mit Kopier-Button. Vorlage
//   steht je Produkt im Feld 'redir':
//     https://www.digistore24.com/redir/PRODUKT-ID/AFFILIATE/CAMPAIGNKEY
//   AFFILIATE + CAMPAIGNKEY werden clientseitig ersetzt. Eingaben werden in
//   localStorage gehalten, damit der Link beim naechsten Besuch sofort steht.
//   Ohne Kampagnen-Schluessel endet der Link auf "/" — das ist bei DS24
//   gueltig. Produkt-IDs: OptinPilot 528000, Glulando 685858.
// 13.08.2026 (4): Video eingesetzt + echter DS24-Einladelink für OptinPilot.
//   Wichtig: 'invite' ist der EINLADELINK (Produkt -> Reiter Links ->
//   "Affiliates einladen"), NICHT der Promolink und nicht die Bestellseite.
//   Über ihn registriert sich der Partner und die Partnerschaft wird
//   automatisch genehmigt. Ein Link kann mehrere Produkte abdecken
//   (kommagetrennte IDs, z.B. 528000,720612).
//   Ist kein Einladelink hinterlegt, zeigt die Box "Partnerzugang anfragen"
//   statt eines toten Buttons.
// 13.08.2026 (3): Umlaute korrigiert.
// 13.08.2026 (2): Provision einheitlich 45 %, Produkt-Cover ergänzt.
//   OptinPilot-Cover kommt aus dem Kurs (courses.id=110).
//
// PFLEGE: Alles Änderbare steht im $PRODUCTS-Array unten.
// TODO Michael: 1) Einladelink für Glulando eintragen ('invite')
//               2) Werbematerial-Links (Drive/Ordner) eintragen
//               3) Cover für Glulando + LeadBusiness (sonst Buchstaben-Kachel)
header('Content-Type: text/html; charset=utf-8');

// Bunny Stream, Library 646432
$VIDEO_ID = '76a752d2-e422-4c87-b04a-5a194155a7e8';

$PRODUCTS = [
  [
    'key'    => 'optinpilot',
    'name'   => 'OptinPilot',
    'claim'  => 'Listenaufbau ohne eigenes Freebie',
    'cover'  => 'https://nebenbei-geld-verdienen.michael-gluska.de/wp-content/uploads/2026/08/Gemini_Generated_Image_8t6ae78t6ae78t6a-removebg-preview.png',
    'desc'   => 'Software für Lead-Generierung: fertige Freebies, Anmeldeseite ohne eigene Domain, automatische Auslieferung und ein Empfehlungssystem für die eingetragenen Kontakte.',
    'price'  => '599 € netto / Jahr',
    'model'  => 'Jahreslizenz &middot; wiederkehrend',
    'rate'   => '45 %',
    'payout' => 'ca. 269,55 € pro Verkauf &ndash; und erneut bei jeder Verlängerung',
    'status' => 'live',
    'invite' => 'https://www.digistore24.com/signup/528000,720612/',
    'redir'  => 'https://www.digistore24.com/redir/528000/AFFILIATE/CAMPAIGNKEY',
    'target' => 'Kostenloser Workshop (/optinpilot/)',
    'promo'  => '#material-optinpilot',
    'points' => [
      'Kalter Traffic läuft über einen kostenlosen 60-Minuten-Workshop',
      'Zielgruppe: Coaches, Affiliates, Online-Selbstständige im DACH-Raum',
      'Wiederkehrende Provision statt Einmalzahlung',
    ],
  ],
  [
    'key'    => 'glulando',
    'name'   => 'Glulando',
    'claim'  => 'KI-Community als Software',
    'cover'  => '',
    'desc'   => 'White-Label-Plattform für eigene Communities: KI-Experten posten automatisch, Punkte- und Belohnungssystem, Kurse, Spaces und Mitgliederverwaltung &ndash; unter eigener Marke.',
    'price'  => '599 € einmalig',
    'model'  => 'Lifetime &middot; kein Abo',
    'rate'   => '45 %',
    'payout' => 'ca. 269,55 € pro Verkauf',
    'status' => 'live',
    'invite' => '',
    'redir'  => 'https://www.digistore24.com/redir/685858/AFFILIATE/CAMPAIGNKEY',
    'target' => 'Verkaufsseite Glulando',
    'promo'  => '#material-glulando',
    'points' => [
      'Hoher Warenkorb bei einmaliger Zahlung',
      'Zielgruppe: Coaches, Marketer, Betreiber bestehender Gruppen',
      'Demo-Community zum Ansehen vorhanden',
    ],
  ],
  [
    'key'    => 'leadbusiness',
    'name'   => 'LeadBusiness',
    'claim'  => 'Empfehlungs-Marketing automatisiert',
    'cover'  => '',
    'desc'   => 'Das dritte Produkt der Reihe. Preis und Starttermin werden hier veröffentlicht, sobald der Verkauf beginnt.',
    'price'  => 'in Kürze',
    'model'  => 'Start folgt',
    'rate'   => '45 %',
    'payout' => 'Provisionssatz steht fest, Preis folgt zum Start',
    'status' => 'soon',
    'invite' => '',
    'redir'  => '',
    'target' => '',
    'promo'  => '',
    'points' => [
      'Vormerken lassen und beim Start als Erster bewerben',
      'Gleiche Zielgruppe wie OptinPilot und Glulando',
    ],
  ],
];

// Nur Produkte mit hinterlegter Promolink-Vorlage gehen in den Generator.
$PROMO = [];
foreach ($PRODUCTS as $p) {
  if (!empty($p['redir'])) {
    $PROMO[] = ['name' => $p['name'], 'tpl' => $p['redir'], 'target' => $p['target']];
  }
}

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Partnerprogramm – Software von Glulando bewerben | 45 % Provision</title>
<meta name="description" content="Partnerprogramm von Glulando: OptinPilot, Glulando KI-Community und LeadBusiness als Affiliate bewerben. 45 % Provision, Abrechnung über Digistore24, Werbematerial inklusive.">
<meta name="theme-color" content="#070b12">
<meta property="og:title" content="Partnerprogramm – Software von Glulando bewerben">
<meta property="og:description" content="Drei Software-Produkte für den DACH-Markt, 45 % Provision. Abrechnung über Digistore24, Werbematerial inklusive.">
<meta property="og:type" content="website">
<meta property="og:url" content="https://glulando.de/partnerprogramm/">
<link rel="canonical" href="https://glulando.de/partnerprogramm/">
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
h1{font-size:clamp(26px,6vw,42px);font-weight:800}
h2{font-size:clamp(22px,5vw,32px);font-weight:800}
h3{font-size:19px;font-weight:700}
p{margin:0 0 14px;color:var(--mut)}
.lead{font-size:clamp(16px,4vw,19px);color:#c3cede}
.hl{color:var(--acc)}.hlw{color:var(--warn)}
.top{position:sticky;top:0;z-index:40;background:rgba(7,11,18,.85);backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
.top .wrap{display:flex;align-items:center;justify-content:space-between;height:60px}
.brand{font-weight:800;font-size:17px;letter-spacing:-.02em;text-decoration:none;color:var(--tx)}
.brand span{color:var(--acc)}
.tag{font-size:12px;color:var(--mut);display:none}
@media(min-width:640px){.tag{display:block}}
.hero{position:relative;padding:38px 0 8px}
.hero::after{content:"";position:absolute;inset:-120px 0 auto;height:440px;background:radial-gradient(55% 55% at 30% 0,rgba(34,197,94,.16),transparent 70%),radial-gradient(45% 50% at 78% 6%,rgba(245,158,11,.13),transparent 72%);pointer-events:none;z-index:-1}
.badge{display:inline-flex;align-items:center;gap:8px;background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.35);color:#fbd38d;font-size:13px;font-weight:600;padding:7px 14px;border-radius:999px;margin-bottom:16px}
.dot{width:8px;height:8px;border-radius:50%;background:var(--warn)}
.hgrid{display:grid;gap:26px;align-items:start}
@media(min-width:900px){.hgrid{grid-template-columns:1.05fr 1fr;gap:40px}}
.video{position:relative;aspect-ratio:16/9;border-radius:var(--r);border:1px solid var(--line);background:linear-gradient(160deg,#141d31,#0b1120);overflow:hidden}
.video iframe{position:absolute;inset:0;width:100%;height:100%;border:0;display:block}
.vph{position:absolute;inset:0;display:grid;place-items:center;text-align:center;color:var(--mut);font-size:14px;padding:20px}
.ticks{list-style:none;margin:18px 0 0;padding:0;display:grid;gap:10px}
.ticks li{position:relative;padding-left:30px;color:#c3cede;font-size:15px}
.ticks li::before{content:"✓";position:absolute;left:0;top:-1px;width:20px;height:20px;border-radius:50%;background:rgba(34,197,94,.15);color:var(--acc);font-size:12px;display:grid;place-items:center;font-weight:700}
.prods{display:grid;gap:18px;margin-top:26px}
@media(min-width:860px){.prods{grid-template-columns:repeat(3,1fr)}}
.prod{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:22px;display:flex;flex-direction:column}
.prod.soon{opacity:.72}
.pcover{height:150px;border-radius:12px;border:1px solid var(--line);background:linear-gradient(160deg,#162034,#0b1120);display:grid;place-items:center;overflow:hidden;margin-bottom:16px}
.pcover img{max-height:126px;width:auto;object-fit:contain}
.pcover .ini{font-size:44px;font-weight:800;letter-spacing:-.03em;background:linear-gradient(140deg,var(--acc),var(--warn));-webkit-background-clip:text;background-clip:text;color:transparent}
.pill{display:inline-block;font-size:11px;font-weight:700;letter-spacing:.08em;padding:4px 10px;border-radius:999px;margin-bottom:12px}
.pill.live{background:rgba(34,197,94,.14);color:#7ff0a8;border:1px solid rgba(34,197,94,.3)}
.pill.soon{background:rgba(154,168,192,.12);color:var(--mut);border:1px solid var(--line)}
.prod h3{margin-bottom:2px}
.claim{font-size:13px;color:var(--warn);font-weight:600;margin-bottom:12px}
.prod p{font-size:14.5px}
.prov{background:rgba(34,197,94,.07);border:1px solid rgba(34,197,94,.26);border-radius:12px;padding:14px;margin:14px 0}
.prov .r{font-size:26px;font-weight:800;color:var(--acc);line-height:1.1}
.prov .m{font-size:13px;color:#c3cede;margin-top:4px}
.prov .p{font-size:12.5px;color:var(--mut);margin-top:8px;border-top:1px solid rgba(34,197,94,.18);padding-top:8px}
.plist{list-style:none;margin:0 0 18px;padding:0;display:grid;gap:8px}
.plist li{position:relative;padding-left:18px;font-size:13.5px;color:#c3cede;line-height:1.5}
.plist li::before{content:"–";position:absolute;left:2px;color:var(--acc);font-weight:800}
.acts{margin-top:auto;display:grid;gap:9px}
.btn{display:block;text-align:center;background:var(--acc);color:#06210f;font-weight:800;font-size:15px;padding:14px 18px;border-radius:12px;text-decoration:none;min-height:50px;border:0;cursor:pointer;font-family:inherit}
.btn:hover{filter:brightness(1.08)}
.btn.ghost{background:transparent;border:1px solid var(--line);color:var(--tx);font-weight:600}
.btn.ghost:hover{border-color:var(--acc);filter:none}
.btn.off{background:#1a2438;color:#6f7c93;pointer-events:none}
.cards{display:grid;gap:16px;margin-top:24px}
@media(min-width:760px){.cards{grid-template-columns:repeat(3,1fr)}}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:20px}
.card .n{font-size:12px;font-weight:700;color:var(--warn);letter-spacing:.08em;margin-bottom:8px}
.card p{margin:0;font-size:14.5px}
.trust{background:var(--bg2);border-top:1px solid var(--line);border-bottom:1px solid var(--line)}
details{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px 18px;margin-bottom:10px}
summary{cursor:pointer;font-weight:600;list-style:none;font-size:15px}
summary::-webkit-details-marker{display:none}
summary::after{content:"+";float:right;color:var(--warn);font-weight:700}
details[open] summary::after{content:"–"}
details p{margin:12px 0 0;font-size:14.5px}
.mat{display:grid;gap:8px;margin-top:12px}
.mat a{font-size:14px;color:var(--acc2);text-decoration:none;padding:9px 12px;border:1px solid var(--line);border-radius:9px;display:block}
.mat a:hover{border-color:var(--acc2)}
.note{border-left:3px solid var(--warn);padding:4px 0 4px 16px;color:#c3cede}
/* Promolink-Generator (gl- Prefix, keine generischen Namen) */
.gl-gen{display:grid;gap:14px;margin-top:20px}
@media(min-width:620px){.gl-gen{grid-template-columns:1fr 1fr}}
.gl-gen label{display:block;font-size:13px;font-weight:600;color:#c3cede;margin-bottom:6px}
.gl-gen input{width:100%;background:#0b1220;border:1px solid var(--line);border-radius:11px;color:var(--tx);font-size:16px;font-family:inherit;padding:13px 14px;min-height:50px}
.gl-gen input:focus{outline:none;border-color:var(--acc)}
.gl-hint{font-size:12.5px;color:#7d8aa1;margin:12px 0 0}
.gl-out{display:grid;gap:14px;margin-top:22px}
.gl-lrow{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px}
.gl-lrow .h{font-size:15px;font-weight:700;margin-bottom:2px}
.gl-lrow .t{font-size:12.5px;color:var(--mut);margin-bottom:10px}
.gl-lrow .f{display:grid;gap:9px}
@media(min-width:620px){.gl-lrow .f{grid-template-columns:1fr auto;align-items:center}}
.gl-lrow input{width:100%;background:#0b1220;border:1px solid var(--line);border-radius:10px;color:var(--acc2);font-size:13.5px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;padding:12px 13px;min-height:48px}
.gl-lrow .cp{background:var(--acc);color:#06210f;font-weight:800;font-size:14px;border:0;border-radius:10px;padding:12px 18px;min-height:48px;cursor:pointer;font-family:inherit;white-space:nowrap}
.gl-lrow .cp:hover{filter:brightness(1.08)}
.gl-lrow .cp.ok{background:var(--acc2)}
footer{border-top:1px solid var(--line);padding:26px 0 40px;text-align:center;font-size:13px;color:#7d8aa1}
.flinks{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 18px}
.flinks a{color:#9aa8c0;text-decoration:none;padding:6px 0;display:inline-block;min-height:32px}
.flinks a:hover{color:var(--warn)}
.disc{max-width:720px;margin:14px auto 0;font-size:12px;line-height:1.6;color:#6f7c93}
</style>
</head>
<body>

<header class="top">
  <div class="wrap">
    <a class="brand" href="/">Glu<span>lando</span></a>
    <div class="tag">Partnerprogramm</div>
  </div>
</header>

<section class="hero">
  <div class="wrap hgrid">
    <div>
      <div class="badge"><span class="dot"></span> Partnerprogramm &middot; Abrechnung über Digistore24</div>
      <h1>Drei Software-Produkte <span class="hlw">bewerben</span> &ndash; <span class="hl">45 % Provision</span></h1>
      <p class="lead">Eigene Software für den deutschsprachigen Markt: Lead-Generierung, KI-Communities und Empfehlungs-Marketing. Werbematerial, Landingpages und Funnel sind fertig &ndash; beworben wird nur der Link.</p>
      <ul class="ticks">
        <li>45 % auf jedes Produkt &ndash; bei OptinPilot auch auf jede Jahresverlängerung</li>
        <li>Abrechnung, Rechnungsstellung und Auszahlung laufen komplett über Digistore24</li>
        <li>Fertige Funnel: kostenloser Workshop für kalten Traffic, Community für den Verkauf</li>
        <li>Zuordnung bleibt bestehen, auch wenn zwischen Klick und Kauf Tage liegen</li>
      </ul>
    </div>
    <div>
      <div class="video">
        <?php if ($VIDEO_ID !== ''): ?>
        <iframe src="https://iframe.mediadelivery.net/embed/646432/<?= e($VIDEO_ID) ?>?autoplay=false&amp;preload=true&amp;responsive=true"
          title="Partnerprogramm im Überblick" loading="lazy"
          allow="accelerometer;gyroscope;autoplay;encrypted-media;picture-in-picture;" allowfullscreen></iframe>
        <?php else: ?>
        <div class="vph">Video folgt in Kürze.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<section id="produkte">
  <div class="wrap">
    <h2>Die Produkte</h2>
    <p class="lead" style="max-width:680px">Jedes Produkt hat eine eigene Verkaufsstrecke und eigenes Werbematerial. Bewerben lässt sich einzeln oder alles zusammen.</p>
    <div class="prods">
      <?php foreach ($PRODUCTS as $p): ?>
      <div class="prod<?= $p['status'] === 'soon' ? ' soon' : '' ?>">
        <div class="pcover">
          <?php if ($p['cover'] !== ''): ?>
            <img src="<?= e($p['cover']) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
          <?php else: ?>
            <span class="ini"><?= e(mb_substr($p['name'], 0, 1)) ?></span>
          <?php endif; ?>
        </div>
        <span class="pill <?= e($p['status']) ?>"><?= $p['status'] === 'live' ? 'VERFÜGBAR' : 'IN KÜRZE' ?></span>
        <h3><?= e($p['name']) ?></h3>
        <div class="claim"><?= e($p['claim']) ?></div>
        <p><?= $p['desc'] ?></p>
        <div class="prov">
          <div class="r"><?= e($p['rate']) ?></div>
          <div class="m"><?= e($p['price']) ?> &middot; <?= $p['model'] ?></div>
          <div class="p"><?= $p['payout'] ?></div>
        </div>
        <ul class="plist">
          <?php foreach ($p['points'] as $pt): ?><li><?= e($pt) ?></li><?php endforeach; ?>
        </ul>
        <div class="acts">
          <?php if ($p['status'] !== 'live'): ?>
            <span class="btn off">Start folgt</span>
            <a class="btn ghost" href="#kontakt">Vormerken lassen</a>
          <?php elseif ($p['invite'] !== ''): ?>
            <a class="btn" href="<?= e($p['invite']) ?>" target="_blank" rel="noopener">Partner werden</a>
            <a class="btn ghost" href="#promolink">Promolink erstellen</a>
          <?php else: ?>
            <a class="btn" href="#kontakt">Partnerzugang anfragen</a>
            <a class="btn ghost" href="#promolink">Promolink erstellen</a>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="trust">
  <div class="wrap">
    <h2>So läuft es ab</h2>
    <div class="cards">
      <div class="card">
        <div class="n">SCHRITT 01</div>
        <h3>Partner werden</h3>
        <p>Der Button führt auf die Digistore24-Anmeldung. Wer dort noch kein Konto hat, legt es kostenlos an; die Partnerschaft wird beim Abschluss automatisch freigeschaltet.</p>
      </div>
      <div class="card">
        <div class="n">SCHRITT 02</div>
        <h3>Promolink erstellen</h3>
        <p>Digistore24-ID unten eintragen &ndash; der fertige Promolink erscheint sofort und lässt sich kopieren. Banner, E-Mail-Vorlagen und Textbausteine liegen ebenfalls auf dieser Seite.</p>
      </div>
      <div class="card">
        <div class="n">SCHRITT 03</div>
        <h3>Bewerben und abrechnen</h3>
        <p>Der Link führt auf eine fertige Anmeldeseite. Verkauf, Rechnung, Widerruf und Auszahlung wickelt Digistore24 ab &ndash; ohne eigenen Aufwand.</p>
      </div>
    </div>
    <p class="note" style="margin-top:24px">Wichtig zur Zuordnung: Der Promolink muss vollständig genutzt werden. Er führt über Digistore24 auf die Anmeldeseite und setzt dabei die Zuordnung. Wird die Zieladresse direkt kopiert, entfällt die Provision.</p>
  </div>
</section>

<section id="promolink">
  <div class="wrap" style="max-width:780px">
    <h2>Promolink erstellen</h2>
    <p>Digistore24-ID eintragen &ndash; die Links erscheinen sofort. Der Kampagnen-Schlüssel ist freiwillig und dient der eigenen Auswertung (z.&nbsp;B. <em>newsletter</em> oder <em>instagram</em>), um später zu sehen, welcher Kanal die Verkäufe gebracht hat.</p>

    <div class="gl-gen">
      <div>
        <label for="glDsid">Digistore24-ID</label>
        <input id="glDsid" type="text" inputmode="numeric" autocomplete="off" spellcheck="false" placeholder="z. B. 123456">
      </div>
      <div>
        <label for="glCamp">Kampagnen-Schlüssel (optional)</label>
        <input id="glCamp" type="text" autocomplete="off" spellcheck="false" placeholder="z. B. newsletter">
      </div>
    </div>
    <p class="gl-hint" id="glHint">Die ID steht im Digistore24-Konto unter „Konto“ &rarr; „Einstellungen“ und besteht nur aus Ziffern.</p>

    <div class="gl-out" id="glOut" hidden></div>

    <p class="note" style="margin-top:20px">Die Zuordnung entsteht erst durch den Aufruf dieses Links. Wird stattdessen die Zieladresse direkt verlinkt, wird der Verkauf keinem Partner zugeschrieben.</p>
  </div>
</section>

<section id="material" style="padding-top:0">
  <div class="wrap" style="max-width:780px">
    <h2>Werbematerial</h2>
    <p>Alle Materialien sind fertig gestaltet und dürfen unverändert eingesetzt werden. Eigene Aussagen zu Ergebnissen oder Einkommen sind nicht zulässig.</p>

    <details id="material-optinpilot">
      <summary>OptinPilot &ndash; Banner, Mails, Textbausteine</summary>
      <div class="mat">
        <a href="/optinpilot/" target="_blank" rel="noopener">Anmeldeseite ansehen (kostenloser Workshop)</a>
        <a href="#kontakt">Banner-Set anfordern</a>
        <a href="#kontakt">E-Mail-Vorlagen anfordern</a>
      </div>
    </details>

    <details id="material-glulando">
      <summary>Glulando &ndash; Banner, Mails, Textbausteine</summary>
      <div class="mat">
        <a href="/plattform" target="_blank" rel="noopener">Verkaufsseite ansehen</a>
        <a href="#kontakt">Banner-Set anfordern</a>
        <a href="#kontakt">E-Mail-Vorlagen anfordern</a>
      </div>
    </details>

    <details id="material-leadbusiness">
      <summary>LeadBusiness &ndash; folgt zum Start</summary>
      <div class="mat">
        <a href="#kontakt">Zur Vormerkung</a>
      </div>
    </details>
  </div>
</section>

<section style="padding-top:0">
  <div class="wrap" style="max-width:780px">
    <h2>Häufige Fragen</h2>
    <details><summary>Wie hoch ist die Provision genau?</summary><p>45 % auf den Nettoverkaufspreis, bei allen drei Produkten. Bei OptinPilot wird die Provision bei jeder Jahresverlängerung erneut fällig, solange die Lizenz bestehen bleibt. Maßgeblich sind immer die im Digistore24-Konto hinterlegten Konditionen.</p></details>
    <details><summary>Ich habe noch kein Digistore24-Konto.</summary><p>Kein Problem: Der Button „Partner werden" führt auf die Digistore24-Registrierung. Das Konto ist kostenlos, und die Partnerschaft für die verknüpften Produkte wird beim Abschluss automatisch genehmigt.</p></details>
    <details><summary>Wo finde ich meinen Promolink?</summary><p>Direkt hier auf der Seite im Abschnitt „Promolink erstellen": Digistore24-ID eintragen, Link kopieren. Derselbe Link steht auch im Digistore24-Konto unter „Konto" &rarr; „Partnerschaften" beim jeweiligen Produkt.</p></details>
    <details><summary>Wofür ist der Kampagnen-Schlüssel?</summary><p>Er ist freiwillig und wird nur an Digistore24 mitgegeben, damit sich später auswerten lässt, über welchen Kanal ein Verkauf zustande kam. Erlaubt sind Buchstaben, Ziffern, Bindestrich und Unterstrich. Ohne Eintrag funktioniert der Link genauso.</p></details>
    <details><summary>Wann und wie wird ausgezahlt?</summary><p>Auszahlung, Widerrufsfristen und Zahlungsintervalle richten sich nach den Bedingungen von Digistore24. Die Abrechnung erfolgt dort automatisch, ohne Rechnungsstellung an uns.</p></details>
    <details><summary>Der Kauf passiert erst Tage nach dem Klick. Bekomme ich die Provision trotzdem?</summary><p>Ja. Der Interessent meldet sich zuerst zum kostenlosen Workshop an und erhält das Angebot später in der Community. Die Zuordnung wird beim ersten Klick gesetzt und beim Kauf-Link zusätzlich mitgegeben, damit sie auch bei Gerätewechsel bestehen bleibt.</p></details>
    <details><summary>Darf ich mit Zahlen oder Einkommensbeispielen werben?</summary><p>Nein. Aussagen zu Verdienst, Ergebnissen oder Erfolgen sind nicht erlaubt &ndash; weder in Anzeigen noch in E-Mails. Bitte ausschließlich beschreiben, was die Software tut. Bei Verstößen wird die Partnerschaft beendet.</p></details>
    <details><summary>Darf ich bezahlte Anzeigen schalten?</summary><p>Anzeigen auf eigene Kosten sind erlaubt, Markenbegriffe und Domainnamen dürfen dabei aber nicht als Keyword gebucht werden. Cold Mailing ist nicht zulässig.</p></details>
    <details id="kontakt"><summary>Wie erreiche ich euch?</summary><p>Per E-Mail an <a href="mailto:support@glulando.de">support@glulando.de</a> &ndash; mit Digistore24-ID und dem Produkt, um das es geht.</p></details>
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
    <p class="disc">Hinweis: Die genannten Provisionssätze sind unverbindliche Angaben zum Stand dieser Seite. Verbindlich sind ausschließlich die im Digistore24-Konto hinterlegten Konditionen. Es werden keine Einnahmen, Ergebnisse oder Erfolge zugesichert.</p>
    <p style="margin-top:12px">&copy; <?= date('Y') ?> Glulando</p>
  </div>
</footer>

<script>
(function(){
  var PROD = <?= json_encode($PROMO, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var idIn = document.getElementById('glDsid');
  var cpIn = document.getElementById('glCamp');
  var out  = document.getElementById('glOut');
  var hint = document.getElementById('glHint');
  if (!idIn || !cpIn || !out || !PROD.length) return;

  var rows = [];

  // Zeilen einmalig aufbauen (kein innerHTML-Neuaufbau bei jedem Tastendruck)
  PROD.forEach(function(p){
    var box = document.createElement('div');
    box.className = 'gl-lrow';

    var h = document.createElement('div');
    h.className = 'h'; h.textContent = p.name;

    var t = document.createElement('div');
    t.className = 't'; t.textContent = 'Ziel: ' + (p.target || 'Verkaufsseite');

    var f = document.createElement('div');
    f.className = 'f';

    var inp = document.createElement('input');
    inp.type = 'text'; inp.readOnly = true; inp.setAttribute('aria-label', 'Promolink ' + p.name);

    var btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'cp'; btn.textContent = 'Kopieren';
    btn.addEventListener('click', function(){ copy(inp, btn); });

    f.appendChild(inp); f.appendChild(btn);
    box.appendChild(h); box.appendChild(t); box.appendChild(f);
    out.appendChild(box);

    rows.push({ tpl: p.tpl, inp: inp, btn: btn });
  });

  function copy(inp, btn){
    var done = function(){
      var old = btn.textContent;
      btn.textContent = 'Kopiert'; btn.classList.add('ok');
      setTimeout(function(){ btn.textContent = old; btn.classList.remove('ok'); }, 1600);
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(inp.value).then(done, function(){ legacy(inp, done); });
    } else {
      legacy(inp, done);
    }
  }

  function legacy(inp, done){
    try {
      inp.readOnly = false;
      inp.select(); inp.setSelectionRange(0, 99999);
      document.execCommand('copy');
      inp.readOnly = true;
      window.getSelection().removeAllRanges();
      done();
    } catch (e) { inp.readOnly = true; }
  }

  function render(){
    var id = (idIn.value || '').replace(/[^0-9]/g, '');
    var cp = (cpIn.value || '').replace(/[^a-zA-Z0-9_-]/g, '');
    if (idIn.value !== id) idIn.value = id;
    if (cpIn.value !== cp) cpIn.value = cp;

    try {
      localStorage.setItem('gl_pp_dsid', id);
      localStorage.setItem('gl_pp_camp', cp);
    } catch (e) {}

    if (id.length < 3) {
      out.hidden = true;
      hint.textContent = 'Die ID steht im Digistore24-Konto unter „Konto“ → „Einstellungen“ und besteht nur aus Ziffern.';
      return;
    }

    rows.forEach(function(r){
      r.inp.value = r.tpl.replace('AFFILIATE', id).replace('CAMPAIGNKEY', cp);
    });
    out.hidden = false;
    hint.textContent = cp
      ? 'Fertig. Kampagne „' + cp + '“ ist im Link hinterlegt.'
      : 'Fertig. Ohne Kampagnen-Schlüssel endet der Link auf „/“ – das ist korrekt.';
  }

  try {
    idIn.value = localStorage.getItem('gl_pp_dsid') || '';
    cpIn.value = localStorage.getItem('gl_pp_camp') || '';
  } catch (e) {}

  idIn.addEventListener('input', render);
  cpIn.addEventListener('input', render);
  render();
})();
</script>

</body>
</html>
