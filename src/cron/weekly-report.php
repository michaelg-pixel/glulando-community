<?php
/**
 * glulando.de — Weekly Report Cron v1.0
 * Generiert automatische Wochen-Reports fuer alle aktiven WebApps.
 * Push-Notification an jeden Admin.
 *
 * Cron: 0 6 * * 1 (Montag 06:00 Uhr)
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/config/bootstrap.php';

use Glulando\Services\WeeklyReportService;
use Glulando\Services\PushService;
use Glulando\Core\Database;

$lockFile = '/tmp/weekly-report.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 600) {
    exit(0);
}
file_put_contents($lockFile, getmypid());

try {
    $reportService = new WeeklyReportService();
    $push = new PushService();
    $db = Database::getInstance();
    $generated = 0;

    $webapps = WeeklyReportService::getWebAppsForReport();

    foreach ($webapps as $wa) {
        try {
            $reportId = $reportService->generate($wa->id);

            if ($reportId) {
                $generated++;

                // Admin per Push benachrichtigen
                $admin = $db->queryOne("SELECT user_id FROM webapps WHERE id = ?", [$wa->id]);
                if ($admin) {
                    $push->send(
                        $admin->user_id,
                        $wa->id,
                        'Dein Wochen-Report ist da! Schau dir die Highlights an.',
                        'Wochen-Report',
                        '/admin/reports'
                    );
                }
            }
        } catch (\Throwable $e) {
            error_log("Weekly report failed for webapp {$wa->id}: " . $e->getMessage());
        }
    }

    echo date('Y-m-d H:i:s') . " — {$generated} Reports generiert\n";
} catch (\Throwable $e) {
    error_log("Weekly Report Cron Error: " . $e->getMessage());
} finally {
    @unlink($lockFile);
}
