<?php
/**
 * night-task-cron.php v1.0
 * Integration fuer den Cron-Runner (run.php).
 * Wird im hourly + daily Mode aufgerufen.
 */

/**
 * Hourly: Offene Nacht-Tasks abarbeiten.
 * Laeuft stuendlich — reicht fuer Nacht-Aufgaben voellig aus.
 */
function runNightTasks(): void
{
    try {
        $svc = new \Glulando\Services\AgentTaskService();
        $tasks = $svc->getReadyTasks(5);

        if (empty($tasks)) {
            echo "  NightTasks: Keine offenen\n";
            return;
        }

        $ai = new \Glulando\Services\AiService();
        $cs = new \Glulando\Services\CreditService();
        $db = \Glulando\Core\Database::getInstance();
        $ok = 0; $fail = 0;

        foreach ($tasks as $task) {
            $svc->markRunning($task->id);
            $input = json_decode($task->task_input, true) ?: [];
            $wid = (int)$task->webapp_id;

            try {
                $result = match ($task->task_type) {
                    'analyze_page'    => nightAnalyzePage($ai, $db, $wid, $input),
                    'content_draft'   => nightContentDraft($ai, $wid, $input),
                    'churn_check'     => nightChurnCheck($ai, $db, $wid, $input),
                    'weekly_report'   => nightWeeklyReport($ai, $db, $wid),
                    'credit_forecast' => nightCreditForecast($db, $wid),
                    'rag_gap_scan'    => nightRagGapScan($ai, $db, $wid),
                    'morning_briefing'=> nightMorningBriefing($ai, $db, $wid),
                    default           => ['summary' => 'Unbekannter Task-Typ', '_credits' => 0],
                };

                $creditsUsed = $result['_credits'] ?? (int)$task->credits_estimated;
                unset($result['_credits']);

                if ($creditsUsed > 0) {
                    try { $cs->deductWebapp($wid, "night_task_{$task->task_type}", "Nacht: {$task->task_type}"); }
                    catch (\Throwable $e) { error_log("NightTask credit: {$e->getMessage()}"); }
                }

                $svc->complete($task->id, $result, $creditsUsed);
                $ok++;
            } catch (\Throwable $e) {
                $svc->fail($task->id, $e->getMessage());
                $fail++;
            }
        }

        echo "  NightTasks: {$ok} ok, {$fail} fail\n";
    } catch (\Throwable $e) {
        echo "  NightTasks Error: " . $e->getMessage() . "\n";
    }
}

/**
 * Daily (5-6 Uhr): Morgen-Briefings fuer alle aktiven Admins einplanen.
 */
function scheduleMorningBriefings(): void
{
    try {
        $db = \Glulando\Core\Database::getInstance();
        $svc = new \Glulando\Services\AgentTaskService();

        $webapps = $db->query(
            "SELECT w.id as wid, w.name, wc.balance,
                    (SELECT u.id FROM users u WHERE u.webapp_id = w.id AND u.role = 'admin' LIMIT 1) as admin_id
             FROM webapps w
             JOIN webapp_credits wc ON wc.webapp_id = w.id
             WHERE w.active = 1 AND wc.balance >= 1"
        );

        $queued = 0;
        foreach ($webapps as $wa) {
            if (!$wa->admin_id) continue;

            $exists = $db->queryOne(
                "SELECT id FROM agent_tasks WHERE webapp_id = ? AND task_type = 'morning_briefing'
                 AND DATE(created_at) = CURDATE() AND status IN ('queued','running','completed')",
                [$wa->wid]
            );
            if ($exists) continue;

            $id = $svc->queue((int)$wa->wid, (int)$wa->admin_id, 'morning_briefing', ['auto' => true], null, 1);
            if ($id) $queued++;
        }

        echo "  Briefings: {$queued} eingeplant\n";
    } catch (\Throwable $e) {
        echo "  Briefings Error: " . $e->getMessage() . "\n";
    }
}

// ── Task-Runner Funktionen (kompakt) ─────────────

function nightAnalyzePage(\Glulando\Services\AiService $ai, \Glulando\Core\Database $db, int $wid, array $in): array
{
    $page = $db->queryOne("SELECT title, sections_json FROM landing_pages WHERE id = ? AND webapp_id = ?", [$in['page_id'] ?? 0, $wid]);
    if (!$page) return ['summary' => 'Seite nicht gefunden', '_credits' => 0];
    $sections = json_decode($page->sections_json, true) ?: [];
    $text = nightExtractText($sections);
    $r = $ai->chat("Du bist ein Conversion-Experte. Analysiere diese Salespage, gib 3-5 konkrete Optimierungsvorschlaege. Deutsch, kurz.", [['role' => 'user', 'content' => "Titel: {$page->title}\n{$text}"]], '', $wid, 0.4, 1024);
    return ['summary' => "Analyse \"{$page->title}\": " . mb_substr($r['content'], 0, 120) . '...', 'full_analysis' => $r['content'], '_credits' => 2];
}

function nightContentDraft(\Glulando\Services\AiService $ai, int $wid, array $in): array
{
    $topic = $in['topic'] ?? 'Community-Post';
    $type = $in['content_type'] ?? 'post';
    $count = min((int)($in['count'] ?? 3), 5);
    $r = $ai->chat("Erstelle {$count} verschiedene {$type}-Entwuerfe zum Thema. Nummeriere sie. Deutsch, praxisnah.", [['role' => 'user', 'content' => "Thema: {$topic}"]], '', $wid, 0.8, 2048);
    return ['summary' => "{$count} {$type}-Entwuerfe zu \"{$topic}\"", 'drafts' => $r['content'], '_credits' => $count];
}

function nightChurnCheck(\Glulando\Services\AiService $ai, \Glulando\Core\Database $db, int $wid, array $in): array
{
    $days = (int)($in['inactive_days'] ?? 7);
    $members = $db->query("SELECT id, name, DATEDIFF(NOW(), last_login_at) as days_inactive FROM users WHERE webapp_id = ? AND role = 'member' AND active = 1 AND last_login_at < DATE_SUB(NOW(), INTERVAL ? DAY) ORDER BY days_inactive DESC LIMIT 20", [$wid, $days]);
    if (empty($members)) return ['summary' => "Keine inaktiven Members seit {$days} Tagen", '_credits' => 1];
    $list = array_map(fn($m) => "{$m->name} ({$m->days_inactive}d)", $members);
    $r = $ai->chat("Fuer jeden inaktiven Member: kurze persoenliche Rueckhol-Nachricht. Deutsch, empathisch.", [['role' => 'user', 'content' => implode("\n", $list)]], '', $wid, 0.7, 1500);
    return ['summary' => count($members) . " Members seit {$days}+ Tagen inaktiv", 'members' => array_map(fn($m) => ['id' => $m->id, 'name' => $m->name, 'days' => $m->days_inactive], $members), 'messages' => $r['content'], '_credits' => 2];
}

function nightWeeklyReport(\Glulando\Services\AiService $ai, \Glulando\Core\Database $db, int $wid): array
{
    $s = $db->queryOne("SELECT (SELECT COUNT(*) FROM users WHERE webapp_id=? AND role='member' AND created_at>DATE_SUB(NOW(),INTERVAL 7 DAY)) as nm, (SELECT COUNT(*) FROM users WHERE webapp_id=? AND role='member' AND last_login_at>DATE_SUB(NOW(),INTERVAL 7 DAY)) as am, (SELECT COUNT(*) FROM users WHERE webapp_id=? AND role='member' AND active=1) as tm", [$wid,$wid,$wid]);
    $bal = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id=?", [$wid]);
    $r = $ai->chat("Knapper Wochen-Report (5-8 Saetze). Positives + Handlungsbedarf. Deutsch.", [['role'=>'user','content'=>"Neu: {$s->nm}, Aktiv: {$s->am}, Gesamt: {$s->tm}, Balance: ".($bal->balance??0)]], '', $wid, 0.5, 800);
    return ['summary' => "Report: {$s->nm} neu, {$s->am} aktiv", 'report' => $r['content'], '_credits' => 2];
}

function nightCreditForecast(\Glulando\Core\Database $db, int $wid): array
{
    $spent = $db->queryOne("SELECT COALESCE(SUM(ABS(amount)),0) as t FROM credit_transactions WHERE webapp_id=? AND type='usage' AND created_at>DATE_SUB(NOW(),INTERVAL 7 DAY)", [$wid]);
    $bal = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id=?", [$wid]);
    $ws = max(1,(int)($spent->t??1)); $b = (int)($bal->balance??0); $dl = $ws > 0 ? round(($b/$ws)*7) : 999;
    return ['summary' => "Verbrauch {$ws} Cr/Woche, reicht ca. {$dl} Tage.", 'balance'=>$b, 'weekly_spend'=>$ws, 'days_remaining'=>$dl, '_credits'=>0];
}

function nightRagGapScan(\Glulando\Services\AiService $ai, \Glulando\Core\Database $db, int $wid): array
{
    $qs = $db->query("SELECT content FROM chat_messages WHERE webapp_id=? AND role='user' AND created_at>DATE_SUB(NOW(),INTERVAL 30 DAY) ORDER BY created_at DESC LIMIT 50", [$wid]);
    if (empty($qs)) return ['summary' => 'Zu wenig Chat-Daten', '_credits' => 0];
    $t = implode("\n", array_map(fn($q) => "- {$q->content}", $qs));
    $r = $ai->chat("Analysiere Member-Fragen. Finde 3-5 haeufigste Themen + Wissensluecken. Deutsch.", [['role'=>'user','content'=>$t]], '', $wid, 0.5, 1200);
    return ['summary' => 'RAG-Lueckenanalyse fertig', 'analysis' => $r['content'], '_credits' => 2];
}

function nightMorningBriefing(\Glulando\Services\AiService $ai, \Glulando\Core\Database $db, int $wid): array
{
    $o = $db->queryOne("SELECT (SELECT COUNT(*) FROM users WHERE webapp_id=? AND created_at>DATE_SUB(NOW(),INTERVAL 12 HOUR)) as nm, (SELECT COUNT(*) FROM users WHERE webapp_id=? AND last_login_at>DATE_SUB(NOW(),INTERVAL 12 HOUR)) as ao", [$wid,$wid]);
    $bal = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id=?", [$wid]);
    $r = $ai->chat("Kurzes Morgen-Briefing (3-5 Saetze, motivierend, deutsch). Zusammenfassung + Tipp.", [['role'=>'user','content'=>"12h: {$o->nm} neu, {$o->ao} aktiv. Balance: ".($bal->balance??0)]], '', $wid, 0.6, 600);
    return ['summary' => $r['content'], '_credits' => 1];
}

function nightExtractText(array $sections): string
{
    $t = [];
    foreach ($sections as $s) {
        if (!empty($s['heading'])) $t[] = $s['heading'];
        if (!empty($s['text'])) $t[] = strip_tags($s['text']);
        if (!empty($s['elements']) && is_array($s['elements'])) {
            foreach ($s['elements'] as $el) { if (!empty($el['content'])) $t[] = strip_tags($el['content']); }
        }
    }
    return mb_substr(implode("\n", $t), 0, 3000);
}
