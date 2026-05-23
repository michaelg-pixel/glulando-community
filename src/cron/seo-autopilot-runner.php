<?php
/**
 * glulando.de — SEO AutoPilot Cron Runner
 * Wird aus src/cron/run.php (Modus daily) aufgerufen: runSeoAutoPilot().
 * Voll-Auto: DataForSEO-Discovery + Gemini-Generierung + Auto-Publish.
 * Alle Sicherungen (Not-Aus, Tageslimit, Fokus-Silos) im Service.
 *
 * v1.2 23.05.2026: + runSeoHealthCheck() (Plan §9). Laeuft daily VOR dem
 *      AutoPilot: prueft via Search-Console-API die Indexierung der Live-Seiten
 *      (setzt indexed_at/index_checked_at) und regelt seo_autopilot_pages_per_day
 *      automatisch hoch/runter. No-op ohne Google-Service-Account.
 * v1.1 23.05.2026: + SEO-Lead Nurture-Strecke. runSeoAutoPilot() ruft zu Beginn
 *      runSeoNurture() (aus seo-nurture-runner.php). Bewusst hier eingehaengt,
 *      um die grosse run.php nicht anfassen zu muessen — Nurture laeuft daily
 *      UNABHAENGIG vom AutoPilot-Not-Aus (Aufruf vor dem enabled-Check).
 */

use Glulando\Services\SeoAutoPilotService;
use Glulando\Services\SeoHealthCheckService;

require_once __DIR__ . '/seo-nurture-runner.php';

function runSeoAutoPilot(): void
{
    // Nurture-Mailstrecke an bestaetigte SEO-Leads (10 Mails / 3 Tage).
    // Laeuft immer, auch wenn der SEO-AutoPilot deaktiviert ist.
    runSeoNurture();

    // Indexierungs-Health-Check + Auto-Ramp-up (regelt pages_per_day).
    // Laeuft VOR dem AutoPilot, damit ein geaendertes Tempo sofort greift.
    // No-op ohne Google-Service-Account.
    runSeoHealthCheck();

    try {
        $stats = (new SeoAutoPilotService())->run();
        if (!($stats['enabled'] ?? false)) { echo "  SEO-AutoPilot: aus\n"; return; }
        echo "  SEO-AutoPilot: {$stats['discovered']} entdeckt, {$stats['generated']} generiert "
           . "({$stats['live']} live, {$stats['draft']} Entwurf)\n";
    } catch (\Throwable $e) {
        echo "  SEO-AutoPilot Error: " . $e->getMessage() . "\n";
    }
}

function runSeoHealthCheck(): void
{
    try {
        $s = (new SeoHealthCheckService())->run();
        if (!($s['enabled'] ?? false)) return; // kein GSC-Service-Account → still
        $ratio = $s['ratio'] !== null ? (round($s['ratio'] * 100) . '%') : 'n/a';
        echo "  SEO-Health: {$s['checked']} geprueft, {$s['indexed']} indexiert, "
           . "Quote {$ratio}, Aktion {$s['action']}"
           . ($s['per_day'] !== null ? " (pages/Tag: {$s['per_day']})" : '') . "\n";
    } catch (\Throwable $e) {
        echo "  SEO-Health Error: " . $e->getMessage() . "\n";
    }
}
