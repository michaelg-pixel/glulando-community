<?php
/**
 * glulando — ChatRoomCoachService v1.1 (27.07.2026)
 * v1.1: AiService korrekt als Instanz genutzt ($ai->resolveModel / $ai->chat),
 *       Ergebnis aus $result['content'] — analog CommunityAiController.
 * v1.0: KI-Coach als Gruppen-Mitglied.
 *
 * Antwortet AUSSCHLIESSLICH, wenn er direkt mit @coach / @ki-coach
 * angesprochen wird — nie ungefragt.
 *
 * EU AI Act Art. 50: Antwort wird sichtbar mit KI-Badge praefixiert und
 * chat_room_messages.is_ai = 1 gesetzt.
 *
 * AI-on-AI-Guard: reagiert nie auf eine Nachricht mit is_ai = 1.
 * Rate-Limit: max. 20 Antworten/Tag je Raum, min. 15 s Abstand.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ChatRoomCoachService
{
    private Database $db;

    private const TRIGGERS    = ['@coach', '@ki-coach', '@kicoach', '@ki '];
    private const MAX_PER_DAY = 20;
    private const MIN_GAP_SEC = 15;
    private const CTX_MSGS    = 8;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Nach dem Senden aufrufen. Fail-silent. */
    public function handle(int $roomId, int $senderId, string $content, int $msgId = 0): void
    {
        try {
            if (!$this->isTriggered($content)) return;

            $room = $this->db->queryOne(
                "SELECT id, webapp_id, type, name FROM chat_rooms WHERE id = ? AND is_active = 1",
                [$roomId]
            );
            if (!$room || $room->type !== 'group') return;

            // AI-on-AI-Guard
            if ($msgId > 0) {
                $src = $this->db->queryOne("SELECT is_ai FROM chat_room_messages WHERE id = ?", [$msgId]);
                if ($src && (int) $src->is_ai === 1) return;
            }

            if (!$this->allowed($roomId)) return;

            $coachId = $this->coachUserId((int) $room->webapp_id);
            if (!$coachId) return;

            $answer = $this->generate((int) $room->webapp_id, $roomId, (string) ($room->name ?? ''));
            if ($answer === '') return;

            $text = "\u{1F916} KI-Coach\n" . $answer;

            $this->db->insert(
                "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type, is_ai)
                 VALUES (?,?,?,'text',1)",
                [$roomId, $coachId, $text]
            );
            $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$roomId]);
        } catch (\Throwable $e) {
            error_log('[ChatCoach] ' . $e->getMessage());
        }
    }

    // ── Helpers ──

    private function isTriggered(string $c): bool
    {
        $l = mb_strtolower(' ' . trim($c) . ' ');
        foreach (self::TRIGGERS as $t) {
            if (mb_strpos($l, $t) !== false) return true;
        }
        return false;
    }

    private function allowed(int $roomId): bool
    {
        $day = $this->db->queryOne(
            "SELECT COUNT(*) c FROM chat_room_messages
             WHERE room_id = ? AND is_ai = 1 AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)",
            [$roomId]
        );
        if ((int) ($day->c ?? 0) >= self::MAX_PER_DAY) return false;

        $last = $this->db->queryOne(
            "SELECT created_at FROM chat_room_messages
             WHERE room_id = ? AND is_ai = 1 ORDER BY id DESC LIMIT 1",
            [$roomId]
        );
        if ($last && (time() - strtotime($last->created_at)) < self::MIN_GAP_SEC) return false;

        return true;
    }

    private function coachUserId(int $wid): int
    {
        $row = $this->db->queryOne(
            "SELECT u.id FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin')
             ORDER BY (u.role = 'admin') DESC, u.id ASC LIMIT 1",
            [$wid]
        );
        return $row ? (int) $row->id : 0;
    }

    private function generate(int $wid, int $roomId, string $groupName): string
    {
        $rows = $this->db->query(
            "SELECT m.content, m.is_ai, u.first_name, u.name
             FROM chat_room_messages m JOIN users u ON u.id = m.sender_id
             WHERE m.room_id = ? AND m.is_deleted = 0 AND m.message_type = 'text'
             ORDER BY m.id DESC LIMIT ?",
            [$roomId, self::CTX_MSGS]
        );
        $ctx = [];
        foreach (array_reverse($rows) as $r) {
            $who = ((int) $r->is_ai === 1) ? 'KI-Coach' : ($r->first_name ?: $r->name ?: 'Mitglied');
            $ctx[] = $who . ': ' . mb_substr((string) $r->content, 0, 220);
        }
        if (empty($ctx)) return '';

        $sys = "Du bist der KI-Coach der Gruppe \"" . ($groupName ?: 'Community') . "\".\n"
            . "Antworte auf Deutsch, Du-Form, freundlich und konkret in 2-4 Saetzen.\n"
            . "Kein Markdown, keine Aufzaehlungen.\n"
            . "Erfinde keine Fakten, Zahlen, Preise, Links oder Versprechen. Was du nicht weisst, sagst du offen.\n"
            . "Keine medizinische, rechtliche, steuerliche oder Anlageberatung — verweise an Fachleute.\n"
            . "Kein Erfolgsversprechen, keine Garantie. Bleibe beim Thema der Gruppe.";

        $prompt = "Bisheriger Chat:\n" . implode("\n", $ctx)
            . "\n\nAntworte auf die letzte Nachricht, in der du angesprochen wurdest.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role' => 'user', 'content' => $prompt]], $model, $wid, 0.7, 320);
            $out = trim((string) ($result['content'] ?? ''));
            return mb_substr($out, 0, 900);
        } catch (\Throwable $e) {
            error_log('[ChatCoach AI] ' . $e->getMessage());
            return '';
        }
    }
}
