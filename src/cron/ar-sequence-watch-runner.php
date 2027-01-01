<?php
/**
 * ar-sequence-watch-runner.php v1.0 (01.01.2027)
 * Waechter fuer die E-Mail-Serien: warnt den Betreiber per Mail, wenn Serienmails liegen bleiben.
 * Bewusst im STUENDLICHEN Cron: faellt der minuetliche Versand aus, kann er sich nicht selbst melden.
 * Warnt nur, sendet und aendert nichts an den Serien. Hoechstens eine Warnung je 6 Stunden.
 */

if (!function_exists('runArSequenceWatch')) {

function runArSequenceWatch(): void
{
    try {
        $db = \Glulando\Core\Database::getInstance();
        $count = fn(string $sql): int => (int)($db->queryOne($sql)->c ?? 0);
        $problems = [];

        // Nachtruhe und Mengenlimit verschieben next_send_at, loesen also keinen Alarm aus.
        $n = $count(
            "SELECT COUNT(*) AS c FROM email_sequence_enrollments e
               JOIN email_sequences s ON s.id = e.sequence_id AND s.active = 1
              WHERE e.status = 'active' AND e.next_send_at < DATE_SUB(NOW(), INTERVAL 2 HOUR)"
        );
        if ($n > 0) $problems[] = "{$n} Serienmail(s) sind seit ueber 2 Stunden faellig und nicht versendet.";

        $n = $count(
            "SELECT COUNT(*) AS c FROM contacts c
               JOIN contact_tag_assignments a ON a.contact_id = c.id
               JOIN contact_tags t ON t.id = a.tag_id
               JOIN email_sequences s ON s.webapp_id = c.webapp_id AND s.active = 1 AND s.source = 'autoresponder'
                    AND s.trigger_type = 'tag_added' AND JSON_UNQUOTE(JSON_EXTRACT(s.trigger_config, '$.tag')) = t.tag_key
              WHERE c.status = 'confirmed' AND c.consent_at < DATE_SUB(NOW(), INTERVAL 2 HOUR)
                AND EXISTS (SELECT 1 FROM email_sequence_steps st WHERE st.sequence_id = s.id)
                AND NOT EXISTS (SELECT 1 FROM email_sequence_enrollments e WHERE e.sequence_id = s.id AND e.contact_id = c.id)"
        );
        if ($n > 0) $problems[] = "{$n} bestaetigte(r) Kontakt(e) sind nicht in die passende Serie eingeschrieben.";

        // Nach mehreren Fehlversuchen beendet der Versand einen Eintrag still als 'completed'.
        $n = $count(
            "SELECT COUNT(*) AS c FROM email_sequence_enrollments e
              WHERE JSON_EXTRACT(e.context_data, '$.fails') > 0
                AND (e.status = 'active' OR e.completed_at > DATE_SUB(NOW(), INTERVAL 1 DAY))"
        );
        if ($n > 0) $problems[] = "{$n} Empfaenger mit fehlgeschlagenem Versand.";

        if (!$problems) return;
        echo "  Serien-Waechter: " . implode(' ', $problems) . "\n";

        $last = $db->queryOne("SELECT `value` AS v FROM platform_settings WHERE `key` = 'ar_sequence_alert_at'");
        $lastTs = ($last && !empty($last->v)) ? strtotime((string)$last->v . ' UTC') : false;
        if ($lastTs !== false && (time() - $lastTs) < 21600) return;

        (new \Glulando\Services\MailService())->sendRaw(
            $_ENV['SUPERADMIN_EMAIL'] ?? 'michael@glulando.de',
            'SuperAdmin',
            'Alarm: E-Mail-Serien haengen',
            '<p>' . implode('</p><p>', $problems) . '</p>'
        );
        $db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES ('ar_sequence_alert_at', UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE `value` = UTC_TIMESTAMP()"
        );
    } catch (\Throwable $e) {
        error_log('ar-sequence-watch: ' . $e->getMessage());
        echo "  Serien-Waechter Error: " . $e->getMessage() . "\n";
    }
}

}
