<?php
/**
 * NightTaskRunner v1.1
 * CLI-Script — wird via Cron alle 15 Min ausgefuehrt.
 * Arbeitet die agent_tasks Queue ab.
 *
 * Cron: */15 * * * * php /home/glulando/htdocs/glulando.de/cli/night-task-runner.php >> /tmp/night-tasks.log 2>&1
 * Lock-File verhindert parallele Ausfuehrung.
 *
 * v1.1: CreditService Fix, credit_transactions statt webapp_credits fuer Spend-Queries
 */

$lockFile = '/tmp/glulando-night-tasks.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 600) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

require_once __DIR__ . '/../vendor/autoload.php';
$dotenv = \Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

use Glulando\Services\AgentTaskService;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Core\Database;

$taskService = new AgentTaskService();
$ai = new AiService();
$cs = new CreditService();
$db = Database::getInstance();

$tasks = $taskService->getReadyTasks(5);
if (empty($tasks)) {
    @unlink($lockFile);
    exit(0);
}

foreach ($tasks as $task) {
    $taskService->markRunning($task->id);
    $input = json_decode($task->task_input, true) ?: [];
    $wid = (int)$task->webapp_id;

    try {
        $result = match ($task->task_type) {
            'analyze_page'    => runAnalyzePage($ai, $db, $wid, $input),
            'content_draft'   => runContentDraft($ai, $db, $wid, $input),
            'churn_check'     => runChurnCheck($ai, $db, $wid, $input),
            'weekly_report'   => runWeeklyReport($ai, $db, $wid),
            'credit_forecast' => runCreditForecast($db, $wid),
            'rag_gap_scan'    => runRagGapScan($ai, $db, $wid),
            'morning_briefing'=> runMorningBriefing($ai, $db, $wid),
            default           => ['summary' => 'Unbekannter Task-Typ'],
        };

        $creditsUsed = $result['_credits'] ?? (int)$task->credits_estimated;
        unset($result['_credits']);

        // Credits abziehen via Feature-Key
        $featureKey = "night_task_{$task->task_type}";
        if ($creditsUsed > 0) {
            try {
                $cs->deductWebapp($wid, $featureKey, "Nacht-Aufgabe: {$task->task_type}");
            } catch (\Throwable $e) {
                error_log("NightTask credit deduct failed: {$e->getMessage()}");
            }
        }

        $taskService->complete($task->id, $result, $creditsUsed);
        echo date('Y-m-d H:i:s') . " OK task#{$task->id} [{$task->task_type}] {$creditsUsed}cr\n";

    } catch (\Throwable $e) {
        $taskService->fail($task->id, $e->getMessage());
        echo date('Y-m-d H:i:s') . " FAIL task#{$task->id}: {$e->getMessage()}\n";
    }
}

@unlink($lockFile);

// ── Task-Funktionen ──────────────────────────────────────

function runAnalyzePage(AiService $ai, Database $db, int $wid, array $input): array
{
    $pageId = $input['page_id'] ?? 0;
    $page = $db->queryOne("SELECT title, slug, sections_json FROM landing_pages WHERE id = ? AND webapp_id = ?", [$pageId, $wid]);
    if (!$page) return ['summary' => 'Seite nicht gefunden'];

    $sections = json_decode($page->sections_json, true) ?: [];
    $pageText = extractTextFromSections($sections);

    $resp = $ai->chat(
        "Du bist ein Conversion-Experte. Analysiere diese Salespage und gib 3-5 konkrete Optimierungsvorschlaege. Antworte auf Deutsch, kurz und praezise.",
        [['role' => 'user', 'content' => "Seitentitel: {$page->title}\nInhalt:\n{$pageText}"]],
        '', $wid, 0.4, 1024
    );

    return ['summary' => "Analyse fuer \"{$page->title}\": " . mb_substr($resp['content'], 0, 120) . '...', 'full_analysis' => $resp['content'], '_credits' => 2];
}

function runContentDraft(AiService $ai, Database $db, int $wid, array $input): array
{
    $topic = $input['topic'] ?? 'Community-Post';
    $type = $input['content_type'] ?? 'post';
    $count = min((int)($input['count'] ?? 3), 5);

    $resp = $ai->chat(
        "Du bist ein Content-Stratege. Erstelle {$count} verschiedene {$type}-Entwuerfe zum Thema. Nummeriere sie. Deutsch, praxisnah, engagierend.",
        [['role' => 'user', 'content' => "Thema: {$topic}\nTyp: {$type}\nAnzahl: {$count}"]],
        '', $wid, 0.8, 2048
    );

    return ['summary' => "{$count} {$type}-Entwuerfe zu \"{$topic}\" erstellt", 'drafts' => $resp['content'], '_credits' => $count];
}

function runChurnCheck(AiService $ai, Database $db, int $wid, array $input): array
{
    $days = (int)($input['inactive_days'] ?? 7);
    $members = $db->query(
        "SELECT u.id, u.name, u.email, u.last_login_at, DATEDIFF(NOW(), u.last_login_at) as days_inactive
         FROM users u WHERE u.webapp_id = ? AND u.role = 'member' AND u.active = 1
         AND u.last_login_at < DATE_SUB(NOW(), INTERVAL ? DAY)
         ORDER BY days_inactive DESC LIMIT 20", [$wid, $days]
    );

    if (empty($members)) return ['summary' => "Keine inaktiven Members seit {$days} Tagen", '_credits' => 1];

    $list = array_map(fn($m) => "{$m->name} ({$m->days_inactive} Tage)", $members);
    $resp = $ai->chat(
        "Du bist ein Retention-Experte. Fuer jeden inaktiven Member: schlage eine kurze persoenliche Nachricht vor. Deutsch, empathisch, motivierend.",
        [['role' => 'user', 'content' => "Inaktive Members:\n" . implode("\n", $list)]],
        '', $wid, 0.7, 1500
    );

    return [
        'summary' => count($members) . " Members seit {$days}+ Tagen inaktiv",
        'members' => array_map(fn($m) => ['id' => $m->id, 'name' => $m->name, 'days' => $m->days_inactive], $members),
        'messages' => $resp['content'], '_credits' => 2,
    ];
}

function runWeeklyReport(AiService $ai, Database $db, int $wid): array
{
    $stats = $db->queryOne(
        "SELECT
            (SELECT COUNT(*) FROM users WHERE webapp_id = ? AND role = 'member' AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)) as new_members,
            (SELECT COUNT(*) FROM users WHERE webapp_id = ? AND role = 'member' AND last_login_at > DATE_SUB(NOW(), INTERVAL 7 DAY)) as active_members,
            (SELECT COUNT(*) FROM users WHERE webapp_id = ? AND role = 'member' AND active = 1) as total_members",
        [$wid, $wid, $wid]
    );

    $bal = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
    $spent = $db->queryOne(
        "SELECT COALESCE(SUM(ABS(amount)),0) as total FROM credit_transactions
         WHERE webapp_id = ? AND type = 'usage' AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]
    );

    $data = "Neue Members: {$stats->new_members}, Aktive (7d): {$stats->active_members}, Gesamt: {$stats->total_members}, Credits verbraucht (7d): " . ($spent->total ?? 0) . ", Balance: " . ($bal->balance ?? 0);

    $resp = $ai->chat(
        "Erstelle einen knappen Wochen-Report (5-8 Saetze). Hebe Positives hervor, zeige Handlungsbedarf. Deutsch.",
        [['role' => 'user', 'content' => $data]], '', $wid, 0.5, 800
    );

    return ['summary' => "Wochen-Report: {$stats->new_members} neue Members, {$stats->active_members} aktiv", 'report' => $resp['content'], '_credits' => 2];
}

function runCreditForecast(Database $db, int $wid): array
{
    $spent = $db->queryOne(
        "SELECT COALESCE(SUM(ABS(amount)),0) as total FROM credit_transactions
         WHERE webapp_id = ? AND type = 'usage' AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]
    );
    $bal = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);

    $weeklySpend = max(1, (int)($spent->total ?? 1));
    $balance = (int)($bal->balance ?? 0);
    $daysLeft = $weeklySpend > 0 ? round(($balance / $weeklySpend) * 7) : 999;

    return [
        'summary' => "Bei aktuellem Verbrauch ({$weeklySpend} Credits/Woche) reichen deine Credits noch ca. {$daysLeft} Tage.",
        'balance' => $balance, 'weekly_spend' => $weeklySpend, 'days_remaining' => $daysLeft, '_credits' => 0,
    ];
}

function runRagGapScan(AiService $ai, Database $db, int $wid): array
{
    $questions = $db->query(
        "SELECT content FROM chat_messages WHERE webapp_id = ? AND role = 'user' AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY created_at DESC LIMIT 50", [$wid]
    );
    if (empty($questions)) return ['summary' => 'Noch zu wenig Chat-Daten fuer Analyse', '_credits' => 0];

    $qTexts = implode("\n", array_map(fn($q) => "- {$q->content}", $questions));
    $resp = $ai->chat(
        "Analysiere diese Member-Fragen. Finde die 3-5 haeufigsten Themenbereiche. Markiere wo Wissensluecken bestehen. Deutsch, strukturiert.",
        [['role' => 'user', 'content' => "Letzte 50 Member-Fragen:\n{$qTexts}"]],
        '', $wid, 0.5, 1200
    );

    return ['summary' => 'RAG-Lueckenanalyse abgeschlossen', 'analysis' => $resp['content'], '_credits' => 2];
}

function runMorningBriefing(AiService $ai, Database $db, int $wid): array
{
    $overnight = $db->queryOne(
        "SELECT
            (SELECT COUNT(*) FROM users WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 12 HOUR)) as new_members,
            (SELECT COUNT(*) FROM users WHERE webapp_id = ? AND last_login_at > DATE_SUB(NOW(), INTERVAL 12 HOUR)) as active_overnight",
        [$wid, $wid]
    );
    $bal = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);

    $data = "Letzte 12h: {$overnight->new_members} neue Members, {$overnight->active_overnight} aktive. Credit-Balance: " . ($bal->balance ?? 0);
    $resp = $ai->chat(
        "Erstelle ein kurzes Morgen-Briefing (3-5 Saetze, motivierend, deutsch). Fasse zusammen und gib einen Tipp fuer heute.",
        [['role' => 'user', 'content' => $data]], '', $wid, 0.6, 600
    );

    return ['summary' => $resp['content'], '_credits' => 1];
}

function extractTextFromSections(array $sections): string
{
    $texts = [];
    foreach ($sections as $s) {
        if (!empty($s['heading'])) $texts[] = $s['heading'];
        if (!empty($s['text'])) $texts[] = strip_tags($s['text']);
        if (!empty($s['elements']) && is_array($s['elements'])) {
            foreach ($s['elements'] as $el) {
                if (!empty($el['content'])) $texts[] = strip_tags($el['content']);
            }
        }
    }
    return mb_substr(implode("\n", $texts), 0, 3000);
}
