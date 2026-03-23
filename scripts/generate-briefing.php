<?php
/**
 * generate-briefing.php — Naechtliche KI-Analyse fuer alle aktiven WebApps
 * Cronjob: 0 6 * * * php8.5 /home/glulando/htdocs/glulando.de/scripts/generate-briefing.php
 *
 * Sammelt 24h-Events, generiert personalisiertes Admin-Briefing, speichert in DB.
 * Wird morgens beim Login sofort angezeigt (kein Live-KI-Call noetig).
 */

$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (strpos($line, '=') !== false) putenv($line);
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\AiService;

$db = Database::getInstance();
$ai = new AiService();

echo "[Briefing] Start " . date('Y-m-d H:i:s') . "\n";

// Alle aktiven WebApps mit Credits > 0
$webapps = $db->query(
    "SELECT w.id, w.name, w.tenant_id, wc.balance as credits
     FROM webapps w
     JOIN webapp_credits wc ON wc.webapp_id = w.id
     WHERE w.status = 'active' AND wc.balance > 5
     ORDER BY w.id"
);

if (empty($webapps)) {
    echo "[Briefing] Keine aktiven WebApps.\n";
    exit(0);
}

$today = date('Y-m-d');

foreach ($webapps as $wa) {
    $wid = (int) $wa->id;
    $tid = (int) $wa->tenant_id;

    // Bereits generiert?
    $existing = $db->queryOne(
        "SELECT id FROM admin_daily_briefings WHERE webapp_id = ? AND briefing_date = ?",
        [$wid, $today]
    );
    if ($existing) {
        echo "[Briefing] WebApp {$wid} ({$wa->name}) — bereits vorhanden, skip.\n";
        continue;
    }

    echo "[Briefing] WebApp {$wid} ({$wa->name}) — sammle Daten...\n";

    try {
        $snapshot = collectSnapshot($db, $wid, $tid);
        $prompt   = buildBriefingPrompt($snapshot, $wa->name);
        $admin    = $db->queryOne(
            "SELECT first_name, name FROM users WHERE tenant_id = ? AND role = 'admin' LIMIT 1",
            [$tid]
        );
        $adminName = $admin->first_name ?? ($admin->name ?? 'Admin');

        $model  = $ai->resolveModel($wid, 'coaching');
        $result = $ai->chat(
            $prompt,
            [['role' => 'user', 'content' => "Erstelle das Morgen-Briefing fuer {$adminName}."]],
            $model, $wid, 0.75, 800
        );

        $db->insert(
            "INSERT INTO admin_daily_briefings (webapp_id, briefing_date, snapshot_json, briefing_text, model_used, tokens_used)
             VALUES (?, ?, ?, ?, ?, ?)",
            [$wid, $today, json_encode($snapshot, JSON_UNESCAPED_UNICODE), $result['content'], $result['model'], $result['tokens_used']]
        );

        echo "[OK] WebApp {$wid} — Briefing gespeichert ({$result['model']}, {$result['tokens_used']} Tokens)\n";

    } catch (\Throwable $e) {
        echo "[FAIL] WebApp {$wid}: " . $e->getMessage() . "\n";
    }
}

echo "[Briefing] Fertig " . date('Y-m-d H:i:s') . "\n";

/* ── Daten sammeln ───────────────────────────────────────────── */

function collectSnapshot(Database $db, int $wid, int $tid): array
{
    // Members
    $m = $db->queryOne(
        "SELECT COUNT(*) as total,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) as new_24h,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as new_7d,
                SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) as active_24h,
                SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d,
                SUM(CASE WHEN last_login_at < DATE_SUB(NOW(), INTERVAL 14 DAY) OR last_login_at IS NULL THEN 1 ELSE 0 END) as inactive_14d
         FROM users WHERE tenant_id = ? AND role IN ('member','free')", [$tid]
    );

    // Neue Members (Namen)
    $newMembers = $db->query(
        "SELECT name, first_name, email, created_at FROM users
         WHERE tenant_id = ? AND role IN ('member','free') AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
         ORDER BY created_at DESC LIMIT 5", [$tid]
    );
    $newNames = array_map(fn($r) => ($r->first_name ?? $r->name ?? $r->email), $newMembers ?: []);

    // Content
    $c = $db->queryOne(
        "SELECT (SELECT COUNT(*) FROM courses WHERE webapp_id=? AND status='published') as courses,
                (SELECT COUNT(*) FROM webinars WHERE webapp_id=?) as webinars,
                (SELECT COUNT(*) FROM funnels WHERE webapp_id=?) as funnels,
                (SELECT COUNT(*) FROM landing_pages WHERE webapp_id=?) as lps",
        [$wid, $wid, $wid, $wid]
    );

    // Aktivitaet 24h
    $act = $db->queryOne(
        "SELECT (SELECT COUNT(*) FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)) as posts_24h,
                (SELECT COUNT(*) FROM comments WHERE post_id IN (SELECT id FROM posts WHERE webapp_id=?) AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)) as comments_24h,
                (SELECT COUNT(*) FROM chat_messages WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)) as chats_24h,
                (SELECT COUNT(*) FROM support_tickets WHERE webapp_id=? AND status='open') as open_tickets",
        [$wid, $wid, $wid, $wid]
    );

    // Credits
    $cr = $db->queryOne(
        "SELECT wc.balance,
                COALESCE(SUM(CASE WHEN ct.type='usage' AND ct.created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR) THEN ABS(ct.amount) ELSE 0 END),0) as used_24h,
                COALESCE(SUM(CASE WHEN ct.type='usage' AND ct.created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) THEN ABS(ct.amount) ELSE 0 END),0) as used_7d
         FROM webapp_credits wc
         LEFT JOIN credit_transactions ct ON ct.webapp_id=wc.webapp_id
         WHERE wc.webapp_id=? GROUP BY wc.balance", [$wid]
    );

    // Kurs-Fortschritt
    $topCourses = $db->query(
        "SELECT c.title, COUNT(DISTINCT cp.user_id) as enrolled,
                ROUND(AVG(cp.progress_percent)) as avg_progress,
                SUM(CASE WHEN cp.completed=1 THEN 1 ELSE 0 END) as completions
         FROM courses c LEFT JOIN course_progress cp ON cp.course_id=c.id
         WHERE c.webapp_id=? AND c.status='published'
         GROUP BY c.id, c.title ORDER BY enrolled DESC LIMIT 5", [$wid]
    );

    // Funnel-Leads 24h
    $fl = $db->queryOne(
        "SELECT COUNT(*) as leads_24h FROM funnel_leads WHERE webapp_id=? AND entered_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)", [$wid]
    );

    // Credit-Transaktionen nach Feature (Top 5)
    $topFeatures = $db->query(
        "SELECT feature_key, SUM(ABS(amount)) as total_used, COUNT(*) as cnt
         FROM credit_transactions
         WHERE webapp_id=? AND type='usage' AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)
         GROUP BY feature_key ORDER BY total_used DESC LIMIT 5", [$wid]
    );

    // Anomalien
    $anomalies = [];
    $bal = (int)($cr->balance ?? 0);
    if ($bal > 0 && $bal < 50)  $anomalies[] = "Nur {$bal} Credits verbleibend!";
    if ($bal === 0)             $anomalies[] = "DRINGEND: 0 Credits — KI-Features gesperrt.";
    if ((int)($act->open_tickets ?? 0) > 0) $anomalies[] = (int)$act->open_tickets . " offene Support-Tickets.";
    if ((int)($c->courses ?? 0) === 0)      $anomalies[] = "Kein Kurs veroeffentlicht.";
    if ((int)($c->funnels ?? 0) === 0)      $anomalies[] = "Kein Funnel aktiv.";
    $inactive = (int)($m->inactive_14d ?? 0);
    if ($inactive > 0) $anomalies[] = "{$inactive} Members seit 14+ Tagen inaktiv.";

    return [
        'members_total'     => (int)($m->total ?? 0),
        'members_new_24h'   => (int)($m->new_24h ?? 0),
        'members_new_7d'    => (int)($m->new_7d ?? 0),
        'members_active_24h'=> (int)($m->active_24h ?? 0),
        'members_active_7d' => (int)($m->active_7d ?? 0),
        'members_inactive'  => $inactive,
        'new_member_names'  => $newNames,
        'courses'           => (int)($c->courses ?? 0),
        'webinars'          => (int)($c->webinars ?? 0),
        'funnels'           => (int)($c->funnels ?? 0),
        'landing_pages'     => (int)($c->lps ?? 0),
        'posts_24h'         => (int)($act->posts_24h ?? 0),
        'comments_24h'      => (int)($act->comments_24h ?? 0),
        'chats_24h'         => (int)($act->chats_24h ?? 0),
        'leads_24h'         => (int)($fl->leads_24h ?? 0),
        'open_tickets'      => (int)($act->open_tickets ?? 0),
        'credits_balance'   => $bal,
        'credits_used_24h'  => (int)($cr->used_24h ?? 0),
        'credits_used_7d'   => (int)($cr->used_7d ?? 0),
        'top_courses'       => array_map(fn($tc) => $tc->title.': '.(int)$tc->enrolled.' Teilnehmer, '.$tc->avg_progress.'% Avg, '.(int)$tc->completions.' fertig', $topCourses ?: []),
        'top_features'      => array_map(fn($f) => $f->feature_key.': '.(int)$f->total_used.' Credits ('.(int)$f->cnt.'x)', $topFeatures ?: []),
        'anomalies'         => $anomalies,
    ];
}

function buildBriefingPrompt(array $s, string $appName): string
{
    $now = new DateTime('now', new DateTimeZone('Europe/Berlin'));
    $days = ['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'];
    $timeLabel = $days[(int)$now->format('w')] . ', ' . $now->format('d.m.Y');

    $lines = [
        "=== NACHT-ANALYSE fuer {$appName} ({$timeLabel}) ===",
        "",
        "MEMBERS: {$s['members_total']} gesamt | {$s['members_new_24h']} neu (24h) | {$s['members_active_24h']} aktiv (24h) | {$s['members_active_7d']} aktiv (7d) | {$s['members_inactive']} inaktiv (14d+)",
    ];
    if (!empty($s['new_member_names'])) $lines[] = "Neue Members: " . implode(', ', $s['new_member_names']);
    $lines[] = "CONTENT: {$s['courses']} Kurse | {$s['webinars']} Webinare | {$s['funnels']} Funnels | {$s['landing_pages']} Landing Pages";
    $lines[] = "AKTIVITAET (24h): {$s['posts_24h']} Posts | {$s['comments_24h']} Kommentare | {$s['chats_24h']} KI-Chats | {$s['leads_24h']} Funnel-Leads";
    $lines[] = "CREDITS: {$s['credits_balance']} Guthaben | {$s['credits_used_24h']} verbraucht (24h) | {$s['credits_used_7d']} verbraucht (7d)";
    if (!empty($s['top_courses'])) $lines[] = "TOP-KURSE:\n- " . implode("\n- ", $s['top_courses']);
    if (!empty($s['top_features'])) $lines[] = "CREDIT-VERBRAUCH NACH FEATURE (24h):\n- " . implode("\n- ", $s['top_features']);
    if (!empty($s['anomalies'])) $lines[] = "!!! PRIORITAETEN !!!\n- " . implode("\n- ", $s['anomalies']);

    $dataBlock = implode("\n", $lines);

    return <<<PROMPT
Du bist ein Business-Intelligence-Assistent fuer einen Online-Coach/Creator.
Erstelle ein kurzes, priorisiertes Morgen-Briefing basierend auf den Nacht-Daten.

REGELN:
- Deutsch, du-Form. Direkt, keine generischen Floskeln.
- Starte mit der wichtigsten Zahl/Entwicklung des Tages.
- Dann: Was ist ueber Nacht passiert? (Neue Members, Aktivitaet, Credit-Verbrauch)
- Dann: 2-3 priorisierte Handlungsempfehlungen fuer den Tag.
- Anomalien/Probleme ZUERST nennen.
- Konkrete Zahlen verwenden, nicht vage sein.
- Max 200 Woerter. Kein Markdown-Header-Spam.
- Abschluss: 2-3 Aktions-Chips als ##ACTIONS##[{{"label":"...","action":"navigate","target":"ROUTE"}}]##ACTIONS##
- Erlaubte Routen: /admin/members, /admin/courses, /admin/funnels, /admin/credits, /admin/analytics, /admin/support, /admin/webinars, /admin/push, /admin/contentflow
- action="followup": target ist ein Folgeprompt-Text.
- Max 3 Aktionen.

{$dataBlock}
PROMPT;
}
