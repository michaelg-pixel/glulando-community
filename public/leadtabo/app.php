<?php
/**
 * Leadtabo — Sandbox Dashboard
 * Path: public/leadtabo/app.php
 *
 * Geschützt: nur eingeloggte Owner (Auth::requireLogin).
 * Zeigt Sandbox-Cockpit mit Tenant-Status + Werkzeuge.
 *
 * Version: 1.2 — KI-Assistent + Lead-CRM aktiv verlinkt
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';

use Leadtabo\Config;
use Leadtabo\Auth;

$tenant = Auth::requireLogin(); // redirect → login.php wenn nicht eingeloggt

$company = $tenant->company_name ?: 'dein Unternehmen';
$nicheLabel = Config::nicheLabel($tenant->niche) ?? $tenant->niche;
$isFounder = ($tenant->plan === 'founder');
$primary = (!empty($tenant->brand_primary) && preg_match('/^#[0-9a-f]{6}$/i', $tenant->brand_primary))
    ? $tenant->brand_primary : '#00d4a8';

header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Sandbox — <?= htmlspecialchars($company) ?> · Leadtabo</title>
<style>
:root{--accent:<?= htmlspecialchars($primary) ?>}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;background:#0a0a0f;color:#f4f4f8;line-height:1.6;-webkit-font-smoothing:antialiased}
.container{max-width:880px;margin:0 auto;padding:0 20px}
.topbar{padding:16px 0;border-bottom:1px solid rgba(255,255,255,.06);background:rgba(10,10,15,.85);backdrop-filter:blur(10px);position:sticky;top:0;z-index:50}
.topbar-inner{display:flex;justify-content:space-between;align-items:center}
.logo{font-weight:700;font-size:20px;letter-spacing:-.5px}
.logo span{color:var(--accent)}
.logout{color:rgba(255,255,255,.6);font-size:13px;text-decoration:none;padding:8px 14px;border:1px solid rgba(255,255,255,.12);border-radius:8px}
.logout:hover{color:#fff;border-color:rgba(255,255,255,.3)}
.hero{padding:36px 0 24px}
.greeting{font-size:clamp(22px,4vw,30px);font-weight:800;letter-spacing:-.5px;margin-bottom:6px}
.greeting .name{color:var(--accent)}
.subline{color:rgba(255,255,255,.6);font-size:15px}
.badges{margin-top:16px;display:flex;gap:10px;flex-wrap:wrap}
.badge{padding:6px 14px;border-radius:100px;font-size:13px;font-weight:600}
.badge.founder{background:rgba(255,193,7,.12);border:1px solid rgba(255,193,7,.3);color:#ffc107}
.badge.sandbox{background:rgba(0,212,168,.1);border:1px solid rgba(0,212,168,.3);color:var(--accent)}
.badge.niche{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.12);color:rgba(255,255,255,.75)}
.info-card{margin:24px 0;padding:20px 22px;background:linear-gradient(180deg,#15151e 0%,#12121a 100%);border:1px solid rgba(255,255,255,.07);border-radius:14px}
.info-row{display:flex;justify-content:space-between;padding:8px 0;font-size:14px;border-bottom:1px solid rgba(255,255,255,.05)}
.info-row:last-child{border-bottom:none}
.info-row .k{color:rgba(255,255,255,.5)}
.info-row .v{color:rgba(255,255,255,.9);font-weight:500;text-align:right;word-break:break-word;max-width:60%}
.section-h{font-size:13px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;color:rgba(255,255,255,.45);margin:32px 0 14px}
.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
.tile{padding:22px 18px;background:linear-gradient(180deg,#15151e 0%,#12121a 100%);border:1px solid rgba(255,255,255,.07);border-radius:14px;position:relative;overflow:hidden}
.tile .ico{font-size:26px;margin-bottom:10px}
.tile h4{font-size:15px;margin-bottom:4px}
.tile p{font-size:13px;color:rgba(255,255,255,.55)}
.tile .soon{position:absolute;top:12px;right:12px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;padding:3px 8px;border-radius:100px;background:rgba(255,255,255,.08);color:rgba(255,255,255,.55)}
a.tile{transition:border-color .15s,transform .1s}
a.tile:hover{border-color:rgba(0,212,168,.4);transform:translateY(-2px)}
.cta-row{margin:28px 0 48px;padding:22px;background:linear-gradient(135deg,rgba(0,212,168,.1) 0%,rgba(0,212,168,.04) 100%);border:1px solid rgba(0,212,168,.25);border-radius:16px;text-align:center}
.cta-row h3{font-size:18px;margin-bottom:6px}
.cta-row p{font-size:14px;color:rgba(255,255,255,.6);margin-bottom:16px}
.btn{display:inline-block;padding:13px 28px;background:linear-gradient(135deg,#00d4a8 0%,#00b894 100%);border:none;border-radius:10px;color:#0a0a0f;font-size:15px;font-weight:700;cursor:pointer;text-decoration:none}
.btn:hover{transform:translateY(-1px)}
@media(max-width:640px){.grid{grid-template-columns:1fr}.info-row .v{max-width:55%}}
</style>
</head>
<body>

<div class="topbar">
    <div class="container topbar-inner">
        <div class="logo">Lead<span>tabo</span></div>
        <a href="/leadtabo/logout.php" class="logout">Abmelden</a>
    </div>
</div>

<div class="container">
    <div class="hero">
        <div class="greeting">Willkommen, <span class="name"><?= htmlspecialchars($company) ?></span></div>
        <div class="subline">Deine Sandbox ist bereit. Hier entsteht dein KI-Vertriebssystem.</div>
        <div class="badges">
            <?php if ($isFounder): ?>
            <span class="badge founder">🎯 Frühvogel-Plan</span>
            <?php else: ?>
            <span class="badge sandbox">⚡ Sandbox</span>
            <?php endif; ?>
            <span class="badge niche"><?= htmlspecialchars($nicheLabel) ?></span>
        </div>
    </div>

    <div class="info-card">
        <div class="info-row"><span class="k">Sandbox-Adresse</span><span class="v"><?= htmlspecialchars($tenant->slug) ?></span></div>
        <div class="info-row"><span class="k">Branche</span><span class="v"><?= htmlspecialchars($nicheLabel) ?></span></div>
        <div class="info-row"><span class="k">Website</span><span class="v"><?= htmlspecialchars($tenant->website_url) ?></span></div>
        <div class="info-row"><span class="k">Konto</span><span class="v"><?= htmlspecialchars($tenant->owner_email) ?></span></div>
    </div>

    <div style="margin:-12px 0 0;text-align:right">
        <a href="/leadtabo/password.php" style="color:rgba(255,255,255,.45);font-size:13px;text-decoration:none">Passwort ändern →</a>
    </div>

    <div class="section-h">Deine Werkzeuge</div>
    <div class="grid">
        <a class="tile" href="/leadtabo/qualify.php?s=<?= urlencode($tenant->slug) ?>" target="_blank" rel="noopener" style="text-decoration:none;color:inherit">
            <div class="ico">🤖</div>
            <h4>KI-Vorqualifizierung</h4>
            <p>Dein Assistent ist live — hier testen oder auf deiner Website einbinden.</p>
        </a>
        <a class="tile" href="/leadtabo/crm.php" style="text-decoration:none;color:inherit">
            <div class="ico">📋</div>
            <h4>Lead-CRM</h4>
            <p>Alle qualifizierten Anfragen mit Score und Pipeline.</p>
        </a>
        <div class="tile">
            <span class="soon">bald</span>
            <div class="ico">📅</div>
            <h4>Buchungskalender</h4>
            <p>Qualifizierte Kandidaten buchen direkt einen Termin.</p>
        </div>
    </div>

    <div class="cta-row">
        <h3>Wir bauen dein System gerade auf 🚀</h3>
        <p>Deine Branche, dein Branding und deine Inhalte werden automatisch übernommen. Du wirst benachrichtigt, sobald alles bereit ist.</p>
        <a href="/leadtabo/" class="btn">Mehr über Leadtabo</a>
    </div>
</div>

</body>
</html>
