<?php
/**
 * Leadtabo — SuperAdmin-Panel
 * Path: public/leadtabo/superadmin.php
 *
 * NUR für Michael (Betreiber). Schutz per Token aus .env:
 *   LEADTABO_ADMIN_TOKEN=<langes-zufalls-token>
 *
 * Login:  /leadtabo/superadmin.php?key=DEIN_TOKEN  → setzt Admin-Session
 * Logout: /leadtabo/superadmin.php?logout=1
 * Tabs:   ?tab=overview|leads|tenants|quali
 *
 * Version: 1.0
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';

use Leadtabo\Config;
use Leadtabo\Db;

// ── Eigene Admin-Session (getrennt von Owner-Auth) ──────────────────
if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('LEADTABO_ADMIN');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/leadtabo', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

$adminToken = getenv('LEADTABO_ADMIN_TOKEN') ?: '';

// Logout
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: /leadtabo/superadmin.php', true, 302);
    exit;
}

// Login per ?key=
if (isset($_GET['key']) && $adminToken !== '') {
    if (hash_equals($adminToken, (string)$_GET['key'])) {
        session_regenerate_id(true);
        $_SESSION['lt_admin'] = true;
        Db::audit('admin.login_ok', []);
    } else {
        Db::audit('admin.login_failed', [], null, null, 'warn');
    }
    header('Location: /leadtabo/superadmin.php', true, 302);
    exit;
}

$isAdmin = !empty($_SESSION['lt_admin']);

// ── Nicht eingeloggt → Login-Hinweis ────────────────────────────────
if (!$isAdmin) {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex, nofollow');
    $configured = $adminToken !== '';
    ?>
    <!DOCTYPE html><html lang="de"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow"><title>Leadtabo Admin</title>
    <style>body{font-family:-apple-system,system-ui,sans-serif;background:#0a0a0f;color:#f4f4f8;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:24px;margin:0}
    .c{max-width:420px;text-align:center}.c h1{font-size:22px;margin-bottom:12px}.c p{color:#999;font-size:14px;line-height:1.6}
    code{background:#1a1a24;padding:2px 8px;border-radius:6px;color:#00d4a8;font-size:13px}</style></head>
    <body><div class="c"><h1>🔒 Leadtabo Admin</h1>
    <?php if ($configured): ?>
    <p>Zugang nur mit Token:<br><code>/leadtabo/superadmin.php?key=DEIN_TOKEN</code></p>
    <?php else: ?>
    <p>Kein Admin-Token gesetzt. Trage in der <code>.env</code> ein:<br><br><code>LEADTABO_ADMIN_TOKEN=...</code></p>
    <?php endif; ?>
    </div></body></html>
    <?php
    exit;
}

// ── Ab hier: eingeloggt ─────────────────────────────────────────────
$tab = (string)($_GET['tab'] ?? 'overview');

function lt_q(string $sql, array $p = []): array { try { return Db::query($sql, $p); } catch (\Throwable $e) { error_log('[Leadtabo admin] ' . $e->getMessage()); return []; } }
function lt_one(string $sql, array $p = []) { try { return Db::queryOne($sql, $p); } catch (\Throwable $e) { return null; } }
function h($v): string { return htmlspecialchars((string)$v); }

// Kennzahlen
$stats = [
    'leads'      => (int)(lt_one("SELECT COUNT(*) c FROM leadtabo_leads")->c ?? 0),
    'verified'   => (int)(lt_one("SELECT COUNT(*) c FROM leadtabo_leads WHERE verified_at IS NOT NULL")->c ?? 0),
    'tenants'    => (int)(lt_one("SELECT COUNT(*) c FROM leadtabo_tenants")->c ?? 0),
    'active'     => (int)(lt_one("SELECT COUNT(*) c FROM leadtabo_tenants WHERE status='active'")->c ?? 0),
    'founder'    => (int)(lt_one("SELECT COUNT(*) c FROM leadtabo_tenants WHERE plan='founder'")->c ?? 0),
    'quali'      => (int)(lt_one("SELECT COUNT(*) c FROM leadtabo_qualified_leads")->c ?? 0),
];
$founderLeft = Config::FOUNDER_SLOTS_TOTAL - (int)(lt_one("SELECT COUNT(*) c FROM leadtabo_founder_slots WHERE claimed_at IS NOT NULL")->c ?? 0);

header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
?>
<!DOCTYPE html>
<html lang="de"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow"><title>Leadtabo Admin</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,system-ui,sans-serif;background:#0a0a0f;color:#f4f4f8;line-height:1.5;font-size:14px}
.wrap{max-width:1100px;margin:0 auto;padding:0 16px}
.top{display:flex;justify-content:space-between;align-items:center;padding:16px 0;border-bottom:1px solid rgba(255,255,255,.08)}
.logo{font-weight:700;font-size:18px}.logo span{color:#00d4a8}
.top a{color:#999;text-decoration:none;font-size:13px}
.tabs{display:flex;gap:6px;flex-wrap:wrap;margin:20px 0}
.tabs a{padding:8px 16px;border-radius:8px;text-decoration:none;font-size:13px;font-weight:600;color:#999;border:1px solid rgba(255,255,255,.1)}
.tabs a.on{background:#00d4a8;color:#0a0a0f;border-color:#00d4a8}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-bottom:24px}
.card{background:linear-gradient(180deg,#15151e,#12121a);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:16px}
.card .n{font-size:28px;font-weight:800;color:#00d4a8}.card .l{font-size:12px;color:#888;margin-top:2px}
table{width:100%;border-collapse:collapse;font-size:13px}
th,td{text-align:left;padding:10px 8px;border-bottom:1px solid rgba(255,255,255,.06);vertical-align:top}
th{color:#888;font-weight:600;font-size:11px;text-transform:uppercase;letter-spacing:.5px}
td a{color:#4a9eff;text-decoration:none}
.tag{display:inline-block;padding:2px 8px;border-radius:6px;font-size:11px;font-weight:600}
.tag.ok{background:rgba(46,204,113,.15);color:#2ecc71}
.tag.warn{background:rgba(255,193,7,.15);color:#ffc107}
.tag.muted{background:rgba(255,255,255,.08);color:#999}
.empty{padding:40px;text-align:center;color:#888}
.scroll{overflow-x:auto}
h2{font-size:16px;margin:24px 0 12px}
.foot{padding:40px 0;text-align:center;color:#555;font-size:12px}
</style></head>
<body>
<div class="wrap">
    <div class="top">
        <div class="logo">Lead<span>tabo</span> · Admin</div>
        <a href="/leadtabo/superadmin.php?logout=1">Abmelden</a>
    </div>

    <div class="tabs">
        <a href="?tab=overview" class="<?= $tab==='overview'?'on':'' ?>">Übersicht</a>
        <a href="?tab=leads" class="<?= $tab==='leads'?'on':'' ?>">Leads (<?= $stats['leads'] ?>)</a>
        <a href="?tab=tenants" class="<?= $tab==='tenants'?'on':'' ?>">Kunden (<?= $stats['tenants'] ?>)</a>
        <a href="?tab=quali" class="<?= $tab==='quali'?'on':'' ?>">Qual. Leads (<?= $stats['quali'] ?>)</a>
    </div>

    <?php if ($tab === 'overview'): ?>
    <div class="cards">
        <div class="card"><div class="n"><?= $stats['leads'] ?></div><div class="l">Anmeldungen</div></div>
        <div class="card"><div class="n"><?= $stats['verified'] ?></div><div class="l">E-Mail bestätigt</div></div>
        <div class="card"><div class="n"><?= $stats['tenants'] ?></div><div class="l">Sandboxes</div></div>
        <div class="card"><div class="n"><?= $stats['active'] ?></div><div class="l">Zahlende Kunden</div></div>
        <div class="card"><div class="n"><?= $stats['founder'] ?></div><div class="l">Frühvogel</div></div>
        <div class="card"><div class="n"><?= max(0,$founderLeft) ?></div><div class="l">Frühvogel frei</div></div>
        <div class="card"><div class="n"><?= $stats['quali'] ?></div><div class="l">Qualifizierte Leads</div></div>
    </div>
    <h2>Letzte Ereignisse</h2>
    <div class="scroll"><table>
        <tr><th>Zeit</th><th>Event</th><th>Schwere</th></tr>
        <?php $ev = lt_q("SELECT event, severity, created_at FROM leadtabo_audit_log ORDER BY id DESC LIMIT 25");
        if (!$ev): ?><tr><td colspan="3" class="empty">Noch keine Ereignisse.</td></tr><?php endif;
        foreach ($ev as $e): ?>
        <tr><td><?= h(date('d.m. H:i', strtotime($e->created_at))) ?></td><td><?= h($e->event) ?></td>
        <td><span class="tag <?= $e->severity==='warn'?'warn':'muted' ?>"><?= h($e->severity ?: 'info') ?></span></td></tr>
        <?php endforeach; ?>
    </table></div>

    <?php elseif ($tab === 'leads'): ?>
    <div class="scroll"><table>
        <tr><th>ID</th><th>E-Mail</th><th>Firma</th><th>Nische</th><th>Status</th><th>Founder</th><th>Datum</th></tr>
        <?php $rows = lt_q("SELECT id,email,company_name,niche,niche_other,status,verified_at,founder_slot,created_at FROM leadtabo_leads ORDER BY id DESC LIMIT 200");
        if (!$rows): ?><tr><td colspan="7" class="empty">Noch keine Anmeldungen.</td></tr><?php endif;
        foreach ($rows as $r):
            $niche = $r->niche === '__other' ? ($r->niche_other ?: 'Sonstige') : (Config::nicheLabel($r->niche) ?? $r->niche); ?>
        <tr>
            <td><?= (int)$r->id ?></td>
            <td><a href="mailto:<?= h($r->email) ?>"><?= h($r->email) ?></a></td>
            <td><?= h($r->company_name) ?></td>
            <td><?= h($niche) ?></td>
            <td><?php if ($r->verified_at): ?><span class="tag ok">bestätigt</span><?php else: ?><span class="tag warn"><?= h($r->status) ?></span><?php endif; ?></td>
            <td><?= $r->founder_slot ? '#'.(int)$r->founder_slot : '–' ?></td>
            <td><?= h(date('d.m.Y H:i', strtotime($r->created_at))) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>

    <?php elseif ($tab === 'tenants'): ?>
    <div class="scroll"><table>
        <tr><th>ID</th><th>Slug</th><th>Firma</th><th>E-Mail</th><th>Plan</th><th>Status</th><th>Leads</th><th>Erstellt</th></tr>
        <?php $rows = lt_q("SELECT t.id,t.slug,t.company_name,t.owner_email,t.plan,t.status,t.created_at,
                (SELECT COUNT(*) FROM leadtabo_qualified_leads q WHERE q.tenant_id=t.id) AS leads
                FROM leadtabo_tenants t ORDER BY t.id DESC LIMIT 200");
        if (!$rows): ?><tr><td colspan="8" class="empty">Noch keine Sandboxes.</td></tr><?php endif;
        foreach ($rows as $r): ?>
        <tr>
            <td><?= (int)$r->id ?></td>
            <td><a href="/leadtabo/qualify.php?s=<?= urlencode($r->slug) ?>" target="_blank"><?= h($r->slug) ?></a></td>
            <td><?= h($r->company_name) ?></td>
            <td><?= h($r->owner_email) ?></td>
            <td><span class="tag muted"><?= h($r->plan) ?></span></td>
            <td><span class="tag <?= $r->status==='active'?'ok':'muted' ?>"><?= h($r->status) ?></span></td>
            <td><?= (int)$r->leads ?></td>
            <td><?= h(date('d.m.Y', strtotime($r->created_at))) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>

    <?php else: // quali ?>
    <div class="scroll"><table>
        <tr><th>ID</th><th>Kunde</th><th>Name</th><th>Kontakt</th><th>Score</th><th>Pipeline</th><th>Datum</th></tr>
        <?php $rows = lt_q("SELECT q.id,q.name,q.email,q.phone,q.lead_score,q.pipeline,q.created_at,t.company_name AS tenant
                FROM leadtabo_qualified_leads q LEFT JOIN leadtabo_tenants t ON t.id=q.tenant_id
                ORDER BY q.id DESC LIMIT 200");
        if (!$rows): ?><tr><td colspan="7" class="empty">Noch keine qualifizierten Leads.</td></tr><?php endif;
        foreach ($rows as $r): ?>
        <tr>
            <td><?= (int)$r->id ?></td>
            <td><?= h($r->tenant) ?></td>
            <td><?= h($r->name ?: '–') ?></td>
            <td><?php if ($r->email): ?><a href="mailto:<?= h($r->email) ?>"><?= h($r->email) ?></a><?php elseif ($r->phone): ?><?= h($r->phone) ?><?php else: ?>–<?php endif; ?></td>
            <td><strong><?= (int)$r->lead_score ?></strong></td>
            <td><span class="tag muted"><?= h($r->pipeline) ?></span></td>
            <td><?= h(date('d.m.Y H:i', strtotime($r->created_at))) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>

    <div class="foot">Leadtabo Admin · nur für den Betreiber</div>
</div>
</body></html>
