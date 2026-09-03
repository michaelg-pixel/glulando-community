<?php
/**
 * glulando.de Lite — Mail Send Snapshot Runner v1.0 (03.09.2026)
 *
 * Schreibt das Versandvolumen des letzten Zeitraums nach mail_send_log.
 * Das ist der Nenner der Zustellkennzahlen — ohne ihn zeigt die Seite
 * "Zustellbarkeit" dauerhaft "keine Daten".
 *
 * STUENDLICH aufrufen, nicht taeglich: der Wert wird auf den Tag gebucht,
 * an dem der Lauf stattfindet. Bei nur einem Lauf am Tag landet alles,
 * was nach Mitternacht gesendet wurde, auf dem falschen Datum.
 *
 * Aufruf: aus cli/cron-hourly.php
 */

use Glulando\Services\MailSendLogService;

function runMailSendSnapshot(): void
{
    try {
        $r = MailSendLogService::snapshot();
        if ($r['logged'] > 0 || $r['baseline'] > 0) {
            error_log(sprintf(
                '[Cron][MailSendSnapshot] webapps=%d gebucht=%d startwerte=%d',
                $r['webapps'], $r['logged'], $r['baseline']
            ));
        }
    } catch (\Throwable $e) {
        error_log('[Cron][MailSendSnapshot] Fehlgeschlagen: ' . $e->getMessage());
    }
}
