<?php
/**
 * glulando.de — Autopilot Cron Wrapper v1.1
 * Inkludiert von cron-hourly.php.
 *
 * Laeuft stundenweise:
 *   17:00 — Feed-Post (KI-Coach, wenn Quota erlaubt)
 *   21:00 — Daily Report an Admin
 *   Jede Stunde — Budget-Check, bei Erschoepfung: Push an Admin
 *
 * v1.1: Feed-Post-Slot von [9,13,17] auf nur 17 Uhr reduziert.
 *       Damit kommt der autonome Coach-Post erst am Nachmittag raus
 *       und kollidiert nicht mehr mit dem morgendlichen Experten-AutoPost.
 *       Gilt zentral fuer ALLE Communities mit aktivem Autopilot.
 */

// Stunde, zu der der autonome Coach-Feed-Post rausgeht (lokale Serverzeit).
if (!defined('AUTOPILOT_FEED_POST_HOUR')) {
    define('AUTOPILOT_FEED_POST_HOUR', 17);
}

function runAutopilot(): void
{
    $hour = (int)date('G');
    $db = \Glulando\Core\Database::getInstance();

    $webapps = $db->query(
        "SELECT ac.webapp_id, ac.*, w.bubble_coach_name, w.name as wname
         FROM autopilot_config ac
         JOIN webapps w ON w.id = ac.webapp_id
         WHERE ac.enabled = 1 AND w.status = 'active'"
    );

    if (empty($webapps)) return;

    $totalActions = 0;

    foreach ($webapps as $wa) {
        $wid = (int)$wa->webapp_id;
        $coachName = $wa->bubble_coach_name ?: $wa->wname ?: 'Coach';
        $svc = new \Glulando\Services\AutopilotService();

        // Feed-Post: nur um 17 Uhr (Coach-Post am Nachmittag, getrennt vom Experten-AutoPost am Morgen)
        if ($hour === AUTOPILOT_FEED_POST_HOUR && $wa->feed_posts_enabled) {
            $postId = $svc->createFeedPost($wid, $coachName);
            if ($postId) $totalActions++;
        }

        // Daily Report: um 21 Uhr
        if ($hour === 21 && $wa->daily_report_enabled) {
            $report = $svc->generateDailyReport($wid, $coachName);
            if ($report) {
                // Push an Admin
                try {
                    $adminId = $db->queryOne(
                        "SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 1",
                        [$wid]
                    );
                    if ($adminId) {
                        $db->insert(
                            "INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at) VALUES (?, ?, 'autopilot_report', ?, ?, NOW())",
                            [$wid, $adminId->id, $report['title'], $report['body']]
                        );

                        if ($wa->daily_report_via === 'push' || $wa->daily_report_via === 'both') {
                            try {
                                $push = new \Glulando\Services\PushService();
                                $push->sendToUser($adminId->id, $wid, [
                                    'title' => $report['title'],
                                    'body' => $report['body'],
                                    'data' => ['url' => '/admin/autopilot'],
                                ]);
                            } catch (\Exception $e) {}
                        }
                    }
                } catch (\Exception $e) {}
            }
        }

        // Budget-Warnung: wenn >80% des Tagesbudgets verbraucht
        if ($hour === 18) {
            $todayUsed = $db->queryOne(
                "SELECT COALESCE(SUM(credits_used),0) as used FROM autopilot_log WHERE webapp_id = ? AND DATE(created_at) = CURDATE()",
                [$wid]
            );
            $used = (int)($todayUsed->used ?? 0);
            $max = (int)$wa->max_credits_day;
            if ($max > 0 && $used >= ($max * 0.8)) {
                try {
                    $adminId = $db->queryOne(
                        "SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 1",
                        [$wid]
                    );
                    if ($adminId) {
                        $remaining = max(0, $max - $used);
                        $db->insert(
                            "INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at) VALUES (?, ?, 'autopilot_budget', ?, ?, NOW())",
                            [$wid, $adminId->id, 'Autopilot-Budget', "Heute {$used}/{$max} Credits verbraucht. Noch {$remaining} uebrig."]
                        );
                    }
                } catch (\Exception $e) {}
            }
        }
    }

    if ($totalActions > 0) echo "  Autopilot: {$totalActions} Aktionen\n";
}
