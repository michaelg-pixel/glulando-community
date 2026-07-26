<?php
/**
 * glulando.de — MealPlan Push Runner v1.2
 * v1.2 (26.07.2026): LOCK-HAERTUNG — glCronLock() statt direktem fopen auf
 *      /tmp. Grund: eine von root angelegte Lock-Datei sperrte den Cron-User
 *      'glulando' stumm aus (siehe daily-recipe-runner v1.3).
 * v1.1: BUGFIX JSON-Spalte — posts.metadata ist vom Typ JSON, das LIKE-Muster
 *      hat nie gematcht. Jetzt JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.type')).
 * v1.0: zwei Push-Trigger rund um den Wochenplan.
 *
 * Wird stuendlich aus daily-recipe-runner.php aufgerufen, feuert aber nur in
 * engen Zeitfenstern und maximal 1x pro Tag und Nutzer:
 *
 *  1) SONNTAG 18:00-18:59 — "Plane deine Woche": nur an Mitglieder, die sich
 *     nachweislich fuer Rezepte interessieren (schon mal einen Plan erstellt
 *     ODER in den letzten 30 Tagen ein Tagesrezept geliked).
 *  2) TAEGLICH 09:00-09:59 — "Heute im Plan": an Nutzer mit einem Plan aus
 *     den letzten 7 Tagen, mit den Mahlzeiten des heutigen Wochentags.
 *
 * Idempotenz ueber mealplan_push_sent (unique user+webapp+datum+art).
 */

use Glulando\Core\Database;

require_once __DIR__ . '/lock-helper.php';

function runMealPlanPush(): void
{
    $hour = (int)date('G');
    $isSunday = (int)date('N') === 7;
    $kind = null;
    if ($isSunday && $hour === 18) $kind = 'weekly';
    elseif ($hour === 9)           $kind = 'today';
    if (!$kind) return;

    $fp = glCronLock('mealplan_push');
    if (!$fp) return;

    try {
        $db = Database::getInstance();

        try {
            $db->execute(
                "CREATE TABLE IF NOT EXISTS mealplan_push_sent (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    webapp_id BIGINT NOT NULL,
                    user_id BIGINT NOT NULL,
                    sent_date DATE NOT NULL,
                    kind VARCHAR(20) NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_mp_push (user_id, webapp_id, sent_date, kind)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (\Throwable $e) { /* existiert bereits */ }

        $push = new \Glulando\Services\PushService();
        $sent = $kind === 'weekly'
            ? mealPlanWeeklyPush($db, $push)
            : mealPlanTodayPush($db, $push);

        if ($sent > 0) echo "  MealPlan-Push ({$kind}): {$sent} gesendet\n";
    } catch (\Throwable $e) {
        error_log('[MealPlanPush] ' . $e->getMessage());
    } finally {
        glCronUnlock($fp);
    }
}

/** Sonntagabend: Wochenplanung anstossen. */
function mealPlanWeeklyPush(Database $db, $push): int
{
    $rows = $db->query(
        "SELECT DISTINCT x.webapp_id, x.user_id FROM (
            SELECT webapp_id, user_id FROM meal_plans
            UNION
            SELECT p.webapp_id, l.user_id
            FROM likes l
            JOIN posts p ON p.id = l.post_id
            WHERE JSON_UNQUOTE(JSON_EXTRACT(p.metadata, '$.type')) = 'daily_recipe'
              AND l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
         ) x
         JOIN webapps w ON w.id = x.webapp_id AND w.status = 'active'
         WHERE NOT EXISTS (
            SELECT 1 FROM mealplan_push_sent s
            WHERE s.user_id = x.user_id AND s.webapp_id = x.webapp_id
              AND s.sent_date = CURDATE() AND s.kind = 'weekly'
         )
         LIMIT 500"
    );

    $sent = 0;
    foreach ($rows as $r) {
        try {
            $push->send(
                (int)$r->user_id, (int)$r->webapp_id,
                "Lass die KI aus unseren Rezepten deinen 7-Tage-Plan mit Einkaufsliste bauen.",
                "\u{1F957} Plane deine Woche",
                '/community'
            );
            $db->execute(
                "INSERT IGNORE INTO mealplan_push_sent (webapp_id, user_id, sent_date, kind) VALUES (?,?,CURDATE(),'weekly')",
                [(int)$r->webapp_id, (int)$r->user_id]
            );
            $sent++;
        } catch (\Throwable $e) {
            error_log('[MealPlanPush] weekly user ' . $r->user_id . ': ' . $e->getMessage());
        }
    }
    return $sent;
}

/** Morgens: die heutigen Mahlzeiten aus dem juengsten Plan. */
function mealPlanTodayPush(Database $db, $push): int
{
    $names = ['Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag','Sonntag'];
    $today = $names[(int)date('N') - 1] ?? '';
    if ($today === '') return 0;

    $rows = $db->query(
        "SELECT m.id, m.webapp_id, m.user_id, m.days
         FROM meal_plans m
         JOIN webapps w ON w.id = m.webapp_id AND w.status = 'active'
         WHERE m.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
           AND m.id = (
                SELECT m2.id FROM meal_plans m2
                WHERE m2.user_id = m.user_id AND m2.webapp_id = m.webapp_id
                ORDER BY m2.id DESC LIMIT 1
           )
           AND NOT EXISTS (
                SELECT 1 FROM mealplan_push_sent s
                WHERE s.user_id = m.user_id AND s.webapp_id = m.webapp_id
                  AND s.sent_date = CURDATE() AND s.kind = 'today'
           )
         LIMIT 500"
    );

    $sent = 0;
    foreach ($rows as $r) {
        $data = json_decode((string)$r->days, true) ?: [];
        $line = '';
        foreach (($data['days'] ?? []) as $d) {
            if (($d['day'] ?? '') !== $today) continue;
            $parts = [];
            foreach (($d['meals'] ?? []) as $m) {
                $parts[] = ($m['slot'] ?? '') . ': ' . ($m['title'] ?? '');
            }
            $line = implode(' · ', array_slice($parts, 0, 3));
            break;
        }
        if ($line === '') continue;
        if (mb_strlen($line) > 160) $line = mb_substr($line, 0, 157) . '...';

        try {
            $push->send((int)$r->user_id, (int)$r->webapp_id, $line, "\u{1F4C5} Dein Plan für heute", '/community');
            $db->execute(
                "INSERT IGNORE INTO mealplan_push_sent (webapp_id, user_id, sent_date, kind) VALUES (?,?,CURDATE(),'today')",
                [(int)$r->webapp_id, (int)$r->user_id]
            );
            $sent++;
        } catch (\Throwable $e) {
            error_log('[MealPlanPush] today user ' . $r->user_id . ': ' . $e->getMessage());
        }
    }
    return $sent;
}
