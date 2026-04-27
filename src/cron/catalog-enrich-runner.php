<?php
/**
 * glulando.de — Catalog Enrichment Runner v1.0
 *
 * Laeuft minutely. Findet neue product_catalog Eintraege ohne KI-Felder
 * und reichert sie via Gemini an (pain_points, benefits, ai_pitch_hint).
 * Begrenzt auf 5 Eintraege pro Run um Token-Budget zu schonen.
 *
 * Wird von src/cron/run.php im minutely-Mode aufgerufen.
 */

function runCatalogEnrichment(): void
{
    try {
        $svc = new \Glulando\Services\ProductCatalogSyncService();
        $stats = $svc->enrichPending();
        if ($stats['enriched'] > 0 || $stats['failed'] > 0) {
            echo "  Catalog-Enrich: {$stats['enriched']} angereichert, {$stats['failed']} Fehler\n";
        }
    } catch (\Throwable $e) {
        echo "  Catalog-Enrich Error: " . $e->getMessage() . "\n";
    }
}
