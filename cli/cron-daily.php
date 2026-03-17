<?php
/**
 * glulando.de — Cron: Daily v1.0
 * Sessions beenden, Bookings abschliessen, DSGVO Cleanup, Queue Cleanup.
 *
 * CloudPanel Crontab (taeglich 03:00):
 *   /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-daily.php
 */

$argv = ['cron', 'daily'];

$lockFile = '/tmp/glulando_cron_daily.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 7200) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

require __DIR__ . '/../src/cron/run.php';
