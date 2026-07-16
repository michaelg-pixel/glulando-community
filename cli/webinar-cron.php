<?php
/**
 * glulando.de — Webinar Cron v1.1
 * Aufruf per Crontab: */5 * * * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/webinar-cron.php
 *
 * Tasks:
 *   1. Erinnerungen (24h + 1h vorher)
 *   2. EVERGREEN Replay + No-Show (pro Teilnehmer-Slot, selected_date-basiert)
 *   3. Legacy Replay-/No-Show-Emails (Live-Webinare mit status='ended' + scheduled_at)
 *
 * v1.1 — 2026-07-16: Evergreen-Nachher-Mails ergaenzt. Der alte Weg (Task 3)
 *   griff bei Evergreen nie, weil er status='ended' + scheduled_at braucht.
 *   sendEvergreenReplays()/sendEvergreenNoShows() arbeiten pro Registrierung
 *   ueber selected_date/selected_time + duration_minutes. Dedup teilt sich mit
 *   dem alten Weg den webinar_email_log (event 'replay_sent'/'noshow_followup'),
 *   daher keine Doppelmails.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\WebinarEmailService;

// Lock-File um Doppelausfuehrung zu verhindern
$lockFile = '/tmp/glulando_webinar_cron.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 300) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

try {
    $db = Database::getInstance();
    $svc = new WebinarEmailService();
    $log = fn(string $msg) => file_put_contents('php://stderr', date('[Y-m-d H:i:s] ') . $msg . "\n");

    // 1. Erinnerungen (24h + 1h vorher)
    $sent = $svc->sendReminders();
    if ($sent > 0) $log("Reminders sent: {$sent}");

    // 2. EVERGREEN Nachher-Mails: pro Teilnehmer-Slot, sobald der individuelle
    //    Termin (selected_date + selected_time + duration) vorbei ist.
    $evReplay = $svc->sendEvergreenReplays();
    if ($evReplay > 0) $log("Evergreen replay emails: {$evReplay}");

    $evNoShow = $svc->sendEvergreenNoShows();
    if ($evNoShow > 0) $log("Evergreen no-show follow-ups: {$evNoShow}");

    // 3. LEGACY Replay-Emails: echte Live-Webinare, die vor 1-48h geendet haben
    $ended = $db->query(
        "SELECT id FROM webinars 
         WHERE replay_available = 1 
           AND status = 'ended'
           AND scheduled_at IS NOT NULL
           AND scheduled_at BETWEEN DATE_SUB(NOW(), INTERVAL 48 HOUR) AND DATE_SUB(NOW(), INTERVAL 1 HOUR)"
    );
    foreach ($ended as $w) {
        $n = $svc->sendReplayEmails((int)$w->id);
        if ($n > 0) $log("Replay emails for webinar {$w->id}: {$n}");
    }

    // 4. LEGACY NoShow-Follow-up: 24h nach Live-Webinar-Ende
    $noshow = $db->query(
        "SELECT id FROM webinars 
         WHERE status = 'ended'
           AND scheduled_at IS NOT NULL
           AND scheduled_at BETWEEN DATE_SUB(NOW(), INTERVAL 48 HOUR) AND DATE_SUB(NOW(), INTERVAL 24 HOUR)"
    );
    foreach ($noshow as $w) {
        $n = $svc->sendNoShowFollowUp((int)$w->id);
        if ($n > 0) $log("NoShow follow-ups for webinar {$w->id}: {$n}");
    }

} catch (\Throwable $e) {
    file_put_contents('php://stderr', "WebinarCron ERROR: " . $e->getMessage() . "\n");
    exit(1);
}

@unlink($lockFile);
