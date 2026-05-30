<?php
/**
 * glulando.de — CommunityEventContextService v1.0
 *
 * Liefert echte, kommende Events (aus posts.metadata.event.starts_at,
 * space_type='event') als Kontext-Block fuer KI-Experten/Coach-Antworten.
 *
 * Zweck: Verhindert Halluzination bei Fragen wie "Wann ist das naechste Event?".
 * Ohne diesen Block erfindet die KI Termine oder behauptet faelschlich
 * "es gibt kein Event".
 *
 * Verwendung in FakeMemberExpertReplyService::generateExpertResponse():
 *   if (CommunityEventContextService::isEventQuestion($q->content)) {
 *       $sys .= (new CommunityEventContextService())->buildEventBlock($wid);
 *   }
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class CommunityEventContextService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Erkennt ob eine Frage sich auf Events/Termine bezieht. */
    public static function isEventQuestion(string $text): bool
    {
        return (bool)preg_match(
            '/(event|termin|veranstaltung|webinar|live[- ]?call|treffen|meetup|wann.*(statt|los)|n(ae|ä)chste[ns]? (event|termin)|kalender|when.*event|next event|upcoming)/iu',
            $text
        );
    }

    /**
     * Baut einen Kontext-Block mit den naechsten kommenden Events.
     * Gibt '' zurueck wenn keine Events existieren — dann weiss die KI
     * sicher, dass aktuell nichts geplant ist.
     */
    public function buildEventBlock(int $webappId, int $limit = 5): string
    {
        $rows = $this->fetchUpcomingEvents($webappId, $limit);

        if (empty($rows)) {
            return "\n\n## ECHTE EVENT-DATEN (VERBINDLICH):\n"
                . "- Es sind AKTUELL KEINE kommenden Events geplant.\n"
                . "- Sage das ehrlich. Erfinde KEINE Termine, KEINE Daten, KEINE Uhrzeiten.\n"
                . "- Verweise hoeflich darauf, dass neue Termine im Bereich \"Events & Termine\" angekuendigt werden.";
        }

        $lines = [];
        foreach ($rows as $r) {
            $when = $this->formatGermanDateTime($r['starts_at']);
            $title = trim((string)($r['content'] ?? ''));
            if ($title === '') $title = 'Event';
            if (mb_strlen($title) > 80) $title = mb_substr($title, 0, 77) . '...';
            $loc = '';
            if (!empty($r['location_type']) && $r['location_type'] === 'online') {
                $loc = ' (Online)';
            }
            $lines[] = "- {$when}: {$title}{$loc}";
        }

        return "\n\n## ECHTE EVENT-DATEN (VERBINDLICH — nur diese nennen):\n"
            . "Diese Termine sind real im Community-Kalender hinterlegt:\n"
            . implode("\n", $lines)
            . "\n- Nenne AUSSCHLIESSLICH diese Termine. Erfinde KEINE anderen Daten/Uhrzeiten.\n"
            . "- Wenn der/die Fragende nach \"dem naechsten Event\" fragt: nenne den OBERSTEN Eintrag.\n"
            . "- Verweise fuer Details auf den Bereich \"Events & Termine\".";
    }

    /** Holt kommende Events aus event-Spaces dieser Community. */
    private function fetchUpcomingEvents(int $webappId, int $limit): array
    {
        $rows = $this->db->query(
            "SELECT p.id, p.content,
                    JSON_UNQUOTE(JSON_EXTRACT(p.metadata, '$.event.starts_at'))     AS starts_at,
                    JSON_UNQUOTE(JSON_EXTRACT(p.metadata, '$.event.location_type')) AS location_type
             FROM posts p
             JOIN community_spaces s ON s.id = p.space_id
             WHERE p.webapp_id = ?
               AND s.space_type = 'event'
               AND p.archived_at IS NULL
               AND p.moderation_status = 'approved'
               AND JSON_EXTRACT(p.metadata, '$.event.starts_at') IS NOT NULL
             ORDER BY starts_at ASC",
            [$webappId]
        );

        $now = time();
        $upcoming = [];
        foreach ($rows as $r) {
            $ts = strtotime((string)$r->starts_at);
            if ($ts === false || $ts < $now) continue;
            $upcoming[] = [
                'content'       => $r->content,
                'starts_at'     => $r->starts_at,
                'location_type' => $r->location_type,
            ];
            if (count($upcoming) >= $limit) break;
        }
        return $upcoming;
    }

    /** Formatiert ISO-Datum als deutsches Datum mit Uhrzeit. */
    private function formatGermanDateTime(string $iso): string
    {
        $ts = strtotime($iso);
        if ($ts === false) return $iso;
        $days   = ['So','Mo','Di','Mi','Do','Fr','Sa'];
        $months = ['', 'Januar','Februar','M\u{00e4}rz','April','Mai','Juni',
                   'Juli','August','September','Oktober','November','Dezember'];
        $d = $days[(int)date('w', $ts)];
        $day = (int)date('j', $ts);
        $mon = $months[(int)date('n', $ts)];
        $year = date('Y', $ts);
        $time = date('H:i', $ts);
        return "{$d}, {$day}. {$mon} {$year}, {$time} Uhr";
    }
}
