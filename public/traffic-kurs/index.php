<?php
/**
 * glulando.de/traffic-kurs/ — Tripwire "Traffic Strategien 2026" v1.3
 *
 * Wird direkt nach der Webinar-Anmeldung ausgeliefert, ANSTELLE des
 * Direkt-Sprungs in den Webinarraum (WebinarEmbedController v1.8 ->
 * thank_you_config.tripwire_url). Von hier geht es per Klick weiter in den
 * Raum — der Termin liegt durch das 10-Minuten-JIT-Raster weit genug weg.
 *
 * Aufruf: /traffic-kurs/?r=<url-encodierter Zugangslink>
 *   ?r= wird hart validiert (nur https + eigene glulando.de-Hosts), damit
 *   die Seite kein offener Redirector fuer fremde Ziele wird.
 *
 * Statische Seite ohne Framework — identisches Prinzip wie /workshop/ und
 * /optinpilot/. Nginx liefert das Verzeichnis vor public/index.php aus,
 * deshalb ist hier KEIN Bootstrap (autoload/.env/DB) verfuegbar.
 *
 * Bewusst standalone (keine Nav, kein Mega-Menue): jeder zusaetzliche
 * Ausgang kostet auf einer Tripwire-Seite Conversion.
 * noindex — reine Funnel-Seite, kein SEO-Ziel.
 *
 * v1.3 01.09.2026: FIX — "Nein danke" fuehrte IMMER in den Fallback statt in
 *   den Webinarraum. Die Subdomain-Pruefung lautete
 *   substr($h, -13) === '.glulando.de'; der Suffix hat aber 12 Zeichen, der
 *   Vergleich konnte also nie zutreffen. Der Zugangslink zeigt auf
 *   community.glulando.de und fiel damit durch -> $roomUrl blieb leer.
 *   Jetzt str_ends_with(). Der fuehrende Punkt bleibt wichtig, sonst wuerde
 *   ein fremdes "boeseglulando.de" die Pruefung bestehen.
 * v1.2 01.09.2026: Fallback-Ziel des "Nein danke"-Links korrigiert.
 *   Fehlt oder faellt ?r= durch die Host-Pruefung (Direktaufruf, kaputter
 *   oder abgeschnittener Link), zeigte der Link bisher auf die Community.
 *   Dort landet der Besucher aber ohne Login und ohne Bezug zum Workshop —
 *   eine Sackgasse. Ziel ist jetzt die Workshop-Anmeldeseite, wo er sich
 *   einen neuen Termin holen kann.
 * v1.1 01.09.2026: CTA auf den Gutschein-Link umgestellt.
 *   DS24-Produkt 702273 (Kurs-ID 126, Normalpreis 67 EUR) + voucher=traffic25
 *   -> 19,99 EUR netto. Der Rabatt haengt damit am Gutschein in Digistore24,
 *   nicht am Kurspreis in der DB — der Kurs bleibt im Shop bei 67 EUR.
 *   ACHTUNG: Laeuft der Gutschein in DS24 ab oder wird er geloescht, zahlt
 *   der Besucher hier still den vollen Preis. Gutschein daher unbefristet
 *   halten oder diesen Link mitpflegen.
 */

const CTA_URL = 'https://www.digistore24.com/product/702273?voucher=traffic25';

// v1.2: Ziel, wenn kein gueltiger Raum-Link mitkam (siehe Kopf).
const FALLBACK_URL = 'https://glulando.de/workshop/';

// Weiter-Link in den Workshop-Raum. Nur eigene Hosts zulassen.
// v1.3: str_ends_with statt substr-Vergleich mit falscher Laenge.
$roomUrl = '';
$r = trim((string)($_GET['r'] ?? ''));
if ($r !== '' && preg_match('#^https://#i', $r)) {
    $h = strtolower((string)parse_url($r, PHP_URL_HOST));
    if ($h === 'glulando.de' || str_ends_with($h, '.glulando.de')) { $roomUrl = $r; }
}

$e = static function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$COVER = 'https://community.glulando.de/uploads/covers/ai_3d3c2eb292899018.png';
$LESSONS = [
    'Facebook Ads Strategie',
    'YouTube Ads Strategie',
    'Google Suchanfragen Strategie',
    'Native Ads Strategie',
    'Kostenlose Traffic-Strategien',
    'Dein fertiger Strategie-Fahrplan',
    'KI als Suchmaschine (AEO)',
    'Empfehlungs-Programm als Traffic-Quelle',
];

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>Nur jetzt: Traffic Strategien 2026 für 19,99 €</title>
<meta name="theme-color" content="#070b12">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%23e8c97a'/%3E%3Ctext x='32' y='44' font-family='system-ui' font-size='34' font-weight='900' fill='%230f0f0f' text-anchor='middle'%3Eg%3C/text%3E%3C/svg%3E">
<style>
*,*::before,*::after{box-sizing:border-box}
:root{--bg:#070b12;--card:#121a2b;--line:#1e2a40;--line2:#2a3a56;--tx:#eaf0fa;--mut:#9aa8c0;--dim:#7d8aa1;--gold:#e8c97a;--gold2:#d4b766;--goldsoft:#f0dfae;--r:16px}
html,body{margin:0;padding:0}
body{background:var(--bg);color:var(--tx);font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,Helvetica,Arial,sans-serif;line-height:1.6;-webkit-font-smoothing:antialiased;overflow-x:hidden}
img{max-width:100%;display:block}
a{color:var(--goldsoft)}
.top{background:#0f0f0f;text-align:center;font-size:12.5px;font-weight:700;letter-spacing:.3px;padding:10px 14px;color:#fff}
.top b{color:var(--gold)}
.wrap{width:100%;max-width:640px;margin:0 auto;padding:26px 20px 44px}
.badge{display:inline-flex;align-items:center;gap:8px;background:rgba(232,201,122,.12);border:1px solid rgba(232,201,122,.35);color:var(--goldsoft);font-size:13px;font-weight:600;padding:7px 14px;border-radius:999px;margin-bottom:16px}
h1{font-size:clamp(25px,6.2vw,38px);font-weight:800;line-height:1.18;letter-spacing:-.02em;margin:0 0 12px}
h1 span{color:var(--gold)}
.lead{font-size:16px;color:#c3cede;margin:0 0 24px}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--r);padding:20px;box-shadow:0 24px 60px -30px rgba(0,0,0,.9);margin-bottom:18px}
.cover{width:100%;aspect-ratio:16/9;object-fit:cover;border-radius:12px;border:1px solid var(--line2);background:#0b1120;margin-bottom:16px}
h2{font-size:20px;font-weight:800;margin:0 0 6px;letter-spacing:-.02em}
.meta{font-size:13px;color:var(--dim);margin-bottom:16px}
ul{list-style:none;margin:0;padding:0;display:grid;gap:10px}
ul li{position:relative;padding-left:30px;font-size:15px;color:#c3cede}
ul li::before{content:"✓";position:absolute;left:0;top:0;width:20px;height:20px;border-radius:50%;background:rgba(232,201,122,.16);color:var(--gold);font-size:12px;font-weight:800;display:grid;place-items:center}
.price{display:flex;align-items:baseline;gap:12px;flex-wrap:wrap;margin:22px 0 4px}
.old{font-size:19px;color:var(--dim);text-decoration:line-through;font-weight:600}
.new{font-size:38px;font-weight:900;letter-spacing:-.03em;line-height:1;color:var(--gold)}
.save{background:rgba(232,201,122,.14);border:1px solid rgba(232,201,122,.35);color:var(--goldsoft);font-size:12px;font-weight:800;border-radius:6px;padding:3px 9px}
.net{font-size:13px;color:var(--dim)}
.btn{display:block;width:100%;text-align:center;background:var(--gold);color:#1a1405;font-weight:800;font-size:16.5px;padding:17px 20px;border-radius:12px;text-decoration:none;border:0;min-height:56px;margin-top:18px}
.btn:hover{background:var(--gold2)}
.mini{font-size:12px;color:var(--dim);text-align:center;margin:12px 0 0}
.note{border-left:3px solid var(--gold);padding:6px 0 6px 16px;color:#c3cede;font-size:14.5px;margin-bottom:20px}
.skip{display:block;text-align:center;font-size:14px;color:var(--mut);text-decoration:underline;margin-top:8px;padding:12px;min-height:44px}
footer{border-top:1px solid var(--line);padding:22px 20px 40px;text-align:center;font-size:12px;color:var(--dim)}
.flinks{display:flex;flex-wrap:wrap;justify-content:center;gap:4px 16px;margin-bottom:12px}
.flinks a{color:var(--mut);text-decoration:none;padding:6px 0;display:inline-block;min-height:32px}
.flinks a:hover{color:var(--gold)}
@media(min-width:560px){.card{padding:26px}}
</style>
</head>
<body>

<div class="top">⚡ Einmaliges Angebot — <b>nur auf dieser Seite</b></div>

<div class="wrap">
  <div class="badge">✅ Dein Workshop-Platz ist reserviert</div>
  <h1>Warte kurz — <span>ein Angebot, das du sonst nirgends bekommst.</span></h1>
  <p class="lead">Im Workshop geht es darum, wie deine Liste bzw. deine Community wächst. Die Frage danach ist immer dieselbe: <strong>Woher kommen die Besucher?</strong> Genau dafür gibt es diesen Videokurs — heute einmalig zum Einstiegspreis.</p>

  <div class="card">
    <img class="cover" src="<?= $e($COVER) ?>" alt="Traffic Strategien 2026" loading="lazy">
    <h2>Traffic Strategien 2026</h2>
    <div class="meta">Videokurs &middot; 10 Lektionen &middot; sofortiger Zugang &middot; dauerhaft abrufbar</div>
    <ul>
      <?php foreach ($LESSONS as $l): ?>
      <li><?= $e($l) ?></li>
      <?php endforeach; ?>
    </ul>

    <div class="price">
      <span class="old">67,00 €</span>
      <span class="new">19,99 €</span>
      <span class="save">− 70 %</span>
    </div>
    <div class="net">Preis netto, zzgl. gesetzlicher MwSt. &middot; Einmalzahlung, kein Abo &middot; Rabatt wird im Bestellformular abgezogen</div>

    <a class="btn" href="<?= $e(CTA_URL) ?>" rel="nofollow noopener">Jetzt für 19,99 € sichern →</a>
    <p class="mini">🔒 Sichere Zahlung über Digistore24 &middot; Zugang sofort per E-Mail</p>
  </div>

  <p class="note"><strong>Warum so günstig?</strong> Weil du dich gerade zum Workshop angemeldet hast. Der Kurs kostet regulär 67 €. Diesen Preis siehst du genau einmal — später gilt wieder der Normalpreis.</p>

  <?php if ($roomUrl !== ''): ?>
  <a class="skip" href="<?= $e($roomUrl) ?>">Nein danke — direkt zum Workshop-Raum →</a>
  <?php else: ?>
  <a class="skip" href="<?= $e(FALLBACK_URL) ?>">Nein danke — zur Workshop-Anmeldung →</a>
  <?php endif; ?>
</div>

<footer>
  <div class="flinks">
    <a href="https://glulando.de/legal/impressum">Impressum</a>
    <a href="https://glulando.de/legal/datenschutz">Datenschutz</a>
    <a href="https://glulando.de/legal/agb">AGB</a>
    <a href="https://glulando.de/legal/widerrufsbelehrung">Widerrufsbelehrung</a>
  </div>
  <p>&copy; <?= date('Y') ?> Glulando &middot; Michael Gluska</p>
</footer>

</body>
</html>
