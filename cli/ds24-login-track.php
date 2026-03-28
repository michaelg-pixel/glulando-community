<?php
/**
 * DS24 Login-Tracking Cron v1.0
 * Laeuft stuendlich. Findet DS24-Kaeufer die sich eingeloggt haben
 * und sendet die Rueckmeldung an Digistore24.
 *
 * CloudPanel: php /home/glulando/htdocs/glulando.de/cli/ds24-login-track.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\DigistoreTrackingService;

$db = Database::getInstance();

// Finde DS24-User die eingeloggt sind aber noch nicht getrackt
$users = $db->query(
    "SELECT u.id, u.signup_source_id, w.id as webapp_id
     FROM users u
     JOIN webapps w ON w.tenant_id = u.tenant_id
     WHERE u.signup_source_id IS NOT NULL
       AND u.signup_source_id != ''
       AND u.ds24_first_login_at IS NULL
       AND u.last_login_at IS NOT NULL
     LIMIT 50"
);

$tracked = 0;
foreach ($users as $user) {
    try {
        DigistoreTrackingService::trackFirstLogin((int)$user->id, (int)$user->webapp_id);
        $tracked++;
    } catch (\Throwable $e) {
        error_log("[DS24Cron] Fehler User {$user->id}: " . $e->getMessage());
    }
}

if ($tracked > 0) {
    error_log("[DS24Cron] {$tracked} Login-Events an DS24 gemeldet");
}
