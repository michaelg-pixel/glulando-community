<?php
/**
 * night-task-cron.php v2.1
 * v2.1 30.07.2026: BUGFIX — die gesamte Nacht-KI hat NIE gelaufen.
 *      agent_tasks war komplett leer (0 Zeilen, last_task = NULL).
 *      Ursachen (jeweils Spalten, die es nicht gibt):
 *        1) scheduleMorningBriefings(): "WHERE w.active = 1" — webapps hat
 *           kein active, die Spalte heisst status ('active').
 *        2) scheduleMorningBriefings(): admin_id via "u.webapp_id = w.id" —
 *           users hat kein webapp_id. Admin haengt ueber tenant_id am Tenant.
 *        -> Exception vor dem ersten queue() -> kein einziger Task eingeplant
 *           -> Morgen-Briefing, A/B-Auswertung, Funnel-Reparatur,
 *              Umsatz-Prognose, Re-Engagement, Kurs-Analyse: alles tot.
 *      Zusaetzlich dieselbe Spalten-Falle in den Task-Runnern gefixt, die
 *      sonst direkt nach dem Einplanen gescheitert waeren:
 *        - nightMorningBriefing() (users.webapp_id)
 *        - nightChurnCheck()      (users.webapp_id + users.active)
 *        - nightWeeklyReport()    (users.webapp_id + users.active)
 *      Member-Zuordnung laeuft ueber user_community_memberships,
 *      Status ueber u.status = 'active', Member = role NOT IN
 *      ('superadmin','admin') — Member sind je nach Signup 'member' ODER 'free'.
 * v2.0: + Video-Queue, A/B Tests, SEO, E-Mail-Opt, Funnel Repair,
 *         Content Planer, RAG Auto-Index, 3D-Thumbnails, Re-Engagement,
 *         Kurs-Analyse, Umsatz-Prognose
 * Integration fuer den Cron-Runner (run.php).
 */

/**
 * Hourly: Offene Nacht-Tasks + Video-Queue abarbeiten
 */
function runNightTasks(): void
{
    try {
        // ── Video-Queue (fal.ai async) ──
        $vq = new \Glulando\Services\NightVideoQueueService();
        $vs = $vq->processQueue(5);
        if ($vs['submitted'] + $vs['completed'] + $vs['failed'] > 0) {
            echo "  VideoQueue: {$vs['submitted']} sub, {$vs['completed']} done, {$vs['failed']} fail\n";
        }

        // ── Standard Night-Tasks ──
        $svc = new \Glulando\Services\AgentTaskService();
        $tasks = $svc->getReadyTasks(5);
        if (empty($tasks)) { echo "  NightTasks: Keine offenen\n"; return; }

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
                    // ── Bestehende Tasks ──
                    'analyze_page'    => nightAnalyzePage($ai, $db, $wid, $input),
                    'content_draft'   => nightContentDraft($ai, $wid, $input),
                    'churn_check'     => nightChurnCheck($ai, $db, $wid, $input),
                    'weekly_report'   => nightWeeklyReport($ai, $db, $wid),
                    'credit_forecast' => nightCreditForecast($db, $wid),
                    'rag_gap_scan'    => nightRagGapScan($ai, $db, $wid),
                    'morning_briefing'=> nightMorningBriefing($ai, $db, $wid),
                    // ── Neue Tasks v2.0 ──
                    'ab_test_eval'    => nightAbTestEval($wid),
                    'seo_optimize'    => nightSeoOptimize($wid),
                    'email_optimize'  => nightEmailOptimize($wid),
                    'funnel_repair'   => nightFunnelRepair($wid),
                    'revenue_forecast'=> nightRevenueForecast($wid),
                    'content_planner' => nightContentPlanner($wid),
                    'rag_auto_index'  => nightRagAutoIndex($wid),
                    'thumbnails'      => nightThumbnails($wid),
                    'reengagement'    => nightReEngagement($wid),
                    'course_analysis' => nightCourseAnalysis($wid),
                    default           => ['summary' => 'Unbekannter Task-Typ', '_credits' => 0],
                };

                $creditsUsed = $result['_credits'] ?? (int)$task->credits_estimated;
                unset($result['_credits']);
                if ($creditsUsed > 0) {
                    try { $cs->deductWebapp($wid, "night_{$task->task_type}", "Nacht: {$task->task_type}"); }
                    catch (\Throwable $e) {}
                }
                $svc->complete($task->id, $result, $creditsUsed);
                $ok++;
            } catch (\Throwable $e) {
                $svc->fail($task->id, $e->getMessage());
                $fail++;
            }
        }
        echo "  NightTasks: {$ok} ok, {$fail} fail\n";
    } catch (\Throwable $e) { echo "  NightTasks Error: " . $e->getMessage() . "\n"; }
}

/**
 * Daily 5-6 Uhr: Nacht-Jobs fuer ALLE aktiven WebApps einplanen
 *
 * v2.1: w.status statt w.active, Admin ueber tenant_id statt users.webapp_id.
 */
function scheduleMorningBriefings(): void
{
    try {
        $db = \Glulando\Core\Database::getInstance();
        $svc = new \Glulando\Services\AgentTaskService();

        $webapps = $db->query(
            "SELECT w.id as wid, wc.balance,
                    (SELECT u.id FROM users u
                      WHERE u.tenant_id = w.tenant_id AND u.role = 'admin'
                      ORDER BY u.id ASC LIMIT 1) as admin_id
             FROM webapps w JOIN webapp_credits wc ON wc.webapp_id = w.id
             WHERE w.status = 'active' AND wc.balance >= 5"
        );

        $queued = 0;
        foreach ($webapps as $wa) {
            if (!$wa->admin_id) continue;
            $aid = (int)$wa->admin_id;
            $wid = (int)$wa->wid;
            $bal = (int)$wa->balance;

            // Taeglich: Briefing + A/B + Funnel Repair + RAG Index
            $daily = ['morning_briefing','ab_test_eval','funnel_repair','rag_auto_index'];
            foreach ($daily as $type) {
                if (!nightTaskExists($db, $wid, $type)) {
                    $cr = match($type) { 'morning_briefing'=>1, 'ab_test_eval'=>1, 'funnel_repair'=>0, 'rag_auto_index'=>0, default=>1 };
                    if ($bal >= $cr) { $svc->queue($wid, $aid, $type, ['auto'=>true], null, $cr); $queued++; }
                }
            }

            // Woechentlich (Montag): Content Planer + SEO + Revenue + Thumbnails + Re-Engagement + Kurs-Analyse
            if ((int)date('N') === 1) {
                $weekly = ['content_planner','seo_optimize','email_optimize','revenue_forecast','thumbnails','reengagement','course_analysis'];
                foreach ($weekly as $type) {
                    if (!nightTaskExists($db, $wid, $type)) {
                        $cr = match($type) { 'content_planner'=>3, 'seo_optimize'=>3, 'email_optimize'=>2, 'thumbnails'=>5, 'reengagement'=>3, default=>1 };
                        if ($bal >= $cr) { $svc->queue($wid, $aid, $type, ['auto'=>true], null, $cr); $queued++; }
                    }
                }
            }
        }
        echo "  Nacht-Jobs: {$queued} eingeplant\n";
    } catch (\Throwable $e) { echo "  Nacht-Jobs Error: " . $e->getMessage() . "\n"; }
}

function nightTaskExists(\Glulando\Core\Database $db, int $wid, string $type): bool
{
    return (bool)$db->queryOne(
        "SELECT id FROM agent_tasks WHERE webapp_id = ? AND task_type = ?
         AND DATE(created_at) = CURDATE() AND status IN ('queued','running','completed')", [$wid, $type]
    );
}

// ═══ NEUE Task-Runner v2.0 ═══

function nightAbTestEval(int $wid): array {
    return (new \Glulando\Services\NightOptimizationService())->evaluateAbTests($wid);
}
function nightSeoOptimize(int $wid): array {
    return (new \Glulando\Services\NightOptimizationService())->optimizeSeo($wid);
}
function nightEmailOptimize(int $wid): array {
    return (new \Glulando\Services\NightOptimizationService())->optimizeEmails($wid);
}
function nightFunnelRepair(int $wid): array {
    return (new \Glulando\Services\NightOptimizationService())->repairFunnels($wid);
}
function nightRevenueForecast(int $wid): array {
    return (new \Glulando\Services\NightOptimizationService())->revenueForecast($wid);
}
function nightContentPlanner(int $wid): array {
    return (new \Glulando\Services\NightContentService())->planWeeklyContent($wid);
}
function nightRagAutoIndex(int $wid): array {
    return (new \Glulando\Services\NightContentService())->autoIndexRag($wid);
}
function nightThumbnails(int $wid): array {
    return (new \Glulando\Services\NightContentService())->generateMissingThumbnails($wid);
}
function nightReEngagement(int $wid): array {
    return (new \Glulando\Services\NightContentService())->reEngageMembers($wid);
}
function nightCourseAnalysis(int $wid): array {
    return (new \Glulando\Services\NightContentService())->analyzeCoursePerformance($wid);
}

// ═══ BESTEHENDE Task-Runner ═══

function nightAnalyzePage(\Glulando\Services\AiService $ai, \Glulando\Core\Database $db, int $wid, array $in): array
{
    $page = $db->queryOne("SELECT title, sections_json FROM landing_pages WHERE id = ? AND webapp_id = ?", [$in['page_id'] ?? 0, $wid]);
    if (!$page) return ['summary' => 'Seite nicht gefunden', '_credits' => 0];
    $text = nightExtractText(json_decode($page->sections_json, true) ?: []);
    $r = $ai->chat("Du bist ein Conversion-Experte. Analysiere diese Salespage, gib 3-5 konkrete Optimierungsvorschlaege. Deutsch, kurz.", [['role' => 'user', 'content' => "Titel: {$page->title}\n{$text}"]], '', $wid, 0.4, 1024);
    return ['summary' => "Analyse \"{$page->title}\": " . mb_substr($r['content'], 0, 120) . '...', 'full_analysis' => $r['content'], '_credits' => 2];
}

function nightContentDraft(\Glulando\Services\AiService $ai, int $wid, array $in): array
{
    $topic = $in['topic'] ?? 'Community-Post'; $type = $in['content_type'] ?? 'post'; $count = min((int)($in['count'] ?? 3), 5);
    $r = $ai->chat("Erstelle {$count} verschiedene {$type}-Entwuerfe zum Thema. Nummeriere sie. Deutsch, praxisnah.", [['role' => 'user', 'content' => "Thema: {$topic}"]], '', $wid, 0.8, 2048);
    return ['summary' => "{$count} {$type}-Entwuerfe zu \"{$topic}\"", 'drafts' => $r['content'], '_credits' => $count];
}

/** v2.1: Member ueber user_community_memberships, u.status statt u.active. */
function nightChurnCheck(\Glulando\Services\AiService $ai, \Glulando\Core\Database $db, int $wid, array $in): array
{
    $days = (int)($in['inactive_days'] ?? 7);
    $members = $db->query(
        "SELECT u.id, u.name, DATEDIFF(NOW(), u.last_login_at) as days_inactive
         FROM user_community_memberships m
         JOIN users u ON u.id = m.user_id
         WHERE m.webapp_id = ? AND u.status = 'active'
           AND u.role NOT IN ('superadmin','admin')
           AND u.last_login_at < DATE_SUB(NOW(), INTERVAL ? DAY)
         ORDER BY days_inactive DESC LIMIT 20",
        [$wid, $days]
    );
    if (empty($members)) return ['summary' => "Keine inaktiven Members seit {$days} Tagen", '_credits' => 1];
    $list = array_map(fn($m) => "{$m->name} ({$m->days_inactive}d)", $members);
    $r = $ai->chat("Fuer jeden inaktiven Member: kurze persoenliche Rueckhol-Nachricht. Deutsch, empathisch.", [['role' => 'user', 'content' => implode("\n", $list)]], '', $wid, 0.7, 1500);
    return ['summary' => count($members) . " Members seit {$days}+ Tagen inaktiv", 'messages' => $r['content'], '_credits' => 2];
}

/** v2.1: Member-Zahlen ueber user_community_memberships. */
function nightWeeklyReport(\Glulando\Services\AiService $ai, \Glulando\Core\Database $db, int $wid): array
{
    $s = $db->queryOne(
        "SELECT
          (SELECT COUNT(*) FROM user_community_memberships m JOIN users u ON u.id=m.user_id
            WHERE m.webapp_id=? AND u.role NOT IN ('superadmin','admin')
              AND u.created_at>DATE_SUB(NOW(),INTERVAL 7 DAY)) as nm,
          (SELECT COUNT(*) FROM user_community_memberships m JOIN users u ON u.id=m.user_id
            WHERE m.webapp_id=? AND u.role NOT IN ('superadmin','admin')
              AND u.last_login_at>DATE_SUB(NOW(),INTERVAL 7 DAY)) as am,
          (SELECT COUNT(*) FROM user_community_memberships m JOIN users u ON u.id=m.user_id
            WHERE m.webapp_id=? AND u.role NOT IN ('superadmin','admin')
              AND u.status='active') as tm",
        [$wid,$wid,$wid]
    );
    $bal = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id=?", [$wid]);
    $r = $ai->chat("Knapper Wochen-Report (5-8 Saetze). Positives + Handlungsbedarf. Deutsch.", [['role'=>'user','content'=>"Neu: {$s->nm}, Aktiv: {$s->am}, Gesamt: {$s->tm}, Balance: ".($bal->balance??0)]], '', $wid, 0.5, 800);
    return ['summary' => "Report: {$s->nm} neu, {$s->am} aktiv", 'report' => $r['content'], '_credits' => 2];
}

function nightCreditForecast(\Glulando\Core\Database $db, int $wid): array
{
    $spent = $db->queryOne("SELECT COALESCE(SUM(ABS(amount)),0) as t FROM credit_transactions WHERE webapp_id=? AND type IN ('usage','debit') AND created_at>DATE_SUB(NOW(),INTERVAL 7 DAY)", [$wid]);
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

/** v2.1: Neu-/Aktiv-Zahlen ueber user_community_memberships statt users.webapp_id. */
function nightMorningBriefing(\Glulando\Services\AiService $ai, \Glulando\Core\Database $db, int $wid): array
{
    $o = $db->queryOne(
        "SELECT
          (SELECT COUNT(*) FROM user_community_memberships m JOIN users u ON u.id=m.user_id
            WHERE m.webapp_id=? AND u.created_at>DATE_SUB(NOW(),INTERVAL 12 HOUR)) as nm,
          (SELECT COUNT(*) FROM user_community_memberships m JOIN users u ON u.id=m.user_id
            WHERE m.webapp_id=? AND u.last_login_at>DATE_SUB(NOW(),INTERVAL 12 HOUR)) as ao",
        [$wid,$wid]
    );
    $bal = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id=?", [$wid]);

    // v2.0: Nacht-Ergebnisse einfliessen lassen
    $nightResults = $db->query("SELECT task_type, task_result FROM agent_tasks WHERE webapp_id = ? AND status = 'completed' AND completed_at > DATE_SUB(NOW(), INTERVAL 12 HOUR) AND task_type != 'morning_briefing' LIMIT 10", [$wid]) ?: [];
    $nightSummary = '';
    foreach ($nightResults as $nr) {
        $res = json_decode($nr->task_result, true) ?: [];
        $s = $res['summary'] ?? '';
        if ($s) $nightSummary .= "\n- {$nr->task_type}: {$s}";
    }

    $prompt = "12h: {$o->nm} neu, {$o->ao} aktiv. Balance: ".($bal->balance??0);
    if ($nightSummary) $prompt .= "\n\nNacht-KI hat folgendes erledigt:" . $nightSummary;

    $r = $ai->chat("Kurzes Morgen-Briefing (5-8 Saetze, motivierend, deutsch). Zusammenfassung + was die Nacht-KI erledigt hat + Tipp fuer heute.", [['role'=>'user','content'=>$prompt]], '', $wid, 0.6, 800);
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
