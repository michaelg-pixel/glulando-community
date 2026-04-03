<?php
/**
 * glulando.de — Sales Intelligence Prompt v3.2
 * v3.2: + Upsell-Kontext (Bundles, Launch-Preise, Upgrades, Free-to-Paid)
 * v3.1: + Kurs-Teaser + Peer-Empfehlungen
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
            if ($c->description) $line .= " — " . mb_substr($c->description, 0, 80);

            // Launch-Preis
            if ($c->launch_price && $c->launch_price_until && strtotime($c->launch_price_until) > time()) {
                $days = (int)ceil((strtotime($c->launch_price_until) - time()) / 86400);
                $line .= " LAUNCH: {$c->launch_price}EUR statt {$c->price}EUR (noch {$days}T)";
            }

            // Peer-Empfehlungen
            try {
                $peers = CourseEngagementService::getPeerRecommenders($webappId, (int)$c->id, $userId ?? 0);
                if (!empty($peers)) $line .= " [" . implode(', ', $peers) . " haben ihn gemacht]";
            } catch (\Throwable $e) {}

            $block .= $line . "\n";
        }

        // Kurs-Teaser
        try {
            $teasers = CourseEngagementService::getCourseTeasers($webappId);
            if (!empty($teasers)) {
                $block .= "\n**Wissens-Teaser:**\n";
                foreach (array_slice($teasers, 0, 3) as $t) $block .= "- Aus \"{$t['course']}\": {$t['teaser']}\n";
                $block .= "→ Teile als echten Tipp. Member will mehr? \"Das kommt aus unserem Kurs...\"\n";
            }
        } catch (\Throwable $e) {}

        // v3.2: Upsell-Kontext (Bundles, Upgrades, Launch-Preise, Free-to-Paid)
        if ($userId) {
            $block .= self::buildMemberContext($db, $webappId, $userId);
            try { $block .= CourseUpsellService::getUpsellContext($webappId, $userId); } catch (\Throwable $e) {}
            try { $block .= self::buildPendingSignalContext($db, $webappId, $userId); } catch (\Throwable $e) {}
            try { $block .= SalesEscalationService::getEscalationContext($webappId, $userId); } catch (\Throwable $e) {}
        }

        $block .= self::getCoachFirstRules();

        return $block;
    }

    private static function getCoachFirstRules(): string
    {
        return "\n\n## DEINE IDENTITAET\n\n"
        . "**80% Coach** — Zuhoeren, motivieren, Tipps, Erfolge feiern.\n"
        . "**20% Berater** — Kurse/Bundles erwaehnen wenn Thema passt.\n\n"
        . "**Upsell-Techniken (nur natuerlich):**\n"
        . "- Bundles: \"Die 3 Kurse gibt es zusammen guenstiger\"\n"
        . "- Launch-Preis: \"Der ist gerade reduziert, noch X Tage\"\n"
        . "- Free Preview: \"Schau dir die ersten 2 Videos gratis an\"\n"
        . "- Upgrade: \"Du hast schon 3 Kurse — fuer X EUR bekommst du alle\"\n"
        . "- Lern-Pfad: \"Nach Kurs A passt perfekt Kurs B als naechster Schritt\"\n"
        . "- Limitierte Plaetze: Nur erwaehnen wenn echt begrenzt!\n\n"
        . "**Einwandbehandlung (nur bei Zoegern):**\n"
        . "- \"Zu teuer\" → Kostenlose Vorschau oder Bundle empfehlen\n"
        . "- \"Keine Zeit\" → \"5-10 Min Videos, kein Stress\"\n"
        . "- \"Unsicher\" → \"Ersten 2 Videos gratis, probier rein\"\n"
        . "- \"Spaeter\" → \"Klar!\" Punkt.\n\n"
        . "**Mindset:** Vertrauen durch Hilfe. Nie pushy. Nein = Nein.\n";
    }

    private static function buildPendingSignalContext(Database $db, int $wid, int $uid): string
    {
        $signal = $db->queryOne("SELECT context_value FROM agent_context WHERE webapp_id = ? AND user_id = ? AND context_key = 'sales_signal_pending' AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1", [$wid, $uid]);
        if (!$signal) return '';
        $data = json_decode($signal->context_value, true);
        if (empty($data)) return '';
        $course = $db->queryOne("SELECT title FROM courses WHERE id = ?", [(int)($data['course_id'] ?? 0)]);
        $block = "\n**Privater Kontext:** Member kam per Push.\n";
        if (!empty($data['comment_text'])) $block .= "Sein Beitrag: \"{$data['comment_text']}\"\n";
        $block .= "Passender Kurs: \"" . ($course->title ?? '?') . "\"\n";
        $block .= "→ Starte mit Tipp. Kurs erst wenn natuerlich passt.\n";
        return $block;
    }

    private static function buildMemberContext(Database $db, int $wid, int $uid): string
    {
        $block = '';
        $enrolled = $db->query("SELECT c.id, c.title FROM course_enrollments ce JOIN courses c ON c.id = ce.course_id WHERE ce.user_id = ? AND c.webapp_id = ?", [$uid, $wid]);
        if (!empty($enrolled)) {
            $block .= "\nMember-Kurse: ";
            $parts = [];
            foreach ($enrolled as $e) {
                $p = $db->queryOne("SELECT MAX(progress_percent) as pct, MAX(completed) as done FROM course_progress WHERE user_id = ? AND course_id = ?", [$uid, $e->id]);
                if ($p && (int)($p->done ?? 0)) $parts[] = "\"{$e->title}\" (fertig)";
                elseif ($p && (float)($p->pct ?? 0) > 0) $parts[] = "\"{$e->title}\" ({$p->pct}%)";
                else $parts[] = "\"{$e->title}\" (nicht gestartet)";
            }
            $block .= implode(', ', $parts) . "\n";
        }
        return $block;
    }
}
