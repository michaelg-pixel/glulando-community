<?php
/**
 * glulando.de — Email Suppression Service v1.0
 *
 * Zentrale, provider-unabhaengige Sperrliste. SES schreibt ueber den
 * SNS-Webhook hinein, Mailjet spaeter ueber seinen Event-Webhook.
 *
 * Regel: Eine Adresse, die hier steht, wird NIE wieder angeschrieben.
 * Ausnahme: 'unsubscribe' sperrt nur Marketing, nicht transaktionale Mails
 * (Passwort-Reset, Zugangsdaten) — sonst sperrt man zahlende Kunden aus.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class EmailSuppressionService
{
    /** Ab so vielen aufeinanderfolgenden Soft-Bounces wird hart gesperrt. */
    public const SOFT_BOUNCE_LIMIT = 3;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Sperrt eine Adresse dauerhaft.
     *
     * @param string $reason bounce|complaint|unsubscribe
     * @param string $scope  all|marketing
     */
    public function suppress(
        string $email,
        string $reason,
        string $source = 'ses',
        string $detail = '',
        string $scope = 'all'
    ): bool {
        $email = $this->normalize($email);
        if ($email === '' || !in_array($reason, ['bounce', 'complaint', 'unsubscribe'], true)) {
            return false;
        }
        if (!in_array($scope, ['all', 'marketing'], true)) {
            $scope = 'all';
        }

        $this->db->execute(
            "INSERT INTO email_suppressions (email, reason, source, detail, scope, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
                reason = VALUES(reason),
                source = VALUES(source),
                detail = VALUES(detail),
                scope  = IF(email_suppressions.scope = 'all', 'all', VALUES(scope)),
                updated_at = NOW()",
            [$email, $reason, $source, mb_substr($detail, 0, 500), $scope]
        );

        return true;
    }

    /**
     * Zaehlt einen Soft-Bounce. Ab SOFT_BOUNCE_LIMIT wird dauerhaft gesperrt.
     * Gibt true zurueck, wenn dadurch gesperrt wurde.
     */
    public function countSoftBounce(string $email, string $detail = ''): bool
    {
        $email = $this->normalize($email);
        if ($email === '') {
            return false;
        }

        $this->db->execute(
            "INSERT INTO email_soft_bounces (email, bounce_count, last_bounce_at)
             VALUES (?, 1, NOW())
             ON DUPLICATE KEY UPDATE bounce_count = bounce_count + 1, last_bounce_at = NOW()",
            [$email]
        );

        $row = $this->db->queryOne(
            "SELECT bounce_count FROM email_soft_bounces WHERE email = ?",
            [$email]
        );

        if ($row && (int)$row->bounce_count >= self::SOFT_BOUNCE_LIMIT) {
            $this->suppress($email, 'bounce', 'ses', 'Soft-Bounce-Limit erreicht: ' . $detail);
            return true;
        }

        return false;
    }

    /** Nach erfolgreicher Zustellung den Soft-Bounce-Zaehler zuruecksetzen. */
    public function resetSoftBounce(string $email): void
    {
        $email = $this->normalize($email);
        if ($email === '') {
            return;
        }
        $this->db->execute("DELETE FROM email_soft_bounces WHERE email = ?", [$email]);
    }

    /**
     * Vor jedem Versand pruefen.
     *
     * @param string $type marketing|transactional
     */
    public function isSuppressed(string $email, string $type = 'marketing'): bool
    {
        $email = $this->normalize($email);
        if ($email === '') {
            return true; // ungueltige Adresse gar nicht erst anfassen
        }

        $row = $this->db->queryOne(
            "SELECT scope FROM email_suppressions WHERE email = ? LIMIT 1",
            [$email]
        );
        if (!$row) {
            return false;
        }

        // 'all' blockt alles, 'marketing' laesst transaktionale Mails durch
        return $row->scope === 'all' || $type === 'marketing';
    }

    /** Rohes Event fuer Statistik und Nachvollziehbarkeit ablegen. */
    public function logEvent(
        string $eventType,
        string $email,
        string $messageId,
        array $payload,
        string $source = 'ses'
    ): void {
        $this->db->execute(
            "INSERT INTO email_events (source, event_type, email, message_id, payload_json, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [
                $source,
                mb_substr($eventType, 0, 40),
                $this->normalize($email),
                mb_substr($messageId, 0, 190),
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]
        );
    }

    /**
     * Kennzahlen fuer einen Zeitraum — Grundlage fuer den SES-Antrag
     * und spaeter fuer die Zustellbarkeits-Ueberwachung.
     */
    public function rates(int $days = 30, string $source = 'ses'): array
    {
        // $days wird als int interpoliert, weil PDO Platzhalter als String
        // bindet und INTERVAL '30' DAY je nach Treiber bricht.
        $days = max(1, min(365, $days));

        $rows = $this->db->query(
            "SELECT event_type, COUNT(*) AS cnt
               FROM email_events
              WHERE source = ? AND created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)
              GROUP BY event_type",
            [$source]
        );

        $c = [];
        foreach ($rows as $r) {
            $c[strtolower($r->event_type)] = (int)$r->cnt;
        }

        $sent = $c['send'] ?? 0;
        $div  = $sent > 0 ? $sent : 1;

        return [
            'sent'            => $sent,
            'delivered'       => $c['delivery'] ?? 0,
            'bounced'         => $c['bounce'] ?? 0,
            'complained'      => $c['complaint'] ?? 0,
            'bounce_rate'     => round((($c['bounce'] ?? 0) / $div) * 100, 3),
            'complaint_rate'  => round((($c['complaint'] ?? 0) / $div) * 100, 3),
            'delivery_rate'   => round((($c['delivery'] ?? 0) / $div) * 100, 2),
        ];
    }

    private function normalize(string $email): string
    {
        $email = strtolower(trim($email));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }
}
