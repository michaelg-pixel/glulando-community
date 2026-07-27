<?php
/**
 * glulando — ChatRoomMentionService v1.0 (27.07.2026)
 *
 * Benachrichtigt Gruppen-Mitglieder NUR bei @Erwaehnung — nicht bei jeder
 * Nachricht. Verhindert Push-Ueberflutung in aktiven Gruppen.
 *
 * Ablauf: Nachricht -> @Namen extrahieren -> Mitglieder des Raums matchen
 *         -> In-App-Notification + Push (Trigger 'replies', respektiert Prefs).
 *
 * Fail-silent: darf den Versand einer Nachricht nie blockieren.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ChatRoomMentionService
{
    private Database $db;

    private const MAX_MENTIONS = 5;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Aus einer Nachricht @Erwaehnungen aufloesen und benachrichtigen. */
    public function handle(int $roomId, int $senderId, string $content): void
    {
        try {
            $names = $this->extractNames($content);
            if (empty($names)) return;

            $room = $this->db->queryOne(
                "SELECT id, webapp_id, type, name FROM chat_rooms WHERE id = ? AND is_active = 1",
                [$roomId]
            );
            if (!$room || $room->type !== 'group') return;

            $sender = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$senderId]);
            $senderName = $sender ? ($sender->first_name ?: $sender->name) : 'Jemand';

            $members = $this->db->query(
                "SELECT u.id, u.name, u.first_name
                 FROM chat_room_members cm JOIN users u ON u.id = cm.user_id
                 WHERE cm.room_id = ? AND cm.user_id != ? AND cm.is_muted = 0",
                [$roomId, $senderId]
            );
            if (empty($members)) return;

            $hit = [];
            foreach ($members as $m) {
                foreach ($names as $n) {
                    if ($this->matches($n, $m)) { $hit[(int) $m->id] = true; break; }
                }
            }
            if (empty($hit)) return;

            $snippet = mb_substr(trim($content), 0, 60);
            $group   = $room->name ?: 'Gruppe';

            foreach (array_slice(array_keys($hit), 0, self::MAX_MENTIONS) as $uid) {
                $this->notify((int) $uid, (int) $room->webapp_id, $senderName, $group, $snippet);
            }
        } catch (\Throwable $e) {
            error_log('[ChatMention] ' . $e->getMessage());
        }
    }

    // ── Helpers ──

    /** @return string[] kleingeschriebene Namen ohne @ */
    private function extractNames(string $content): array
    {
        if (mb_strpos($content, '@') === false) return [];
        preg_match_all('/@([\p{L}][\p{L}\p{N}_\-\.]{1,29})/u', $content, $m);
        if (empty($m[1])) return [];
        $out = [];
        foreach ($m[1] as $n) {
            $n = mb_strtolower(trim($n));
            if ($n !== '' && !in_array($n, $out, true)) $out[] = $n;
        }
        return array_slice($out, 0, 10);
    }

    private function matches(string $needle, object $user): bool
    {
        $cands = [];
        if (!empty($user->first_name)) $cands[] = mb_strtolower($user->first_name);
        if (!empty($user->name)) {
            $full = mb_strtolower($user->name);
            $cands[] = $full;
            $cands[] = str_replace(' ', '', $full);
            $parts = explode(' ', $full);
            if (!empty($parts[0])) $cands[] = $parts[0];
        }
        return in_array($needle, $cands, true);
    }

    private function notify(int $userId, int $wid, string $sender, string $group, string $snippet): void
    {
        $title = $sender . ' hat dich erwaehnt';
        $body  = $group . ': ' . $snippet;
        $link  = '/messages';

        try {
            $recent = $this->db->queryOne(
                "SELECT id FROM notifications WHERE user_id = ? AND type = 'chat_mention'
                 AND created_at > DATE_SUB(NOW(), INTERVAL 2 MINUTE)",
                [$userId]
            );
            if (!$recent) {
                $this->db->insert(
                    "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
                     VALUES (?,?,?,?,?,?,0,NOW())",
                    [$userId, $wid, 'chat_mention', $title, $body, $link]
                );
            }
        } catch (\Throwable $e) {}

        try {
            (new PushService())->sendToUser($userId, $wid, [
                'title' => $title,
                'body'  => $body,
                'data'  => ['url' => $link, 'type' => 'chat_mention'],
                'tag'   => 'chat-mention',
            ], 'replies');
        } catch (\Throwable $e) {}
    }
}
