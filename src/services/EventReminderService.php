<?php
/**
 * EventReminderService v1.0
 * Sendet Push-Erinnerungen an alle Member, die einem Event zugesagt haben (post_rsvps.status='going').
 * Drei Erinnerungs-Zeitpunkte:
 *   - 60min : 1 Stunde vor Start
 *   - 15min : 15 Minuten vor Start
 *   - start : direkt zum Event-Beginn (mit Meeting-Link falls vorhanden)
 *
 * Quelle: posts.metadata.event.starts_at (ISO 8601 mit TZ-Offset).
 * Wird via cron-minutely.php aufgerufen (Toleranzfenster +/- 90 Sek).
 * Doppel-Pushes verhindert durch Tabelle event_reminders_sent (PRIMARY KEY post_id+user_id+kind).
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class EventReminderService
{
    private Database $db;
    private PushService $push;

    private const KINDS = [
        '60min' => 60,
        '15min' => 15,
        'start' => 0,
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->push = new PushService();
    }

    /**
     * Verarbeitet alle drei Erinnerungs-Typen.
     * @return array{60min:int,15min:int,start:int} Anzahl gesendeter Pushes pro Kind
     */
    public function processDue(): array
    {
        $stats = ['60min' => 0, '15min' => 0, 'start' => 0];
        foreach (self::KINDS as $kind => $minutesAhead) {
            try {
                $stats[$kind] = $this->processKind($kind, $minutesAhead);
            } catch (\Throwable $e) {
                error_log('[EventReminder] kind=' . $kind . ' err=' . $e->getMessage());
            }
        }
        return $stats;
    }

    private function processKind(string $kind, int $minutesAhead): int
    {
        // Zeitfenster: Cron laeuft 1x pro Minute, Toleranz +/- 90 Sek
        $minSec = $minutesAhead * 60 - 90;
        $maxSec = $minutesAhead * 60 + 90;
        if ($kind === 'start') {
            // Toleranter: -60s bis +90s, falls Cron leicht verspaetet
            $minSec = -60;
            $maxSec = 90;
        }

        // Alle Posts mit Event-Metadaten holen (grobes Pre-Filter ueber 90-Tage-Fenster)
        $rows = $this->db->query(
            "SELECT p.id as post_id, p.webapp_id, p.content, p.space_id, p.metadata, s.name as space_name
             FROM posts p
             LEFT JOIN community_spaces s ON s.id = p.space_id
             WHERE p.metadata IS NOT NULL
               AND JSON_EXTRACT(p.metadata, '$.event.starts_at') IS NOT NULL
               AND p.archived_at IS NULL
               AND p.created_at > DATE_SUB(NOW(), INTERVAL 90 DAY)"
        );
        if (empty($rows)) return 0;

        $now = time();
        $sent = 0;
        foreach ($rows as $r) {
            $m = is_string($r->metadata) ? json_decode($r->metadata, true) : $r->metadata;
            $startsAt = $m['event']['starts_at'] ?? null;
            if (!$startsAt) continue;
            $ts = strtotime($startsAt);
            if (!$ts) continue;
            $diff = $ts - $now;
            if ($diff < $minSec || $diff > $maxSec) continue;

            $location = $m['event']['location'] ?? null;
            $eventCtx = [
                'post_id'  => (int)$r->post_id,
                'title'    => trim((string)($r->content ?? '')) !== ''
                              ? mb_substr(trim((string)$r->content), 0, 80)
                              : (trim((string)($r->space_name ?? '')) ?: 'Termin'),
                'location' => $location,
            ];

            // Alle 'going' Member, die noch keine Erinnerung dieser Art bekommen haben
            $users = $this->db->query(
                "SELECT pr.user_id FROM post_rsvps pr
                 LEFT JOIN event_reminders_sent ers
                     ON ers.post_id = pr.post_id AND ers.user_id = pr.user_id AND ers.kind = ?
                 WHERE pr.post_id = ? AND pr.status = 'going' AND ers.post_id IS NULL",
                [$kind, (int)$r->post_id]
            );
            foreach ($users as $u) {
                $uid = (int)$u->user_id;
                $this->sendPush($uid, (int)$r->webapp_id, $kind, $eventCtx);
                // Markieren (auch bei Push-Fehler -> verhindert Spam)
                $this->db->execute(
                    "INSERT IGNORE INTO event_reminders_sent (post_id, user_id, kind) VALUES (?, ?, ?)",
                    [(int)$r->post_id, $uid, $kind]
                );
                $sent++;
            }
        }
        return $sent;
    }

    private function sendPush(int $userId, int $webappId, string $kind, array $event): void
    {
        $titles = [
            '60min' => "\u{23F0} In 1 Stunde",
            '15min' => "\u{23F0} In 15 Minuten",
            'start' => "\u{1F3AC} Jetzt geht's los",
        ];
        $title = $titles[$kind] ?? 'Termin';

        // Beim Start: direkt auf Meeting-Link, sonst auf Post-Detail
        $url = '/posts/' . $event['post_id'];
        if ($kind === 'start' && !empty($event['location'])
            && filter_var($event['location'], FILTER_VALIDATE_URL)
            && preg_match('#^https?://#i', $event['location'])) {
            $url = $event['location'];
        }

        $payload = [
            'title' => $title,
            'body'  => $event['title'],
            'url'   => $url,
            'tag'   => 'event-' . $event['post_id'] . '-' . $kind, // Browser dedupes pro Tag
        ];

        try {
            // trigger=null: User hat per RSVP=going explizit zugestimmt -> Pref-Check umgehen
            $this->push->sendToUser($userId, $webappId, $payload, null);
        } catch (\Throwable $e) {
            error_log('[EventReminder] push uid=' . $userId . ' kind=' . $kind . ' err=' . $e->getMessage());
        }
    }
}
