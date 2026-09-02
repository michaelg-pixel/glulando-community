<?php
/**
 * glulando.de — ESP-Bridge Cron Runner v1.2 (16.07.2026 / 31.08.2026 / 02.09.2026)
 * Verarbeitet die esp_queue (eingehende Lead-Events aus DM Champ o.a.) und
 * schiebt Kontakte ins E-Mail-Tool des Tenants (KlickTipp/Mailjet/Brevo/...).
 * Muss minutely laufen, damit Leads zeitnah ankommen und der Backoff greift.
 *
 * v1.2 02.09.2026: + EspWsfDoneSync — wer das Webinar durchgeschaut hat
 *      (watch_pct >= 80), bekommt einen zweiten Tag. Erst damit laesst sich
 *      in KlickTipp die Angebots-Automation von der Einladungs-Automation
 *      trennen.
 *      REIHENFOLGE IST ABSICHT und nicht beliebig:
 *        1. Anmeldungen einreihen  (EspWebinarSync)
 *        2. Abschluesse einreihen  (EspWsfDoneSync)
 *        3. Queue senden           (processQueue)
 *      Die Queue wird nach id abgearbeitet. Landet ein Kontakt im selben
 *      Lauf in beiden Syncs, kommt so zuerst "angemeldet" und danach
 *      "durchgeschaut" an. Umgekehrt wuerde KlickTipp die Einladung nach dem
 *      Angebot ausliefern — der Teilnehmer bekaeme eine Einladung zu einem
 *      Workshop, den er gerade gesehen hat.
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
use Glulando\Services\EspWsfDoneSync;

function runEspBridgeQueue(): void
{
    // 1) Neue Anmeldungen einreihen.
    try {
        $queued = EspWebinarSync::run();
        if ($queued > 0) {
            echo "  ESP-Bridge: {$queued} Webinar-Anmeldung(en) eingereiht\n";
        }
    } catch (\Throwable $e) {
        echo "  ESP-Webinar-Sync Error: " . $e->getMessage() . "\n";
    }

    // 2) Abgeschlossene Webinare einreihen. Eigener try-Block: faellt dieser
    //    Sync aus, muessen Anmeldungen und Queue trotzdem weiterlaufen.
    try {
        $done = EspWsfDoneSync::run();
        if ($done > 0) {
            echo "  ESP-Bridge: {$done} Webinar-Abschluss/-Abschluesse eingereiht\n";
        }
    } catch (\Throwable $e) {
        echo "  ESP-WSF-Done-Sync Error: " . $e->getMessage() . "\n";
    }

    // 3) Queue senden.
    try {
        $stats = (new EspBridgeController())->processQueue();
        if (($stats['done'] ?? 0) > 0 || ($stats['failed'] ?? 0) > 0) {
            echo "  ESP-Bridge: {$stats['done']} sync, {$stats['failed']} fail, {$stats['skipped']} skip\n";
        }
    } catch (\Throwable $e) {
        echo "  ESP-Bridge Error: " . $e->getMessage() . "\n";
    }
}
