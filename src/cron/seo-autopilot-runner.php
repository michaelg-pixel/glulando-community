<?php
/**
 * glulando.de — SEO AutoPilot Cron Runner
 * Wird aus src/cron/run.php (Modus daily) aufgerufen: runSeoAutoPilot().
 * Voll-Auto: DataForSEO-Discovery + Gemini-Generierung + Auto-Publish.
 * Alle Sicherungen (Not-Aus, Tageslimit, Fokus-Silos) im Service.
 *
 * v1.1 23.05.2026: + SEO-Lead Nurture-Strecke. runSeoAutoPilot() ruft zu Beginn
 *      runSeoNurture() (aus seo-nurture-runner.php). Bewusst hier eingehaengt,
 *      um die grosse run.php nicht anfassen zu muessen — Nurture laeuft daily
 *      UNABHAENGIG vom AutoPilot-Not-Aus (Aufruf vor dem enabled-Check).
 */

use Glulando\Services\SeoAutoPilotService;

require_once __DIR__ . '/seo-nurture-runner.php';

function runSeoAutoPilot(): void
{
    // Nurture-Mailstrecke an bestaetigte SEO-Leads (10 Mails / 3 Tage).
    // Laeuft immer, auch wenn der SEO-AutoPilot deaktiviert ist.
    runSeoNurture();

    try {
        $stats = (new SeoAutoPilotService())->run();
        if (!($stats['enabled'] ?? false)) { echo "  SEO-AutoPilot: aus\n"; return; }
        echo "  SEO-AutoPilot: {$stats['discovered']} entdeckt, {$stats['generated']} generiert "
           . "({$stats['live']} live, {$stats['draft']} Entwurf)\n";
    } catch (\Throwable $e) {
        echo "  SEO-AutoPilot Error: " . $e->getMessage() . "\n";
    }
}
