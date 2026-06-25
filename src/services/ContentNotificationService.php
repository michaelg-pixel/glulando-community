<?php
/**
 * ContentNotificationService v1.1
 * Push an alle Members wenn Admin neuen Kurs veroeffentlicht.
 *
 * Trigger:
 *   - Kurs: status wechselt zu 'published'
 *
 * v1.1 25.06.2026: Webinar-Broadcast ENTFERNT. Webinare werden NICHT mehr
 *      automatisch an Bestandsmember gepusht — Anmeldung laeuft ueber eigene
 *      Landeseiten/Funnel, nicht ueber Member-Broadcast. notifyNewContent()
 *      ignoriert type='webinar' (No-Op). Kurs-Logik unveraendert.
 *
 * Duplikat-Schutz: content_notifications_sent Tabelle
 * Kostenlos (kein Credit-Verbrauch) — Retention-Werkzeug.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentNotificationService
{
    private Database $db;
    private PushService $push;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->push = new PushService();
    }

    /**
     * Vom Cron aufgerufen: prueft neue Kurse und benachrichtigt.
     * Webinare werden bewusst NICHT mehr gepusht (v1.1).
     */
    public function run(): array
    {
        $stats = ['courses' => 0, 'webinars' => 0, 'pushed' => 0, 'failed' => 0];
        $this->ensureTable();

        // Neue Kurse (published in letzter Stunde, noch nicht notifiziert)
        $courses = $this->db->query(
            "SELECT c.id, c.webapp_id, c.title, c.category, c.thumbnail_url
             FROM courses c
             WHERE c.status = 'published'
               AND c.updated_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR)
               AND c.id NOT IN (
                   SELECT entity_id FROM content_notifications_sent
                   WHERE entity_type = 'course'
               )
             ORDER BY c.updated_at DESC LIMIT 20"
        );

        foreach ($courses as $c) {
            $r = $this->notifyMembers(
                (int)$c->webapp_id, 'course', (int)$c->id, $c->title,
                $c->thumbnail_url, $c->category
            );
            $stats['courses']++;
            $stats['pushed'] += $r['sent'];
            $stats['failed'] += $r['failed'];
        }

        // v1.1: Webinar-Broadcast entfernt. Kein automatischer Push fuer Webinare.

        return $stats;
    }

    /**
     * Direkt aufrufen wenn Admin Content publiziert (Controller-Hook).
     * v1.1: type='webinar' wird ignoriert (No-Op), nur Kurse werden gepusht.
     */
    public function notifyNewContent(int $wid, string $type, int $entityId,
        string $title, ?string $thumb = null, ?string $scheduledAt = null
    ): array {
        if ($type === 'webinar') {
            return ['sent' => 0, 'failed' => 0]; // bewusst kein Webinar-Push
        }
        $this->ensureTable();
        return $this->notifyMembers($wid, $type, $entityId, $title,
            $thumb, null, $scheduledAt);
    }

    private function notifyMembers(int $wid, string $type, int $entityId,
        string $title, ?string $thumb, ?string $category = null,
        ?string $scheduledAt = null
    ): array {
        $r = ['sent' => 0, 'failed' => 0];

        // v1.1: Sicherheitsnetz — Webinare werden hier nie verarbeitet.
        if ($type === 'webinar') return $r;

        // Duplikat-Check
        $exists = $this->db->queryOne(
            "SELECT id FROM content_notifications_sent
             WHERE entity_type = ? AND entity_id = ?", [$type, $entityId]
        );
        if ($exists) return $r;

        // Payload bauen
        $payload = $this->buildPayload($type, $title, $thumb,
            $category, $scheduledAt);

        // An alle Members der WebApp senden
        try {
            $result = $this->push->sendToWebApp($wid, $payload);
            $r['sent']   = $result['sent'] ?? 0;
            $r['failed'] = $result['failed'] ?? 0;
        } catch (\Throwable $e) {
            error_log("[ContentNotify] Push Error: " . $e->getMessage());
            $r['failed']++;
        }

        // Als gesendet markieren
        $this->db->insert(
            "INSERT INTO content_notifications_sent
             (webapp_id, entity_type, entity_id, title, sent_count)
             VALUES (?, ?, ?, ?, ?)",
            [$wid, $type, $entityId, $title, $r['sent']]
        );

        return $r;
    }

    private function buildPayload(string $type, string $title,
        ?string $thumb, ?string $category, ?string $scheduledAt
    ): array {
        $catHint = $category ? " ({$category})" : '';
        $variants = [
            ['t' => "Neuer Kurs: {$title}",
             'b' => "Ein neuer Kurs{$catHint} ist verfuegbar! Starte jetzt."],
            ['t' => "Frisch fuer dich: {$title}",
             'b' => "Neuer Kurs online{$catHint}. Schau rein!"],
        ];
        $v   = $variants[array_rand($variants)];
        $url = '/courses';
        $tag = 'new-course';
        $actions = [
            ['action' => 'open',  'title' => 'Kurs ansehen'],
            ['action' => 'later', 'title' => 'Spaeter'],
        ];

        $payload = [
            'title'   => $v['t'],
            'body'    => $v['b'],
            'url'     => $url,
            'tag'     => $tag,
            'actions' => $actions,
        ];

        if ($thumb) {
            $payload['image'] = $thumb;
        }

        return $payload;
    }

    private function ensureTable(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;

        $exists = $this->db->queryOne(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = 'content_notifications_sent'"
        );
        if (!$exists) {
            $this->db->execute(
                "CREATE TABLE content_notifications_sent (
                    id BIGINT PRIMARY KEY AUTO_INCREMENT,
                    webapp_id BIGINT NOT NULL,
                    entity_type VARCHAR(30) NOT NULL,
                    entity_id BIGINT NOT NULL,
                    title VARCHAR(255),
                    sent_count INT DEFAULT 0,
                    created_at TIMESTAMP DEFAULT NOW(),
                    UNIQUE KEY uq_entity (entity_type, entity_id)
                )"
            );
        }
    }
}
