<?php
/**
 * night-task-cron.php v2.2
 * v2.2 30.07.2026: nightMorningBriefing() liefert jetzt HANDLUNGSEMPFEHLUNGEN
 *      statt Floskeln. Vorher bekam die KI nur 3 Werte (neue Member, aktive
 *      Member, Credit-Balance) — Ergebnis war entsprechend leer:
 *      "Die Nacht-KI hat 4 aktive Punkte identifiziert... Balance 996.830 —
 *      ein tolles Fundament!". Der Credit-Stand als Erfolgsmeldung ist zudem
 *      irrefuehrend (Guthaben != Umsatz).
 *      Jetzt: echte Geschaeftszahlen (neue/aktive/inaktive Member, Posts 24h,
 *      Kurs-Einschreibungen + Produktkaeufe 7 Tage inkl. Vorwochen-Vergleich,
 *      offene Support-Tickets) + Prompt auf genau 3 priorisierte Massnahmen.
 *      Credit-Stand fliegt aus dem Prompt raus.
 *      Alle Kennzahlen fail-silent (Default 0), damit das Briefing nie an
 *      einer einzelnen Query stirbt.
 * v2.1 30.07.2026: BUGFIX — die gesamte Nacht-KI hat NIE gelaufen.
 *      agent_tasks war komplett leer (0 Zeilen, last_task = NULL).
 *      Ursachen (jeweils Spalten, die es nicht gibt):
 *        1) scheduleMorningBriefings(): "WHERE w.active = 1" — webapps hat
 *           kein active, die Spalte heisst status ('active').
 *        2) scheduleMorningBriefings(): admin_id via "u.webapp_id = w.id" —
 *           users hat kein webapp_id. Admin haengt ueber tenant_id am Tenant.
 *        -> Exception vor dem ersten queue() -> kein einziger Task eingeplant.
 *      Zusaetzlich dieselbe Spalten-Falle in nightMorningBriefing(),
 *      nightChurnCheck() und nightWeeklyReport() gefixt.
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

/**
 * v2.2: Kennzahlen-Block fuer das Briefing. Jede Zahl fail-silent (Default 0),
 * damit eine einzelne fehlschlagende Query nicht das ganze Briefing kippt.
 * Alle Spalten gegen information_schema verifiziert (30.07.2026).
 */
function nightBriefingMetrics(\Glulando\Core\Database $db, int $wid): array
{
    $m = [
        'new_24h'=>0,'new_7d'=>0,'active_24h'=>0,'active_7d'=>0,'total'=>0,
        'inactive_14d'=>0,'posts_24h'=>0,'posts_human_24h'=>0,
        'enroll_7d'=>0,'enroll_prev_7d'=>0,'buys_7d'=>0,'buys_prev_7d'=>0,
        'tickets_open'=>0,
    ];
    $mem = "FROM user_community_memberships m JOIN users u ON u.id=m.user_id
            WHERE m.webapp_id=? AND u.role NOT IN ('superadmin','admin')";
    try {
        $r = $db->queryOne(
            "SELECT
              (SELECT COUNT(*) {$mem} AND u.created_at>DATE_SUB(NOW(),INTERVAL 24 HOUR)) a,
              (SELECT COUNT(*) {$mem} AND u.created_at>DATE_SUB(NOW(),INTERVAL 7 DAY)) b,
              (SELECT COUNT(*) {$mem} AND u.last_login_at>DATE_SUB(NOW(),INTERVAL 24 HOUR)) c,
              (SELECT COUNT(*) {$mem} AND u.last_login_at>DATE_SUB(NOW(),INTERVAL 7 DAY)) d,
              (SELECT COUNT(*) {$mem} AND u.status='active') e,
              (SELECT COUNT(*) {$mem} AND u.status='active'
                 AND u.last_login_at<DATE_SUB(NOW(),INTERVAL 14 DAY)) f",
            [$wid,$wid,$wid,$wid,$wid,$wid]
        );
        if ($r) {
            $m['new_24h']=(int)$r->a; $m['new_7d']=(int)$r->b;
            $m['active_24h']=(int)$r->c; $m['active_7d']=(int)$r->d;
            $m['total']=(int)$r->e; $m['inactive_14d']=(int)$r->f;
        }
    } catch (\Throwable $e) {}
    try {
        $r = $db->queryOne(
            "SELECT COUNT(*) a, SUM(COALESCE(is_ai_generated,0)=0) b FROM posts
             WHERE webapp_id=? AND created_at>DATE_SUB(NOW(),INTERVAL 24 HOUR)", [$wid]
        );
        if ($r) { $m['posts_24h']=(int)$r->a; $m['posts_human_24h']=(int)$r->b; }
    } catch (\Throwable $e) {}
    try {
        $r = $db->queryOne(
            "SELECT
              (SELECT COUNT(*) FROM course_enrollments WHERE webapp_id=? AND enrolled_at>DATE_SUB(NOW(),INTERVAL 7 DAY)) a,
              (SELECT COUNT(*) FROM course_enrollments WHERE webapp_id=? AND enrolled_at BETWEEN DATE_SUB(NOW(),INTERVAL 14 DAY) AND DATE_SUB(NOW(),INTERVAL 7 DAY)) b,
              (SELECT COUNT(*) FROM product_user_purchases WHERE webapp_id=? AND purchased_at>DATE_SUB(NOW(),INTERVAL 7 DAY)) c,
              (SELECT COUNT(*) FROM product_user_purchases WHERE webapp_id=? AND purchased_at BETWEEN DATE_SUB(NOW(),INTERVAL 14 DAY) AND DATE_SUB(NOW(),INTERVAL 7 DAY)) d",
            [$wid,$wid,$wid,$wid]
        );
        if ($r) {
            $m['enroll_7d']=(int)$r->a; $m['enroll_prev_7d']=(int)$r->b;
            $m['buys_7d']=(int)$r->c;   $m['buys_prev_7d']=(int)$r->d;
        }
    } catch (\Throwable $e) {}
    try {
        $r = $db->queryOne(
            "SELECT COUNT(*) a FROM support_tickets
             WHERE webapp_id=? AND status IN ('open','in_progress','waiting')", [$wid]
        );
        if ($r) $m['tickets_open']=(int)$r->a;
    } catch (\Throwable $e) {}
    return $m;
}

/**
 * v2.2: Briefing mit echten Geschaeftszahlen + Pflicht zu 3 konkreten
 * Massnahmen. Credit-Stand bewusst NICHT mehr im Prompt (Guthaben ist kein
 * Erfolgsindikator und wurde von der KI als solcher gefeiert).
 * v2.1: Member-Zahlen ueber user_community_memberships statt users.webapp_id.
 */
function nightMorningBriefing(\Glulando\Services\AiService $ai, \Glulando\Core\Database $db, int $wid): array
{
    $m = nightBriefingMetrics($db, $wid);

    // Nacht-Ergebnisse der letzten 12h einfliessen lassen
    $nightResults = $db->query("SELECT task_type, task_result FROM agent_tasks WHERE webapp_id = ? AND status = 'completed' AND completed_at > DATE_SUB(NOW(), INTERVAL 12 HOUR) AND task_type != 'morning_briefing' LIMIT 10", [$wid]) ?: [];
    $nightSummary = '';
    foreach ($nightResults as $nr) {
        $res = json_decode($nr->task_result, true) ?: [];
        $s = $res['summary'] ?? '';
        if ($s) $nightSummary .= "\n- {$nr->task_type}: " . mb_substr($s, 0, 200);
    }

    $prompt =
        "MITGLIEDER\n" .
        "- Gesamt aktiv: {$m['total']}\n" .
        "- Neu: {$m['new_24h']} (24h) / {$m['new_7d']} (7 Tage)\n" .
        "- Eingeloggt: {$m['active_24h']} (24h) / {$m['active_7d']} (7 Tage)\n" .
        "- Seit 14+ Tagen inaktiv: {$m['inactive_14d']}\n\n" .
        "AKTIVITAET\n" .
        "- Posts letzte 24h: {$m['posts_24h']} (davon von echten Mitgliedern: {$m['posts_human_24h']})\n\n" .
        "VERKAEUFE\n" .
        "- Kurs-Einschreibungen: {$m['enroll_7d']} (Vorwoche: {$m['enroll_prev_7d']})\n" .
        "- Produktkaeufe: {$m['buys_7d']} (Vorwoche: {$m['buys_prev_7d']})\n\n" .
        "SUPPORT\n" .
        "- Offene Tickets: {$m['tickets_open']}";
    if ($nightSummary) $prompt .= "\n\nERGEBNISSE DER NACHT-KI:" . $nightSummary;

    $system =
        "Du bist der Betriebsberater des Community-Betreibers. Schreibe ein kurzes Morgen-Briefing auf Deutsch.\n" .
        "AUFBAU:\n" .
        "1) Zwei Saetze Lage: was ist seit gestern passiert (nur Zahlen die wirklich auffallen).\n" .
        "2) Dann GENAU 3 konkrete Massnahmen fuer heute, nummeriert, nach Wirkung sortiert. " .
        "Jede Massnahme: was genau zu tun ist und warum (mit Bezug auf eine konkrete Zahl oben).\n" .
        "REGELN:\n" .
        "- Keine Floskeln wie 'jeder Schritt zaehlt' oder 'lass uns durchstarten'.\n" .
        "- Keine Zahl erfinden. Steht etwas auf 0, benenne das als Problem statt es zu beschoenigen.\n" .
        "- Sind 0 echte Mitglieder-Posts dabei, ist Mitglieder-Aktivierung die wichtigste Massnahme.\n" .
        "- Sind Verkaeufe 0, nenne einen konkreten Schritt zur Reichweite oder Angebots-Sichtbarkeit.\n" .
        "- Maximal 130 Woerter insgesamt.";

    $r = $ai->chat($system, [['role'=>'user','content'=>$prompt]], '', $wid, 0.5, 900);
    return ['summary' => $r['content'], 'metrics' => $m, '_credits' => 1];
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
