<?php
/**
 * glulando.de — Cron: Weekly v1.0
 * Stripe Payout Fees synchronisieren.
 *
 * CloudPanel Crontab (montags 04:00):
 *   /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-weekly.php
 */

$argv = ['cron', 'weekly'];

$lockFile = '/tmp/glulando_cron_weekly.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 7200) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

require __DIR__ . '/../src/cron/run.php';
