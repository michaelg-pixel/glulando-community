<?php
/**
 * glulando.de — Workshop-Funnel + Segment-Versand + Lead-Mails Runner v1.5
 *
 * Minutely-Cron. Vier Aufgaben, bewusst in EINEM Runner:
 *
 *  1) runWorkshopFunnel()  — faellige Schritte der persoenlichen
 *     Workshop-Funnel-Zeitachsen (wsf_run_steps).
 *  2) Segment-Versand      — Bloecke offener Auftraege aus
 *     segment_broadcasts (Push/Mail an Tag-Segmente).
 *  3) Lead-Mail-Kampagnen  — 5-Mail-Sequenz an importierte Listen, die zur
 *     Webinar-Anmeldung fuehren soll (wlc_campaigns / wlc_recipients).
 *  4) Community-Zugangsmail — 60 Minuten nach der Anmeldebestaetigung.
 *
 * WARUM ZUSAMMEN: Alles ist ausgehende Automatisierung im Minutentakt und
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
 *
 * v1.5 (26.08.2026): + WebinarCommunityMailQueue. Die Community-Zugangsmail
 *      ging bisher in derselben Minute raus wie die Bestaetigung mit dem
 *      Webinarlink — zwei Mails desselben Absenders im Sekundenabstand
 *      wirken wie ein Doppelversand und nehmen der wichtigeren Mail die
 *      Klickrate. Sie folgt jetzt 60 Minuten spaeter. Bewusst ANS ENDE des
 *      Laufs: reine Nachzuegler-Zustellung, sie darf die zeitkritischen
 *      Funnel-Schritte nicht verzoegern.
 * v1.4 (19.08.2026): + WsfCustomStopService VOR dem Versand. Erkennt Kaeufer
 *      an der DS24-Kennung custom=wsf{run_id} (WsfStepExecutor v1.7) und
 *      damit unabhaengig von der Kaeufer-E-Mail. Reihenfolge ist wesentlich:
 *      laeuft der Stopp erst nach processDue(), geht der Last-Call in
 *      derselben Minute noch an einen Kunden raus.
 * v1.3 (19.08.2026): + runWsfHeartbeatCheck() — siehe unten.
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
        // ── 0) Kauf-Stopp ueber die custom-Kennung ─────────────
        // Dritter, adressunabhaengiger Weg neben Kurs-Einschreibung und
        // Produkt-ID+E-Mail (beide in WsfRunnerService). Bewusst zuerst.
        try {
            $c = (new \Glulando\Services\WsfCustomStopService())->processDue();
            if ($c > 0) echo "  WorkshopFunnel: {$c} Kauf-Stopp (custom)\n";
        } catch (\Throwable $e) {
            echo "  WorkshopFunnel CustomStop Error: " . $e->getMessage() . "\n";
        }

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

        // ── 4) Community-Zugangsmail (60 Min nach Bestaetigung) ─
        try {
            $cm = (new \Glulando\Services\WebinarCommunityMailQueue())->sendDue();
            if ($cm > 0) echo "  CommunityZugang: {$cm} gesendet\n";
        } catch (\Throwable $e) {
            echo "  CommunityZugang Error: " . $e->getMessage() . "\n";
        }
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

/**
 * v1.3 — Waechter fuer den minuetlichen Lauf. Gehoert in den STUENDLICHEN
 * Cron (cli/cron-hourly.php), niemals hierher in den minuetlichen Block:
 * ein Runner, der nicht laeuft, kann seinen eigenen Ausfall nicht melden.
 * Genau daran ist der Ausfall vom 19.08.2026 vier Stunden lang unbemerkt
 * geblieben — der Crontab-Eintrag "* * * * * cron-minutely.php" fehlte
 * komplett, waehrend alle stuendlichen Jobs normal weiterliefen. Aufgefallen
 * ist es erst, weil ein angepinnter Workshop-Post im Feed fehlte.
 *
 * WsfRunnerService::heartbeat() schreibt bei jedem Durchgang
 * platform_settings['wsf_runner_last_run'] (UTC). Ist der Wert aelter als
 * $maxMinutes, steht der minuetliche Cron.
 *
 * Ein Alarm hoechstens alle 3 Stunden — ein Cron-Ausfall wird nicht dadurch
 * besser behoben, dass stuendlich dieselbe Mail eintrifft.
 */
function runWsfHeartbeatCheck(int $maxMinutes = 15): void
{
    try {
        $db = \Glulando\Core\Database::getInstance();

        $row  = $db->queryOne("SELECT `value` AS v FROM platform_settings WHERE `key` = 'wsf_runner_last_run'");
        $last = ($row && !empty($row->v)) ? (string)$row->v : '';
        $lastTs = $last !== '' ? strtotime($last . ' UTC') : false;

        // Noch nie gelaufen -> kein Alarm. Der Schluessel entsteht beim ersten
        // Durchgang; sonst wuerde jede Neuinstallation sofort Alarm schlagen.
        if ($lastTs === false) return;

        $ageMin = (int)floor((time() - $lastTs) / 60);
        if ($ageMin <= $maxMinutes) return;

        $alert   = $db->queryOne("SELECT `value` AS v FROM platform_settings WHERE `key` = 'wsf_runner_alert_at'");
        $alertTs = ($alert && !empty($alert->v)) ? strtotime((string)$alert->v . ' UTC') : false;
        if ($alertTs !== false && (time() - $alertTs) < 10800) return;

        $due = $db->queryOne(
            "SELECT COUNT(*) AS c FROM wsf_run_steps WHERE status = 'pending' AND due_at <= UTC_TIMESTAMP()"
        );
        $dueCount = (int)($due->c ?? 0);

        $msg = "Der minuetliche Cron liefert seit {$ageMin} Minuten kein Lebenszeichen. "
             . "Faellige Funnel-Schritte: {$dueCount}.";
        echo "  WSF-Heartbeat: ALARM — {$msg}\n";

        $db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES ('wsf_runner_alert_at', UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE `value` = UTC_TIMESTAMP()"
        );

        try {
            $mail = new \Glulando\Services\MailService();
            $mail->sendRaw(
                $_ENV['SUPERADMIN_EMAIL'] ?? 'michael@glulando.de',
                'SuperAdmin',
                'Alarm: Workshop-Funnel steht still',
                "<p>{$msg}</p>"
                . "<p>Letztes Lebenszeichen (UTC): {$last}</p>"
                . "<p>Pruefen:<br><code>crontab -l | grep minutely</code></p>"
                . "<p>Erwarteter Eintrag:<br><code>* * * * * /usr/bin/php8.5 "
                . "/home/glulando/htdocs/glulando.de/cli/cron-minutely.php</code></p>"
            );
        } catch (\Throwable $e) {
            echo "  WSF-Heartbeat Mailfehler: " . $e->getMessage() . "\n";
        }
    } catch (\Throwable $e) {
        echo "  WSF-Heartbeat Error: " . $e->getMessage() . "\n";
    }
}
