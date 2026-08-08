<?php
/**
 * glulando.de - AutoPostCronRunner v1.0
 *
 * Scheduling-Logik des Auto-Post-Crons. Ausgelagert aus
 * CommunityAutoPostController::cronAutoPost() (v9.7). Verhalten unveraendert.
 *
 * Slot-Modell: die N Posts eines Tages werden gleichmaessig ueber das Fenster
 * autopost_time .. autopost_time_end verteilt (Slot i = Start + i * Fenster/(N-1)).
 * Verpasste Slots holt der naechste Lauf nach. 30 Min Vorlauf-Toleranz, weil
 * der Cron nur stuendlich laeuft.
 */
namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\CommunityAutoPostController;

class AutoPostCronRunner
{
    public static function run(): int
    {
        $db = Database::getInstance();
        $configs = $db->query(
            "SELECT webapp_id, autopost_mode, autopost_days, autopost_time, autopost_time_end,
                    autopost_last_run, autopost_frequency
             FROM community_ai_config WHERE autopost_enabled = 1"
        );
        $today = (int)date('N');
        $now   = date('H:i');
        $count = 0;

        foreach ($configs as $row) {
            // v9.1: "Nur KI-Kommentare" -> Cron erstellt KEINE Posts.
            if (($row->autopost_mode ?? 'both') === 'comments') continue;

            $wid  = (int)$row->webapp_id;
            $freq = max(1, (int)($row->autopost_frequency ?: 1));
            $days = array_map('intval', explode(',', $row->autopost_days ?: '1,3,5'));
            if (!in_array($today, $days)) continue;

            $tStart = substr(($row->autopost_time     ?: '09:00'), 0, 5);
            $tEnd   = substr(($row->autopost_time_end ?: '20:00'), 0, 5);
            if ($now < $tStart || $now > $tEnd) continue;

            // v9.7: JSON-Spalten werden von MySQL mit Leerzeichen normalisiert
            // ({"type": "autopost"}) -> ein LIKE '%"type":"autopost"%' traf NIE.
            $todayRow = $db->queryOne(
                "SELECT COUNT(*) AS c FROM posts
                 WHERE webapp_id = ? AND is_ai_generated = 1
                   AND DATE(created_at) = CURDATE()
                   AND JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.type')) = 'autopost'",
                [$wid]
            );
            $todayPosted = $todayRow ? (int)$todayRow->c : 0;
            if ($todayPosted >= $freq) continue;

            $startTs = strtotime(date('Y-m-d ') . $tStart);
            $endTs   = strtotime(date('Y-m-d ') . $tEnd);
            if (!$startTs) $startTs = time();
            if (!$endTs || $endTs <= $startTs) $endTs = $startTs + 3600;
            $slotSec  = $freq > 1 ? (int)floor(($endTs - $startTs) / ($freq - 1)) : 0;
            $targetTs = $startTs + ($todayPosted * $slotSec);
            if (time() < $targetTs - 1800) continue;

            // Doppel-Post innerhalb eines Slots verhindern.
            if ($slotSec > 0 && $row->autopost_last_run) {
                $sinceLast = time() - strtotime($row->autopost_last_run);
                if ($sinceLast < (int)($slotSec * 0.5)) continue;
            }

            try {
                $cfg = $db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
                $err = null;
                $ok  = (new CommunityAutoPostController())->runOnce($wid, $cfg, $err);
                if (!$ok) { self::logError($db, $wid, $err ?: 'Unbekannter Fehler'); continue; }
                $db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
                $count++;
            } catch (\Throwable $e) {
                self::logError($db, $wid, 'Exception: ' . $e->getMessage());
            }
        }
        return $count;
    }

    public static function logError(Database $db, int $wid, string $msg): void
    {
        error_log("[AutoPost-Cron] wid={$wid}: {$msg}");
        try {
            $db->execute(
                "INSERT INTO autopilot_log (webapp_id, action_type, description, credits_used, created_at)
                 VALUES (?, 'feed_post', ?, 0, NOW())",
                [$wid, 'AutoPost-Fehler: ' . mb_substr($msg, 0, 480)]
            );
        } catch (\Throwable $e) { /* never throw from logger */ }
    }
}
