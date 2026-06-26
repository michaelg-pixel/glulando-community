<?php
/**
 * ContentNotificationService v1.2
 * Push an alle Members wenn Admin neuen Kurs veroeffentlicht.
 *
 * Trigger:
 *   - Kurs: status wechselt zu 'published'
 *
 * v1.2 26.06.2026: FIX — Push-Button "Kurs ansehen" oeffnete nichts.
 *      Ursache: buildPayload() setzte url='/courses' (Plural, ohne Slug) UND
 *      kein actionUrls. Der Service Worker (sw.js notificationclick) liest bei
 *      Button-Klick data.actionUrls[e.action]; war leer -> Fallback data.url
 *      = '/courses'. '/courses' ist KEINE aufloesbare SPA-Deep-Route (Router
 *      kennt nur /courses/:slug bzw. die Uebersicht via Hash) -> Klick lief
 *      ins Leere. Jetzt: url = '/courses/{slug}' (Fallback '/courses/{id}',
 *      dann '/courses') + explizites data.actionUrls fuer open/later, damit
 *      der "Kurs ansehen"-Button zuverlaessig auf den konkreten Kurs zeigt.
 *      slug wird in run() mitselektiert und bis buildPayload() durchgereicht.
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
        // v1.2: slug fuer Deep-Link mitselektieren.
        $courses = $this->db->query(
            "SELECT c.id, c.webapp_id, c.title, c.category, c.thumbnail_url, c.slug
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
                $c->thumbnail_url, $c->category, null, (string)($c->slug ?? '')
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
     * v1.2: + optionaler $slug fuer korrekten Deep-Link.
     */
    public function notifyNewContent(int $wid, string $type, int $entityId,
        string $title, ?string $thumb = null, ?string $scheduledAt = null,
        ?string $slug = null
    ): array {
        if ($type === 'webinar') {
            return ['sent' => 0, 'failed' => 0]; // bewusst kein Webinar-Push
        }
        $this->ensureTable();
        return $this->notifyMembers($wid, $type, $entityId, $title,
            $thumb, null, $scheduledAt, (string)($slug ?? ''));
    }

    private function notifyMembers(int $wid, string $type, int $entityId,
        string $title, ?string $thumb, ?string $category = null,
        ?string $scheduledAt = null, string $slug = ''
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

        // v1.2: slug ggf. nachladen (z.B. wenn Controller-Hook keinen liefert).
        if ($slug === '' && $type === 'course') {
            $row = $this->db->queryOne(
                "SELECT slug FROM courses WHERE id = ? LIMIT 1", [$entityId]
            );
            $slug = trim((string)($row->slug ?? ''));
        }

        // Payload bauen
        $payload = $this->buildPayload($type, $title, $thumb,
            $category, $scheduledAt, $entityId, $slug);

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

    /**
     * v1.2: baut den Kurs-Deep-Link. Bevorzugt Slug, faellt auf ID zurueck.
     * '/courses/{slug}' wird vom community-course-link-slug-fix.js bzw. der
     * SPA-Route /courses/:slug korrekt aufgeloest. '/courses/{id}' wird vom
     * Slug-Fix-Handler zur Slug-Route umgeschrieben. Nacktes '/courses' wird
     * vermieden, da es als Deep-Link ins Leere lief.
     */
    private function courseUrl(int $entityId, string $slug): string
    {
        $slug = trim($slug);
        if ($slug !== '') return '/courses/' . rawurlencode($slug);
        if ($entityId > 0) return '/courses/' . $entityId;
        return '/courses';
    }

    private function buildPayload(string $type, string $title,
        ?string $thumb, ?string $category, ?string $scheduledAt,
        int $entityId = 0, string $slug = ''
    ): array {
        $catHint = $category ? " ({$category})" : '';
        $variants = [
            ['t' => "Neuer Kurs: {$title}",
             'b' => "Ein neuer Kurs{$catHint} ist verfuegbar! Starte jetzt."],
            ['t' => "Frisch fuer dich: {$title}",
             'b' => "Neuer Kurs online{$catHint}. Schau rein!"],
        ];
        $v   = $variants[array_rand($variants)];
        // v1.2: konkreter Deep-Link statt totem '/courses'.
        $url = $this->courseUrl($entityId, $slug);
        $tag = 'new-course';
        $actions = [
            ['action' => 'open',  'title' => 'Kurs ansehen'],
            ['action' => 'later', 'title' => 'Spaeter'],
        ];

        // v1.2: data + actionUrls setzen, damit der Service Worker den
        // Button-Klick ("open" = Kurs ansehen) zuverlaessig auf den Kurs
        // routet. Ohne actionUrls fiel der SW auf data.url zurueck — was hier
        // jetzt zwar korrekt ist, aber explizit ist robuster.
        $payload = [
            'title'   => $v['t'],
            'body'    => $v['b'],
            'url'     => $url,
            'tag'     => $tag,
            'actions' => $actions,
            'data'    => [
                'url'        => $url,
                'actionUrls' => [
                    'open'  => $url,
                    'later' => '/dashboard',
                ],
            ],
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
