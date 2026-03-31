<?php
/**
 * GroupCoachingLiveService.php
 * 
 * Benachrichtigt Members wenn eine Coaching-Session LIVE geht:
 * - In-App Notification an alle Members
 * - Community Auto-Post mit Beitreten-Link
 * 
 * Wird aufgerufen aus GroupCoachingController::adminUpdateRoomStatus()
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class GroupCoachingLiveService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Session geht LIVE — Members benachrichtigen + Community-Post
     */
    public function onGoLive(int $roomId): array
    {
        $room = $this->db->queryOne(
            "SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]
        );
        if (!$room) return ['notifications' => 0, 'post' => false];

        $notifCount = $this->notifyAllMembers($room);
        $postCreated = $this->createCommunityPost($room);

        return ['notifications' => $notifCount, 'post' => $postCreated];
    }

    /**
     * Session wurde geplant — Members informieren
     */
    public function onScheduled(int $roomId): int
    {
        $room = $this->db->queryOne(
            "SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]
        );
        if (!$room || !$room->scheduled_at) return 0;

        $dt = date('d.m.Y \u\m H:i', strtotime($room->scheduled_at));

        return $this->sendToAllMembers(
            $room->webapp_id,
            'group_coaching_scheduled',
            "Neue Coaching-Session geplant",
            "\"{$room->title}\" am {$dt} — Sei dabei!",
            '/group-coaching'
        );
    }

    /**
     * In-App Notification an alle aktiven Members der WebApp
     */
    private function notifyAllMembers(object $room): int
    {
        return $this->sendToAllMembers(
            $room->webapp_id,
            'group_coaching_live',
            "Coaching-Session ist LIVE!",
            "\"{$room->title}\" hat begonnen — Jetzt beitreten!",
            '/group-coaching/' . $room->id
        );
    }

    private function sendToAllMembers(int $webappId, string $type, string $title, string $message, string $link): int
    {
        // Alle aktiven Members der WebApp (keine Admins)
        $members = $this->db->query(
            "SELECT u.id FROM users u
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
             AND u.role = 'member' AND u.status = 'active'",
            [$webappId]
        );

        if (!$members) return 0;

        $count = 0;
        foreach ($members as $m) {
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$m->id, $webappId, $type, $title, $message, $link]
            );
            $count++;
        }

        // Push-Notifications (wenn PushService verfügbar)
        try {
            if (class_exists('\\Glulando\\Services\\PushService')) {
                $push = new PushService();
                $push->sendToWebapp($webappId, $title, $message, $link, 'member');
            }
        } catch (\Throwable $e) {
            error_log("GC Push Error: " . $e->getMessage());
        }

        return $count;
    }

    /**
     * Community Auto-Post wenn Session LIVE geht
     */
    private function createCommunityPost(object $room): bool
    {
        // Admin-User der WebApp als Poster
        $admin = $this->db->queryOne(
            "SELECT u.id FROM users u
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
             AND u.role = 'admin' LIMIT 1",
            [$room->webapp_id]
        );
        if (!$admin) return false;

        $maxP = $room->max_participants > 0 ? " (max. {$room->max_participants} Teilnehmer)" : '';
        $voice = $room->voice_enabled ? " mit Voice-Antworten" : '';

        $content = "🔴 **LIVE: {$room->title}**\n\n";
        $content .= $room->description
            ? "{$room->description}\n\n"
            : "Eine neue Gruppen-Coaching-Session ist jetzt aktiv!\n\n";
        $content .= "KI-Coach antwortet auf deine Fragen{$voice}{$maxP}.\n\n";
        $content .= "👉 Jetzt beitreten: /group-coaching/{$room->id}";

        $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, linked_type, linked_id, is_pinned)
             VALUES (?, ?, ?, 'coaching', ?, 1)",
            [$room->webapp_id, $admin->id, $content, $room->id]
        );

        return true;
    }
}
