<?php
/**
 * glulando.de — Cron: Weekly v1.3
 * v1.3 19.05.2026: + ResourceRefillCronService (Stufe-1 Auto-Refill bis 10
 *      Resources/Webapp). Laeuft direkt nach den anderen weekly Tasks.
 * v1.2: + Video Insights Analyse (Pr\u00fcfer: Frage-Cluster + Vorschl\u00e4ge)
 * v1.1: + Affiliate Auto-Recruiter (Growth Features)
 * v1.0: Stripe Payout Fees
 *
 * CloudPanel Crontab (montags 04:00):
 *   /usr/bin/php8.5 /home/glulando/htdocs/glulando.de/cli/cron-weekly.php
 */

$argv = ['cron', 'weekly'];

$lockFile = '/tmp/glulando_cron_weekly.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 7200) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

require __DIR__ . '/../src/cron/run.php';

// v1.1: Growth Features (Affiliate Auto-Recruiter)
require_once __DIR__ . '/../src/cron/growth-features-runner.php';
runAffiliateRecruiter();

// v1.2: Video Insights — Pr\u00fcfer-Analyse
require_once __DIR__ . '/../src/cron/video-insights-runner.php';
runVideoInsightsAnalysis();

// v1.3: Resource-Library Auto-Refill (Stufe 1)
try {
    \Glulando\Services\ResourceRefillCronService::run();
} catch (\Throwable $e) {
    error_log("[CronWeekly] ResourceRefill failed: " . $e->getMessage());
}
