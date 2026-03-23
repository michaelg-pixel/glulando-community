<?php
/**
 * generate-auto-tasks.php — KI analysiert + erstellt ausfuehrbare Tasks
 * Cronjob: 0 6 * * * php8.5 scripts/generate-auto-tasks.php
 * Laeuft NACH generate-briefing.php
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
use Glulando\Services\PushService;

$db = Database::getInstance();
$ai = new AiService();

echo "[AutoTasks] Start " . date('Y-m-d H:i:s') . "\n";

$webapps = $db->query(
    "SELECT w.id, w.name, w.tenant_id, wc.balance as credits
     FROM webapps w JOIN webapp_credits wc ON wc.webapp_id = w.id
     WHERE w.status = 'active' AND wc.balance > 5"
);

foreach ($webapps as $wa) {
    $wid = (int)$wa->id;
    $tid = (int)$wa->tenant_id;

    // Bereits Tasks fuer heute?
    $existing = $db->queryOne(
        "SELECT COUNT(*) as c FROM ki_auto_tasks WHERE webapp_id = ? AND DATE(created_at) = CURDATE()", [$wid]
    );
    if ((int)($existing->c ?? 0) > 0) {
        echo "[AutoTasks] WebApp {$wid} — bereits Tasks vorhanden, skip.\n";
        continue;
    }

    echo "[AutoTasks] WebApp {$wid} ({$wa->name}) — analysiere...\n";

    try {
        $tasks = analyzeAndCreateTasks($db, $ai, $wid, $tid, $wa->name);
        echo "[OK] WebApp {$wid} — " . count($tasks) . " Tasks erstellt\n";

        // Admin per Push benachrichtigen
        if (!empty($tasks)) {
            notifyAdmin($db, $wid, $tid, count($tasks));
        }
    } catch (\Throwable $e) {
        echo "[FAIL] WebApp {$wid}: " . $e->getMessage() . "\n";
    }
}

echo "[AutoTasks] Fertig " . date('Y-m-d H:i:s') . "\n";

/* ── Analyse + Task-Erstellung ───────────────────────────────── */

function analyzeAndCreateTasks(Database $db, AiService $ai, int $wid, int $tid, string $appName): array
{
    $tasks = [];

    // 1. Inaktive Members → Push-Nachricht vorschlagen
    $inactive = $db->query(
        "SELECT id, name, first_name, email, last_login_at
         FROM users WHERE tenant_id = ? AND role IN ('member','free')
         AND (last_login_at < DATE_SUB(NOW(), INTERVAL 7 DAY) OR last_login_at IS NULL)
         ORDER BY last_login_at ASC LIMIT 10", [$tid]
    );

    foreach ($inactive as $member) {
        $memberName = $member->first_name ?? ($member->name ?? 'Member');
        $daysSince = $member->last_login_at
            ? (int)((time() - strtotime($member->last_login_at)) / 86400)
            : 30;

        // KI generiert personalisierte Push-Nachricht
        try {
            $model = $ai->resolveModel($wid, 'coaching');
            $res = $ai->chat(
                "Generiere eine kurze, persoenliche Push-Nachricht (max 2 Saetze) fuer ein inaktives Community-Mitglied. "
                . "Name: {$memberName}. Inaktiv seit {$daysSince} Tagen. Community: {$appName}. "
                . "Ton: warm, nicht vorwurfsvoll, neugierig machend. Erwaehne einen konkreten Mehrwert. "
                . "Antworte NUR mit dem Nachrichtentext, kein JSON, keine Erklaerung.",
                [['role' => 'user', 'content' => 'Generiere die Push-Nachricht.']],
                $model, $wid, 0.8, 100
            );
            $pushMsg = trim($res['content'] ?? '');
        } catch (\Throwable $e) {
            $pushMsg = "Hey {$memberName}, wir vermissen dich! Schau mal rein — es gibt Neues fuer dich.";
        }

        $tasks[] = insertTask($db, $wid, 'push_inactive', 3, "Push an {$memberName} (inaktiv {$daysSince}d)",
            "Personalisierte Re-Engagement Push-Nachricht an {$memberName}, der seit {$daysSince} Tagen nicht aktiv war.",
            (int)$member->id,
            ['push_title' => $appName, 'push_body' => $pushMsg, 'push_url' => '/dashboard']
        );
    }

    // 2. Neue Members ohne Kurs-Fortschritt → Willkommens-Push
    $newWithoutProgress = $db->query(
        "SELECT u.id, u.name, u.first_name
         FROM users u
         WHERE u.tenant_id = ? AND u.role IN ('member','free')
         AND u.created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)
         AND NOT EXISTS (SELECT 1 FROM course_progress cp
                         JOIN courses c ON c.id = cp.course_id
                         WHERE cp.user_id = u.id AND c.webapp_id = ?)
         LIMIT 5", [$tid, $wid]
    );

    foreach ($newWithoutProgress as $member) {
        $memberName = $member->first_name ?? ($member->name ?? 'Neues Mitglied');
        $tasks[] = insertTask($db, $wid, 'push_welcome', 4, "Kurs-Erinnerung an {$memberName}",
            "{$memberName} hat sich angemeldet aber noch keinen Kurs gestartet.",
            (int)$member->id,
            ['push_title' => "Starte jetzt deinen ersten Kurs!", 'push_body' => "Hey {$memberName}, dein Coaching wartet auf dich. Starte jetzt mit dem ersten Modul!", 'push_url' => '/courses']
        );
    }

    // 3. Community-Post vorschlagen wenn keine Posts seit 3 Tagen
    $recentPosts = $db->queryOne(
        "SELECT COUNT(*) as c FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)", [$wid]
    );
    if ((int)($recentPosts->c ?? 0) === 0) {
        try {
            $model = $ai->resolveModel($wid, 'coaching');
            $res = $ai->chat(
                "Erstelle einen kurzen, motivierenden Community-Post (3-4 Saetze) fuer die Community '{$appName}'. "
                . "Ziel: Engagement foerdern, Frage stellen, Diskussion anregen. "
                . "Antworte NUR mit dem Post-Text.",
                [['role' => 'user', 'content' => 'Erstelle den Post.']],
                $model, $wid, 0.85, 200
            );
            $postText = trim($res['content'] ?? '');
        } catch (\Throwable $e) {
            $postText = "Wie laeuft eure Woche? Teilt eure Fortschritte und Herausforderungen!";
        }

        $defaultSpace = $db->queryOne("SELECT id FROM community_spaces WHERE webapp_id = ? ORDER BY id LIMIT 1", [$wid]);
        $tasks[] = insertTask($db, $wid, 'create_post', 5, "Community-Post erstellen (3+ Tage Stille)",
            "Seit 3+ Tagen kein Post. KI-generierter Engagement-Post.",
            null,
            ['post_text' => $postText, 'space_id' => (int)($defaultSpace->id ?? 0)]
        );
    }

    // 4. Credit-Warnung
    $credits = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
    $bal = (int)($credits->balance ?? 0);
    if ($bal > 0 && $bal < 100) {
        $tasks[] = insertTask($db, $wid, 'admin_alert', 2, "Credit-Warnung: nur {$bal} Credits",
            "Dein Credit-Guthaben ist niedrig. Bei 0 Credits stoppen alle KI-Features.",
            null,
            ['alert_type' => 'low_credits', 'balance' => $bal, 'link' => '/admin/credits']
        );
    }

    return $tasks;
}

function insertTask(Database $db, int $wid, string $type, int $prio, string $title, string $desc, ?int $targetUser, array $payload): array
{
    $db->insert(
        "INSERT INTO ki_auto_tasks (webapp_id, task_type, priority, title, description, target_user_id, payload)
         VALUES (?, ?, ?, ?, ?, ?, ?)",
        [$wid, $type, $prio, $title, $desc, $targetUser, json_encode($payload, JSON_UNESCAPED_UNICODE)]
    );
    return ['type' => $type, 'title' => $title];
}

function notifyAdmin(Database $db, int $wid, int $tid, int $count): void
{
    $admins = $db->query("SELECT id FROM users WHERE tenant_id = ? AND role = 'admin' LIMIT 3", [$tid]);
    foreach ($admins as $admin) {
        $db->insert(
            "INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at)
             VALUES (?, ?, 'ki_auto_tasks', ?, ?, NOW())",
            [$wid, (int)$admin->id, "KI-Autopilot: {$count} Aktionen bereit",
             "Deine KI hat {$count} Aktionen vorbereitet. Pruefe und bestaetige sie auf der Startseite."]
        );
    }
    // Push an Admin
    try {
        if (class_exists('\Glulando\Services\PushService')) {
            $push = new PushService();
            foreach ($admins as $admin) {
                $push->sendToUser((int)$admin->id, $wid,
                    "KI-Autopilot: {$count} Aktionen",
                    "Deine KI hat {$count} Vorschlaege. Tippe zum Pruefen.",
                    '/admin/home'
                );
            }
        }
    } catch (\Throwable $e) {}
}
