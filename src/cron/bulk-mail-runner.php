<?php
/**
 * glulando.de — Bulk Mail Runner v1.0
 *
 * Verarbeitet faellige Rundmail-Kampagnen (status='scheduled' und
 * scheduled_at <= NOW()) sowie laufende Kampagnen (status='sending',
 * deren Versand ueber mehrere Batches geht).
 *
 * Ausgefuehrt stuendlich via src/cron/run.php (mode=hourly).
 * Pro Lauf verarbeitet BulkMailService::processCampaign() einen Batch
 * (max. 200 Empfaenger); grosse Kampagnen laufen ueber mehrere Ticks.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Glulando\Core\Database;

function runBulkMailCampaigns(): void
{
    try {
        $db = Database::getInstance();

        // 1) Faellige geplante Kampagnen auf 'sending' setzen (atomic claim).
        $db->execute(
            "UPDATE bulk_mail_campaigns
                SET status = 'sending'
              WHERE status = 'scheduled'
                AND scheduled_at IS NOT NULL
                AND scheduled_at <= NOW()"
        );

        // 2) Alle laufenden Kampagnen (max. 10 pro Tick) batchweise verarbeiten.
        $rows = $db->query(
            "SELECT id FROM bulk_mail_campaigns WHERE status = 'sending' ORDER BY id ASC LIMIT 10"
        );
        if (empty($rows)) return;

        $svc = new \Glulando\Services\BulkMailService();
        $totalSent = 0; $totalFailed = 0; $campaigns = 0;

        foreach ($rows as $r) {
            try {
                $stats = $svc->processCampaign((int)$r->id);
                $totalSent   += (int)($stats['sent'] ?? 0);
                $totalFailed += (int)($stats['failed'] ?? 0);
                $campaigns++;
            } catch (\Throwable $e) {
                error_log('[BulkMailRunner] campaign #' . $r->id . ' failed: ' . $e->getMessage());
                // Kampagne nicht endlos haengen lassen.
                $db->execute("UPDATE bulk_mail_campaigns SET status = 'failed' WHERE id = ?", [(int)$r->id]);
            }
        }

        if ($totalSent > 0 || $totalFailed > 0) {
            echo "  BulkMail: {$campaigns} Kampagnen, {$totalSent} gesendet, {$totalFailed} fehlgeschlagen\n";
        }
    } catch (\Throwable $e) {
        echo "  BulkMail Error: " . $e->getMessage() . "\n";
        error_log('[BulkMailRunner] ' . $e->getMessage());
    }
}
