<?php
/**
 * WebinarAutoPostService v1.0
 * 
 * Feature 1: Beim Erstellen eines Webinars wird automatisch ein
 *            Community-Post mit linked_type='webinar' erstellt.
 * Feature 2: Bei Webinar-Registrierung werden 3 Push-Reminder
 *            in agent_push_queue geplant (24h, 1h, 5min vorher).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarAutoPostService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Automatischen Community-Post fuer ein neues Webinar erstellen.
     */
    public function createCommunityPost(
        int $webappId,
        int $adminUserId,
        int $webinarId,
        string $title,
        ?string $description = null,
        ?string $scheduledAt = null,
        ?string $thumbnailUrl = null
    ): ?int {
        try {
            $content = "\xF0\x9F\x8E\xA5 Neues Webinar: {$title}";

            if (!empty($description)) {
                $short = mb_substr(strip_tags($description), 0, 280);
                $content .= "\n\n{$short}";
            }

            if (!empty($scheduledAt)) {
                $dt = new \DateTime($scheduledAt);
                $content .= "\n\n\xF0\x9F\x93\x85 "
                    . $dt->format('d.m.Y') . " um "
                    . $dt->format('H:i') . " Uhr";
            }

            $content .= "\n\n\xF0\x9F\x91\x89 Jetzt anmelden und dabei sein!";

            $postId = $this->db->insert(
                "INSERT INTO posts (webapp_id, user_id, content, media_type,
                 image_url, linked_type, linked_id, is_pinned, created_at)
                 VALUES (?, ?, ?, ?, ?, 'webinar', ?, 0, NOW())",
                [
                    $webappId,
                    $adminUserId,
                    $content,
                    $thumbnailUrl ? 'image' : 'none',
                    $thumbnailUrl,
                    $webinarId,
                ]
            );

            return (int) $postId;
        } catch (\Throwable $e) {
            error_log("WebinarAutoPostService::createCommunityPost error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * 3 Push-Reminder fuer einen registrierten Member planen.
     * 
     * Zeitpunkte: 24h vorher, 1h vorher, 5 Minuten vorher.
     * Nutzt die bestehende agent_push_queue (minutely cron).
     * 
     * Bei Evergreen-Webinaren: selected_date + selected_time nutzen.
     */
    public function schedulePushReminders(
        int $webappId,
        int $userId,
        int $webinarId,
        ?string $selectedDate = null,
        ?string $selectedTime = null
    ): int {
        try {
            // Webinar-Daten laden
            $w = $this->db->queryOne(
                "SELECT title, scheduled_at, type FROM webinars WHERE id = ?",
                [$webinarId]
            );
            if (!$w) return 0;

            // Startzeitpunkt bestimmen
            $startTime = null;
            if ($selectedDate && $selectedTime) {
                // Evergreen: Member hat eigenen Termin
                $startTime = strtotime("{$selectedDate} {$selectedTime}");
            } elseif ($w->scheduled_at) {
                $startTime = strtotime($w->scheduled_at);
            }

            if (!$startTime || $startTime <= time()) return 0;

            $title = $w->title;
            $url = "/webinars/{$webinarId}";
            $scheduled = 0;

            $reminders = [
                [
                    'offset' => -86400,
                    'title'  => "Morgen: {$title}",
                    'body'   => 'Dein Webinar startet morgen. Trag dir den Termin ein!',
                ],
                [
                    'offset' => -3600,
                    'title'  => "In 1 Stunde: {$title}",
                    'body'   => 'Gleich geht es los! Mach dich bereit.',
                ],
                [
                    'offset' => -300,
                    'title'  => "Jetzt live: {$title}",
                    'body'   => 'Dein Webinar startet in 5 Minuten \xe2\x80\x94 jetzt beitreten!',
                ],
            ];

            foreach ($reminders as $r) {
                $remindAt = $startTime + $r['offset'];

                // Nur zukuenftige Reminder planen
                if ($remindAt <= time()) continue;

                // Duplikat-Check
                $exists = $this->db->queryOne(
                    "SELECT id FROM agent_push_queue
                     WHERE webapp_id = ? AND user_id = ? AND push_type = 'webinar_reminder'
                       AND scheduled_at = ? AND status = 'scheduled'",
                    [$webappId, $userId, date('Y-m-d H:i:s', $remindAt)]
                );
                if ($exists) continue;

                $this->db->insert(
                    "INSERT INTO agent_push_queue
                     (webapp_id, user_id, push_type, title, body,
                      action_url, action_data, scheduled_at, status, credit_cost, created_at)
                     VALUES (?, ?, 'webinar_reminder', ?, ?, ?, ?, ?, 'scheduled', 0, NOW())",
                    [
                        $webappId,
                        $userId,
                        $r['title'],
                        $r['body'],
                        $url,
                        json_encode(['webinar_id' => $webinarId]),
                        date('Y-m-d H:i:s', $remindAt),
                    ]
                );
                $scheduled++;
            }

            return $scheduled;
        } catch (\Throwable $e) {
            error_log("WebinarAutoPostService::schedulePushReminders error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Push-Reminder stornieren (z.B. wenn Webinar geloescht wird).
     */
    public function cancelReminders(int $webinarId): int
    {
        try {
            return $this->db->execute(
                "UPDATE agent_push_queue
                 SET status = 'cancelled'
                 WHERE push_type = 'webinar_reminder'
                   AND status = 'scheduled'
                   AND JSON_EXTRACT(action_data, '$.webinar_id') = ?",
                [$webinarId]
            );
        } catch (\Throwable $e) {
            error_log("WebinarAutoPostService::cancelReminders error: " . $e->getMessage());
            return 0;
        }
    }
}
