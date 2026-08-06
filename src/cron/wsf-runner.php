<?php
/**
 * glulando.de — Workshop-Funnel Runner
 *
 * Minutely-Cron: verarbeitet faellige Schritte der persoenlichen
 * Workshop-Funnel-Zeitachsen (wsf_run_steps).
 *
 * MINUTELY und nicht stuendlich, weil die Sequenz Schritte mit
 * Minuten-Aufloesung enthaelt (z.B. T-10 Min "Startet gleich", T+50 Min
 * CTA-Einblendung). Bei stuendlichem Lauf waere die Erinnerung wertlos.
 *
 * File-Lock analog publishScheduledPosts (run.php v6.4): verhindert, dass sich
 * zwei Laeufe ueberholen. Zweite Absicherung liegt im Service selbst
 * (atomarer Claim je Schritt) — Defense-in-Depth, weil ein Lock bei
 * abweichendem tmp-Mount versagen kann.
 */
function runWorkshopFunnel(): void
{
    $lockFile = sys_get_temp_dir() . '/glulando_wsf_runner.lock';
    $fp = @fopen($lockFile, 'c');
    if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
        if ($fp) fclose($fp);
        return; // anderer Worker laeuft bereits
    }
    try {
        $svc = new \Glulando\Services\WsfRunnerService();
        $s = $svc->processDue();
        if (($s['due'] ?? 0) > 0) {
            $parts = [];
            if ($s['sent'])    $parts[] = "{$s['sent']} gesendet";
            if ($s['skipped']) $parts[] = "{$s['skipped']} uebersprungen";
            if ($s['stale'])   $parts[] = "{$s['stale']} ueberfaellig";
            if ($s['failed'])  $parts[] = "{$s['failed']} fehlgeschlagen";
            echo "  WorkshopFunnel: " . ($parts ? implode(', ', $parts) : "{$s['due']} faellig") . "\n";
        }
    } catch (\Throwable $e) {
        echo "  WorkshopFunnel Error: " . $e->getMessage() . "\n";
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}
