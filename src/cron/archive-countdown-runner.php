<?php
/**
 * archive-countdown-runner.php v1.1
 * v1.1: CAST(REPLACE(... 'T', ' ') AS DATETIME) statt STR_TO_DATE — robust gegen
 *       beide Datumsformate (mit und ohne 'T', mit und ohne Sekunden).
 *       Hintergrund: admin-countdown-post-btn.js speichert 'YYYY-MM-DDTHH:MM' direkt,
 *       Calendar-Modal speichert 'YYYY-MM-DD HH:MM:SS'. Beide muessen geparst werden.
 * v1.0: erste Version (nur STR_TO_DATE — failed bei T-Format)
 *
 * Archiviert Posts deren Countdown-CTA abgelaufen ist + 24h Karenzzeit.
 * Wenn cta_expires fehlt: 24h nach countdown_target.
 * archived_at = NOW(), is_pinned = 0. Posts bleiben in DB.
 * Filter im Feed (PostController v4.5+) blendet sie aus.
 */

use Glulando\Core\Database;

function runArchiveCountdown(): void {
    try {
        $db = Database::getInstance();
        /* CAST(REPLACE(...)) ist liberaler als STR_TO_DATE — akzeptiert
           '2026-12-31 18:30:00' UND '2026-12-31 18:30' (ohne Sekunden). */
        $sql = "
            UPDATE posts
            SET archived_at = NOW(), is_pinned = 0
            WHERE archived_at IS NULL
              AND metadata IS NOT NULL
              AND JSON_EXTRACT(metadata, '$.countdown_target') IS NOT NULL
              AND (
                   (
                     JSON_EXTRACT(metadata, '$.countdown_cta_expires') IS NOT NULL
                     AND CAST(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.countdown_cta_expires')), 'T', ' ') AS DATETIME) < DATE_SUB(NOW(), INTERVAL 24 HOUR)
                   )
                   OR
                   (
                     JSON_EXTRACT(metadata, '$.countdown_cta_expires') IS NULL
                     AND CAST(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.countdown_target')), 'T', ' ') AS DATETIME) < DATE_SUB(NOW(), INTERVAL 24 HOUR)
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
