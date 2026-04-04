<?php
/**
 * glulando.de — Cron: Daily v1.1
 * v1.1: + AutonomousSpaceCreator (KI erstellt Paid Spaces)
 * v1.0: Sessions beenden, Bookings, DSGVO Cleanup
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

// v1.1: Autonomer Space-Creator
require_once __DIR__ . '/../src/cron/auto-space-creator-runner.php';
runAutonomousSpaceCreator();
