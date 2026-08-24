<?php
/**
 * glulando.de — AiReplyPostGuard v1.2.1
 *
 * Zentraler Stopp-Schalter fuer KI-Antworten unter einem Beitrag.
 * Eingebunden in:
 *   - FakeMemberExpertReplyService v3.23 (KI-Experten, Post- + Kommentar-Pfad)
 *   - src/cron/autoreply-queue-v3.php v4.8 (KI-Coach, Kommentar-Pfad)
 *
 * REGEL 1 — Eigene Video-Beitraege des Coaches (v1.0):
 *   Post-Autor ist admin/superadmin UND der Post enthaelt ein Video
 *   -> keine KI-Antwort, auch nicht auf Kommentare darunter.
 *   Opt-in fuer Q&A-Videos:
 *     UPDATE posts SET metadata = JSON_SET(COALESCE(metadata,'{}'),'$.ai_replies',true)
 *      WHERE id = <POST_ID>;
 *
 * REGEL 2 — Geloeschte KI-Antwort = Veto (v1.1):
 *   fake_member_activities bleibt beim Loeschen des Kommentars bestehen. Gibt es
 *   mehr Experten-Aktivitaeten als noch vorhandene KI-Kommentare, wurde
 *   mindestens eine geloescht -> Post dauerhaft gesperrt (sonst schreibt der
 *   Cron im Minutentakt eine neue).
 *   Wieder freigeben: DELETE FROM fake_member_activities WHERE target_post_id = <ID>;
 *
 * REGEL 3 — Smalltalk ist keine Frage (v1.2):
 *   worthAnswering() prueft den Kommentartext. Die SQL-Trigger-Regex im
 *   Experten-Service greift schon bei Fuellwoertern wie "was " — dadurch
 *   antwortete ein Experte auf "Hoert sich spannend an, was du da vorhast."
 *   mit einer Step-by-Step-Anleitung. Ohne Fragezeichen UND ohne echte
 *   Frage-/Hilfe-Absicht haelt sich die KI jetzt raus.
 *
 * v1.2.1 FIX: QUESTION_RE wurde mit vorangestelltem Leerzeichen geprueft, damit
 *   scheiterte der Satzanfang-Anker (^). "Wie starte ich damit" ohne Fragezeichen
 *   waere faelschlich als Smalltalk durchgefallen. Jetzt wird der getrimmte Text
 *   direkt geprueft; Muster um weitere Bitten ("kann mir", "hat jemand") ergaenzt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiReplyPostGuard
{
    private const VIDEO_HOSTS = ['youtube.', 'youtu.be', 'mediadelivery.net', 'vimeo.'];
    private const OWNER_ROLES = ['admin', 'superadmin'];
    private const REPLY_ACTIVITIES = "'comment','expert_analysis','strategy'";

    /** Reine Zustimmung / Lob / Reaktion — kein Support-Fall. */
    private const SMALLTALK_RE = '/(spannend|interessant|freu|gespannt|danke|dankeschoen|'
        . 'super|toll|klasse|stark|mega|cool|top|geil|nice|glueckwunsch|gratulation|'
        . 'sehr gut|gut gemacht|weiter so|sehe ich auch so|genau so|stimmt|'
        . 'bin dabei|ich auch|kenne ich|viel erfolg|daumen)/iu';

    /** Echte Frage-Absicht (Satzanfang oder nach Satzzeichen). */
    private const QUESTION_RE = '/(^|[.!?\n]\s*)(wie |was ist|was kann|was mache|was soll|'
        . 'was bedeutet|wo finde|wo kann|wo gibt|wann |warum |wieso |welche[rsn]? |wer |'
        . 'kann ich|kann man|kann mir|kannst du|koennt|gibt es|hat jemand|hat einer|'
        . 'weiss jemand|wei\x{00df} jemand|'
        . 'how |what |where |when |why |which |can i|is there|does anyone)/iu';

    /** Hilfe-/Problem-Absicht (an beliebiger Stelle). */
    private const HELP_RE = '/(brauche hilfe|braucht hilfe|bitte um hilfe|hilfe bei|'
        . 'komme nicht weiter|verstehe (das )?nicht|keine ahnung wie|funktioniert nicht|'
        . 'geht nicht|klappt nicht|fehler|problem mit|habt ihr (einen |nen )?tipp|'
        . 'welchen tipp|empfehlung|empfehlt ihr|was empfehl|need help|stuck)/iu';

    /**
     * true = KI darf unter diesem Post NICHT (mehr) kommentieren.
     * Faellt bei Fehlern bewusst auf false zurueck.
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

            if (in_array($post->role ?? '', self::OWNER_ROLES, true)
                && self::hasVideo($post)
                && !self::isOptedIn($post->metadata ?? null)) {
                return true;
            }

            if (self::aiReplyWasDeleted($db, $postId)) return true;

            return false;
        } catch (\Throwable $e) {
            error_log('[AiReplyPostGuard] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * REGEL 3: Lohnt sich eine KI-Antwort auf diesen Kommentar?
     * false = Smalltalk / Zustimmung -> KI haelt sich raus.
     */
    public static function worthAnswering(string $text): bool
    {
        $t = trim($text);
        if ($t === '') return false;

        $isHelp     = (bool)preg_match(self::HELP_RE, $t);
        $isAsking   = (bool)preg_match(self::QUESTION_RE, $t);
        $hasQuestionMark = str_contains($t, '?');

        if (!$isHelp && !$isAsking && !$hasQuestionMark) return false;

        // Kurze Zustimmung mit rhetorischem Fragezeichen ("Cool, oder?").
        if (!$isHelp && !$isAsking
            && mb_strlen($t) < 90
            && preg_match(self::SMALLTALK_RE, $t)) {
            return false;
        }

        return true;
    }

    /** Mehr protokollierte Experten-Antworten als noch vorhandene KI-Kommentare. */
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

    private static function isOptedIn($metadata): bool
    {
        if (empty($metadata)) return false;
        if (is_array($metadata)) return !empty($metadata['ai_replies']);

        $decoded = json_decode((string)$metadata, true);
        return is_array($decoded) && !empty($decoded['ai_replies']);
    }
}
