<?php
/**
 * Leadtabo — Lead-CRM
 * Path: public/leadtabo/crm.php
 *
 * Geschützt (Auth::requireLogin). Zeigt qualifizierte Leads des Tenants
 * als Pipeline. POST ändert den Pipeline-Status.
 *
 * Version: 1.0
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';

use Leadtabo\Auth;
use Leadtabo\Db;

$tenant = Auth::requireLogin();
$tenantId = (int)$tenant->id;

// ── POST: Pipeline-Status ändern ────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $leadId = (int)($_POST['lead_id'] ?? 0);
    $stage  = (string)($_POST['stage'] ?? '');
    $allowed = ['neu', 'kontaktiert', 'termin', 'gewonnen', 'verloren'];
    if ($leadId > 0 && in_array($stage, $allowed, true)) {
        try {
            Db::execute(
                'UPDATE leadtabo_qualified_leads SET pipeline = ? WHERE id = ? AND tenant_id = ?',
                [$stage, $leadId, $tenantId]
            );
        } catch (\Throwable $e) {
            error_log('[Leadtabo crm] move: ' . $e->getMessage());
        }
    }
    header('Location: /leadtabo/crm.php', true, 303);
    exit;
}

// ── Leads laden ─────────────────────────────────────────────────────
$leads = [];
try {
    $leads = Db::query(
        'SELECT id, name, email, phone, summary, budget, timing, lead_score, pipeline, created_at
         FROM leadtabo_qualified_leads WHERE tenant_id = ?
         ORDER BY FIELD(pipeline, "neu","kontaktiert","termin","gewonnen","verloren"),
                  lead_score DESC, created_at DESC
         LIMIT 200',
        [$tenantId]
    );
} catch (\Throwable $e) {
    error_log('[Leadtabo crm] load: ' . $e->getMessage());
}

$stages = [
    'neu'         => ['Neu', '#00d4a8'],
    'kontaktiert' => ['Kontaktiert', '#4a9eff'],
    'termin'      => ['Termin', '#ffc107'],
    'gewonnen'    => ['Gewonnen', '#2ecc71'],
    'verloren'    => ['Verloren', '#888'],
];
$counts = array_fill_keys(array_keys($stages), 0);
foreach ($leads as $l) {
    if (isset($counts[$l->pipeline])) {
        $counts[$l->pipeline]++;
    }
}

function lt_score_color(int $s): string
{
    if ($s >= 70) return '#2ecc71';
    if ($s >= 50) return '#ffc107';
    return '#ff8a8a';
}

header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Leads — Leadtabo</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;background:#0a0a0f;color:#f4f4f8;line-height:1.55;-webkit-font-smoothing:antialiased}
.container{max-width:880px;margin:0 auto;padding:0 18px}
.topbar{padding:16px 0;border-bottom:1px solid rgba(255,255,255,.06);background:rgba(10,10,15,.85);backdrop-filter:blur(10px);position:sticky;top:0;z-index:50}
.topbar-inner{display:flex;justify-content:space-between;align-items:center}
.logo{font-weight:700;font-size:20px;letter-spacing:-.5px}
.logo span{color:#00d4a8}
.logo a{color:inherit;text-decoration:none}
.nav a{color:rgba(255,255,255,.6);font-size:13px;text-decoration:none;margin-left:14px}
.nav a:hover{color:#fff}
h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:28px 0 4px}
.sub{color:rgba(255,255,255,.55);font-size:14px;margin-bottom:20px}
.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:20px}
.tab{padding:6px 12px;border-radius:100px;font-size:12px;font-weight:600;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);color:rgba(255,255,255,.7)}
.empty{text-align:center;padding:48px 20px;color:rgba(255,255,255,.5);background:linear-gradient(180deg,#15151e,#12121a);border:1px solid rgba(255,255,255,.07);border-radius:16px}
.lead{background:linear-gradient(180deg,#15151e,#12121a);border:1px solid rgba(255,255,255,.07);border-radius:14px;padding:18px;margin-bottom:12px}
.lead-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:8px}
.lead-name{font-size:16px;font-weight:700}
.lead-meta{font-size:13px;color:rgba(255,255,255,.55);margin-top:2px}
.lead-meta a{color:#4a9eff;text-decoration:none}
.score{flex-shrink:0;width:46px;height:46px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:15px;color:#0a0a0f}
.lead-body{font-size:14px;color:rgba(255,255,255,.78);margin:10px 0}
.lead-tags{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}
.tag{font-size:12px;padding:3px 10px;border-radius:6px;background:rgba(255,255,255,.06);color:rgba(255,255,255,.7)}
.stage-row{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
.stage-row form{display:inline}
.stage-btn{font-size:12px;font-weight:600;padding:6px 11px;border-radius:8px;border:1px solid rgba(255,255,255,.12);background:transparent;color:rgba(255,255,255,.6);cursor:pointer;font-family:inherit}
.stage-btn.active{color:#0a0a0f}
.foot{text-align:center;padding:40px 0;color:rgba(255,255,255,.3);font-size:12px}
@media(max-width:600px){.score{width:40px;height:40px;font-size:14px}}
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
    <h1>Deine Leads</h1>
    <div class="sub">Qualifizierte Anfragen aus deinem KI-Assistenten — nach Qualität sortiert.</div>

    <div class="tabs">
        <?php foreach ($stages as $key => [$label, $color]): ?>
        <span class="tab"><?= htmlspecialchars($label) ?>: <strong><?= (int)$counts[$key] ?></strong></span>
        <?php endforeach; ?>
    </div>

    <?php if (empty($leads)): ?>
    <div class="empty">
        Noch keine qualifizierten Leads.<br>
        Sobald dein KI-Assistent Anfragen qualifiziert, erscheinen sie hier.
    </div>
    <?php else: ?>
        <?php foreach ($leads as $l):
            $score = (int)($l->lead_score ?? 0);
            $stageColor = $stages[$l->pipeline][1] ?? '#888';
        ?>
        <div class="lead" style="border-left:3px solid <?= $stageColor ?>">
            <div class="lead-top">
                <div>
                    <div class="lead-name"><?= htmlspecialchars($l->name ?: 'Unbekannt') ?></div>
                    <div class="lead-meta">
                        <?php if ($l->email): ?><a href="mailto:<?= htmlspecialchars($l->email) ?>"><?= htmlspecialchars($l->email) ?></a><?php endif; ?>
                        <?php if ($l->phone): ?> · <a href="tel:<?= htmlspecialchars($l->phone) ?>"><?= htmlspecialchars($l->phone) ?></a><?php endif; ?>
                    </div>
                </div>
                <div class="score" style="background:<?= lt_score_color($score) ?>" title="Lead-Score"><?= $score ?></div>
            </div>

            <?php if ($l->summary): ?>
            <div class="lead-body"><?= htmlspecialchars($l->summary) ?></div>
            <?php endif; ?>

            <div class="lead-tags">
                <?php if ($l->budget): ?><span class="tag">💰 <?= htmlspecialchars($l->budget) ?></span><?php endif; ?>
                <?php if ($l->timing): ?><span class="tag">⏱ <?= htmlspecialchars($l->timing) ?></span><?php endif; ?>
                <span class="tag"><?= date('d.m.Y', strtotime($l->created_at)) ?></span>
            </div>

            <div class="stage-row">
                <?php foreach ($stages as $key => [$label, $color]):
                    $isActive = ($l->pipeline === $key);
                ?>
                <form method="POST" action="/leadtabo/crm.php">
                    <input type="hidden" name="lead_id" value="<?= (int)$l->id ?>">
                    <input type="hidden" name="stage" value="<?= htmlspecialchars($key) ?>">
                    <button type="submit" class="stage-btn<?= $isActive ? ' active' : '' ?>"
                            style="<?= $isActive ? 'background:'.$color.';border-color:'.$color : '' ?>">
                        <?= htmlspecialchars($label) ?>
                    </button>
                </form>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<div class="foot">Leadtabo — ein Produkt von Glulando</div>
</body>
</html>
