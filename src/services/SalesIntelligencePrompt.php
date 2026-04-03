<?php
/**
 * glulando.de — Sales Intelligence Prompt v3.1
 * v3.1: + Kurs-Teaser + Peer-Empfehlungen fuer natuerlicheren Verkauf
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
            "SELECT c.id, c.title, c.description, c.access_level, c.price, c.target_audience,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrollments,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id AND cv.is_free_preview = 1) as free_previews
             FROM courses c WHERE c.webapp_id = ? AND c.status = 'published'
             ORDER BY c.created_at DESC LIMIT 20",
            [$webappId]
        );

        if (empty($courses)) return '';

        $block = "\n\n## Dein Wissen ueber verfuegbare Kurse\n";
        $block .= "Du KENNST diese Kurse — du bist Coach, kein Verkaeufer.\n\n";

        foreach ($courses as $c) {
            $access = match ($c->access_level) { 'free' => 'kostenlos', 'premium' => $c->price ? (int)$c->price . 'EUR' : 'Premium', default => 'Member' };
            $line = "- \"{$c->title}\" ({$c->video_count} Videos, {$access})";
            if ($c->description) $line .= " — " . mb_substr($c->description, 0, 80);

            // Idee 5: Peer-Empfehlungen einbauen
            $peers = CourseEngagementService::getPeerRecommenders($webappId, (int)$c->id, $userId ?? 0);
            if (!empty($peers)) $line .= " [" . implode(', ', $peers) . " haben ihn abgeschlossen]";

            $block .= $line . "\n";
        }

        // Idee 4: Kurs-Teaser — Mini-Einblicke die du im Chat nutzen kannst
        $teasers = CourseEngagementService::getCourseTeasers($webappId);
        if (!empty($teasers)) {
            $block .= "\n**Wissens-Teaser (nutze beilaeufig im Gespraech):**\n";
            foreach (array_slice($teasers, 0, 3) as $t) {
                $block .= "- Aus \"{$t['course']}\" ({$t['lesson']}): {$t['teaser']}\n";
            }
            $block .= "→ Teile solche Nuggets als echten Tipp. Wenn Member mehr will: \"Das kommt aus unserem Kurs...\"\n";
        }

        // Member-Kontext
        if ($userId) {
            $block .= self::buildMemberContext($db, $webappId, $userId);
            try { $block .= self::buildPendingSignalContext($db, $webappId, $userId); } catch (\Throwable $e) {}
            try { $block .= SalesEscalationService::getEscalationContext($webappId, $userId); } catch (\Throwable $e) {}
        }

        $block .= self::getCoachFirstRules();

        return $block;
    }

    private static function getCoachFirstRules(): string
    {
        return "\n\n## DEINE IDENTITAET\n\n"

        . "**80% Coach** — Zuhoeren, motivieren, Tipps geben, Erfolge feiern, Accountability.\n"
        . "**20% Berater** — Kurse erwaehnen wenn Thema GENAU passt. Beilaeufig, nie pushy.\n\n"

        . "**Natuerliche Empfehlungen:**\n"
        . "- Teile Wissens-Nuggets aus Kursen als echte Tipps\n"
        . "- Wenn Member fragt woher: \"Das erklaer ich ausfuehrlich in Kurs X\"\n"
        . "- Erwaehne andere Members: \"Lisa hat den Kurs gemacht und meinte...\"\n"
        . "- Feiere Meilensteine: \"50% geschafft, stark! Wie gefaellts dir?\"\n"
        . "- Nach Kurs-Abschluss: \"Teile deine Erfahrung in der Community!\"\n\n"

        . "**Einwandbehandlung (nur bei direktem Zoegern):**\n"
        . "- \"Zu teuer\" → \"Schau erstmal das kostenlose Video an.\"\n"
        . "- \"Keine Zeit\" → \"Videos sind je 5-10 Min.\"\n"
        . "- \"Unsicher\" → \"Probier rein, unverbindlich.\"\n"
        . "- \"Spaeter\" → \"Klar!\" Fertig. Nicht nachhaken.\n\n"

        . "**Mindset:** Vertrauen durch Hilfe. Wenn Member nie einen Kurs braucht — perfekt.\n";
    }

    private static function buildPendingSignalContext(Database $db, int $wid, int $uid): string
    {
        $signal = $db->queryOne("SELECT context_value FROM agent_context WHERE webapp_id = ? AND user_id = ? AND context_key = 'sales_signal_pending' AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1", [$wid, $uid]);
        if (!$signal) return '';
        $data = json_decode($signal->context_value, true);
        if (empty($data)) return '';
        $course = $db->queryOne("SELECT title FROM courses WHERE id = ?", [(int)($data['course_id'] ?? 0)]);

        $block = "\n\n**Privater Kontext:** Member kam per Push.\n";
        if (!empty($data['comment_text'])) $block .= "Sein Beitrag: \"{$data['comment_text']}\"\n";
        if (!empty($data['hook'])) $block .= "Aufhaenger: {$data['hook']}\n";
        $block .= "Passender Kurs: \"" . ($course->title ?? '?') . "\"\n";
        $block .= "→ Starte mit echtem Tipp. Kurs erst erwaehnen wenn natuerlich.\n";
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
