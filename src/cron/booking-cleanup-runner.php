<?php
/**
 * glulando.de — Booking Cleanup Runner v1.0
 * 23.09.2026 — Loescht stornierte Buchungen, deren Termin > 90 Tage zurueckliegt.
 * Beendete (bestaetigte) Termine bleiben im Archiv erhalten.
 *
 * Aufruf: aus cli/cron-daily.php (fail-silent)
 */

use Glulando\Core\Database;

function runBookingCleanup(): void
{
    try {
        $days = 90; // fest, vorvalidiert (kein INTERVAL-Placeholder)
        Database::getInstance()->execute(
            "DELETE FROM booking_appointments
             WHERE status = 'cancelled' AND starts_at < (NOW() - INTERVAL {$days} DAY)"
        );
    } catch (\Throwable $e) {
        error_log('[Cron][BookingCleanup] Failed: ' . $e->getMessage());
    }
}
