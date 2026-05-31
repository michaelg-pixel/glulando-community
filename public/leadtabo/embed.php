<?php
/**
 * Leadtabo — Widget-Einbau-Anleitung
 * Path: public/leadtabo/embed.php
 *
 * Geschützt. Zeigt dem Owner das fertige Embed-Snippet zum Kopieren,
 * vorbefüllt mit Slug + Branding-Farbe.
 *
 * Version: 1.0
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';

use Leadtabo\Auth;

$tenant = Auth::requireLogin();
$slug = $tenant->slug;
$color = (!empty($tenant->brand_primary) && preg_match('/^#[0-9a-f]{6}$/i', $tenant->brand_primary))
    ? $tenant->brand_primary : '#00d4a8';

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
.step{background:linear-gradient(180deg,#15151e,#12121a);border:1px solid rgba(255,255,255,.07);border-radius:14px;padding:22px;margin-bottom:16px}
.step h3{font-size:16px;margin-bottom:10px}
.step p{font-size:14px;color:rgba(255,255,255,.65);margin-bottom:12px}
.code{position:relative;background:#0a0a0f;border:1px solid rgba(255,255,255,.12);border-radius:10px;padding:16px;padding-right:90px;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13px;color:#9ee6d0;word-break:break-all;line-height:1.5}
.copy{position:absolute;top:10px;right:10px;padding:7px 14px;background:#00d4a8;color:#0a0a0f;border:none;border-radius:8px;font-weight:700;font-size:13px;cursor:pointer;font-family:inherit}
.copy:active{transform:scale(.96)}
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
    <h1>KI-Assistent einbinden</h1>
    <div class="sub">In 2 Minuten auf deiner Website — der Assistent erscheint als Chat-Bubble unten rechts.</div>

    <div class="step">
        <h3>1. Diesen Code kopieren</h3>
        <p>Füge ihn direkt vor dem schließenden <code>&lt;/body&gt;</code>-Tag deiner Website ein.</p>
        <div class="code">
            <button class="copy" onclick="ltCopy()">Kopieren</button>
            <span id="snip"><?= htmlspecialchars($snippet) ?></span>
        </div>
        <div class="hint">Bei WordPress: ins Theme (footer.php) oder per Plugin „Insert Headers and Footers".</div>
    </div>

    <div class="step">
        <h3>2. Speichern &amp; fertig</h3>
        <p>Die Chat-Bubble erscheint automatisch. Jede qualifizierte Anfrage landet in deinem Lead-CRM.</p>
        <a class="test" href="/leadtabo/qualify.php?s=<?= urlencode($slug) ?>" target="_blank" rel="noopener">Assistent jetzt testen →</a>
    </div>
</div>

<div class="foot">Leadtabo — ein Produkt von Glulando</div>

<script>
function ltCopy(){
  var t = document.getElementById('snip').textContent;
  navigator.clipboard.writeText(t).then(function(){
    var b = document.querySelector('.copy');
    var old = b.textContent; b.textContent = '✓ Kopiert';
    setTimeout(function(){ b.textContent = old; }, 1800);
  }).catch(function(){
    var r = document.createRange(); r.selectNode(document.getElementById('snip'));
    window.getSelection().removeAllRanges(); window.getSelection().addRange(r);
  });
}
</script>
</body>
</html>
