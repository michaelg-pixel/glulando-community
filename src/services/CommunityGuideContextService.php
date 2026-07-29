<?php
/**
 * glulando.de — CommunityGuideContextService v1.0 (2026-07-29)
 *
 * Liefert den Prompt-Block mit der ECHTEN Navigation einer Community
 * (Spaces + Kurse + feste Orte in der UI) fuer den KI-Community-Guide.
 *
 * Hintergrund: Fragen wie "Wo finde ich meine Kurse?" sind keine Fachfragen
 * (intent = platform_meta). Bisher wurden sie bei wid=1 nur an den Admin
 * eskaliert -> Member bekam oeffentlich KEINE Antwort. Andere Experten
 * kennen die Navigation nicht und wuerden halluzinieren.
 *
 * Analog zu AntiHallucinationGuard: absolute Links ueber die Tenant-Subdomain.
 * Space-Deeplink: /dashboard?openSpace={id}  (community-wa-open-space-from-url.js)
 * Kurs-Deeplink:  /courses/{id}              (community-course-link-slug-fix.js)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CommunityGuideContextService
{
    /** Specialty-Kennung des Guide-Agenten in fake_community_members */
    public const GUIDE_SPECIALTY = 'community';

    private static array $cache = [];

    public static function block(int $webappId, bool $isDE = true): string
    {
        try {
            $d = self::load($webappId);
        } catch (\Throwable $e) {
            error_log("[CommunityGuide] load wid={$webappId}: " . $e->getMessage());
            return '';
        }
        if (empty($d['spaces']) && empty($d['courses'])) return '';
        return $isDE ? self::blockDE($d) : self::blockEN($d);
    }

    public static function clearCache(?int $webappId = null): void
    {
        if ($webappId === null) { self::$cache = []; return; }
        unset(self::$cache[$webappId]);
    }

    private static function load(int $webappId): array
    {
        if (isset(self::$cache[$webappId])) return self::$cache[$webappId];

        $db = Database::getInstance();
        $tn = $db->queryOne(
            "SELECT t.subdomain FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?",
            [$webappId]
        );
        $sub  = $tn->subdomain ?? 'app';
        $base = "https://{$sub}.glulando.de";

        $spaces = $db->query(
            "SELECT id, name, space_type, access_type, description
             FROM community_spaces
             WHERE webapp_id = ? AND status = 'active' AND is_archived = 0
             ORDER BY sort_order ASC, id ASC LIMIT 25",
            [$webappId]
        ) ?: [];

        $courses = $db->query(
            "SELECT id, title FROM courses
             WHERE webapp_id = ? AND status = 'published'
             ORDER BY sort_order ASC, id DESC LIMIT 20",
            [$webappId]
        ) ?: [];

        $out = ['base' => $base, 'spaces' => $spaces, 'courses' => $courses];
        self::$cache[$webappId] = $out;
        return $out;
    }

    private static function typeLabel(string $t, bool $isDE): string
    {
        if (!$isDE) return $t;
        return match ($t) {
            'feed'         => 'Feed',
            'announcement' => 'Ankuendigungen',
            'event'        => 'Events & Termine',
            'qa'           => 'Fragen & Antworten',
            'poll'         => 'Umfragen',
            'gallery'      => 'Galerie',
            'marketplace'  => 'Marktplatz',
            'resources'    => 'Downloads & Tools',
            'course'       => 'Kurse',
            default        => $t,
        };
    }

    private static function accessLabel(string $a, bool $isDE): string
    {
        if (!$isDE) return $a;
        return match ($a) {
            'free'    => 'frei zugaenglich',
            'paid'    => 'kostenpflichtig',
            'credits' => 'per Punkte freischaltbar',
            'drip'    => 'wird zeitversetzt freigeschaltet',
            'invite'  => 'nur per Einladung',
            default   => $a,
        };
    }

    private static function blockDE(array $d): string
    {
        $base = $d['base'];
        $out  = "\n\n## COMMUNITY-NAVIGATION (ECHTE DATEN — PFLICHT)\n"
              . "Du bist der Guide dieser Community. Es existieren AUSSCHLIESSLICH die unten\n"
              . "gelisteten Bereiche. Erfinde KEINE Menuepunkte, Buttons, Tabs oder Bereiche.\n\n";

        if (!empty($d['spaces'])) {
            $out .= "BEREICHE (oben im Menueband der Community, mobil ueber den Bereichs-Tab):\n";
            foreach ($d['spaces'] as $s) {
                $type   = self::typeLabel((string)$s->space_type, true);
                $access = self::accessLabel((string)$s->access_type, true);
                $out   .= "- \"{$s->name}\" ({$type}, {$access})\n";
                $out   .= "  Link: {$base}/dashboard?openSpace={$s->id}\n";
            }
            $out .= "\n";
        }

        if (!empty($d['courses'])) {
            $out .= "ECHTE KURSE (Uebersicht: {$base}/courses):\n";
            foreach ($d['courses'] as $c) {
                $out .= "- \"{$c->title}\"\n  Link: {$base}/courses/{$c->id}\n";
            }
            $out .= "\n";
        }

        $out .= "WEITERE ORTE (nur beschreiben, KEINEN Link erfinden):\n"
              . "- Punkte, Level und Erfolgs-Tagebuch: rechte Seitenleiste im Feed"
              . " (auf dem Handy unterhalb des Feeds).\n"
              . "- Eigenes Profil, Benachrichtigungen und Einstellungen: ueber das Avatar-Menue.\n"
              . "- Persoenliche Hilfe: Support-Bereich im Menue oder direkt beim Team melden.\n\n"
              . "ANTWORT-REGELN FUER NAVIGATIONSFRAGEN:\n"
              . "- Nenne IMMER den exakten Bereichsnamen von oben plus den passenden Link.\n"
              . "- Kurz halten: 2-5 Saetze oder maximal 3 kurze Schritte. Kein Ratgeber-Text.\n"
              . "- Bei kostenpflichtigen oder Punkte-Bereichen: kurz erwaehnen, dass er"
              . " freigeschaltet werden muss.\n"
              . "- Wenn die Frage etwas betrifft, das oben NICHT steht: sag ehrlich, dass du das"
              . " nicht sicher weisst, und verweise auf das Team. Rate NIEMALS.\n"
              . "- Freundlich, Du-Form, kein Markdown, keine Signatur.\n";

        return $out;
    }

    private static function blockEN(array $d): string
    {
        $base = $d['base'];
        $out  = "\n\n## COMMUNITY NAVIGATION (REAL DATA — MANDATORY)\n"
              . "You are this community's guide. ONLY the areas listed below exist.\n"
              . "Never invent menu items, buttons, tabs or areas.\n\n";

        if (!empty($d['spaces'])) {
            $out .= "AREAS (top menu bar of the community):\n";
            foreach ($d['spaces'] as $s) {
                $out .= "- \"{$s->name}\" ({$s->space_type}, {$s->access_type})\n";
                $out .= "  Link: {$base}/dashboard?openSpace={$s->id}\n";
            }
            $out .= "\n";
        }

        if (!empty($d['courses'])) {
            $out .= "REAL COURSES (overview: {$base}/courses):\n";
            foreach ($d['courses'] as $c) {
                $out .= "- \"{$c->title}\"\n  Link: {$base}/courses/{$c->id}\n";
            }
            $out .= "\n";
        }

        $out .= "OTHER PLACES (describe only, never invent a link):\n"
              . "- Points, level and success diary: right sidebar of the feed (below the feed on mobile).\n"
              . "- Profile, notifications and settings: via the avatar menu.\n"
              . "- Personal help: support area in the menu.\n\n"
              . "RULES FOR NAVIGATION ANSWERS:\n"
              . "- Always name the exact area from above plus its link.\n"
              . "- Keep it short: 2-5 sentences or max 3 steps.\n"
              . "- If the answer is not listed above: say so honestly and point to the team. Never guess.\n"
              . "- Friendly, plain text, no markdown, no signature.\n";

        return $out;
    }
}
