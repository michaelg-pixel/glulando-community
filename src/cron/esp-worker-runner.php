<?php
/**
 * glulando.de — ESP-Bridge Cron Runner v1.0 (16.07.2026)
 * Verarbeitet die esp_queue (eingehende Lead-Events aus DM Champ o.a.) und
 * schiebt Kontakte ins E-Mail-Tool des Tenants (Mailjet/Brevo/Quentn/...).
 * Muss minutely laufen, damit Leads zeitnah ankommen und der Backoff greift.
 *
 * Nutzt dieselbe Logik wie der HTTP-Worker (EspBridgeController::processQueue),
 * aber ohne Secret/HTTP — direkt im Unified Cron-Runner.
 */

use Glulando\Controllers\EspBridgeController;

function runEspBridgeQueue(): void
{
    try {
        $stats = (new EspBridgeController())->processQueue();
        if (($stats['done'] ?? 0) > 0 || ($stats['failed'] ?? 0) > 0) {
            echo "  ESP-Bridge: {$stats['done']} sync, {$stats['failed']} fail, {$stats['skipped']} skip\n";
        }
    } catch (\Throwable $e) {
        echo "  ESP-Bridge Error: " . $e->getMessage() . "\n";
    }
}
