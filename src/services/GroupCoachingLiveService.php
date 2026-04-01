<?php
/**
 * GroupCoachingLiveService v2.0
 * v2.0: RSVP-Post bei Scheduled, klickbarer Link, Reminder-Cron
 *
 * - onScheduled(): Community-Post mit Termin + RSVP-Info
 * - onGoLive(): LIVE-Post + Push an registrierte Teilnehmer
 * - RSVP: register/unregister Endpoints
 * - processReminders(): Cron fuer faellige Push-Reminder
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class GroupCoachingLiveService
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** Session LIVE → Members benachrichtigen + Community-Post */
    public function onGoLive(int $roomId): array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) return ['notifications' => 0, 'post' => false];

        // Alten Scheduled-Post updaten (statt neuen erstellen)
        $this->db->execute(
            "UPDATE posts SET content = ?, is_pinned = 1, updated_at = NOW()
             WHERE webapp_id = ? AND linked_type = 'coaching' AND linked_id = ? ORDER BY id DESC LIMIT 1",
            [$this->buildPostContent($room, 'live'), $room->webapp_id, $room->id]
        );

        // Push an registrierte Teilnehmer
        $registered = $this->db->query(
            "SELECT user_id FROM group_coaching_participants WHERE room_id = ? AND status IN ('registered','active')", [$roomId]
        );
        $pushCount = 0;
        try {
            $push = new PushService();
            foreach ($registered as $r) {
                $push->sendToUser((int)$r->user_id, $room->webapp_id, [
                    'title' => "\uD83D\uDD34 LIVE: {$room->title}",
                    'body' => 'Die Session hat begonnen \u2014 jetzt beitreten!',
                    'url' => '/group-coaching/' . $room->id,
                    'tag' => 'gc-live-' . $room->id
                ]);
                $pushCount++;
            }
            // Auch alle anderen Members benachrichtigen
            $push->sendToWebapp($room->webapp_id, "Coaching LIVE: {$room->title}", 'Jetzt beitreten!', '/group-coaching/' . $room->id, 'member');
        } catch (\Throwable $e) {}

        return ['notifications' => $pushCount, 'post' => true];
    }

    /** Session geplant → Community-Post mit Termin + RSVP-Hinweis */
    public function onScheduled(int $roomId): int
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room || !$room->scheduled_at) return 0;

        // Community-Post erstellen
        $admin = $this->db->queryOne(
            "SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 1",
            [$room->webapp_id]
        );
        if ($admin) {
            // Alten Post fuer diese Session loeschen (falls Update)
            $this->db->execute("DELETE FROM posts WHERE webapp_id = ? AND linked_type = 'coaching' AND linked_id = ?", [$room->webapp_id, $room->id]);

            $this->db->insert(
                "INSERT INTO posts (webapp_id, user_id, content, linked_type, linked_id, is_pinned) VALUES (?, ?, ?, 'coaching', ?, 1)",
                [$room->webapp_id, $admin->id, $this->buildPostContent($room, 'scheduled'), $room->id]
            );
        }

        // In-App Notification an alle Members
        return $this->notifyAll($room->webapp_id, 'group_coaching_scheduled',
            "Neue Coaching-Session", "\"{$room->title}\" am " . date('d.m. H:i', strtotime($room->scheduled_at)) . " Uhr",
            '/group-coaching');
    }

    /** ★ RSVP: Member meldet sich an */
    public function register(int $roomId, int $userId): array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) return ['success' => false, 'error' => 'Nicht gefunden'];
        if (!in_array($room->status, ['scheduled', 'live'])) return ['success' => false, 'error' => 'Nicht verfuegbar'];

        // Max Teilnehmer pruefen
        if ($room->max_participants > 0) {
            $cnt = $this->db->queryOne("SELECT COUNT(*) as c FROM group_coaching_participants WHERE room_id = ? AND status IN ('registered','active')", [$roomId]);
            if (($cnt->c ?? 0) >= $room->max_participants) {
                // Warteliste
                if ($room->waitlist_enabled) {
                    $ns = new CoachingNotificationService();
                    return ['success' => true, 'waitlisted' => true, 'position' => $ns->addToWaitlist($roomId, $userId)['position'] ?? 0];
                }
                return ['success' => false, 'error' => 'Voll'];
            }
        }

        // Registrieren
        $existing = $this->db->queryOne("SELECT id, status FROM group_coaching_participants WHERE room_id = ? AND user_id = ?", [$roomId, $userId]);
        if ($existing) {
            if ($existing->status === 'registered') return ['success' => true, 'already' => true];
            $this->db->execute("UPDATE group_coaching_participants SET status = 'registered', left_at = NULL WHERE id = ?", [$existing->id]);
        } else {
            $this->db->insert("INSERT INTO group_coaching_participants (room_id, user_id, status) VALUES (?, ?, 'registered')", [$roomId, $userId]);
        }

        // Reminder planen (1h vorher + 5min vorher)
        if ($room->reminder_enabled && $room->scheduled_at) {
            $ts = strtotime($room->scheduled_at);
            $ns = new CoachingNotificationService();
            // Nur planen wenn Termin in der Zukunft
            if ($ts > time() + 3700) {
                $this->scheduleReminder($roomId, $userId, 'reminder_1h', $ts - 3600);
            }
            if ($ts > time() + 400) {
                $this->scheduleReminder($roomId, $userId, 'reminder_5min', $ts - 300);
            }
        }

        $count = $this->db->queryOne("SELECT COUNT(*) as c FROM group_coaching_participants WHERE room_id = ? AND status IN ('registered','active')", [$roomId]);
        return ['success' => true, 'registered' => true, 'participant_count' => (int)($count->c ?? 0), 'max' => (int)$room->max_participants];
    }

    /** ★ RSVP abmelden */
    public function unregister(int $roomId, int $userId): array
    {
        $this->db->execute("UPDATE group_coaching_participants SET status = 'left', left_at = NOW() WHERE room_id = ? AND user_id = ? AND status = 'registered'", [$roomId, $userId]);
        $this->db->execute("DELETE FROM group_coaching_reminders WHERE room_id = ? AND user_id = ? AND status = 'scheduled'", [$roomId, $userId]);
        // Warteliste nachrücken
        (new CoachingNotificationService())->promoteFromWaitlist($roomId);
        return ['success' => true];
    }

    /** ★ Cron: Faellige Reminders senden */
    public function processReminders(): array
    {
        $stats = ['sent' => 0, 'failed' => 0];
        $due = $this->db->query(
            "SELECT r.*, gcr.title as room_title, gcr.webapp_id, gcr.scheduled_at
             FROM group_coaching_reminders r
             JOIN group_coaching_rooms gcr ON gcr.id = r.room_id
             WHERE r.status = 'scheduled' AND r.channel = 'push'
             AND r.scheduled_for <= NOW()
             AND gcr.status IN ('scheduled', 'live')
             LIMIT 50"
        );

        $push = new PushService();
        foreach ($due as $rem) {
            try {
                $title = $rem->type === 'reminder_5min'
                    ? "\u26A1 In 5 Minuten: {$rem->room_title}"
                    : "\uD83D\uDCC5 In 1 Stunde: {$rem->room_title}";
                $body = $rem->personalization_text ?: "Deine Coaching-Session startet gleich!";
                $url = '/group-coaching/' . $rem->room_id;

                $r = $push->sendToUser((int)$rem->user_id, (int)$rem->webapp_id, [
                    'title' => $title, 'body' => $body, 'url' => $url,
                    'tag' => 'gc-rem-' . $rem->room_id
                ]);

                $this->db->execute("UPDATE group_coaching_reminders SET status = 'sent', sent_at = NOW() WHERE id = ?", [$rem->id]);
                $stats['sent']++;
            } catch (\Throwable $e) {
                $this->db->execute("UPDATE group_coaching_reminders SET status = 'failed' WHERE id = ?", [$rem->id]);
                $stats['failed']++;
            }
        }
        return $stats;
    }

    // ═══ Helpers ═══

    private function buildPostContent(object $room, string $mode): string
    {
        $c = '';
        if ($mode === 'live') {
            $c .= "\uD83D\uDD34 **LIVE: {$room->title}**\n\n";
            $c .= ($room->description ? "{$room->description}\n\n" : '');
            $voice = $room->voice_enabled ? ' mit Voice-Antworten' : '';
            $maxP = $room->max_participants > 0 ? " (max. {$room->max_participants} Teilnehmer)" : '';
            $c .= "KI-Coach antwortet auf deine Fragen{$voice}{$maxP}.\n\n";
            $c .= "[gc-join:{$room->id}]"; // ★ Spezieller Marker fuer JS-Rendering
        } else {
            // Scheduled
            $dt = date('d.m.Y', strtotime($room->scheduled_at));
            $time = date('H:i', strtotime($room->scheduled_at));
            $c .= "\uD83D\uDCC5 **{$room->title}**\n\n";
            $c .= ($room->description ? "{$room->description}\n\n" : '');
            $voice = $room->voice_enabled ? ' mit Voice-Antworten' : '';
            $maxP = $room->max_participants > 0 ? " (max. {$room->max_participants} Pl\u00e4tze)" : '';
            $c .= "\uD83D\uDCC6 **{$dt} um {$time} Uhr**{$voice}{$maxP}\n\n";
            $c .= "[gc-rsvp:{$room->id}]"; // ★ Spezieller Marker fuer JS-Rendering
        }
        return $c;
    }

    private function scheduleReminder(int $roomId, int $userId, string $type, int $scheduledFor): void
    {
        $this->db->insert(
            "INSERT INTO group_coaching_reminders (room_id, user_id, type, channel, status, scheduled_for)
             VALUES (?, ?, ?, 'push', 'scheduled', FROM_UNIXTIME(?))
             ON DUPLICATE KEY UPDATE status = 'scheduled', scheduled_for = VALUES(scheduled_for)",
            [$roomId, $userId, $type, $scheduledFor]
        );
    }

    private function notifyAll(int $wid, string $type, string $title, string $msg, string $link): int
    {
        $members = $this->db->query("SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'member' AND u.status = 'active'", [$wid]);
        foreach ($members as $m) $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link) VALUES (?, ?, ?, ?, ?, ?)", [$m->id, $wid, $type, $title, $msg, $link]);
        return count($members);
    }
}
