<?php
/**
 * glulando.de — WebinarCommunityMailQueue v1.0 (26.08.2026)
 *
 * Versendet die Community-Zugangsmail ZEITVERSETZT — Standard 60 Minuten
 * nach der Anmeldebestaetigung.
 *
 * WARUM: Bisher gingen zwei Mails in derselben Minute raus (Raum-Link +
 * Community-Zugang). Zwei gleichzeitige Mails desselben Absenders wirken wie
 * ein Doppelversand, konkurrieren um dieselbe Aufmerksamkeit und kosten der
 * WICHTIGEREN Mail (Webinarraum) Klickrate. Mit 60 Minuten Abstand hat die
 * Bestaetigung ihren Moment allein, und die Zugangsmail landet als eigener
 * Anlass im Postfach — genau dann, wenn der Lead noch warm ist.
 *
 * KEINE NEUE TABELLE: Faelligkeit wird aus dem vorhandenen
 * webinar_email_log abgeleitet — 'confirmed' ist da, 'community_access'
 * fehlt noch und die Sperrfrist ist abgelaufen. Damit ist der Versand
 * idempotent (Dedup liegt zusaetzlich in WebinarCommunityMailService::send)
 * und ueberlebt jeden Cron-Ausfall ohne verwaiste Warteschlangen-Zeilen.
 *
 * ANKER ist bewusst der Zeitpunkt der Bestaetigung, NICHT created_at der
 * Registrierung: bei Webinaren mit Double-Opt-in liegen beide Stunden
 * auseinander, und eine Zugangsmail vor der Bestaetigung waere falsch.
 *
 * FENSTER: nur Bestaetigungen der letzten 48 Stunden. Ohne obere Grenze
 * wuerde jeder Alt-Datensatz ohne Zugangsmail beim ersten Lauf nachtraeglich
 * angeschrieben — ein Schwall an kalte Adressen.
 *
 * Aufruf: minuetlicher Cron (src/cron/wsf-runner.php).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarCommunityMailQueue
{
    /** Verzoegerung nach der Bestaetigung. */
    public const DELAY_MINUTES = 60;

    /** Aelter als das wird nicht mehr nachgeholt. */
    private const MAX_AGE_HOURS = 48;

    /** Obergrenze je Lauf — glaettet Lastspitzen bei Kampagnen. */
    private const BATCH = 100;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** @return int Anzahl tatsaechlich versendeter Mails. */
    public function sendDue(int $delayMinutes = self::DELAY_MINUTES): int
    {
        $rows = $this->due($delayMinutes);
        if (!$rows) return 0;

        $svc  = new WebinarCommunityMailService();
        $sent = 0;

        foreach ($rows as $r) {
            $webappId = (int)($r->webapp_id ?? 0);
            if ($webappId <= 0) continue;
            try {
                $ok = $svc->send(
                    $webappId,
                    (int)$r->webinar_id,
                    (string)$r->email,
                    (string)($r->name ?? '')
                );
                if ($ok) $sent++;
            } catch (\Throwable $e) {
                error_log('[CommunityMailQueue] send: ' . $e->getMessage());
            }
        }
        return $sent;
    }

    /**
     * Faellige Empfaenger. Bedingungen in einer Abfrage, damit der Runner
     * bei leerem Ergebnis nur EINEN Query kostet.
     */
    private function due(int $delayMinutes): array
    {
        $delay = max(0, min(1440, $delayMinutes));
        try {
            return $this->db->query(
                "SELECT r.webinar_id, r.email, r.name,
                        COALESCE(r.webapp_id, w.webapp_id) AS webapp_id
                 FROM webinar_registrations r
                 JOIN webinars w ON w.id = r.webinar_id
                 JOIN webinar_email_log c
                      ON c.webinar_id = r.webinar_id
                     AND c.email = r.email
                     AND c.event = 'confirmed'
                     AND c.sent_at >= r.created_at
                 WHERE r.user_id IS NOT NULL
                   AND r.optin_token IS NOT NULL
                   AND r.optin_token <> ''
                   AND r.email IS NOT NULL
                   AND r.email <> ''
                   AND c.sent_at <= DATE_SUB(NOW(), INTERVAL ? MINUTE)
                   AND c.sent_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
                   AND NOT EXISTS (
                       SELECT 1 FROM webinar_email_log x
                       WHERE x.webinar_id = r.webinar_id
                         AND x.email = r.email
                         AND x.event = 'community_access'
                         AND x.sent_at >= r.created_at
                   )
                 GROUP BY r.webinar_id, r.email, r.name,
                          COALESCE(r.webapp_id, w.webapp_id)
                 ORDER BY MIN(c.sent_at) ASC
                 LIMIT " . self::BATCH,
                [$delay, self::MAX_AGE_HOURS]
            );
        } catch (\Throwable $e) {
            error_log('[CommunityMailQueue] due: ' . $e->getMessage());
            return [];
        }
    }
}
