<?php
/**
 * glulando — ChatRoom Extras Controller v1.2 (27.07.2026)
 * v1.2: Weg A — Gruppen sind Feed-basiert.
 *       summary() fasst jetzt Gruppen-Beitraege UND Chat-Nachrichten zusammen.
 *       + sharePost(): Gruppen-Beitrag in den Community-Feed teilen.
 * v1.0.1: toten Dedup-Query in fromPost() entfernt.
 *
 *  POST /chat-rooms/{id}/summary          — "Was habe ich verpasst?" (KI)
 *  POST /chat-rooms/from-post/{id}        — Diskussions-Gruppe aus einem Feed-Post
 *  POST /chat-rooms/messages/{id}/share   — Chat-Nachricht in den Feed
 *  POST /chat-rooms/posts/{id}/share      — Gruppen-Beitrag in den Feed
 *
 * Limits ueber chat_ai_usage. EU AI Act: KI-Zusammenfassung wird als KI
 * gekennzeichnet; geteilte KI-Inhalte setzen posts.is_ai_generated = 1.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class ChatRoomExtrasController
{
    private Database $db;

    private const SUMMARY_PER_DAY = 10;
    private const SHARE_PER_DAY   = 10;
    private const GROUPS_PER_DAY  = 5;
    private const CTX_ITEMS       = 40;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /chat-rooms/{id}/summary */
    public function summary(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $roomId = (int) ($params['id'] ?? 0);

        if (!$this->inRoom($roomId, (int) $u->sub)) { Response::error('Kein Zugriff.', 403); return; }

        if (!$this->allow($u->sub, 'summary', self::SUMMARY_PER_DAY)) {
            Response::error('Tageslimit fuer Zusammenfassungen erreicht.', 429); return;
        }

        $m = $this->db->queryOne(
            "SELECT last_read_at FROM chat_room_members WHERE room_id = ? AND user_id = ?",
            [$roomId, $u->sub]
        );
        $since = $m->last_read_at ?? null;

        $lines = array_merge(
            $this->groupPosts($roomId, $since),
            $this->chatMessages($roomId, $since)
        );

        if (count($lines) < 2) {
            Response::success(['summary' => null, 'count' => count($lines)], 'Du hast nichts Wesentliches verpasst.');
            return;
        }

        $sys = "Du fasst zusammen, was in einer Community-Gruppe passiert ist.\n"
            . "Antworte auf Deutsch, Du-Form, in 3-5 kurzen Saetzen.\n"
            . "Nenne nur was wirklich geschrieben wurde. Erfinde nichts.\n"
            . "Offene Fragen an die Gruppe erwaehnst du am Ende in einem Satz.\n"
            . "Kein Markdown, keine Aufzaehlungszeichen.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $res = $ai->chat($sys, [['role' => 'user', 'content' => implode("\n", $lines)]], $model, $wid, 0.5, 320);
            $text = trim((string) ($res['content'] ?? ''));
        } catch (\Throwable $e) {
            error_log('[ChatSummary] ' . $e->getMessage());
            Response::error('KI nicht verfuegbar.', 503); return;
        }

        if ($text === '') { Response::error('Keine Zusammenfassung moeglich.', 500); return; }

        $this->logUse($wid, (int) $u->sub, 'summary', $roomId);

        Response::success(['summary' => $text, 'count' => count($lines), 'ai_generated' => true]);
    }

    /** POST /chat-rooms/from-post/{id} */
    public function fromPost(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $postId = (int) ($params['id'] ?? 0);

        $post = $this->db->queryOne("SELECT id, content FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $wid]);
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }

        if (!$this->allow($u->sub, 'group_create', self::GROUPS_PER_DAY)) {
            Response::error('Tageslimit fuer neue Gruppen erreicht.', 429); return;
        }

        $name = trim(preg_replace('/\s+/', ' ', (string) ($post->content ?? '')));
        $name = $name !== '' ? mb_substr($name, 0, 60) : 'Diskussion';

        $token = bin2hex(random_bytes(16));
        $roomId = (int) $this->db->insert(
            "INSERT INTO chat_rooms (webapp_id, type, name, avatar_emoji, description, is_public, created_by, max_members, invite_token)
             VALUES (?,'group',?,?,?,1,?,?,?)",
            [$wid, $name, "\u{1F4AC}", 'Diskussion zu einem Community-Beitrag', $u->sub, 30, $token]
        );

        $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, role) VALUES (?,?,'owner')", [$roomId, $u->sub]);
        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type) VALUES (?,?,?,'system')",
            [$roomId, $u->sub, 'Diskussion zum Beitrag: /dashboard?openPost=' . $postId]
        );
        $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$roomId]);

        $this->logUse($wid, (int) $u->sub, 'group_create', $postId);

        Response::success(['room_id' => $roomId, 'invite_link' => $this->inviteLink($wid, $token)], 'Gruppe erstellt.', 201);
    }

    /** POST /chat-rooms/messages/{id}/share — Chat-Nachricht in den Feed */
    public function shareToFeed(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $msgId = (int) ($params['id'] ?? 0);

        $msg = $this->db->queryOne(
            "SELECT m.id, m.content, m.is_ai, m.message_type, cr.name AS room_name
             FROM chat_room_messages m
             JOIN chat_rooms cr ON cr.id = m.room_id
             JOIN chat_room_members cm ON cm.room_id = m.room_id AND cm.user_id = ?
             WHERE m.id = ? AND m.is_deleted = 0 AND cr.webapp_id = ?",
            [$u->sub, $msgId, $wid]
        );
        if (!$msg) { Response::error('Nachricht nicht gefunden.', 404); return; }
        if (($msg->message_type ?? 'text') !== 'text' || trim((string) $msg->content) === '') {
            Response::error('Nur Textnachrichten koennen geteilt werden.', 422); return;
        }

        $this->doShare($wid, (int) $u->sub, (string) $msg->content, (string) ($msg->room_name ?? ''), (int) ($msg->is_ai ?? 0), $msgId);
    }

    /** POST /chat-rooms/posts/{id}/share — Gruppen-Beitrag in den Feed */
    public function sharePost(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $postId = (int) ($params['id'] ?? 0);

        $p = $this->db->queryOne(
            "SELECT p.id, p.content, p.chat_room_id, p.is_ai_generated, cr.name AS room_name
             FROM posts p JOIN chat_rooms cr ON cr.id = p.chat_room_id
             WHERE p.id = ? AND p.webapp_id = ? AND p.chat_room_id IS NOT NULL",
            [$postId, $wid]
        );
        if (!$p) { Response::error('Beitrag nicht gefunden.', 404); return; }
        if (!$this->inRoom((int) $p->chat_room_id, (int) $u->sub)) { Response::error('Kein Zugriff.', 403); return; }
        if (trim((string) $p->content) === '') { Response::error('Nur Text-Beitraege koennen geteilt werden.', 422); return; }

        $this->doShare($wid, (int) $u->sub, (string) $p->content, (string) ($p->room_name ?? ''), (int) ($p->is_ai_generated ?? 0), $postId);
    }

    // ── Helpers ──

    private function doShare(int $wid, int $userId, string $content, string $roomName, int $isAi, int $refId): void
    {
        if (!$this->allow($userId, 'share', self::SHARE_PER_DAY)) {
            Response::error('Tageslimit fuer Teilen erreicht.', 429); return;
        }

        $text = mb_substr(trim($content), 0, 1200);
        $room = $roomName !== '' ? mb_substr($roomName, 0, 60) : 'einer Gruppe';
        $body = $text . "\n\n\u{2014} geteilt aus der Gruppe \u{201E}" . $room . "\u{201C}";

        $postId = (int) $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_type, is_ai_generated, created_at)
             VALUES (?,?,?,'none',?,NOW())",
            [$wid, $userId, $body, $isAi ? 1 : 0]
        );

        $this->logUse($wid, $userId, 'share', $refId);
        Response::success(['post_id' => $postId], 'Im Feed geteilt.', 201);
    }

    /** @return string[] */
    private function groupPosts(int $roomId, ?string $since): array
    {
        $sql = "SELECT p.content, p.is_ai_generated, u.first_name, u.name
                FROM posts p JOIN users u ON u.id = p.user_id
                WHERE p.chat_room_id = ? AND p.content IS NOT NULL AND p.content <> ''";
        $bind = [$roomId];
        if ($since) { $sql .= " AND p.created_at > ?"; $bind[] = $since; }
        $sql .= " ORDER BY p.id DESC LIMIT ?";
        $bind[] = self::CTX_ITEMS;

        $out = [];
        foreach (array_reverse($this->db->query($sql, $bind)) as $r) {
            $who = ((int) ($r->is_ai_generated ?? 0) === 1) ? 'KI' : ($r->first_name ?: $r->name ?: 'Mitglied');
            $out[] = 'Beitrag von ' . $who . ': ' . mb_substr((string) $r->content, 0, 250);
        }
        return $out;
    }

    /** @return string[] */
    private function chatMessages(int $roomId, ?string $since): array
    {
        $sql = "SELECT m.content, m.is_ai, u.first_name, u.name
                FROM chat_room_messages m JOIN users u ON u.id = m.sender_id
                WHERE m.room_id = ? AND m.is_deleted = 0 AND m.message_type = 'text'";
        $bind = [$roomId];
        if ($since) { $sql .= " AND m.created_at > ?"; $bind[] = $since; }
        $sql .= " ORDER BY m.id DESC LIMIT ?";
        $bind[] = self::CTX_ITEMS;

        $out = [];
        foreach (array_reverse($this->db->query($sql, $bind)) as $r) {
            $who = ((int) ($r->is_ai ?? 0) === 1) ? 'KI-Coach' : ($r->first_name ?: $r->name ?: 'Mitglied');
            $out[] = $who . ': ' . mb_substr((string) $r->content, 0, 250);
        }
        return $out;
    }

    /** Mitglied ODER Ersteller der Gruppe (analog ChatRoomFeedController). */
    private function inRoom(int $roomId, int $userId): bool
    {
        $m = $this->db->queryOne(
            "SELECT id FROM chat_room_members WHERE room_id = ? AND user_id = ?",
            [$roomId, $userId]
        );
        if ($m) return true;
        $r = $this->db->queryOne("SELECT created_by FROM chat_rooms WHERE id = ?", [$roomId]);
        return $r && (int) $r->created_by === $userId;
    }

    private function allow(int $userId, string $kind, int $max): bool
    {
        $r = $this->db->queryOne(
            "SELECT COUNT(*) c FROM chat_ai_usage
             WHERE user_id = ? AND kind = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)",
            [$userId, $kind]
        );
        return ((int) ($r->c ?? 0)) < $max;
    }

    private function logUse(int $wid, int $userId, string $kind, int $refId): void
    {
        try {
            $this->db->insert(
                "INSERT INTO chat_ai_usage (webapp_id, user_id, kind, ref_id) VALUES (?,?,?,?)",
                [$wid, $userId, $kind, $refId]
            );
        } catch (\Throwable $e) {}
    }

    private function inviteLink(int $wid, string $token): string
    {
        $w = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$wid]);
        $host = ($w->subdomain ?? '') ? $w->subdomain . '.glulando.de' : 'glulando.de';
        return 'https://' . $host . '/messages/join/' . $token;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webappId(): int
    {
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) { Response::error('Keine WebApp.', 400); exit; }
        return $wid;
    }
}
