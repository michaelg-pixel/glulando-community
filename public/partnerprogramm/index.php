<?php
// /partnerprogramm – öffentliche Affiliate-Seite für alle Software-Produkte.
// Statisch, kein Framework (gleiches Muster wie /optinpilot).
//
// 27.08.2026 (11): Preis 699 EUR netto/Jahr (Provision 314,55 EUR pro Lizenzjahr).
//   Provisionsrechner (Slider, reines JS), zweiter CTA-Block vor Footer,
//   FAQPage-JSON-LD, Zuordnung als ID-basiert statt cookie-basiert formuliert.
// 27.08.2026 (10): Alle Produkte als JAHRESLIZENZ + Ratenzahlung.
// 19.08.2026 (9): Glulando auf status 'soon' gesetzt.
// 13.08.2026 (7): Bunny-Video eingebunden.
// 13.08.2026 (6): EIN Sammel-Signup-Link ($DS24_SIGNUP).
// 13.08.2026 (4): Anmeldung ergänzt (POST /api/v1/affiliate/preregister).
//
// PFLEGE: Preis/Provision zentral in $PRICE_NET / $RATE_PCT (auch der Rechner
// zieht daraus). Produkte im $PRODUCTS-Array. status: 'live' | 'soon'
header('Content-Type: text/html; charset=utf-8');

$VIDEO_ID  = '76a752d2-e422-4c87-b04a-5a194155a7e8';  // Bunny Library 646432
$PRICE_NET = 699.0;   // Nettopreis pro Lizenzjahr
$RATE_PCT  = 45;      // Provisionssatz in Prozent
$PER_SALE  = $PRICE_NET * $RATE_PCT / 100;            // 314,55

function money(float $v): string { return number_format($v, 2, ',', '.'); }
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// Sammel-Bewerbung: ein Digistore24-Formular für alle Produkte des Kontos.
$DS24_SIGNUP = 'https://www.digistore24.com/signup/579146,451108,522562,564003,576933,537777,540636,518670,575455,578298,519182,563914,564185,548342,706402,520874,526994,527006,525882,526450,519968,513032,579083,525883,575288,541456,541901,520430,528089,527271,713768,713813,713806,713802,713811,688674,527269,713799,528090,515452,517944,613762,613807,612883,613231,613159,612661,521035,515994,516174,685858,690166,690169,710144,702273,702312,700807,521717,522889,522890,518721,518842,519382,535676,528000,720612,516873,536004,564670,605796,605768,609558,609559,609561,516872,516408,517947,516432,613818,514949,522559,514886,518167,443108/';

$PRODUCTS = [
  [
    'key'    => 'optinpilot',
    'name'   => 'OptinPilot',
    'claim'  => 'Listenaufbau ohne eigenes Freebie',
    'cover'  => 'https://nebenbei-geld-verdienen.michael-gluska.de/wp-content/uploads/2026/08/Gemini_Generated_Image_8t6ae78t6ae78t6a-removebg-preview.png',
    'desc'   => 'Software für Lead-Generierung: fertige Freebies, Anmeldeseite ohne eigene Domain, automatische Auslieferung und ein Empfehlungssystem für die eingetragenen Kontakte.',
    'price'  => money($PRICE_NET) . ' € netto / Jahr',
    'model'  => 'Jahreslizenz &middot; Raten möglich',
    'rate'   => $RATE_PCT . ' %',
    'payout' => money($PER_SALE) . ' € pro Lizenzjahr &ndash; auch bei jeder Verlängerung',
    'status' => 'live',
    'promo'  => '#material-optinpilot',
    'points' => [
      'Jahreslizenz: Verlängert der Kunde, entsteht erneut Provision',
      'Kunde kann in Raten zahlen – Provision anteilig je bezahlter Rate',
      'Kalter Traffic läuft über einen kostenlosen 60-Minuten-Workshop',
      'Zielgruppe: Coaches, Affiliates, Online-Selbstständige im DACH-Raum',
    ],
  ],
  [
    'key'    => 'glulando',
    'name'   => 'Glulando',
    'claim'  => 'KI-Community als Software',
    'cover'  => '',
    'desc'   => 'White-Label-Plattform für eigene Communities: KI-Experten posten automatisch, Punkte- und Belohnungssystem, Kurse, Spaces und Mitgliederverwaltung &ndash; unter eigener Marke. Für Partner aktuell noch nicht freigegeben.',
    'price'  => 'in Kürze',
    'model'  => 'Jahreslizenz &middot; Start folgt',
    'rate'   => $RATE_PCT . ' %',
    'payout' => 'Provisionssatz steht fest, Freigabe folgt',
    'status' => 'soon',
    'promo'  => '',
    'points' => [
      'Vormerken lassen und beim Start als Erster bewerben',
      'Jahreslizenz – Provision auch bei jeder Verlängerung',
      'Zielgruppe: Coaches, Marketer, Betreiber bestehender Gruppen',
    ],
  ],
  [
    'key'    => 'leadbusiness',
    'name'   => 'LeadBusiness',
    'claim'  => 'Empfehlungs-Marketing automatisiert',
    'cover'  => '',
    'desc'   => 'Das dritte Produkt der Reihe. Preis und Starttermin werden hier veröffentlicht, sobald der Verkauf beginnt.',
    'price'  => 'in Kürze',
    'model'  => 'Jahreslizenz &middot; Start folgt',
    'rate'   => $RATE_PCT . ' %',
    'payout' => 'Provisionssatz steht fest, Preis folgt zum Start',
    'status' => 'soon',
    'promo'  => '',
    'points' => [
      'Vormerken lassen und beim Start als Erster bewerben',
      'Jahreslizenz – Provision auch bei jeder Verlängerung',
      'Gleiche Zielgruppe wie OptinPilot und Glulando',
    ],
  ],
];
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Partnerprogramm – Jahreslizenzen bewerben | 45 % Provision, auch bei Verlängerung</title>
<meta name="description" content="Partnerprogramm von Glulando: Software als Jahreslizenz bewerben. 45 % Provision – auch bei jeder Verlängerung. Ratenzahlung möglich, Zuordnung über feste Partner-ID, Abrechnung über Digistore24.">
<meta name="theme-color" content="#070b12">
<meta property="og:title" content="Partnerprogramm – Jahreslizenzen bewerben, 45 % Provision">
<meta property="og:description" content="Software als Jahreslizenz bewerben. 45 % Provision, auch bei Verlängerung. Zuordnung über feste Partner-ID statt Cookie.">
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
.btn{display:block;text-align:center;background:var(--acc);color:#06210f;font-weight:800;font-size:15px;padding:14px 18px;border-radius:12px;text-decoration:none;min-height:50px;border:0;width:100%;cursor:pointer;font-family:inherit}
.btn:hover{filter:brightness(1.08)}
.btn.ghost{background:transparent;border:1px solid var(--line);color:var(--tx);font-weight:600}
.btn.ghost:hover{border-color:var(--acc);filter:none}
.btn.off{background:#1a2438;color:#6f7c93;pointer-events:none}
.btn[disabled]{opacity:.55;pointer-events:none}
.kond{display:grid;gap:12px;margin-top:22px}
@media(min-width:760px){.kond{grid-template-columns:repeat(3,1fr)}}
.ki{background:var(--bg2);border:1px solid var(--line);border-left:3px solid var(--acc);border-radius:12px;padding:15px 16px}
.ki b{display:block;font-size:14.5px;color:var(--tx);margin-bottom:4px}
.ki span{font-size:13.5px;color:var(--mut);line-height:1.55}
/* Provisionsrechner */
.calc{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:22px 20px;max-width:720px;margin:0 auto}
.crow{margin-bottom:20px}
.crow .cl{display:flex;justify-content:space-between;align-items:baseline;font-size:13.5px;font-weight:700;color:var(--mut);letter-spacing:.03em;margin-bottom:9px}
.crow .cl b{font-size:17px;color:var(--warn);font-weight:800}
input[type=range]{-webkit-appearance:none;appearance:none;width:100%;height:6px;border-radius:99px;background:var(--line);outline:none;margin:0;padding:0}
input[type=range]::-webkit-slider-thumb{-webkit-appearance:none;appearance:none;width:26px;height:26px;border-radius:50%;background:var(--acc);border:3px solid var(--bg);cursor:pointer}
input[type=range]::-moz-range-thumb{width:22px;height:22px;border-radius:50%;background:var(--acc);border:3px solid var(--bg);cursor:pointer}
.cout{display:grid;gap:10px;margin-top:22px}
@media(min-width:560px){.cout{grid-template-columns:1fr 1fr}}
.cbox{background:var(--bg);border:1px solid var(--line);border-radius:12px;padding:14px 16px}
.cbox.big{border-color:rgba(34,197,94,.42);background:rgba(34,197,94,.07)}
.cbox .k{font-size:12px;font-weight:700;letter-spacing:.07em;color:var(--mut);text-transform:uppercase}
.cbox .v{font-size:clamp(21px,5.5vw,27px);font-weight:800;color:var(--tx);line-height:1.15;margin-top:5px}
.cbox.big .v{color:var(--acc)}
.cbox .s{font-size:12.5px;color:var(--mut);margin-top:3px}
.chint{font-size:12.5px;color:#6f7c93;margin:16px 0 0;line-height:1.6}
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
/* Anmeldung */
.signup{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:24px 20px;max-width:560px;margin:0 auto}
.fld{margin-bottom:14px}
.fld label{display:block;font-size:12.5px;font-weight:700;color:var(--mut);letter-spacing:.04em;text-transform:uppercase;margin-bottom:6px}
.fld label em{font-style:normal;color:#6f7c93;text-transform:none;letter-spacing:0;font-weight:500;margin-left:6px}
.fld input[type=text],.fld input[type=email]{width:100%;padding:13px 14px;background:var(--bg);border:1px solid var(--line);border-radius:10px;color:var(--tx);font-size:16px;outline:none;font-family:inherit}
.fld input:focus{border-color:var(--acc)}
.fld input::placeholder{color:#5a6a86}
.chk{display:flex;gap:10px;align-items:flex-start;margin:16px 0 18px}
.chk input{width:20px;height:20px;margin:2px 0 0;flex-shrink:0;accent-color:var(--acc)}
.chk label{font-size:13px;color:#c3cede;line-height:1.55}
.msg{border-radius:10px;padding:11px 14px;font-size:14px;margin-bottom:14px;display:none}
.msg.show{display:block}
.msg.err{background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.4);color:#fca5a5}
.done{display:none}
.done.show{display:block}
.linkbox{background:var(--bg);border:1px solid rgba(34,197,94,.4);border-radius:10px;padding:13px 14px;display:flex;gap:10px;align-items:center;margin-bottom:10px}
.linkbox code{flex:1;font-size:13px;color:var(--acc);word-break:break-all;line-height:1.5}
.cpy{background:var(--acc);color:#06210f;border:0;border-radius:8px;padding:9px 13px;font-size:13px;font-weight:800;cursor:pointer;flex-shrink:0;font-family:inherit}
.cpy.ok{background:#1f5e3a;color:#fff}
.ds24box{margin-top:14px}
.ds24box a{display:block;padding:15px 16px;border:1px solid rgba(245,158,11,.4);background:rgba(245,158,11,.08);border-radius:12px;text-decoration:none;font-size:15px;color:var(--tx);font-weight:700;text-align:center;min-height:50px}
.ds24box a:hover{border-color:var(--warn)}
.ds24box a span{display:block;font-size:12.5px;color:var(--mut);font-weight:400;margin-top:4px}
/* Abschluss-CTA */
.endcta{background:linear-gradient(160deg,#132437,#0b1120);border:1px solid rgba(34,197,94,.32);border-radius:var(--r);padding:30px 22px;text-align:center;max-width:720px;margin:0 auto}
.endcta h2{margin-bottom:10px}
.endcta p{max-width:520px;margin:0 auto 20px}
.endcta .btn{max-width:340px;margin:0 auto}
.endcta .sub{font-size:12.5px;color:#6f7c93;margin:14px 0 0}
footer{border-top:1px solid var(--line);padding:26px 0 40px;text-align:center;font-size:13px;color:#7d8aa1}
.flinks{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 18px}
.flinks a{color:#9aa8c0;text-decoration:none}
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
      <div class="badge"><span class="dot"></span> Jahreslizenzen &middot; Abrechnung über Digistore24</div>
      <h1>Software bewerben &ndash; <span class="hl"><?= $RATE_PCT ?> % Provision</span>, auch bei Verlängerung</h1>
      <p class="lead">Eigene Software für den deutschsprachigen Markt. Jedes Produkt wird als <span class="hlw">Jahreslizenz</span> verkauft &ndash; verlängert der Kunde, entsteht erneut Provision. Werbematerial, Landingpages und Funnel sind fertig, beworben wird nur der Link.</p>
      <ul class="ticks">
        <li><?= $RATE_PCT ?> % Provision auf den Nettopreis des Hauptprodukts</li>
        <li>Jahreslizenz: bei jeder Verlängerung fällt die Provision erneut an</li>
        <li>Kunden können in Raten zahlen &ndash; Provision anteilig je bezahlter Rate</li>
        <li>Zuordnung über eine feste Partner-ID am Kontakt &ndash; unabhängig von Cookies</li>
        <li>Abrechnung, Rechnungsstellung und Auszahlung laufen komplett über Digistore24</li>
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
    <p class="lead" style="max-width:680px">Alle Produkte laufen als Jahreslizenz mit jährlicher Verlängerung. Jedes hat eine eigene Verkaufsstrecke und eigenes Werbematerial. Bewerbbar ist derzeit OptinPilot &ndash; für die übrigen kann man sich vormerken lassen.</p>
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
        <span class="pill <?= e($p['status']) ?>"><?= $p['status'] === 'live' ? 'VERFÜGBAR' : 'NICHT VERFÜGBAR' ?></span>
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
          <?php if ($p['status'] === 'live'): ?>
            <a class="btn" href="#anmelden">Partner werden</a>
            <a class="btn ghost" href="<?= e($p['promo']) ?>">Werbematerial ansehen</a>
          <?php else: ?>
            <span class="btn off">Noch nicht verfügbar</span>
            <a class="btn ghost" href="#kontakt">Vormerken lassen</a>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="kond">
      <div class="ki"><b>Jahreslizenz statt Einmalkauf</b><span>Jedes Produkt ist eine 12-Monats-Lizenz und verlängert sich anschließend jährlich.</span></div>
      <div class="ki"><b>Provision bei Verlängerung</b><span>Bleibt der Kunde im Folgejahr, wird die Provision zum gleichen Satz erneut fällig.</span></div>
      <div class="ki"><b>Ratenzahlung möglich</b><span>Der Kunde kann in Raten zahlen. Die Provision wird dann anteilig je bezahlter Rate ausgezahlt.</span></div>
    </div>
  </div>
</section>

<section id="rechner" class="trust">
  <div class="wrap">
    <h2 style="text-align:center">Provisionsrechner</h2>
    <p class="lead" style="text-align:center;max-width:560px;margin:0 auto 24px">Rechenbeispiel auf Basis von <?= money($PRICE_NET) ?> € netto pro Lizenzjahr und <?= $RATE_PCT ?> % Provision.</p>

    <div class="calc">
      <div class="crow">
        <div class="cl"><span>Verkaufte Lizenzen pro Jahr</span><b id="ca-v">10</b></div>
        <input type="range" id="ca-sales" min="1" max="50" step="1" value="10" aria-label="Verkaufte Lizenzen pro Jahr">
      </div>
      <div class="crow">
        <div class="cl"><span>Kunde bleibt … Lizenzjahre</span><b id="ca-y">3</b></div>
        <input type="range" id="ca-years" min="1" max="5" step="1" value="3" aria-label="Anzahl Lizenzjahre">
      </div>

      <div class="cout">
        <div class="cbox">
          <div class="k">Pro Verkauf &amp; Jahr</div>
          <div class="v" id="ca-per">–</div>
          <div class="s"><?= $RATE_PCT ?> % von <?= money($PRICE_NET) ?> € netto</div>
        </div>
        <div class="cbox">
          <div class="k">Erstes Lizenzjahr</div>
          <div class="v" id="ca-y1">–</div>
          <div class="s">nur Neuverkäufe</div>
        </div>
        <div class="cbox big" style="grid-column:1/-1">
          <div class="k">Summe über die Laufzeit</div>
          <div class="v" id="ca-total">–</div>
          <div class="s" id="ca-sub">–</div>
        </div>
      </div>

      <p class="chint">Reines Rechenbeispiel ohne Zusicherung. Es wird angenommen, dass jede Lizenz die eingestellte Laufzeit über verlängert wird. Tatsächliche Verlängerungen, Stornos und Widerrufe sind nicht berücksichtigt. Bei Ratenzahlung verteilt sich derselbe Betrag auf die einzelnen Raten.</p>

      <a class="btn" href="#anmelden" style="margin-top:20px">Partner werden</a>
    </div>
  </div>
</section>

<section>
  <div class="wrap">
    <h2>So läuft es ab</h2>
    <div class="cards">
      <div class="card">
        <div class="n">SCHRITT 01</div>
        <h3>Hier anmelden</h3>
        <p>Name, E-Mail und Digistore24-ID eintragen. Deine Partner-ID wird gespeichert und du bekommst sofort deinen persönlichen Promolink &ndash; per Mail und direkt auf dieser Seite.</p>
      </div>
      <div class="card">
        <div class="n">SCHRITT 02</div>
        <h3>Bei Digistore24 bewerben</h3>
        <p>Für die Auszahlung braucht es zusätzlich die Freigabe im Digistore24-Konto. Nach der Anmeldung erscheint ein Link, über den sich die Produkte in einem Vorgang bewerben lassen. Die Freischaltung erfolgt manuell.</p>
      </div>
      <div class="card">
        <div class="n">SCHRITT 03</div>
        <h3>Bewerben und abrechnen</h3>
        <p>Der Link führt auf den kostenlosen Workshop. Verkauf, Raten, Verlängerung, Rechnung, Widerruf und Auszahlung wickelt Digistore24 ab &ndash; ohne eigenen Aufwand.</p>
      </div>
    </div>
    <p class="note" style="margin-top:24px">Wichtig zur Zuordnung: Der Promolink muss vollständig genutzt werden. Er übergibt deine Kennung, die bei der Workshop-Anmeldung fest am Kontakt gespeichert wird. Wird die Zieladresse direkt kopiert, fehlt die Kennung &ndash; und damit die Provision.</p>
  </div>
</section>

<section id="anmelden" class="trust">
  <div class="wrap">
    <h2 style="text-align:center">Als Partner anmelden</h2>
    <p class="lead" style="text-align:center;max-width:560px;margin:0 auto 24px">Dauert eine Minute. Danach steht dein Promolink bereit.</p>

    <div class="signup">
      <div class="msg err" id="sf-err"></div>

      <form id="sf-form" novalidate>
        <div class="fld">
          <label for="sf-name">Name</label>
          <input type="text" id="sf-name" name="name" autocomplete="name" placeholder="Vor- und Nachname">
        </div>
        <div class="fld">
          <label for="sf-mail">E-Mail</label>
          <input type="email" id="sf-mail" name="email" autocomplete="email" placeholder="name@beispiel.de" spellcheck="false">
        </div>
        <div class="fld">
          <label for="sf-dsid">Digistore24-ID <em>(dein Affiliate-Name bei DS24)</em></label>
          <input type="text" id="sf-dsid" name="digistore_id" placeholder="z.B. maxmuster123" autocomplete="off" spellcheck="false" autocapitalize="none">
        </div>
        <div class="chk">
          <input type="checkbox" id="sf-ok">
          <label for="sf-ok">Ich möchte als Partner aufgenommen werden und erhalte per E-Mail meinen Promolink sowie Informationen zum Programm. Die <a href="/legal/datenschutz" target="_blank" rel="noopener">Datenschutzhinweise</a> habe ich gelesen. Widerruf jederzeit möglich.</label>
        </div>
        <button type="submit" class="btn" id="sf-btn">Anmelden und Promolink erhalten</button>
      </form>

      <div class="done" id="sf-done">
        <h3 style="color:var(--acc);margin-bottom:6px">Anmeldung gespeichert</h3>
        <p id="sf-hint" style="font-size:14.5px">Deine Partner-ID ist hinterlegt. Das ist dein persönlicher Link:</p>
        <div class="linkbox"><code id="sf-link"></code><button type="button" class="cpy" id="sf-cpy">Kopieren</button></div>
        <p style="font-size:13px">Er führt auf den kostenlosen Workshop. Meldet sich jemand dort an, wird deine Kennung dauerhaft am Kontakt gespeichert &ndash; auch wenn der Kauf erst Tage später erfolgt.</p>
        <p class="note" style="font-size:13.5px;margin-top:18px">Noch ein Schritt: Für die Auszahlung musst du dich bei Digistore24 als Affiliate bewerben. Über den folgenden Link werden die Produkte in einem Vorgang beantragt &ndash; das ist die Bewerbung, keine Bestellung.</p>
        <div class="ds24box">
          <a href="<?= e($DS24_SIGNUP) ?>" target="_blank" rel="noopener">↗ Jetzt bei Digistore24 als Partner bewerben<span>Ein Antrag &middot; kostenlos &middot; Freigabe manuell</span></a>
        </div>
      </div>
    </div>
  </div>
</section>

<section id="material">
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
      <summary>Glulando &ndash; folgt zur Freigabe</summary>
      <div class="mat">
        <a href="#kontakt">Zur Vormerkung</a>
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
    <details><summary>Wie hoch ist die Provision genau?</summary><p><?= $RATE_PCT ?> % auf den Nettoverkaufspreis des Hauptprodukts &ndash; im ersten Lizenzjahr und bei jeder Verlängerung. Bei <?= money($PRICE_NET) ?> € netto sind das <?= money($PER_SALE) ?> € pro Lizenzjahr. Zusatzangebote, die im Bestellprozess oder danach hinzukommen, sind nicht Teil der Provision. Maßgeblich sind immer die im Digistore24-Konto hinterlegten Konditionen.</p></details>
    <details><summary>Was bedeutet Jahreslizenz für meine Provision?</summary><p>Alle Produkte werden als 12-Monats-Lizenz verkauft und verlängern sich danach jährlich. Verlängert der Kunde, wird die Provision zum gleichen Satz erneut ausgezahlt &ndash; solange die Lizenz läuft und du bei Digistore24 für das Produkt freigeschaltet bist. Kündigt der Kunde, endet die Folgeprovision mit dem laufenden Lizenzjahr.</p></details>
    <details><summary>Der Kunde zahlt in Raten &ndash; wann bekomme ich mein Geld?</summary><p>Ratenzahlung ist möglich. Die Provision wird dann nicht auf einen Schlag, sondern anteilig mit jeder bezahlten Rate ausgezahlt. Der Gesamtbetrag bleibt gleich. Bricht der Kunde die Ratenzahlung ab, entfallen die noch offenen Anteile. Die Steuerung der Raten läuft vollständig über Digistore24.</p></details>
    <details><summary>Wie wird der Verkauf mir zugeordnet?</summary><p>Nicht über ein Cookie. Deine Kennung wird beim Klick auf den Promolink übergeben und bei der Workshop-Anmeldung fest am Kontakt gespeichert. Sie bleibt dort dauerhaft hinterlegt und wird beim Kauf sowie bei jeder Verlängerung mitgegeben. Gelöschte Cookies, ein anderer Browser oder ein Gerätewechsel ändern daran nichts.</p></details>
    <details><summary>Welche Produkte kann ich aktuell bewerben?</summary><p>Freigegeben ist derzeit OptinPilot. Glulando und LeadBusiness sind noch nicht für Partner verfügbar &ndash; wer sich vormerken lässt, wird zur Freigabe informiert.</p></details>
    <details><summary>Was passiert, wenn mein Kontakt später noch etwas anderes kauft?</summary><p>Deine Partner-ID bleibt dauerhaft am Kontakt gespeichert und wird beim Checkout weiterer Produkte mitgegeben. Ob daraus eine Provision wird, hängt davon ab, ob du bei Digistore24 für das jeweilige Produkt freigeschaltet bist. Die Höhe je Produkt ergibt sich aus deinem Digistore24-Konto und kann abweichen.</p></details>
    <details><summary>Wann und wie wird ausgezahlt?</summary><p>Auszahlung, Widerrufsfristen und Zahlungsintervalle richten sich nach den Bedingungen von Digistore24. Die Abrechnung erfolgt dort automatisch, ohne Rechnungsstellung an uns.</p></details>
    <details><summary>Der Kauf passiert erst Tage nach dem Klick. Bekomme ich die Provision trotzdem?</summary><p>Ja. Der Interessent meldet sich zuerst zum kostenlosen Workshop an und erhält das Angebot später in der Community. Weil die Zuordnung über die gespeicherte Kennung am Kontakt läuft und nicht über ein Cookie, spielt der zeitliche Abstand keine Rolle.</p></details>
    <details><summary>Darf ich mit Zahlen oder Einkommensbeispielen werben?</summary><p>Nein. Aussagen zu Verdienst, Ergebnissen oder Erfolgen sind nicht erlaubt &ndash; weder in Anzeigen noch in E-Mails. Bitte ausschließlich beschreiben, was die Software tut. Bei Verstößen wird die Partnerschaft beendet.</p></details>
    <details><summary>Darf ich bezahlte Anzeigen schalten?</summary><p>Anzeigen auf eigene Kosten sind erlaubt, Markenbegriffe und Domainnamen dürfen dabei aber nicht als Keyword gebucht werden. Cold Mailing ist nicht zulässig.</p></details>
    <details id="kontakt"><summary>Wie erreiche ich euch?</summary><p>Per E-Mail an <a href="mailto:support@glulando.de">support@glulando.de</a> &ndash; mit Digistore24-ID und dem Produkt, um das es geht.</p></details>
  </div>
</section>

<section style="padding-top:0">
  <div class="wrap">
    <div class="endcta">
      <h2>Bereit? Dann hol dir deinen Promolink</h2>
      <p><?= $RATE_PCT ?> % Provision, <?= money($PER_SALE) ?> € pro Lizenzjahr &ndash; und erneut bei jeder Verlängerung. Anmeldung dauert eine Minute, der Link steht sofort bereit.</p>
      <a class="btn" href="#anmelden">Jetzt Partner werden</a>
      <p class="sub">Kostenlos &middot; keine Mindestumsätze &middot; Abrechnung über Digistore24</p>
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
    <p class="disc">Hinweis: Die genannten Provisionssätze, Preise, Laufzeiten und Ratenmodelle sind unverbindliche Angaben zum Stand dieser Seite. Der Provisionsrechner ist ein reines Rechenbeispiel. Verbindlich sind ausschließlich die im Digistore24-Konto hinterlegten Konditionen. Folgeprovisionen setzen eine laufende Lizenz voraus. Es werden keine Einnahmen, Ergebnisse oder Erfolge zugesichert.</p>
    <p style="margin-top:12px">&copy; <?= date('Y') ?> Glulando</p>
  </div>
</footer>

<script type="application/ld+json">
{"@context":"https://schema.org","@type":"FAQPage","mainEntity":[
{"@type":"Question","name":"Wie hoch ist die Provision genau?","acceptedAnswer":{"@type":"Answer","text":"<?= $RATE_PCT ?> Prozent auf den Nettoverkaufspreis des Hauptprodukts, im ersten Lizenzjahr und bei jeder Verlaengerung. Bei <?= money($PRICE_NET) ?> Euro netto sind das <?= money($PER_SALE) ?> Euro pro Lizenzjahr. Massgeblich sind die im Digistore24-Konto hinterlegten Konditionen."}},
{"@type":"Question","name":"Was bedeutet Jahreslizenz fuer meine Provision?","acceptedAnswer":{"@type":"Answer","text":"Alle Produkte werden als 12-Monats-Lizenz verkauft und verlaengern sich danach jaehrlich. Verlaengert der Kunde, wird die Provision zum gleichen Satz erneut ausgezahlt, solange die Lizenz laeuft und der Partner bei Digistore24 fuer das Produkt freigeschaltet ist."}},
{"@type":"Question","name":"Der Kunde zahlt in Raten. Wann wird die Provision ausgezahlt?","acceptedAnswer":{"@type":"Answer","text":"Ratenzahlung ist moeglich. Die Provision wird anteilig mit jeder bezahlten Rate ausgezahlt, der Gesamtbetrag bleibt gleich. Bricht der Kunde die Ratenzahlung ab, entfallen die offenen Anteile. Die Steuerung laeuft ueber Digistore24."}},
{"@type":"Question","name":"Wie wird der Verkauf zugeordnet?","acceptedAnswer":{"@type":"Answer","text":"Nicht ueber ein Cookie. Die Partner-Kennung wird beim Klick auf den Promolink uebergeben und bei der Workshop-Anmeldung fest am Kontakt gespeichert. Sie wird beim Kauf und bei jeder Verlaengerung mitgegeben. Geloeschte Cookies oder ein Geraetewechsel aendern daran nichts."}},
{"@type":"Question","name":"Welche Produkte kann ich aktuell bewerben?","acceptedAnswer":{"@type":"Answer","text":"Freigegeben ist derzeit OptinPilot. Glulando und LeadBusiness sind noch nicht fuer Partner verfuegbar. Wer sich vormerken laesst, wird zur Freigabe informiert."}},
{"@type":"Question","name":"Wann und wie wird ausgezahlt?","acceptedAnswer":{"@type":"Answer","text":"Auszahlung, Widerrufsfristen und Zahlungsintervalle richten sich nach den Bedingungen von Digistore24. Die Abrechnung erfolgt dort automatisch."}},
{"@type":"Question","name":"Darf ich mit Einkommensbeispielen werben?","acceptedAnswer":{"@type":"Answer","text":"Nein. Aussagen zu Verdienst, Ergebnissen oder Erfolgen sind weder in Anzeigen noch in E-Mails erlaubt. Beworben werden darf ausschliesslich, was die Software leistet."}}
]}
</script>

<script>
(function () {
  'use strict';

  /* ---- Provisionsrechner ---- */
  var PER = <?= json_encode(round($PER_SALE, 2)) ?>;
  var sales = document.getElementById('ca-sales');
  var years = document.getElementById('ca-years');
  if (sales && years) {
    var fmt = function (n) {
      return n.toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    };
    var calc = function () {
      var s = parseInt(sales.value, 10) || 1;
      var y = parseInt(years.value, 10) || 1;
      var y1 = s * PER;
      var total = y1 * y;
      document.getElementById('ca-v').textContent = s;
      document.getElementById('ca-y').textContent = y;
      document.getElementById('ca-per').textContent = fmt(PER);
      document.getElementById('ca-y1').textContent = fmt(y1);
      document.getElementById('ca-total').textContent = fmt(total);
      document.getElementById('ca-sub').textContent =
        s + ' Lizenz' + (s === 1 ? '' : 'en') + ' × ' + y + ' Jahr' + (y === 1 ? '' : 'e');
    };
    sales.addEventListener('input', calc);
    years.addEventListener('input', calc);
    calc();
  }

  /* ---- Anmeldung ---- */
  var form = document.getElementById('sf-form');
  if (!form) return;
  var errBox = document.getElementById('sf-err');
  var btn = document.getElementById('sf-btn');
  var done = document.getElementById('sf-done');

  function fail(msg) {
    errBox.textContent = msg;
    errBox.className = 'msg err show';
    btn.disabled = false;
    btn.textContent = 'Anmelden und Promolink erhalten';
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    errBox.className = 'msg err';

    var name = (document.getElementById('sf-name').value || '').trim();
    var mail = (document.getElementById('sf-mail').value || '').trim().toLowerCase();
    var dsid = (document.getElementById('sf-dsid').value || '').trim().toLowerCase().replace(/\s+/g, '');

    if (name.length < 2) return fail('Bitte Namen eintragen.');
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(mail)) return fail('Bitte gültige E-Mail-Adresse eintragen.');
    if (dsid.length < 3 || !/^[a-z0-9_-]+$/.test(dsid)) {
      return fail('Digistore24-ID: mindestens 3 Zeichen, nur Buchstaben, Zahlen, - und _.');
    }
    if (!document.getElementById('sf-ok').checked) return fail('Bitte die Einwilligung bestätigen.');

    btn.disabled = true;
    btn.textContent = 'Wird gespeichert…';

    fetch('/api/v1/affiliate/preregister', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name: name, email: mail, digistore_id: dsid })
    })
      .then(function (r) { return r.json().catch(function () { return {}; }); })
      .then(function (res) {
        var link = (res && res.data && res.data.promo_link) || (res && res.promo_link) || '';
        if (!link) {
          var m = (res && (res.error || res.message)) || 'Die Anmeldung konnte nicht gespeichert werden. Bitte später erneut versuchen.';
          return fail(m);
        }
        var already = (res.data && res.data.already_registered) || res.already_registered;
        if (already) {
          document.getElementById('sf-hint').textContent =
            'Diese Digistore24-ID war bereits angemeldet. Das ist dein bestehender Link:';
        }
        document.getElementById('sf-link').textContent = link;
        form.style.display = 'none';
        done.className = 'done show';
        done.scrollIntoView({ behavior: 'smooth', block: 'start' });
      })
      .catch(function () {
        fail('Netzwerkfehler. Bitte Verbindung prüfen und erneut versuchen.');
      });
  });

  document.getElementById('sf-cpy').addEventListener('click', function () {
    var b = this;
    var txt = document.getElementById('sf-link').textContent;
    function ok() {
      var o = b.textContent;
      b.textContent = '✓ Kopiert';
      b.className = 'cpy ok';
      setTimeout(function () { b.textContent = o; b.className = 'cpy'; }, 1600);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(txt).then(ok, function () {});
    } else {
      var ta = document.createElement('textarea');
      ta.value = txt;
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); ok(); } catch (e) {}
      document.body.removeChild(ta);
    }
  });
})();
</script>

</body>
</html>
