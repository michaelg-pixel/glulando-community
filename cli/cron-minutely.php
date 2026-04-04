<?php
/**
 * glulando.de — Cron: Minutely v1.1
 * v1.1: + Space Post Push Notifications
 * v1.0: Auto-Reply Queue, Space Seeding, Sales Signals
 *
 * CloudPanel Crontab (jede Minute):
 *   /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-minutely.php
 */

$argv = ['cron', 'minutely'];

$lockFile = '/tmp/glulando_cron_minutely.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 120) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

require __DIR__ . '/../src/cron/run.php';

// v1.1: Push fuer neue Space-Posts
require_once __DIR__ . '/../src/cron/space-push-runner.php';
runSpacePostNotifications();
