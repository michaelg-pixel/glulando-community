<?php
/**
 * archive-countdown-runner.php v1.0
 * Archiviert Posts deren Countdown-CTA abgelaufen ist + 24h Karenzzeit.
 *
 * Logik:
 *   - Wenn metadata.countdown_cta_expires gesetzt und vor (NOW() - 24h) → archivieren.
 *   - Sonst wenn nur metadata.countdown_target gesetzt und vor (NOW() - 24h) → archivieren.
 *   - is_pinned wird auf 0 gesetzt, damit kein gepinnter Geister-Post bleibt.
 *
 * Archiviert = posts.archived_at = NOW(). Posts bleiben in DB (für Audit / Rollback).
 * Filter im Feed (PostController v4.5+) blendet sie aus.
 */

use Glulando\Core\Database;

function runArchiveCountdown(): void {
    try {
        $db = Database::getInstance();
        /* Posts mit Countdown deren CTA-Ablauf > 24h zurueck ist */
        $sql = "
            UPDATE posts
            SET archived_at = NOW(), is_pinned = 0
            WHERE archived_at IS NULL
              AND metadata IS NOT NULL
              AND JSON_EXTRACT(metadata, '$.countdown_target') IS NOT NULL
              AND (
                   (
                     JSON_EXTRACT(metadata, '$.countdown_cta_expires') IS NOT NULL
                     AND STR_TO_DATE(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.countdown_cta_expires')), '%Y-%m-%d %H:%i:%s') < DATE_SUB(NOW(), INTERVAL 24 HOUR)
                   )
                   OR
                   (
                     JSON_EXTRACT(metadata, '$.countdown_cta_expires') IS NULL
                     AND STR_TO_DATE(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.countdown_target')), '%Y-%m-%d %H:%i:%s') < DATE_SUB(NOW(), INTERVAL 24 HOUR)
                   )
              )
        ";
        $count = $db->execute($sql);
        if ($count > 0) echo "  Countdown-Archiv: {$count} Posts archiviert\n";
    } catch (\Throwable $e) {
        error_log('[archive-countdown-runner] ' . $e->getMessage());
        echo '  Countdown-Archiv Fehler: ' . $e->getMessage() . "\n";
    }
}
