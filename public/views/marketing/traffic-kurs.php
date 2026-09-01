<?php
/**
 * glulando.de — Tripwire "Traffic Strategien 2026" v1.0
 * Wird nach der Webinar-Anmeldung ANSTELLE des Direkt-Sprungs in den
 * Webinarraum ausgeliefert (WebinarEmbedController v1.8 -> next_url).
 *
 * Aufruf: /traffic-kurs?r=<url-encoded Raum-/Zugangslink>
 *   ?r= wird hart validiert (nur https + *.glulando.de), damit die Seite
 *   nicht als offener Redirector fuer fremde Ziele missbraucht werden kann.
 *
 * CTA-Ziel kommt aus platform_settings.tripwire_traffic_url (Gutschein24-
 * Link), damit es ohne Deploy austauschbar ist. Fallback: DS24-Produkt 702273.
 *
 * Bewusst standalone (keine Nav, kein Mega-Menue): jede zusaetzliche
 * Ausstiegsmoeglichkeit kostet auf einer Tripwire-Seite Conversion.
 * noindex — reine Funnel-Seite, kein SEO-Ziel.
 */

$DEFAULT_CTA = 'https://www.digistore24.com/product/702273';
$ctaUrl = $DEFAULT_CTA;
try {
    $row = \Glulando\Core\Database::getInstance()->queryOne(
        "SELECT `value` FROM platform_settings WHERE `key` = 'tripwire_traffic_url' LIMIT 1"
    );
    $v = trim((string)($row->value ?? ''));
    if ($v !== '' && preg_match('#^https://#i', $v)) { $ctaUrl = $v; }
} catch (\Throwable $ex) {
    error_log('[Tripwire] CTA-Lookup: ' . $ex->getMessage());
}

// Weiter-Link in den Workshop-Raum. Nur eigene Hosts zulassen.
$roomUrl = '';
$r = trim((string)($_GET['r'] ?? ''));
if ($r !== '' && preg_match('#^https://#i', $r)) {
    $h = strtolower((string)parse_url($r, PHP_URL_HOST));
    if ($h === 'glulando.de' || str_ends_with($h, '.glulando.de')) { $roomUrl = $r; }
}

$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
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
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Nur jetzt: Traffic Strategien 2026 für 19,99 €</title>
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--ink:#0f0f0f;--mute:#5f5f5f;--gold:#e8c97a;--gold-2:#d4b766;--goldbg:#fdf8ec;--border:#ececea;--green:#1a8c63}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;background:#fafaf7;color:var(--ink);line-height:1.6;-webkit-text-size-adjust:100%}
img{max-width:100%;display:block}
a{color:inherit;text-decoration:none}
.wrap{max-width:640px;margin:0 auto;padding:18px 16px 40px}
.bar{background:#0f0f0f;color:#fff;text-align:center;font-size:12.5px;font-weight:700;letter-spacing:.3px;padding:9px 14px}
.bar b{color:var(--gold)}
.tag{display:inline-flex;align-items:center;gap:7px;background:var(--goldbg);border:1px solid var(--gold);color:#8a6a1f;font-size:12px;font-weight:700;border-radius:999px;padding:5px 12px;margin-bottom:14px}
h1{font-size:clamp(1.5rem,6vw,2.15rem);font-weight:800;line-height:1.2;letter-spacing:-.02em;margin-bottom:10px}
h1 span{color:#a48530}
.lead{color:var(--mute);font-size:15.5px;margin-bottom:22px}
.card{background:#fff;border:1px solid var(--border);border-radius:16px;padding:20px;box-shadow:0 12px 40px -18px rgba(15,15,15,.14);margin-bottom:16px}
.cover{border-radius:12px;border:1px solid var(--border);margin-bottom:16px;width:100%;aspect-ratio:16/9;object-fit:cover;background:#f2f1ee}
h2{font-size:19px;font-weight:800;line-height:1.3;margin-bottom:6px}
.meta{font-size:13px;color:var(--mute);margin-bottom:14px}
ul{list-style:none;display:grid;gap:9px}
ul li{display:flex;gap:10px;align-items:flex-start;font-size:14.5px;color:#333}
ul li::before{content:"✓";flex:0 0 19px;height:19px;border-radius:50%;background:var(--gold);color:#0f0f0f;font-size:11px;font-weight:900;display:grid;place-items:center;margin-top:2px}
.price{display:flex;align-items:baseline;gap:12px;flex-wrap:wrap;margin:18px 0 4px}
.old{font-size:19px;color:#9a9a9a;text-decoration:line-through;font-weight:600}
.new{font-size:38px;font-weight:900;letter-spacing:-.03em;line-height:1}
.net{font-size:13px;color:var(--mute)}
.save{background:#e8f5ec;color:var(--green);font-size:12px;font-weight:800;border-radius:6px;padding:3px 9px}
.cta{display:block;text-align:center;background:linear-gradient(135deg,#e8c97a,#d4b766);color:#0f0f0f;font-size:17px;font-weight:800;border-radius:12px;padding:17px 18px;margin-top:16px;box-shadow:0 10px 26px -10px rgba(212,183,102,.9);transition:transform .15s}
.cta:active{transform:translateY(1px)}
.sub{text-align:center;font-size:12.5px;color:#8a8a8a;margin-top:10px}
.skip{display:block;text-align:center;font-size:14px;color:#6b6b6b;text-decoration:underline;margin-top:22px;padding:10px}
.note{background:#fff;border:1px dashed #dad8d2;border-radius:12px;padding:14px 16px;font-size:13.5px;color:var(--mute);margin-bottom:16px}
.foot{text-align:center;font-size:11.5px;color:#a0a0a0;margin-top:26px;line-height:1.7}
.foot a{text-decoration:underline}
@media(min-width:560px){.wrap{padding:26px 24px 48px}.card{padding:26px}}
</style>
</head>
<body>
<div class="bar">⚡ Einmaliges Angebot — <b>nur auf dieser Seite</b></div>
<div class="wrap">

  <div class="tag">✅ Dein Workshop-Platz ist reserviert</div>
  <h1>Warte kurz — <span>ein Angebot, das du sonst nirgends bekommst.</span></h1>
  <p class="lead">Im Workshop zeige ich dir, wie du deine E-Mail-Liste aufbaust. Die Frage danach ist immer dieselbe: <strong>Woher kommen die Besucher?</strong> Genau dafür gibt es diesen Kurs — heute zum Einstiegspreis.</p>

  <div class="card">
    <img class="cover" src="<?= $e($COVER) ?>" alt="Traffic Strategien 2026" loading="lazy">
    <h2>Traffic Strategien 2026</h2>
    <div class="meta">Videokurs · 10 Lektionen · sofortiger Zugang · lebenslang</div>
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
    <div class="net">Preis zzgl. gesetzlicher MwSt. · Einmalzahlung, kein Abo</div>

    <a class="cta" href="<?= $e($ctaUrl) ?>" rel="nofollow noopener">Jetzt für 19,99 € sichern →</a>
    <div class="sub">🔒 Sichere Zahlung über Digistore24 · Zugang sofort per E-Mail</div>
  </div>

  <div class="note">
    <strong>Warum so günstig?</strong> Weil du dich gerade zum Workshop angemeldet hast. Der Kurs kostet regulär 67 €. Dieses Angebot siehst du genau einmal — in der Community und später im Shop gilt wieder der Normalpreis.
  </div>

  <?php if ($roomUrl !== ''): ?>
  <a class="skip" href="<?= $e($roomUrl) ?>">Nein danke — direkt zum Workshop-Raum →</a>
  <?php else: ?>
  <a class="skip" href="https://community.glulando.de/">Nein danke — weiter zur Community →</a>
  <?php endif; ?>

  <div class="foot">
    Glulando · Michael Gluska<br>
    <a href="https://glulando.de/legal/impressum">Impressum</a> ·
    <a href="https://glulando.de/legal/datenschutz">Datenschutz</a> ·
    <a href="https://glulando.de/legal/agb">AGB</a> ·
    <a href="https://glulando.de/legal/widerrufsbelehrung">Widerruf</a>
  </div>
</div>
</body>
</html>
