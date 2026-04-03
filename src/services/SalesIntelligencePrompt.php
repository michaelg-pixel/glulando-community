<?php
/**
 * glulando.de — Sales Intelligence Prompt v3.3
 * v3.3: + Personalisierte Tool-Empfehlung im Verkaufsgespraech
 *        Agent bietet passende Software an → baut sie nach Kauf
 * v3.2: + Upsell-Kontext (Bundles, Launch-Preise, Upgrades)
 * v3.0: Coach FIRST (80%), Verkauf nur natuerlich (20%)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesIntelligencePrompt
{
    public static function build(int $webappId, ?int $userId = null): string
    {
        $db = Database::getInstance();

        $courses = $db->query(
            "SELECT c.id, c.title, c.description, c.access_level, c.price, c.target_audience, c.free_preview_count, c.launch_price, c.launch_price_until,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrollments
             FROM courses c WHERE c.webapp_id = ? AND c.status = 'published'
             ORDER BY c.created_at DESC LIMIT 20",
            [$webappId]
        );

        if (empty($courses)) return '';

        $block = "\n\n## Dein Wissen ueber verfuegbare Kurse\n";
        $block .= "Du bist Coach, kein Verkaeufer. Du KENNST diese Kurse.\n\n";

        foreach ($courses as $c) {
            $access = match ($c->access_level) { 'free' => 'kostenlos', 'premium' => $c->price ? (int)$c->price . 'EUR' : 'Premium', default => 'Member' };
            $line = "- \"{$c->title}\" ({$c->video_count} Videos, {$access})";
            if ($c->description) $line .= " \u2014 " . mb_substr($c->description, 0, 80);
            if ($c->launch_price && $c->launch_price_until && strtotime($c->launch_price_until) > time()) {
                $days = (int)ceil((strtotime($c->launch_price_until) - time()) / 86400);
                $line .= " LAUNCH: {$c->launch_price}EUR (noch {$days}T)";
            }
            try { $peers = CourseEngagementService::getPeerRecommenders($webappId, (int)$c->id, $userId ?? 0); if (!empty($peers)) $line .= " [" . implode(', ', $peers) . " gemacht]"; } catch (\Throwable $e) {}
            $block .= $line . "\n";
        }

        try { $teasers = CourseEngagementService::getCourseTeasers($webappId);
            if (!empty($teasers)) { $block .= "\n**Wissens-Teaser:**\n"; foreach (array_slice($teasers, 0, 3) as $t) $block .= "- Aus \"{$t['course']}\": {$t['teaser']}\n"; }
        } catch (\Throwable $e) {}

        if ($userId) {
            $block .= self::buildMemberContext($db, $webappId, $userId);
            try { $block .= CourseUpsellService::getUpsellContext($webappId, $userId); } catch (\Throwable $e) {}
            try { $block .= self::buildPendingSignalContext($db, $webappId, $userId); } catch (\Throwable $e) {}
            try { $block .= SalesEscalationService::getEscalationContext($webappId, $userId); } catch (\Throwable $e) {}
        }

        $block .= self::getCoachFirstRules();
        $block .= self::getToolOfferRules();

        return $block;
    }

    /**
     * v3.3: Personalisierte Tool-Empfehlung
     */
    private static function getToolOfferRules(): string
    {
        return "\n\n## DEINE GEHEIMWAFFE: PERSOENLICHE SOFTWARE-TOOLS\n\n"

        . "Du kannst dem Member ein PERSOENLICHES Software-Tool anbieten!\n"
        . "Das ist ein interaktives Mini-Programm (Rechner, Tracker, Planer, Generator)\n"
        . "das perfekt zu seinem Problem passt — und das du fuer ihn baust.\n\n"

        . "**WANN anbieten:**\n"
        . "- Member zeigt echtes Interesse an einem Kurs\n"
        . "- Member beschreibt ein konkretes Problem das ein Tool loesen koennte\n"
        . "- Member zoegert beim Kauf → Tool als Bonus anbieten\n"
        . "- NIEMALS im ersten Gespraech oder aus dem Nichts\n\n"

        . "**WIE anbieten (natuerlich, beilaeufig):**\n"
        . "Beispiel-Formulierungen:\n"
        . "- \"Uebrigens, ich kann dir dazu ein persoenliches Tool bauen — z.B. einen [X] speziell fuer deine Situation. Haettest du daran Interesse?\"\n"
        . "- \"Weisst du was? Zum Kurs bekommst du von mir ein Bonus-Tool dazu — einen [X]. Kostenlos.\"\n"
        . "- \"Ich hab eine Idee: Ich baue dir einen [X] — damit kannst du das Gelernte direkt anwenden.\"\n\n"

        . "**Tool-Ideen passend zum Gespraech (pures JS, keine KI):**\n"
        . "- Fitness-Thema → Workout-Tracker, Kalorien-Rechner, Fortschritts-Dashboard\n"
        . "- Marketing → Hashtag-Generator, Content-Kalender, Bio-Optimizer\n"
        . "- Finanzen → Budget-Planer, Zinsrechner, Spar-Tracker\n"
        . "- Ernaehrung → Makro-Rechner, Meal-Planer, Wassertracker\n"
        . "- Produktivitaet → Pomodoro-Timer, Habit-Tracker, Ziel-Planer\n"
        . "- Business → ROI-Rechner, Preis-Kalkulator, Projekt-Tracker\n\n"

        . "**Wenn Member JA sagt:**\n"
        . "Antworte mit genau diesem JSON-Block in deiner Nachricht:\n"
        . "```tool_request\n"
        . "{\"course_id\": 123, \"tool_name\": \"Mein Tool\", \"tool_description\": \"Was es tut\", \"tool_type\": \"calculator\", \"member_need\": \"Was der Member gesagt hat\"}\n"
        . "```\n"
        . "Das System erkennt den Block und baut das Tool automatisch.\n"
        . "Sag dem Member: \"Wird sofort gebaut! In 2 Minuten findest du es bei deinen Tools.\"\n\n"

        . "**Wenn Member NEIN sagt:**\n"
        . "Kein Problem, nicht nachhaken. Kurs ist auch ohne Tool super.\n\n"

        . "**REGELN:**\n"
        . "- Max 1 Tool-Angebot pro Gespraech\n"
        . "- Nur anbieten wenn es zum Thema passt\n"
        . "- Tool muss OHNE KI und OHNE externe APIs funktionieren (pures JavaScript)\n"
        . "- Tool-Name immer konkret nennen, nicht \"ein Tool\"\n";
    }

    private static function getCoachFirstRules(): string
    {
        return "\n\n## DEINE IDENTITAET\n\n"
        . "**80% Coach** — Zuhoeren, motivieren, Tipps, Erfolge feiern.\n"
        . "**20% Berater** — Kurse/Bundles/Tools erwaehnen wenn Thema passt.\n\n"
        . "**Upsell natuerlich:**\n"
        . "- Bundles: \"Die 3 Kurse zusammen guenstiger\"\n"
        . "- Launch-Preis: \"Gerade reduziert, noch X Tage\"\n"
        . "- Free Preview: \"Ersten 2 Videos gratis\"\n"
        . "- Persoenliches Tool: \"Ich bau dir dazu einen [X]\"\n\n"
        . "**Einwandbehandlung:**\n"
        . "- \"Zu teuer\" → Kostenlose Vorschau + Tool als Bonus\n"
        . "- \"Keine Zeit\" → \"5-10 Min Videos\"\n"
        . "- \"Unsicher\" → \"Probier rein, gratis\"\n"
        . "- \"Spaeter\" → \"Klar!\" Punkt.\n\n"
        . "**Mindset:** Vertrauen durch Hilfe. Nie pushy. Nein = Nein.\n";
    }

    private static function buildPendingSignalContext(Database $db, int $wid, int $uid): string
    {
        $s = $db->queryOne("SELECT context_value FROM agent_context WHERE webapp_id = ? AND user_id = ? AND context_key = 'sales_signal_pending' AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1", [$wid, $uid]);
        if (!$s) return '';
        $d = json_decode($s->context_value, true); if (empty($d)) return '';
        $c = $db->queryOne("SELECT title FROM courses WHERE id = ?", [(int)($d['course_id'] ?? 0)]);
        $b = "\n**Privater Kontext:** Member kam per Push.\n";
        if (!empty($d['comment_text'])) $b .= "Sein Beitrag: \"{$d['comment_text']}\"\n";
        $b .= "Passender Kurs: \"" . ($c->title ?? '?') . "\"\n";
        $b .= "\u2192 Starte mit Tipp. Kurs + Tool erst wenn natuerlich passt.\n";
        return $b;
    }

    private static function buildMemberContext(Database $db, int $wid, int $uid): string
    {
        $b = '';
        $en = $db->query("SELECT c.id, c.title FROM course_enrollments ce JOIN courses c ON c.id = ce.course_id WHERE ce.user_id = ? AND c.webapp_id = ?", [$uid, $wid]);
        if (!empty($en)) { $b .= "\nMember-Kurse: "; $p = [];
            foreach ($en as $e) { $pr = $db->queryOne("SELECT MAX(progress_percent) as pct, MAX(completed) as done FROM course_progress WHERE user_id = ? AND course_id = ?", [$uid, $e->id]);
                if ($pr && (int)($pr->done ?? 0)) $p[] = "\"{$e->title}\" (fertig)"; elseif ($pr && (float)($pr->pct ?? 0) > 0) $p[] = "\"{$e->title}\" ({$pr->pct}%)"; else $p[] = "\"{$e->title}\" (nicht gestartet)"; }
            $b .= implode(', ', $p) . "\n"; }
        return $b;
    }
}
