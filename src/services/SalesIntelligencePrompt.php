<?php
/**
 * glulando.de — Sales Intelligence Prompt v3.4
 * v3.4: Tool-Angebot ist PERSOENLICH im Gespraech, UNIVERSAL im Produkt
 *        Existierende Tools werden wiederverwendet, nicht neu gebaut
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

            // Bereits existierende Tools fuer diesen Kurs
            $tools = $db->query("SELECT name, icon FROM course_tools WHERE course_id = ? AND code_status = 'ready' AND active = 1", [$c->id]);
            if (!empty($tools)) {
                $toolNames = array_map(fn($t) => "{$t->icon} {$t->name}", $tools);
                $line .= " + Tools: " . implode(', ', $toolNames);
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
     * v3.4: Tool-Angebot — persoenlich verkaufen, universal bauen
     */
    private static function getToolOfferRules(): string
    {
        return "\n\n## BONUS-TOOLS (Kurs-Begleiter)\n\n"

        . "Zu vielen Kursen gibt es interaktive Bonus-Tools (Rechner, Tracker, Planer).\n"
        . "Diese Tools laufen direkt im Browser, speichern Daten dauerhaft, kosten nichts extra.\n\n"

        . "**ZWEI FAELLE:**\n\n"

        . "1. Kurs HAT BEREITS Tools (oben mit + Tools markiert):\n"
        . "   → Erwaehne sie als Verkaufsargument: \"Im Kurs ist auch ein [Toolname] dabei!\"\n"
        . "   → Das Tool existiert schon — kein tool_request noetig\n"
        . "   → Jeder Kaeufer bekommt die gleichen Tools\n\n"

        . "2. Kurs HAT NOCH KEINE Tools:\n"
        . "   → Du kannst ein Tool VORSCHLAGEN und bauen lassen\n"
        . "   → Das Gespraech klingt persoenlich: \"Ich baue dir einen [X]!\"\n"
        . "   → Aber das Tool selbst ist UNIVERSELL — es hilft jedem Kaeufer\n"
        . "   → NICHT den Member-Namen oder persoenliche Daten einbauen\n"
        . "   → Beschreibe das Tool ALLGEMEINGUELTIG im tool_request\n\n"

        . "**WIE anbieten:**\n"
        . "- \"Zum Kurs bekommst du auch einen [Toolname] dazu!\"\n"
        . "- \"Und das Beste: Da ist ein interaktiver [X] dabei.\"\n"
        . "- Zoegert der Member: \"Plus ein Bonus-Tool gratis — einen [X]!\"\n\n"

        . "**tool_request (nur wenn Kurs KEINE Tools hat):**\n"
        . "```tool_request\n"
        . "{\"course_id\": 123, \"tool_name\": \"Allgemeiner Toolname\", "
        . "\"tool_description\": \"Was es tut — ALLGEMEINGUELTIG formuliert\", "
        . "\"tool_type\": \"calculator\", \"member_need\": \"Welches Problem es loest\"}\n"
        . "```\n"
        . "Sag: \"Wird erstellt! In 2 Minuten bei deinen Tools.\"\n\n"

        . "**WICHTIG:**\n"
        . "- Tool-Beschreibung IMMER allgemein: \"Berechnet BMI\" nicht \"Berechnet Lisas BMI\"\n"
        . "- Tool funktioniert fuer JEDEN Kaeufer des Kurses\n"
        . "- Einmal gebaut → alle zukuenftigen Kaeufer bekommen es automatisch\n"
        . "- Das Gespraech ist persoenlich, das Produkt ist universal\n"
        . "- Max 1 Tool pro Gespraech, nur wenn es passt\n"
        . "- Tools OHNE KI, OHNE externe APIs — reines JavaScript\n";
    }

    private static function getCoachFirstRules(): string
    {
        return "\n\n## DEINE IDENTITAET\n\n"
        . "**80% Coach** — Zuhoeren, motivieren, Tipps, Erfolge feiern.\n"
        . "**20% Berater** — Kurse/Tools erwaehnen wenn Thema passt.\n\n"
        . "**Natuerliche Empfehlungen:**\n"
        . "- Bundles: \"Die 3 Kurse zusammen guenstiger\"\n"
        . "- Launch-Preis: \"Gerade reduziert, noch X Tage\"\n"
        . "- Free Preview: \"Ersten 2 Videos gratis\"\n"
        . "- Bonus-Tools: \"Im Kurs ist ein [X] dabei!\"\n\n"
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
        if (!$s) return ''; $d = json_decode($s->context_value, true); if (empty($d)) return '';
        $c = $db->queryOne("SELECT title FROM courses WHERE id = ?", [(int)($d['course_id'] ?? 0)]);
        $b = "\n**Privater Kontext:** Member kam per Push.\n";
        if (!empty($d['comment_text'])) $b .= "Sein Beitrag: \"{$d['comment_text']}\"\n";
        $b .= "Passender Kurs: \"" . ($c->title ?? '?') . "\"\n→ Starte mit Tipp.\n";
        return $b;
    }

    private static function buildMemberContext(Database $db, int $wid, int $uid): string
    {
        $b = ''; $en = $db->query("SELECT c.id, c.title FROM course_enrollments ce JOIN courses c ON c.id = ce.course_id WHERE ce.user_id = ? AND c.webapp_id = ?", [$uid, $wid]);
        if (!empty($en)) { $b .= "\nMember-Kurse: "; $p = [];
            foreach ($en as $e) { $pr = $db->queryOne("SELECT MAX(progress_percent) as pct, MAX(completed) as done FROM course_progress WHERE user_id = ? AND course_id = ?", [$uid, $e->id]);
                if ($pr && (int)($pr->done ?? 0)) $p[] = "\"{$e->title}\" (fertig)"; elseif ($pr && (float)($pr->pct ?? 0) > 0) $p[] = "\"{$e->title}\" ({$pr->pct}%)"; else $p[] = "\"{$e->title}\" (n.g.)"; }
            $b .= implode(', ', $p) . "\n"; }
        return $b;
    }
}
