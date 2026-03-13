<?php
/**
 * cli/webinar-video.php — Webinar-Video Pipeline Runner
 * 
 * Usage: php cli/webinar-video.php <webinar_id>
 * 
 * Wird aufgerufen:
 *   1. Automatisch nach Wizard-Erstellung (via exec())
 *   2. Manuell vom Admin via "Video generieren" Button
 *   3. Per Cron fuer ausstehende Webinare
 *
 * Lock-File verhindert Doppelausfuehrung pro Webinar.
 */

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/vendor/autoload.php';

// Bootstrap
$dotenv = Dotenv\Dotenv::createImmutable(BASE_PATH);
$dotenv->load();

use Glulando\Core\Database;
use Glulando\Services\WebinarVideoPipeline;

$webinarId = (int)($argv[1] ?? 0);
if ($webinarId < 1) {
    echo "Usage: php webinar-video.php <webinar_id>\n";
    exit(1);
}

// Lock-File
$lockFile = sys_get_temp_dir() . "/webinar_video_{$webinarId}.lock";
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 3600) {
    echo "Pipeline laeuft bereits fuer Webinar #{$webinarId}\n";
    exit(0);
}
file_put_contents($lockFile, getmypid());

// Webapp-ID setzen (fuer IntegrationKeyHelper)
$db = Database::getInstance();
$w = $db->queryOne("SELECT webapp_id FROM webinars WHERE id = ?", [$webinarId]);
if (!$w) {
    echo "Webinar #{$webinarId} nicht gefunden\n";
    @unlink($lockFile);
    exit(1);
}
$GLOBALS['webapp_id'] = (int)$w->webapp_id;

echo "=== Webinar Video Pipeline #{$webinarId} ===\n";
echo "Start: " . date('Y-m-d H:i:s') . "\n\n";

try {
    $pipeline = new WebinarVideoPipeline($webinarId);
    $result = $pipeline->run();

    if ($result['success']) {
        echo "\n✅ Video erfolgreich erstellt!\n";
        echo "URL: {$result['video_url']}\n";
        echo "Dauer: {$result['duration']}s\n";
    } else {
        echo "\n❌ Pipeline fehlgeschlagen: {$result['error']}\n";
    }
} catch (\Throwable $e) {
    echo "\n❌ Exception: {$e->getMessage()}\n";
    $db->execute("UPDATE webinars SET status = 'draft' WHERE id = ?", [$webinarId]);
}

@unlink($lockFile);
echo "\nEnde: " . date('Y-m-d H:i:s') . "\n";
