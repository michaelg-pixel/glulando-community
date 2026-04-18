<?php
/**
 * glulando — Refund Grace Lock Cron v1.0
 *
 * Sperrt Features, deren Grace-Period nach Refund abgelaufen ist.
 * Setzt feature_flags.enabled = 0 wenn expires_at < NOW().
 *
 * Ausfuehren: taeglich via Cron
 *   0 3 * * * cd /home/glulando/htdocs/glulando.de && php scripts/refund-grace-lock-cron.php
 */

require __DIR__ . '/../vendor/autoload.php';

(new \Dotenv\Dotenv(__DIR__ . '/..', '.env'))->load();

use Glulando\Core\Database;

$db = Database::getInstance();

$expired = $db->query(
    "SELECT id, webapp_id, feature
     FROM feature_flags
     WHERE enabled = 1
       AND source = 'digistore'
       AND expires_at IS NOT NULL
       AND expires_at < NOW()"
);

$count = 0;
foreach ($expired as $flag) {
    $db->execute(
        "UPDATE feature_flags SET enabled = 0, expires_at = NULL WHERE id = ?",
        [$flag->id]
    );
    echo "Locked: webapp={$flag->webapp_id}, feature={$flag->feature}\n";
    error_log("[refund-grace-lock-cron] Locked: webapp={$flag->webapp_id}, feature={$flag->feature}");
    $count++;
}

echo "Done. {$count} feature(s) locked after grace-period expiry.\n";
