<?php
/**
 * Leadtabo — Legal-Seiten
 * Path: public/leadtabo/legal.php
 *
 * Rendert Impressum / Datenschutz / AGB.
 * Aufruf: /leadtabo/legal.php?p=impressum|datenschutz|agb
 *
 * Version: 1.0
 */

require_once __DIR__ . '/lib/legal-content.php';

$pages = \Leadtabo\legal_pages();
$key = (string)($_GET['p'] ?? 'impressum');
if (!isset($pages[$key])) {
    $key = 'impressum';
}
$page = $pages[$key];

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($page['title']) ?> — Leadtabo</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;
     background:#0a0a0f;color:#f4f4f8;line-height:1.65;-webkit-font-smoothing:antialiased}
.topbar{padding:16px 0;border-bottom:1px solid rgba(255,255,255,.06)}
.wrap{max-width:760px;margin:0 auto;padding:0 22px}
.logo{font-weight:700;font-size:20px;letter-spacing:-.5px}
.logo span{color:#00d4a8}
.logo a{color:inherit;text-decoration:none}
.content{padding:40px 0 60px}
.content h1{font-size:clamp(26px,4vw,34px);font-weight:800;letter-spacing:-.5px;margin-bottom:8px}
.content h2{font-size:18px;font-weight:700;margin:28px 0 10px;color:#fff}
.content p{color:rgba(255,255,255,.75);font-size:15px;margin-bottom:12px}
.content ul{color:rgba(255,255,255,.75);font-size:15px;margin:0 0 12px 20px}
.content li{margin-bottom:6px}
.content em{color:rgba(255,255,255,.5)}
.content a{color:#00d4a8;text-decoration:none}
.content a:hover{text-decoration:underline}
.content strong{color:rgba(255,255,255,.95)}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px}
.tab{padding:7px 14px;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;
     color:rgba(255,255,255,.6);border:1px solid rgba(255,255,255,.12)}
.tab.active{background:rgba(0,212,168,.12);border-color:rgba(0,212,168,.3);color:#00d4a8}
.foot{border-top:1px solid rgba(255,255,255,.06);padding:28px 0;color:rgba(255,255,255,.4);
      font-size:13px;text-align:center}
.foot a{color:rgba(255,255,255,.55);text-decoration:none;margin:0 8px}
</style>
</head>
<body>
<div class="topbar">
    <div class="wrap"><div class="logo"><a href="/leadtabo/">Lead<span>tabo</span></a></div></div>
</div>

<div class="wrap content">
    <div class="tabs">
        <a class="tab<?= $key==='impressum'?' active':'' ?>" href="/leadtabo/legal.php?p=impressum">Impressum</a>
        <a class="tab<?= $key==='datenschutz'?' active':'' ?>" href="/leadtabo/legal.php?p=datenschutz">Datenschutz</a>
        <a class="tab<?= $key==='agb'?' active':'' ?>" href="/leadtabo/legal.php?p=agb">AGB</a>
    </div>
    <?= $page['html'] ?>
</div>

<div class="foot">
    <div class="wrap">
        <a href="/leadtabo/">Startseite</a> ·
        <a href="/leadtabo/legal.php?p=impressum">Impressum</a> ·
        <a href="/leadtabo/legal.php?p=datenschutz">Datenschutz</a> ·
        <a href="/leadtabo/legal.php?p=agb">AGB</a><br><br>
        Leadtabo — ein Produkt von Glulando · © <?= date('Y') ?>
    </div>
</div>
</body>
</html>
