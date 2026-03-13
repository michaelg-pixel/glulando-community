<?php
/**
 * glulando.de — Webinar Cron v1.0
 * Aufruf per Crontab: */5 * * * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/webinar-cron.php
 *
 * Tasks:
 *   1. Erinnerungen (24h + 1h vorher)
 *   2. Replay-Emails (nach Webinar-Ende, wenn replay_available=1)
 *   3. NoShow-Follow-up (24h nach Webinar-Ende)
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

    // 1. Erinnerungen
    $sent = $svc->sendReminders();
    if ($sent > 0) $log("Reminders sent: {$sent}");

    // 2. Replay-Emails: Webinare die vor 1-48h geendet haben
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

    // 3. NoShow-Follow-up: 24h nach Webinar-Ende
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
