<?php
/**
 * glulando.de — AiReplyPostGuard v1.0
 *
 * Zweck: Unter EIGENEN Video-Beitraegen des Coaches (Admin/Superadmin) sollen
 * weder KI-Experten noch der KI-Coach kommentieren. Ein Wochen-Update-Video
 * ist kein Support-Fall — eine KI-Antwort darunter wirkt unnatuerlich und
 * bringt dem Member keinen Mehrwert.
 *
 * Blockiert wird, wenn ALLE Punkte zutreffen:
 *   1) Post-Autor hat Rolle admin/superadmin
 *   2) Post enthaelt ein Video (media_type video/bunny_video ODER
 *      media_url auf YouTube/Bunny/Vimeo)
 *   3) Kein Opt-in im metadata-JSON
 *
 * Opt-in fuer Frage-/Q&A-Videos (z.B. "Stell hier deine Fragen"):
 *   UPDATE posts
 *      SET metadata = JSON_SET(COALESCE(metadata, '{}'), '$.ai_replies', true)
 *    WHERE id = <POST_ID>;
 *
 * Eingebunden in:
 *   - FakeMemberExpertReplyService (KI-Experten, Post- + Kommentar-Pfad)
 *   - src/cron/autoreply-queue-v3.php (KI-Coach, Kommentar-Pfad)
 * Der Post-Pfad des KI-Coaches (SpaceAutoReplyService::handleNewPost) schliesst
 * Admin-Posts bereits selbst aus.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiReplyPostGuard
{
    /** Video-Hoster, die im media_url auftauchen koennen. */
    private const VIDEO_HOSTS = ['youtube.', 'youtu.be', 'mediadelivery.net', 'vimeo.'];

    /** Rollen, deren Beitraege als "Coach-Beitrag" gelten. */
    private const OWNER_ROLES = ['admin', 'superadmin'];

    /**
     * true = KI darf unter diesem Post NICHT kommentieren.
     * Faellt bei jedem Fehler bewusst auf false zurueck (kein Blockieren des
     * regulaeren Betriebs durch einen Query-Fehler).
     */
    public static function isBlocked(int $postId): bool
    {
        if ($postId <= 0) return false;

        try {
            $db = Database::getInstance();
            $post = $db->queryOne(
                "SELECT p.media_type, p.media_url, p.metadata, u.role
                 FROM posts p
                 JOIN users u ON u.id = p.user_id
                 WHERE p.id = ?
                 LIMIT 1",
                [$postId]
            );
            if (!$post) return false;

            if (!in_array($post->role ?? '', self::OWNER_ROLES, true)) return false;
            if (!self::hasVideo($post)) return false;
            if (self::isOptedIn($post->metadata ?? null)) return false;

            return true;
        } catch (\Throwable $e) {
            error_log('[AiReplyPostGuard] ' . $e->getMessage());
            return false;
        }
    }

    /** Enthaelt der Post ein Video? */
    private static function hasVideo(object $post): bool
    {
        if (in_array($post->media_type ?? '', ['video', 'bunny_video'], true)) return true;

        $url = mb_strtolower(trim((string)($post->media_url ?? '')));
        if ($url === '') return false;

        foreach (self::VIDEO_HOSTS as $host) {
            if (str_contains($url, $host)) return true;
        }
        return false;
    }

    /** metadata-JSON: {"ai_replies": true} hebt die Sperre fuer diesen Post auf. */
    private static function isOptedIn($metadata): bool
    {
        if (empty($metadata)) return false;
        if (is_array($metadata)) return !empty($metadata['ai_replies']);

        $decoded = json_decode((string)$metadata, true);
        return is_array($decoded) && !empty($decoded['ai_replies']);
    }
}
