<?php
/**
 * glulando.de — Diary Reminder Cron v1.1 (20.07.2026)
 *
 * Idee 1/4 (Tagebuch-Retention): Abend-Push-Reminder fuer Member, die heute
 * noch keinen Tagebuch-Check-in gemacht haben UND einen aktiven Streak (>0)
 * riskieren. Streak-Verlust-Angst ist der staerkste Retention-Hebel.
 *
 * v1.1: diaryCronStreak() beruecksichtigt jetzt Streak-Freezes
 *       (diary_streak_freezes) — konsistent zu DiaryController v1.7. Ein durch
 *       Gnadentag gedeckter Luecken-Tag bricht die Serie in der Reminder-
 *       Nachricht nicht mehr faelschlich ab.
 *
 * Aufruf minutely aus run.php via runDiaryReminders(); die Funktion feuert
 * nur im Zeitfenster 19:00-19:04 (einmal taeglich, kein Zusatz-Cron noetig).
 * File-Lock + tages-idempotent (diary_reminders_sent) gegen Doppelversand.
 *
 * Nur Communities mit aktivem diary_checkin-Widget. Fail-silent pro User.
 */

use Glulando\Core\Database;

function runDiaryReminders(): void
{
    // Nur im Abendfenster 19:00-19:04 (Serverzeit) einmal taeglich
    $hm = date('H:i');
    if ($hm < '19:00' || $hm > '19:04') return;

    $lockFile = sys_get_temp_dir() . '/glulando_diary_reminders.lock';
    $fp = @fopen($lockFile, 'c');
    if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) { if ($fp) fclose($fp); return; }

    try {
        $db = Database::getInstance();

        // Tages-Idempotenz-Tabelle (fail-silent anlegen)
        try {
            $db->execute(
                "CREATE TABLE IF NOT EXISTS diary_reminders_sent (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    webapp_id BIGINT NOT NULL,
                    user_id BIGINT NOT NULL,
                    sent_date DATE NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_reminder (user_id, webapp_id, sent_date)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (\Throwable $e) { /* existiert bereits */ }

        // Nur Communities mit aktivem Tagebuch-Widget
        $webapps = $db->query(
            "SELECT DISTINCT w.id
             FROM webapps w
             JOIN community_widgets cw ON cw.webapp_id = w.id AND cw.widget_type = 'diary_checkin'
             WHERE w.status = 'active'"
        );
        if (empty($webapps)) return;

        $push = new \Glulando\Services\PushService();
        $sent = 0;

        foreach ($webapps as $wa) {
            $wid = (int)$wa->id;

            // Member mit Streak >0, die HEUTE noch keinen Eintrag haben.
            // Streak-Naeherung: gestern gab es einen Eintrag, heute nicht.
            $candidates = $db->query(
                "SELECT de.user_id
                 FROM diary_entries de
                 WHERE de.webapp_id = ?
                   AND de.entry_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
                   AND NOT EXISTS (
                       SELECT 1 FROM diary_entries t
                       WHERE t.user_id = de.user_id AND t.webapp_id = de.webapp_id
                         AND t.entry_date = CURDATE()
                   )
                   AND NOT EXISTS (
                       SELECT 1 FROM diary_reminders_sent r
                       WHERE r.user_id = de.user_id AND r.webapp_id = de.webapp_id
                         AND r.sent_date = CURDATE()
                   )
                 GROUP BY de.user_id
                 LIMIT 500",
                [$wid]
            );

            foreach ($candidates as $c) {
                $uid = (int)$c->user_id;
                // Streak berechnen fuer persoenliche Nachricht
                $streak = diaryCronStreak($db, $uid, $wid);
                if ($streak < 1) continue;

                $title = "\u{1F4D3} Dein Tagebuch wartet";
                $msg = $streak >= 2
                    ? "Nur 2 Minuten \u{2014} halte deine {$streak}-Tage-Serie am Leben! \u{1F525}"
                    : "Kurzer Check-in fuer heute? Bleib dran \u{2014} du schaffst das! \u{1F4AA}";

                try {
                    $push->send($uid, $wid, $msg, $title, '/diary');
                    $db->execute(
                        "INSERT IGNORE INTO diary_reminders_sent (webapp_id, user_id, sent_date) VALUES (?, ?, CURDATE())",
                        [$wid, $uid]
                    );
                    $sent++;
                } catch (\Throwable $e) {
                    error_log("[DiaryReminder] user {$uid}: " . $e->getMessage());
                }
            }
        }

        if ($sent > 0) echo "  Diary-Reminder: {$sent} gesendet\n";
    } catch (\Throwable $e) {
        error_log("[DiaryReminder] Cron: " . $e->getMessage());
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

/**
 * Streak-Berechnung (identisch zur DiaryController v1.7-Logik): ein Tag zaehlt
 * als vorhanden, wenn ein Eintrag ODER ein Freeze (diary_streak_freezes) fuer
 * dieses Datum existiert.
 */
function diaryCronStreak(Database $db, int $uid, int $wid): int
{
    $rows = $db->query(
        "SELECT entry_date FROM diary_entries WHERE user_id = ? AND webapp_id = ? ORDER BY entry_date DESC LIMIT 90",
        [$uid, $wid]
    );
    if (empty($rows)) return 0;

    $freezes = [];
    try {
        $fr = $db->query(
            "SELECT freeze_date FROM diary_streak_freezes WHERE user_id = ? AND webapp_id = ?
             ORDER BY freeze_date DESC LIMIT 90",
            [$uid, $wid]
        );
        foreach ($fr as $f) $freezes[(string)$f->freeze_date] = true;
    } catch (\Throwable $e) { /* Tabelle fehlt -> ohne Freezes rechnen */ }

    $days = [];
    foreach ($rows as $r) $days[(string)$r->entry_date] = true;
    foreach ($freezes as $d => $_) $days[$d] = true;

    $todayTs = strtotime(date('Y-m-d'));
    if (isset($days[date('Y-m-d', $todayTs)])) {
        $cursor = $todayTs;
    } elseif (isset($days[date('Y-m-d', $todayTs - 86400)])) {
        $cursor = $todayTs - 86400;
    } else {
        return 0;
    }

    $streak = 0;
    while (isset($days[date('Y-m-d', $cursor)])) {
        $streak++;
        $cursor -= 86400;
    }
    return $streak;
}
