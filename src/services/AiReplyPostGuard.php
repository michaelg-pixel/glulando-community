<?php
/**
 * glulando.de — AiReplyPostGuard v1.1
 *
 * Zentraler Stopp-Schalter fuer KI-Antworten unter einem Beitrag.
 * Eingebunden in:
 *   - FakeMemberExpertReplyService v3.22 (KI-Experten, Post- + Kommentar-Pfad)
 *   - src/cron/autoreply-queue-v3.php v4.7 (KI-Coach, Kommentar-Pfad)
 *
 * REGEL 1 — Eigene Video-Beitraege des Coaches (v1.0):
 *   Post-Autor ist admin/superadmin UND der Post enthaelt ein Video
 *   -> keine KI-Antwort, auch nicht auf Kommentare darunter.
 *   Ein Wochen-Update-Video ist kein Support-Fall.
 *   Opt-in fuer Q&A-Videos ("Stell hier deine Fragen"):
 *     UPDATE posts
 *        SET metadata = JSON_SET(COALESCE(metadata,'{}'), '$.ai_replies', true)
 *      WHERE id = <POST_ID>;
 *
 * REGEL 2 — Geloeschte KI-Antwort = Veto (v1.1):
 *   Loescht der Admin eine KI-Antwort, war sie unerwuenscht. Bisher sah der
 *   Cron danach wieder "Frage ohne KI-Antwort" und schrieb im naechsten Lauf
 *   eine neue -> Endlosschleife im Minutentakt.
 *   fake_member_activities bleibt beim Loeschen des Kommentars bestehen. Gibt
 *   es mehr Experten-Aktivitaeten als noch vorhandene KI-Kommentare, wurde
 *   mindestens eine geloescht -> Post dauerhaft gesperrt.
 *   Wieder freigeben: DELETE FROM fake_member_activities WHERE target_post_id = <ID>;
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiReplyPostGuard
{
    /** Video-Hoster, die im media_url auftauchen koennen. */
    private const VIDEO_HOSTS = ['youtube.', 'youtu.be', 'mediadelivery.net', 'vimeo.'];

    /** Rollen, deren Beitraege als "Coach-Beitrag" gelten. */
    private const OWNER_ROLES = ['admin', 'superadmin'];

    /** Aktivitaetstypen, die einen Experten-Kommentar erzeugt haben. */
    private const REPLY_ACTIVITIES = "'comment','expert_analysis','strategy'";

    /**
     * true = KI darf unter diesem Post NICHT (mehr) kommentieren.
     * Faellt bei jedem Fehler bewusst auf false zurueck, damit ein Query-Fehler
     * nicht den regulaeren Betrieb blockiert.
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

            // Regel 1: Coach-Videopost ohne Opt-in.
            if (in_array($post->role ?? '', self::OWNER_ROLES, true)
                && self::hasVideo($post)
                && !self::isOptedIn($post->metadata ?? null)) {
                return true;
            }

            // Regel 2: Es wurde bereits eine KI-Antwort geloescht.
            if (self::aiReplyWasDeleted($db, $postId)) return true;

            return false;
        } catch (\Throwable $e) {
            error_log('[AiReplyPostGuard] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Mehr protokollierte Experten-Antworten als noch vorhandene KI-Kommentare
     * -> der Admin hat mindestens eine geloescht. Kein neuer Versuch.
     */
    private static function aiReplyWasDeleted(Database $db, int $postId): bool
    {
        $types = self::REPLY_ACTIVITIES;
        $row = $db->queryOne(
            "SELECT
                (SELECT COUNT(*) FROM fake_member_activities
                  WHERE target_post_id = ? AND activity_type IN ({$types})) AS acts,
                (SELECT COUNT(*) FROM comments
                  WHERE post_id = ? AND fake_member_id IS NOT NULL) AS ai_comments",
            [$postId, $postId]
        );
        if (!$row) return false;

        return (int)($row->acts ?? 0) > (int)($row->ai_comments ?? 0);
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

    /** metadata-JSON: {"ai_replies": true} hebt Regel 1 fuer diesen Post auf. */
    private static function isOptedIn($metadata): bool
    {
        if (empty($metadata)) return false;
        if (is_array($metadata)) return !empty($metadata['ai_replies']);

        $decoded = json_decode((string)$metadata, true);
        return is_array($decoded) && !empty($decoded['ai_replies']);
    }
}
