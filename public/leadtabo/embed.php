<?php
/**
 * Leadtabo — Widget-Einbau-Anleitung
 * Path: public/leadtabo/embed.php
 *
 * Geschützt. Zeigt zwei Wege, den KI-Assistenten zu nutzen:
 *   A) Direkter Link + QR-Code  (kein Code-Zugriff nötig — Wix/Jimdo/etc.)
 *   B) Code-Snippet als Chat-Bubble (für Websites mit Code-Zugriff)
 *
 * Version: 1.1 — Link-Weg + QR-Code für Kunden ohne Code-Zugriff
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';

use Leadtabo\Auth;

$tenant = Auth::requireLogin();
$slug = $tenant->slug;
$color = (!empty($tenant->brand_primary) && preg_match('/^#[0-9a-f]{6}$/i', $tenant->brand_primary))
    ? $tenant->brand_primary : '#00d4a8';

$publicUrl = 'https://glulando.de/leadtabo/qualify.php?s=' . rawurlencode($slug);
$snippet = '<script src="https://glulando.de/leadtabo/embed.js" data-leadtabo="'
    . htmlspecialchars($slug) . '" data-color="' . htmlspecialchars($color) . '" defer></script>';

header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Assistent einbinden — Leadtabo</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;background:#0a0a0f;color:#f4f4f8;line-height:1.6;-webkit-font-smoothing:antialiased}
.container{max-width:720px;margin:0 auto;padding:0 18px}
.topbar{padding:16px 0;border-bottom:1px solid rgba(255,255,255,.06)}
.topbar-inner{display:flex;justify-content:space-between;align-items:center}
.logo{font-weight:700;font-size:20px;letter-spacing:-.5px}
.logo span{color:#00d4a8}
.logo a{color:inherit;text-decoration:none}
.nav a{color:rgba(255,255,255,.6);font-size:13px;text-decoration:none;margin-left:14px}
.nav a:hover{color:#fff}
h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:28px 0 6px}
.sub{color:rgba(255,255,255,.6);font-size:15px;margin-bottom:28px}
.way{background:linear-gradient(180deg,#15151e,#12121a);border:1px solid rgba(255,255,255,.07);border-radius:16px;padding:24px;margin-bottom:18px}
.way-h{display:flex;align-items:center;gap:10px;margin-bottom:6px}
.way-h .pill{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;padding:3px 9px;border-radius:100px;background:rgba(0,212,168,.15);color:#00d4a8}
.way-h h3{font-size:17px}
.way>p{font-size:14px;color:rgba(255,255,255,.62);margin-bottom:16px}
.linkbox{position:relative;background:#0a0a0f;border:1px solid rgba(255,255,255,.12);border-radius:10px;padding:14px;padding-right:90px;font-size:14px;color:#9ee6d0;word-break:break-all;margin-bottom:14px}
.code{position:relative;background:#0a0a0f;border:1px solid rgba(255,255,255,.12);border-radius:10px;padding:16px;padding-right:90px;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13px;color:#9ee6d0;word-break:break-all;line-height:1.5}
.copy{position:absolute;top:10px;right:10px;padding:7px 14px;background:#00d4a8;color:#0a0a0f;border:none;border-radius:8px;font-weight:700;font-size:13px;cursor:pointer;font-family:inherit}
.copy:active{transform:scale(.96)}
.qr-row{display:flex;gap:18px;align-items:center;flex-wrap:wrap;margin-top:6px}
.qr-box{background:#fff;padding:12px;border-radius:12px;width:148px;height:148px;display:flex;align-items:center;justify-content:center}
.qr-box img,.qr-box canvas{width:124px;height:124px;display:block}
.qr-txt{flex:1;min-width:180px;font-size:13px;color:rgba(255,255,255,.6)}
.use-list{margin:14px 0 0;padding-left:18px;font-size:14px;color:rgba(255,255,255,.7)}
.use-list li{margin-bottom:6px}
.hint{font-size:13px;color:rgba(255,255,255,.5);margin-top:10px}
.test{display:inline-block;margin-top:8px;color:#00d4a8;text-decoration:none;font-size:14px;font-weight:600}
.foot{text-align:center;padding:40px 0;color:rgba(255,255,255,.3);font-size:12px}
</style>
</head>
<body>

<div class="topbar">
    <div class="container topbar-inner">
        <div class="logo"><a href="/leadtabo/app.php">Lead<span>tabo</span></a></div>
        <div class="nav">
            <a href="/leadtabo/app.php">Dashboard</a>
            <a href="/leadtabo/logout.php">Abmelden</a>
        </div>
    </div>
</div>

<div class="container">
    <h1>KI-Assistent einsetzen</h1>
    <div class="sub">Zwei Wege — wähle den, der zu deiner Website passt.</div>

    <!-- WEG A: Direkter Link (kein Code nötig) -->
    <div class="way">
        <div class="way-h">
            <span class="pill">Empfohlen</span>
            <h3>Weg A: Direkter Link &amp; QR-Code</h3>
        </div>
        <p>Kein Zugriff auf den Code deiner Website nötig. Du teilst einfach diesen Link — dein Assistent öffnet sich als eigene Seite.</p>

        <div class="linkbox">
            <button class="copy" onclick="ltCopy('lturl')">Kopieren</button>
            <span id="lturl"><?= htmlspecialchars($publicUrl) ?></span>
        </div>

        <div class="qr-row">
            <div class="qr-box"><canvas id="qr"></canvas></div>
            <div class="qr-txt">
                <strong>So nutzt du den Link:</strong>
                <ul class="use-list">
                    <li>Als Button „Jetzt anfragen" auf deiner Website</li>
                    <li>In deiner Instagram-/Facebook-Bio</li>
                    <li>In deinem Google-Unternehmensprofil</li>
                    <li>QR-Code auf Flyer, Visitenkarte, Schaufenster</li>
                </ul>
            </div>
        </div>
        <a class="test" href="<?= htmlspecialchars($publicUrl) ?>" target="_blank" rel="noopener">Assistent jetzt testen →</a>
    </div>

    <!-- WEG B: Code-Snippet -->
    <div class="way">
        <div class="way-h"><h3>Weg B: Als Chat-Bubble einbinden</h3></div>
        <p>Wenn du den Code deiner Website bearbeiten kannst: Füge dieses Snippet vor dem schließenden <code>&lt;/body&gt;</code>-Tag ein. Dann erscheint die Chat-Bubble automatisch unten rechts.</p>
        <div class="code">
            <button class="copy" onclick="ltCopy('snip')">Kopieren</button>
            <span id="snip"><?= htmlspecialchars($snippet) ?></span>
        </div>
        <div class="hint">Bei WordPress: ins Theme (footer.php) oder per Plugin „Insert Headers and Footers". Bei Wix/Jimdo: nimm Weg A.</div>
    </div>
</div>

<div class="foot">Leadtabo — ein Produkt von Glulando</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrious/4.0.2/qrious.min.js"></script>
<script>
// QR-Code clientseitig rendern (kein Datenabfluss an Dritte)
(function(){
  var url = <?= json_encode($publicUrl, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  try {
    new QRious({ element: document.getElementById('qr'), value: url, size: 124, level: 'M' });
  } catch(e) {
    var b = document.querySelector('.qr-box');
    if(b){ b.innerHTML = '<span style="color:#888;font-size:12px;text-align:center">QR konnte nicht geladen werden</span>'; }
  }
})();

function ltCopy(id){
  var el = document.getElementById(id);
  var t = el.textContent;
  var btn = el.parentNode.querySelector('.copy');
  navigator.clipboard.writeText(t).then(function(){
    var old = btn.textContent; btn.textContent = '✓ Kopiert';
    setTimeout(function(){ btn.textContent = old; }, 1800);
  }).catch(function(){
    var r = document.createRange(); r.selectNode(el);
    window.getSelection().removeAllRanges(); window.getSelection().addRange(r);
  });
}
</script>
</body>
</html>
