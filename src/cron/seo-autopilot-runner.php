<?php
/**
 * glulando.de — SEO AutoPilot Cron Runner
 * Wird aus src/cron/run.php (Modus daily) aufgerufen: runSeoAutoPilot().
 * Voll-Auto: DataForSEO-Discovery + Gemini-Generierung + Auto-Publish.
 * Alle Sicherungen (Not-Aus, Tageslimit, Fokus-Silos) im Service.
 */

use Glulando\Services\SeoAutoPilotService;

function runSeoAutoPilot(): void
{
    try {
        $stats = (new SeoAutoPilotService())->run();
        if (!($stats['enabled'] ?? false)) { echo "  SEO-AutoPilot: aus\n"; return; }
        echo "  SEO-AutoPilot: {$stats['discovered']} entdeckt, {$stats['generated']} generiert "
           . "({$stats['live']} live, {$stats['draft']} Entwurf)\n";
    } catch (\Throwable $e) {
        echo "  SEO-AutoPilot Error: " . $e->getMessage() . "\n";
    }
}
