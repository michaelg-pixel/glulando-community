<?php
/**
 * glulando.de — Cron: Hourly v1.5
 * v1.5: + PremiumSpaceContentEngine (KI-Posts + Videos in Paid Spaces)
 * v1.4: + Autopilot (Feed-Posts, Reports, Budget)
 * v1.3: + Feed-Reactions + Buddy Cleanup
 *
 * CloudPanel Crontab (jede Stunde):
 *   /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-hourly.php
 */

$argv = ['cron', 'hourly'];

$lockFile = '/tmp/glulando_cron_hourly.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 3000) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

require __DIR__ . '/../src/cron/run.php';
require __DIR__ . '/../src/cron/run-micro-content.php';

require_once __DIR__ . '/../src/cron/onboarding-runner.php';
runOnboardingSequence();

require_once __DIR__ . '/../src/cron/feed-reactions-runner.php';
runFeedReactions();

require_once __DIR__ . '/../src/cron/autopilot-runner.php';
runAutopilot();

// v1.5: Premium Space Content (KI-Posts + Videos)
require_once __DIR__ . '/../src/cron/premium-space-content-runner.php';
runPremiumSpaceContent();
