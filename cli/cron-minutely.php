<?php
/**
 * glulando.de — Cron: Minutely v1.2
 * v1.2: + CommunityPushService (Coach-Posts, Gamification, Reactions, Space-Posts)
 * v1.1: + Space Post Push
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

// v1.2: Zentraler Community Push (ersetzt space-push-runner)
require_once __DIR__ . '/../src/cron/community-push-runner.php';
runCommunityPush();
