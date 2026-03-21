<?php
/**
 * schedule-morning-briefings.php v1.0
 * Erstellt morning_briefing Tasks fuer alle aktiven WebApps.
 * Cron: 0 5 * * * (taeglich um 5 Uhr morgens)
 *
 * Der NightTaskRunner (alle 15 Min) fuehrt die Tasks dann aus.
 * Admin sieht beim Login das Gold-Briefing in der Bubble.
 */

require_once __DIR__ . '/../vendor/autoload.php';
$dotenv = \Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

use Glulando\Services\AgentTaskService;
use Glulando\Core\Database;

$db = Database::getInstance();
$taskService = new AgentTaskService();

// Alle aktiven WebApps mit genug Credits
$webapps = $db->query(
    "SELECT w.id as webapp_id, w.name, wc.balance,
            (SELECT u.id FROM users u WHERE u.webapp_id = w.id AND u.role = 'admin' LIMIT 1) as admin_id
     FROM webapps w
     JOIN webapp_credits wc ON wc.webapp_id = w.id
     WHERE w.active = 1 AND wc.balance >= 1"
);

$queued = 0;
foreach ($webapps as $wa) {
    if (!$wa->admin_id) continue;

    // Kein Duplikat fuer heute
    $exists = $db->queryOne(
        "SELECT id FROM agent_tasks
         WHERE webapp_id = ? AND task_type = 'morning_briefing'
           AND DATE(created_at) = CURDATE() AND status IN ('queued','running','completed')",
        [$wa->webapp_id]
    );
    if ($exists) continue;

    $id = $taskService->queue(
        (int)$wa->webapp_id,
        (int)$wa->admin_id,
        'morning_briefing',
        ['auto' => true],
        null,
        1
    );

    if ($id) {
        $queued++;
        echo date('Y-m-d H:i:s') . " Queued briefing for {$wa->name} (#{$wa->webapp_id})\n";
    }
}

echo date('Y-m-d H:i:s') . " Done. {$queued} briefings queued.\n";
