<?php
/**
 * glulando.de — CommunityGuideContextService v1.1 (2026-08-29)
 *
 * Liefert den Prompt-Block mit der ECHTEN Navigation einer Community
 * (Spaces + Kurse + feste Orte in der UI) fuer den KI-Community-Guide.
 *
 * Hintergrund: Fragen wie "Wo finde ich meine Kurse?" sind keine Fachfragen
 * (intent = platform_meta). Bisher wurden sie bei wid=1 nur an den Admin
 * eskaliert -> Member bekam oeffentlich KEINE Antwort. Andere Experten
 * kennen die Navigation nicht und wuerden halluzinieren.
 *
 * v1.1: Der Guide haengte an JEDE Navigationsantwort einen Space-Link, auch
 * wenn dieser thematisch nichts mit der Frage zu tun hatte (z.B. Link auf
 * "Community Regeln" bei einer Frage zu Benachrichtigungen). Link ist jetzt
 * optional und nur erlaubt, wenn der Bereich die Frage wirklich beantwortet.
 * Zusaetzlich: echte Klickpfad-Anleitung fuer Benachrichtigungen/Push.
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

        $out .= "BENACHRICHTIGUNGEN & PUSH (echter Klickpfad — so und nicht anders erklaeren):\n"
              . "1. Oben links aus dem aktuellen Bereich zurueck, bis die Uebersicht aller"
              . " Bereiche sichtbar ist.\n"
              . "2. Unten rechts auf die drei Punkte tippen.\n"
              . "3. Dort \"Benachrichtigungen\" bzw. das Glocken-Symbol oeffnen.\n"
              . "4. Push-Benachrichtigungen aktivieren und die Abfrage des Browsers/Handys"
              . " bestaetigen.\n"
              . "Verweise dafuer NICHT auf das Avatar-Menue und NICHT auf einen Bereich.\n\n"
              . "WEITERE ORTE (nur beschreiben, KEINEN Link erfinden):\n"
              . "- Punkte, Level und Erfolgs-Tagebuch: rechte Seitenleiste im Feed"
              . " (auf dem Handy unterhalb des Feeds).\n"
              . "- Eigenes Profil und Einstellungen: ueber das Avatar-Menue.\n"
              . "- Persoenliche Hilfe: Support-Bereich im Menue oder direkt beim Team melden.\n\n"
              . "ANTWORT-REGELN FUER NAVIGATIONSFRAGEN:\n"
              . "- Kurz halten: 2-5 Saetze oder maximal 3 kurze Schritte. Kein Ratgeber-Text.\n"
              . "- LINK-REGEL (streng): Setze einen Bereichs- oder Kurs-Link NUR, wenn genau"
              . " dieser Bereich die gestellte Frage beantwortet. Loest der Klickpfad die Frage"
              . " (z.B. Benachrichtigungen, Profil, Einstellungen), dann NUR die Schritte"
              . " nennen und KEINEN Link anhaengen.\n"
              . "- NIEMALS einen thematisch unpassenden Bereich verlinken, nur um einen Link zu"
              . " haben. Kein Link ist besser als ein falscher Link.\n"
              . "- Maximal EIN Link pro Antwort.\n"
              . "- Wenn du einen Bereich nennst: exakten Namen von oben verwenden.\n"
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

        $out .= "NOTIFICATIONS & PUSH (real click path):\n"
              . "1. Leave the current area via the back arrow at the top left until all areas are visible.\n"
              . "2. Tap the three dots at the bottom right.\n"
              . "3. Open \"Notifications\" / the bell icon.\n"
              . "4. Enable push and confirm the browser prompt.\n"
              . "Do not point to the avatar menu and do not link an area for this.\n\n"
              . "OTHER PLACES (describe only, never invent a link):\n"
              . "- Points, level and success diary: right sidebar of the feed (below the feed on mobile).\n"
              . "- Profile and settings: via the avatar menu.\n"
              . "- Personal help: support area in the menu.\n\n"
              . "RULES FOR NAVIGATION ANSWERS:\n"
              . "- Keep it short: 2-5 sentences or max 3 steps.\n"
              . "- LINK RULE (strict): only add an area or course link if that exact area answers"
              . " the question. If the answer is a click path, give the steps and NO link.\n"
              . "- Never link an unrelated area just to have a link. Max one link per answer.\n"
              . "- If the answer is not listed above: say so honestly and point to the team. Never guess.\n"
              . "- Friendly, plain text, no markdown, no signature.\n";

        return $out;
    }
}
