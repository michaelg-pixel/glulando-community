<?php
/**
 * glulando.de — ESP-Bridge Cron Runner v1.1 (16.07.2026 / 31.08.2026)
 * Verarbeitet die esp_queue (eingehende Lead-Events aus DM Champ o.a.) und
 * schiebt Kontakte ins E-Mail-Tool des Tenants (KlickTipp/Mailjet/Brevo/...).
 * Muss minutely laufen, damit Leads zeitnah ankommen und der Backoff greift.
 *
 * v1.1 31.08.2026: Vor der Queue laeuft EspWebinarSync — neue
 *      Webinar-Anmeldungen werden eingereiht und im selben Lauf
 *      uebertragen. Reihenfolge ist Absicht: erst einreihen, dann senden.
 *
 * Nutzt dieselbe Logik wie der HTTP-Worker (EspBridgeController::processQueue),
 * aber ohne Secret/HTTP — direkt im Unified Cron-Runner.
 */

use Glulando\Controllers\EspBridgeController;
use Glulando\Services\EspWebinarSync;

function runEspBridgeQueue(): void
{
    try {
        $queued = EspWebinarSync::run();
        if ($queued > 0) {
            echo "  ESP-Bridge: {$queued} Webinar-Anmeldung(en) eingereiht\n";
        }
    } catch (\Throwable $e) {
        echo "  ESP-Webinar-Sync Error: " . $e->getMessage() . "\n";
    }

    try {
        $stats = (new EspBridgeController())->processQueue();
        if (($stats['done'] ?? 0) > 0 || ($stats['failed'] ?? 0) > 0) {
            echo "  ESP-Bridge: {$stats['done']} sync, {$stats['failed']} fail, {$stats['skipped']} skip\n";
        }
    } catch (\Throwable $e) {
        echo "  ESP-Bridge Error: " . $e->getMessage() . "\n";
    }
}
