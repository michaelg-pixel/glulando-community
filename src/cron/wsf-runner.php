<?php
/**
 * glulando.de — Workshop-Funnel + Segment-Versand + Lead-Mails Runner v1.2
 *
 * Minutely-Cron. Drei Aufgaben, bewusst in EINEM Runner:
 *
 *  1) runWorkshopFunnel()  — faellige Schritte der persoenlichen
 *     Workshop-Funnel-Zeitachsen (wsf_run_steps).
 *  2) Segment-Versand      — Bloecke offener Auftraege aus
 *     segment_broadcasts (Push/Mail an Tag-Segmente).
 *  3) Lead-Mail-Kampagnen  — 5-Mail-Sequenz an importierte Listen, die zur
 *     Webinar-Anmeldung fuehren soll (wlc_campaigns / wlc_recipients).
 *
 * WARUM ZUSAMMEN: Alles drei ist ausgehende Automatisierung im Minutentakt und
 * teilt dieselben Schutzmechanismen (Sperrliste, Abmeldung, Push-
 * Einstellungen). Ein zweiter Eintrag im zentralen Cron-Loader (run.php)
 * haette einen weiteren Eingriff in die kritischste Datei des Projekts
 * bedeutet — dafuer ist der Nutzen zu gering. Die Trennung liegt in den
 * Services, nicht in der Cron-Verdrahtung.
 *
 * MINUTELY und nicht stuendlich, weil die Funnel-Sequenz Schritte mit
 * Minuten-Aufloesung enthaelt (T-10 Min "Startet gleich", T+50 Min
 * CTA-Einblendung). Bei stuendlichem Lauf waere die Erinnerung wertlos.
 * Die Lead-Mails profitieren zusaetzlich davon: der Minutentakt verteilt den
 * Versand automatisch und verhindert einen Schwall an eine kalte Liste.
 *
 * File-Lock analog publishScheduledPosts (run.php v6.4): verhindert, dass
 * sich zwei Laeufe ueberholen. Zweite Absicherung liegt in den Services
 * selbst (atomarer Claim je Schritt, Cursor je Auftrag) — Defense-in-Depth,
 * weil ein Lock bei abweichendem tmp-Mount versagen kann.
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
        // ── 1) Workshop-Funnel ─────────────────────────────────
        try {
            $s = (new \Glulando\Services\WsfRunnerService())->processDue();
            if (($s['due'] ?? 0) > 0 || ($s['purchased'] ?? 0) > 0 || ($s['inactive'] ?? 0) > 0) {
                $parts = [];
                if (!empty($s['sent']))      $parts[] = "{$s['sent']} gesendet";
                if (!empty($s['skipped']))   $parts[] = "{$s['skipped']} uebersprungen";
                if (!empty($s['stale']))     $parts[] = "{$s['stale']} ueberfaellig";
                if (!empty($s['failed']))    $parts[] = "{$s['failed']} fehlgeschlagen";
                if (!empty($s['purchased'])) $parts[] = "{$s['purchased']} Kauf-Stopp";
                if (!empty($s['inactive']))  $parts[] = "{$s['inactive']} inaktiv";
                echo "  WorkshopFunnel: " . ($parts ? implode(', ', $parts) : "{$s['due']} faellig") . "\n";
            }
        } catch (\Throwable $e) {
            echo "  WorkshopFunnel Error: " . $e->getMessage() . "\n";
        }

        // ── 2) Segment-Versand ─────────────────────────────────
        try {
            $b = (new \Glulando\Services\SegmentBroadcastService())->processDue();
            if (($b['jobs'] ?? 0) > 0) {
                echo "  SegmentVersand: {$b['jobs']} Auftraege, {$b['sent']} gesendet, {$b['skipped']} uebersprungen\n";
            }
        } catch (\Throwable $e) {
            echo "  SegmentVersand Error: " . $e->getMessage() . "\n";
        }

        // ── 3) Lead-Mail-Kampagnen ─────────────────────────────
        try {
            $l = (new \Glulando\Services\WlcRunnerService())->processDue();
            if (($l['sent'] ?? 0) > 0 || ($l['converted'] ?? 0) > 0 || ($l['failed'] ?? 0) > 0) {
                $parts = [];
                if (!empty($l['sent']))      $parts[] = "{$l['sent']} gesendet";
                if (!empty($l['converted'])) $parts[] = "{$l['converted']} angemeldet (Stopp)";
                if (!empty($l['skipped']))   $parts[] = "{$l['skipped']} gesperrt";
                if (!empty($l['failed']))    $parts[] = "{$l['failed']} fehlgeschlagen";
                echo "  LeadMails: " . implode(', ', $parts) . "\n";
            }
        } catch (\Throwable $e) {
            echo "  LeadMails Error: " . $e->getMessage() . "\n";
        }
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}
