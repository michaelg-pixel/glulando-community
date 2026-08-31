<?php
/**
 * glulando — Webinar → ESP Sync v1.0 (31.08.2026)
 *
 * Reiht neue Webinar-Anmeldungen in die bestehende esp_queue ein. Von dort
 * uebernimmt der ESP-Worker (EspBridgeController::processQueue) inklusive
 * Retry/Backoff und schreibt den Kontakt ins E-Mail-Tool des Tenants
 * (KlickTipp, Mailjet, Brevo, Quentn, GetResponse, Webhook).
 *
 * Bewusst kein Direktversand im Anmelde-Request: die Anmeldung darf nie an
 * einer fremden API haengen. Laufzeit ist der minuetliche Cron.
 *
 * event_name = 'webinar_signup' → Tag-Zuordnung ueber esp_connections.tag_map.
 * Dedup ueber webinar_registrations.esp_pushed_at (bestehende Zeilen wurden
 * beim Rollout auf NOW() gesetzt, damit keine Alt-Leads nachlaufen).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class EspWebinarSync
{
    /** @return int Anzahl eingereihter Anmeldungen. */
    public static function run(int $limit = 200): int
    {
        $limit = max(1, min(500, $limit));
        $db = Database::getInstance();

        try {
            $rows = $db->query(
                "SELECT wr.id, wr.webapp_id, wr.email, wr.name, w.slug, c.id AS conn_id
                 FROM webinar_registrations wr
                 JOIN webinars w        ON w.id = wr.webinar_id
                 JOIN esp_connections c ON c.webapp_id = wr.webapp_id AND c.status <> 'paused'
                 WHERE wr.esp_pushed_at IS NULL
                   AND wr.source = 'email'
                   AND wr.email IS NOT NULL AND wr.email <> ''
                   AND wr.created_at > DATE_SUB(NOW(), INTERVAL 2 DAY)
                 ORDER BY wr.id ASC
                 LIMIT " . $limit
            );
        } catch (\Throwable $e) {
            error_log('[EspWebinarSync] select: ' . $e->getMessage());
            return 0;
        }

        $n = 0;
        foreach ($rows as $r) {
            try {
                $name  = trim((string)($r->name ?? ''));
                $parts = $name !== '' ? preg_split('/\s+/', $name, 2) : [];

                $payload = [
                    'event'   => 'webinar_signup',
                    'email'   => (string)$r->email,
                    'webinar' => (string)($r->slug ?? ''),
                    'contact' => [
                        'email'      => (string)$r->email,
                        'first_name' => (string)($parts[0] ?? ''),
                        'last_name'  => (string)($parts[1] ?? ''),
                    ],
                ];

                $db->insert(
                    "INSERT INTO esp_queue (connection_id, webapp_id, event_name, email, payload)
                     VALUES (?, ?, 'webinar_signup', ?, ?)",
                    [
                        (int)$r->conn_id,
                        (int)$r->webapp_id,
                        (string)$r->email,
                        json_encode($payload, JSON_UNESCAPED_UNICODE),
                    ]
                );

                $db->execute(
                    "UPDATE webinar_registrations SET esp_pushed_at = NOW() WHERE id = ?",
                    [(int)$r->id]
                );
                $n++;
            } catch (\Throwable $e) {
                error_log('[EspWebinarSync] queue #' . ($r->id ?? '?') . ': ' . $e->getMessage());
            }
        }

        return $n;
    }
}
